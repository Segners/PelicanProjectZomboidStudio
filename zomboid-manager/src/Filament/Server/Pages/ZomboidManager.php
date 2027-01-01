<?php

namespace Segners\ZomboidManager\Filament\Server\Pages;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Segners\ZomboidManager\Support\IniConfigParser;
use Segners\ZomboidManager\Support\LogDiagnosticAnalyzer;
use Segners\ZomboidManager\Support\LuaSandboxParser;
use Segners\ZomboidManager\Support\ModInfoScanner;
use Segners\ZomboidManager\Support\SteamWorkshopClient;
use Segners\ZomboidManager\Support\WingsZomboidRepository;
use Segners\ZomboidManager\Support\ZombieBuddyInstaller;
use Segners\ZomboidManager\Support\ZomboidSchema;

class ZomboidManager extends BasePelicanServerPage
{
    public string $activeTab = 'mods';
    public string $activeIniCategory = 'general';
    public string $activeSandboxCategory = 'world_time';

    // Environnement détecté sur Wings
    public string $serverDir = '.cache/Server';
    public string $profileName = 'servertest';
    /** @var array<int, string> */
    public array $availableProfiles = ['servertest'];
    public ?string $workshopDir = null;
    public bool $iniExists = false;
    public bool $sandboxExists = false;
    public bool $spawnRegionsExists = false;
    public string $steamApiKey = '';

    // Onglet 1 : Mods & Steam Workshop
    public bool $useBuild42Backslash = true;
    public string $quickAddInput = '';
    public string $workshopSearchQuery = '';
    public string $workshopSearchSort = 'trend';
    public bool $workshopOnlyBuild42 = true;
    /** @var array<int, array<string, mixed>> */
    public array $workshopSearchResults = [];
    public ?string $workshopSearchError = null;
    public bool $hasSearchedWorkshop = false;
    public string $modFilterQuery = '';
    /** @var array<string, string> */
    public array $manualModIdInputs = [];

    // Intégration 1-clic ZombieBuddy (-javaagent serveur Linux)
    /** @var array<string, mixed> */
    public array $zombieBuddyStatus = [
        'launcher_json_exists' => false,
        'agent_active' => false,
        'current_vm_arg' => null,
        'current_policy' => 'allow-all',
        'root_jar_exists' => false,
        'workshop_jar_path' => null,
    ];
    public string $zombieBuddyPolicy = 'allow-all';

    /**
     * Liste ordonnée des éléments Workshop configurés sur le serveur.
     * Chaque entrée : [
     *   'workshop_id' => '...',
     *   'title' => '...',
     *   'preview_url' => '...',
     *   'enabled' => true,
     *   'installed_on_disk' => false,
     *   'is_b42_tagged' => false,
     *   'mod_ids' => ['...'],            // Tous les Mod IDs connus pour cet item
     *   'enabled_mod_ids' => ['...'],    // Les sous-mods activés dans Mods=
     *   'map_folders' => ['...'],        // Les dossiers Map détectés
     *   'maps_with_spawns' => ['...'],
     *   'required_workshop_ids' => ['...'],
     *   'required_mod_ids' => ['...'],
     * ]
     *
     * @var array<int, array<string, mixed>>
     */
    public array $managedMods = [];

    /**
     * Mod IDs présents dans Mods= qui ne sont rattachés à aucun Workshop ID (mods locaux/manuels).
     *
     * @var array<int, string>
     */
    public array $standaloneModIds = [];
    public string $newStandaloneModId = '';

    // Onglet 2 : Cartes (Map=) & Villes d'apparition (spawnregions.lua)
    /** @var array<int, string> */
    public array $customMapsOrder = [];
    public string $newCustomMapFolder = '';
    /** @var array<int, array{name: string, file?: string, serverfile?: string}> */
    public array $spawnRegions = [];
    public string $newSpawnRegionName = '';
    public string $newSpawnRegionFile = '';

    // Onglet 3 : Configuration <server>.ini
    public string $iniSearchQuery = '';
    /** @var array<string, mixed> */
    public array $iniValues = [];
    /** @var array<string, string> */
    public array $iniComments = [];
    public string $rawIniContent = '';

    // Onglet 4 : Configuration <server>_SandboxVars.lua
    public string $sandboxSearchQuery = '';
    /** @var array<string, mixed> */
    public array $sandboxValues = [];
    /** @var array<string, string> */
    public array $sandboxTypes = [];
    /** @var array<int, array<string, mixed>> */
    public array $discoveredModSandboxOptions = [];
    public float $bulkLootMultiplier = 0.8;
    public string $rawSandboxContent = '';
    public string $rawSpawnRegionsContent = '';

    // Onglet 5 : Outils, Diagnostic & Modpack + Onglet 6 : Fichiers bruts
    public string $rawEditorTarget = 'ini';

    // État live du serveur, permissions & vue compacte
    public string $serverPowerState = 'unknown';
    public bool $canUpdateFiles = true;
    public bool $canControlPower = true;
    public ?string $detectedGameVersion = null;
    public bool $compactModsView = false;
    /** @var array<string, int|string> */
    public array $modMovePositions = [];

    // RAM Java (ProjectZomboid64.json), Console rapide & Maintenance
    public bool $jvmJsonExists = false;
    public ?int $jvmXmxMb = null;
    public ?int $jvmXmsMb = null;
    public string $consoleCommandInput = '';
    public bool $confirmSoftWipe = false;
    public bool $softWipeIncludePlayersDb = false;

    // Diagnostic des logs Lua & Export/Import Modpack JSON
    /** @var array<string, mixed> */
    public array $logDiagnostic = [];
    public string $modpackJsonBuffer = '';

    public static function getNavigationLabel(): string
    {
        return 'Project Zomboid';
    }

    public static function getNavigationIcon(): string
    {
        try {
            if (app()->bound(\BladeUI\Icons\Factory::class)) {
                app(\BladeUI\Icons\Factory::class)->svg('tabler-biohazard');
                return 'tabler-biohazard';
            }
        } catch (\Throwable) {
            // Fallback Heroicon natif Filament
        }

        return 'heroicon-o-puzzle-piece';
    }

    public function getTitle(): string
    {
        return 'Project Zomboid Studio — Build 42';
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();
        if (!WingsZomboidRepository::isZomboidServer($server)) {
            return false;
        }

        $user = auth()->user();
        if ($user === null) {
            return false;
        }

        try {
            return $user->can('file.read', $server);
        } catch (\Throwable) {
            return true;
        }
    }

    public function mount(): void
    {
        $this->steamApiKey = (string) config('zomboid-manager.steam_api_key', '');
        $this->reloadServerEnvironment();
    }

    /**
     * Recharge l'ensemble des fichiers du serveur depuis Wings (.ini, SandboxVars.lua, spawnregions.lua et état des mods).
     */
    public function reloadServerEnvironment(?string $overrideDir = null, ?string $overrideProfile = null): void
    {
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        $env = $repo->detectEnvironment(
            $server,
            $overrideDir ?? ($this->serverDir !== '' ? $this->serverDir : null),
            $overrideProfile
        );

        $this->serverDir = $env['server_dir'];
        $this->profileName = $env['profile_name'];
        $this->availableProfiles = $env['available_profiles'];
        $this->workshopDir = $env['workshop_dir'];
        $this->iniExists = $env['ini_exists'];
        $this->sandboxExists = $env['sandbox_exists'];
        $this->spawnRegionsExists = $env['spawnregions_exists'];

        // Permissions & état d'alimentation live du serveur
        $this->canUpdateFiles = $repo->canUpdateFiles($server);
        $this->canControlPower = $repo->canControlPower($server);
        $this->serverPowerState = $repo->getServerPowerState($server);

        // Charger l'état persistant isolé par profil (avec migration douce depuis .zomboid-manager.json)
        $savedState = $repo->readState($server, $this->serverDir, $this->profileName);
        if (!empty($savedState['steam_api_key']) && $this->steamApiKey === '') {
            $this->steamApiKey = (string) $savedState['steam_api_key'];
        }
        if (isset($savedState['use_b42_backslash'])) {
            $this->useBuild42Backslash = (bool) $savedState['use_b42_backslash'];
        }

        // 1) Charger <profile>.ini
        $iniContent = $repo->tryReadFile($server, $env['ini_path']);
        if ($iniContent !== null) {
            $this->iniExists = true;
            $this->rawIniContent = $iniContent;
            $parsedIni = IniConfigParser::parse($iniContent);
            $this->iniComments = $parsedIni['comments'];
            $this->iniValues = $this->hydrateIniValuesForForm($parsedIni['values']);

            if (!isset($savedState['use_b42_backslash']) && !empty($parsedIni['values']['Mods'])) {
                $this->useBuild42Backslash = IniConfigParser::detectsBuild42Backslash($parsedIni['values']['Mods']);
            }
        } else {
            $this->rawIniContent = IniConfigParser::generateDefaultB42Ini($this->profileName);
            $parsedIni = IniConfigParser::parse($this->rawIniContent);
            $this->iniComments = $parsedIni['comments'];
            $this->iniValues = $this->hydrateIniValuesForForm($parsedIni['values']);
        }

        // 2) Charger <profile>_SandboxVars.lua
        $sandboxContent = $repo->tryReadFile($server, $env['sandbox_path']);
        if ($sandboxContent !== null) {
            $this->sandboxExists = true;
            $this->rawSandboxContent = $sandboxContent;
            $parsedSandbox = LuaSandboxParser::parseSandboxVars($sandboxContent);
            $this->sandboxTypes = $parsedSandbox['types'];
            $this->sandboxValues = array_replace_recursive(
                ZomboidSchema::getDefaultB42SandboxData(),
                $parsedSandbox['data']
            );
        } else {
            $this->sandboxValues = ZomboidSchema::getDefaultB42SandboxData();
            $this->sandboxTypes = ZomboidSchema::getSandboxFlatTypes();
            $this->rawSandboxContent = LuaSandboxParser::serializeSandboxVars($this->sandboxValues, $this->sandboxTypes);
        }

        // 3) Charger <profile>_spawnregions.lua
        $spawnContent = $repo->tryReadFile($server, $env['spawnregions_path']);
        if ($spawnContent !== null) {
            $this->spawnRegionsExists = true;
            $this->rawSpawnRegionsContent = $spawnContent;
            $this->spawnRegions = LuaSandboxParser::parseSpawnRegions($spawnContent);
        } else {
            $this->spawnRegions = LuaSandboxParser::getDefaultB42SpawnRegions();
            $this->rawSpawnRegionsContent = LuaSandboxParser::serializeSpawnRegions($this->spawnRegions);
        }

        // 4) Synchroniser la liste des Mods, WorkshopItems et Maps
        $this->hydrateModsAndMapsState($parsedIni['values'] ?? [], $savedState);

        // 5) Inspecter l'état de l'agent Java ZombieBuddy et la mémoire JVM (ProjectZomboid64.json)
        $this->refreshZombieBuddyStatus($repo, $server);
        $jvmMem = $repo->readJvmMemorySettings($server);
        $this->jvmJsonExists = $jvmMem['exists'];
        $this->jvmXmxMb = $jvmMem['xmx_mb'];
        $this->jvmXmsMb = $jvmMem['xms_mb'];
    }

    public function refreshServerPowerState(): void
    {
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();
        $this->serverPowerState = $repo->getServerPowerState($server);
    }

    public function sendServerPower(string $action): void
    {
        if (!$this->canControlPower) {
            $this->notifyDanger('Permission refusée', 'Vous n’avez pas la permission de démarrer/arrêter ce serveur.');
            return;
        }

        $action = strtolower(trim($action));
        if (!in_array($action, ['start', 'stop', 'restart'], true)) {
            return;
        }

        $server = $this->getServer();
        $repo = new WingsZomboidRepository();
        $ok = $repo->sendPowerAction($server, $action);

        if (!$ok) {
            $this->notifyDanger('Action impossible', "Impossible d’envoyer le signal « {$action} » à Wings.");
            return;
        }

        $this->serverPowerState = match ($action) {
            'start', 'restart' => 'starting',
            'stop' => 'stopping',
            default => $this->serverPowerState,
        };

        $label = match ($action) {
            'start' => 'Démarrage envoyé',
            'stop' => 'Arrêt envoyé',
            'restart' => 'Redémarrage envoyé',
        };
        $this->notifySuccess($label, 'Le signal a été transmis au conteneur Project Zomboid.');
    }

    public function runQuickConsoleCommand(?string $presetCommand = null): void
    {
        if (!$this->canControlPower) {
            $this->notifyDanger('Permission refusée', 'Vous n’avez pas la permission d’envoyer des commandes console.');
            return;
        }

        $cmd = trim($presetCommand ?? $this->consoleCommandInput);
        if ($cmd === '') {
            return;
        }

        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        if ($repo->sendConsoleCommand($server, $cmd)) {
            if ($presetCommand === null) {
                $this->consoleCommandInput = '';
            }
            $this->notifySuccess('Commande envoyée', "Commande transmise à la console : {$cmd}");
        } else {
            $this->notifyDanger('Envoi impossible', 'Vérifiez que le serveur est bien en ligne (running).');
        }
    }

    public function refreshZombieBuddyStatus(?WingsZomboidRepository $repo = null, ?object $server = null): void
    {
        $server ??= $this->getServer();
        $repo ??= new WingsZomboidRepository();
        $this->zombieBuddyStatus = ZombieBuddyInstaller::inspectStatus($repo, $server, $this->workshopDir);
        if (!empty($this->zombieBuddyStatus['current_policy'])) {
            $this->zombieBuddyPolicy = (string) $this->zombieBuddyStatus['current_policy'];
        }
    }

    /**
     * Installation & activation 1-clic de ZombieBuddy (3619862853) côté serveur dédié Linux :
     * 1) Ajoute 3619862853 (\ZombieBuddy) en position #1 dans WorkshopItems= et Mods=
     * 2) Règle DoLuaChecksum=false et AntiCheatChecksum=3 dans <profile>.ini
     * 3) Enregistre <profile>.ini
     * 4) Copie ZombieBuddy.jar et injecte "-javaagent:ZombieBuddy.jar=policy=...,frontend=console" dans ProjectZomboid64.json
     */
    public function setupZombieBuddyOneClick(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        // 1) Récupérer la fiche Steam de ZombieBuddy (3619862853) et le placer en #1
        $wid = ZombieBuddyInstaller::WORKSHOP_ID;
        $details = SteamWorkshopClient::fetchPublishedFileDetails([$wid]);
        $steamItem = $details[$wid] ?? [
            'workshop_id' => $wid,
            'title' => 'ZombieBuddy',
            'preview_url' => '',
            'file_size' => 0,
            'is_b42_tagged' => true,
            'detected_mod_ids' => [ZombieBuddyInstaller::MOD_ID],
            'detected_map_folders' => [],
            'required_workshop_ids' => [],
        ];

        if (empty($steamItem['detected_mod_ids'])) {
            $steamItem['detected_mod_ids'] = [ZombieBuddyInstaller::MOD_ID];
        }

        $this->upsertManagedModFromSteam($steamItem, true, true);

        // S'assurer qu'il est bien en tête (#1) avec \ZombieBuddy activé
        foreach ($this->managedMods as $i => $mod) {
            if ((string) ($mod['workshop_id'] ?? '') === $wid) {
                $mod['enabled'] = true;
                if (!in_array(ZombieBuddyInstaller::MOD_ID, $mod['mod_ids'] ?? [], true)) {
                    $mod['mod_ids'][] = ZombieBuddyInstaller::MOD_ID;
                }
                if (!in_array(ZombieBuddyInstaller::MOD_ID, $mod['enabled_mod_ids'] ?? [], true)) {
                    $mod['enabled_mod_ids'][] = ZombieBuddyInstaller::MOD_ID;
                }
                array_splice($this->managedMods, $i, 1);
                array_unshift($this->managedMods, $mod);
                break;
            }
        }

        // 2) Désactiver DoLuaChecksum et éviter le kick AntiCheatChecksum pour les clients ZombieBuddy
        $this->iniValues['DoLuaChecksum'] = false;
        if (($this->iniValues['AntiCheatChecksum'] ?? '2') === '1' || ($this->iniValues['AntiCheatChecksum'] ?? '2') === '2') {
            $this->iniValues['AntiCheatChecksum'] = '3';
        }

        // 3) Sauvegarder immédiatement dans <profile>.ini
        $iniPath = "{$this->serverDir}/{$this->profileName}.ini";
        $currentIni = $repo->tryReadFile($server, $iniPath) ?? $this->rawIniContent;
        $compiled = $this->compileModAndMapLines();
        $updatedIni = IniConfigParser::serialize($currentIni, [
            'WorkshopItems' => $compiled['WorkshopItems'],
            'Mods' => $compiled['Mods'],
            'Map' => $compiled['Map'],
            'DoLuaChecksum' => false,
            'AntiCheatChecksum' => $this->iniValues['AntiCheatChecksum'] ?? '3',
        ]);
        $repo->writeFile($server, $iniPath, $updatedIni, true);
        $this->iniExists = true;
        $this->rawIniContent = $updatedIni;
        $this->persistManagerState();

        // 4) Tenter d'activer -javaagent dans ProjectZomboid64.json si ZombieBuddy.jar est disponible
        $res = ZombieBuddyInstaller::enableOnServer($repo, $server, $this->workshopDir, $this->zombieBuddyPolicy);
        $this->refreshZombieBuddyStatus($repo, $server);

        if ($res['status'] === 'enabled') {
            $this->notifySuccess('ZombieBuddy activé à 100% !', $res['message']);
        } elseif ($res['status'] === 'needs_first_boot') {
            $this->notifyWarning('Étape 1/2 prête (1er démarrage requis)', $res['message']);
        } else {
            $this->notifyDanger('Erreur ZombieBuddy', $res['message']);
        }
    }

    public function disableZombieBuddyOneClick(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        $res = ZombieBuddyInstaller::disableOnServer($repo, $server);
        $this->refreshZombieBuddyStatus($repo, $server);

        if ($res['status'] === 'disabled') {
            $this->notifySuccess('Agent Java ZombieBuddy désactivé', $res['message']);
        } else {
            $this->notifyDanger('Erreur', $res['message']);
        }
    }

    public function switchProfile(string $newProfile): void
    {
        $this->reloadServerEnvironment($this->serverDir, $newProfile);
        $this->notifySuccess('Profil chargé', "Configuration du profil « {$this->profileName} » chargée.");
    }

    public function applyCustomPaths(): void
    {
        $this->reloadServerEnvironment($this->serverDir, $this->profileName);
        $this->persistManagerState();
        $this->notifySuccess('Chemins mis à jour', "Dossier actif : /{$this->serverDir} (profil {$this->profileName}).");
    }

    /**
     * Génère les 3 fichiers Build 42 propres sur Wings si le serveur n'a pas encore été démarré.
     */
    public function initializeFreshBuild42Configs(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        $iniPath = "{$this->serverDir}/{$this->profileName}.ini";
        $sandboxPath = "{$this->serverDir}/{$this->profileName}_SandboxVars.lua";
        $spawnPath = "{$this->serverDir}/{$this->profileName}_spawnregions.lua";

        if (!$this->iniExists) {
            $defaultIni = IniConfigParser::generateDefaultB42Ini($this->profileName);
            $repo->writeFile($server, $iniPath, $defaultIni, false);
        }
        if (!$this->sandboxExists) {
            $defaultSandbox = LuaSandboxParser::generateDefaultB42SandboxLua();
            $repo->writeFile($server, $sandboxPath, $defaultSandbox, false);
        }
        if (!$this->spawnRegionsExists) {
            $defaultSpawns = LuaSandboxParser::serializeSpawnRegions(LuaSandboxParser::getDefaultB42SpawnRegions());
            $repo->writeFile($server, $spawnPath, $defaultSpawns, false);
        }

        $this->reloadServerEnvironment($this->serverDir, $this->profileName);
        $this->notifySuccess(
            'Fichiers Build 42 générés !',
            "Les fichiers {$this->profileName}.ini, {$this->profileName}_SandboxVars.lua et {$this->profileName}_spawnregions.lua sont prêts."
        );
    }

    // =========================================================================
    // ONGLET 1 : GESTIONNAIRE DE MODS & STEAM WORKSHOP
    // =========================================================================

    /**
     * Ajoute un ou plusieurs mods (ou une Collection Steam complète !) en collant simplement leurs URLs ou IDs.
     */
    public function addModsFromInput(): void
    {
        $ids = SteamWorkshopClient::extractIdsFromInput($this->quickAddInput);
        if (empty($ids)) {
            $this->notifyWarning('Aucun ID Steam détecté', 'Collez un lien Steam Workshop, une URL de Collection ou un Workshop ID numérique.');
            return;
        }

        $resolved = SteamWorkshopClient::resolveItemsAndCollections($ids, true);
        if (empty($resolved['items'])) {
            $msg = !empty($resolved['errors']) ? implode(' ', $resolved['errors']) : 'Aucun mod valide trouvé sur Steam.';
            $this->notifyDanger('Échec de récupération Steam', $msg);
            return;
        }

        $addedCount = 0;
        foreach ($resolved['items'] as $steamItem) {
            if ($this->upsertManagedModFromSteam($steamItem, true)) {
                $addedCount++;
            }
        }

        // Scanner le disque au cas où certains de ces mods soient déjà présents dans steamapps/workshop
        $this->scanDiskForModInfos(false);
        $this->modFilterQuery = '';
        $this->autoSortLoadOrder(false);
        $this->syncModsToIniQuietly();

        $this->quickAddInput = '';
        $colMsg = $resolved['collections_expanded'] > 0
            ? " ({$resolved['collections_expanded']} collection(s) Steam dépliée(s))"
            : '';

        $this->notifySuccess(
            'Mods importés & enregistrés !',
            "{$addedCount} nouveau(x) mod(s) ajouté(s){$colMsg} et enregistré(s) dans {$this->profileName}.ini."
        );
    }

    /**
     * Lance une recherche directe sur le Steam Workshop Project Zomboid (ou charge les tendances Build 42).
     */
    public function searchSteamWorkshop(): void
    {
        $this->hasSearchedWorkshop = true;
        $res = SteamWorkshopClient::searchWorkshop(
            $this->workshopSearchQuery,
            $this->workshopSearchSort,
            $this->workshopOnlyBuild42,
            $this->steamApiKey
        );

        $this->workshopSearchResults = $res['items'];
        $this->workshopSearchError = $res['error'];

        if ($this->workshopSearchError !== null) {
            $this->notifyDanger('Erreur Steam Workshop', $this->workshopSearchError);
        } elseif (empty($this->workshopSearchResults)) {
            $this->notifyWarning('Aucun résultat', 'Aucun mod trouvé sur Steam Workshop pour cette recherche.');
        }
    }

    public function clearWorkshopSearch(): void
    {
        $this->workshopSearchResults = [];
        $this->workshopSearchError = null;
        $this->hasSearchedWorkshop = false;
    }

    /**
     * Ajoute un mod en 1 clic depuis les résultats de recherche Workshop intégrés.
     */
    public function addModFromSearchResult(string $workshopId): void
    {
        $found = null;
        foreach ($this->workshopSearchResults as $item) {
            if ((string) ($item['workshop_id'] ?? '') === $workshopId) {
                $found = $item;
                break;
            }
        }

        if ($found === null) {
            $resolved = SteamWorkshopClient::resolveItemsAndCollections([$workshopId], true);
            $found = $resolved['items'][0] ?? null;
        } else {
            // Vérifier ses dépendances requises à l'ajout
            if (empty($found['required_workshop_ids'])) {
                $found['required_workshop_ids'] = SteamWorkshopClient::fetchRequiredItemsFromHtml($workshopId);
            }
        }

        if ($found === null) {
            $this->notifyDanger('Erreur Steam', "Impossible de récupérer le mod #{$workshopId}.");
            return;
        }

        $isNew = $this->upsertManagedModFromSteam($found, true);
        $this->scanDiskForModInfos(false);
        $this->modFilterQuery = '';
        $this->autoSortLoadOrder(false);
        $this->syncModsToIniQuietly();

        if ($isNew) {
            $this->notifySuccess('Mod ajouté & enregistré !', "« {$found['title']} » a été ajouté et enregistré dans {$this->profileName}.ini.");
        } else {
            $this->notifySuccess('Mod mis à jour', "« {$found['title']} » est actif et synchronisé dans {$this->profileName}.ini.");
        }
    }

    /**
     * Installe en 1 clic toutes les dépendances Steam Workshop manquantes réclamées par les mods actifs.
     */
    public function installMissingDependencies(): void
    {
        $missingIds = $this->getMissingDependencyWorkshopIds();
        if (empty($missingIds)) {
            $this->notifySuccess('Tout est complet', 'Aucune dépendance Workshop manquante détectée.');
            return;
        }

        $resolved = SteamWorkshopClient::resolveItemsAndCollections($missingIds, true);
        $added = 0;
        foreach ($resolved['items'] as $item) {
            // Insérer les frameworks/dépendances EN TÊTE de liste !
            if ($this->upsertManagedModFromSteam($item, true, true)) {
                $added++;
            }
        }

        $this->autoSortLoadOrder(false);
        $this->syncModsToIniQuietly();
        $this->notifySuccess(
            'Dépendances ajoutées & enregistrées !',
            "{$added} dépendance(s) requise(s) ajoutée(s) dans {$this->profileName}.ini avant les mods qui en ont besoin."
        );
    }

    /**
     * Vérifie en direct auprès de Steam tous les Workshop IDs du serveur et supprime en 1 clic
     * les mods fantômes / supprimés / privés / 0 MB qui bloquent la connexion ("Taille du fichier 0 MB / Non abonné") !
     */
    public function purgeGhostOrBrokenMods(): void
    {
        $wids = array_values(array_filter(array_map(
            fn ($m) => (string) ($m['workshop_id'] ?? ''),
            $this->managedMods
        )));

        if (empty($wids)) {
            // Nettoyer quand même d'éventuels doubles points-virgules ;; dans le .ini
            $this->syncModsToIniQuietly();
            $this->notifySuccess('Liste vérifiée', 'Aucun Workshop ID à analyser.');
            return;
        }

        $brokenMap = SteamWorkshopClient::findBrokenOrGhostWorkshopIds($wids);

        // Également vérifier si l'un des IDs morts était en réalité une Collection Steam mise par erreur dans WorkshopItems= !
        if (empty($brokenMap)) {
            // Réécrire proprement le .ini au cas où un ";;" traînait dans WorkshopItems= brut
            $this->syncModsToIniQuietly();
            $this->notifySuccess(
                'Aucun mod fantôme (0 MB) détecté !',
                "Tous vos " . count($wids) . " Workshop IDs sont valides et publics sur Steam (et les éventuels ';;' vides ont été nettoyés dans {$this->profileName}.ini)."
            );
            return;
        }

        $removedLabels = [];
        $removedModIdsLower = [];

        foreach ($this->managedMods as $mod) {
            $wid = (string) ($mod['workshop_id'] ?? '');
            if (isset($brokenMap[$wid])) {
                $title = (string) ($mod['title'] ?? "Workshop #{$wid}");
                $removedLabels[] = "#{$wid} ({$brokenMap[$wid]})";
                foreach (($mod['mod_ids'] ?? []) as $mid) {
                    $removedModIdsLower[strtolower((string) $mid)] = true;
                }
            }
        }

        $this->managedMods = array_values(array_filter(
            $this->managedMods,
            fn ($m) => !isset($brokenMap[(string) ($m['workshop_id'] ?? '')])
        ));

        if (!empty($removedModIdsLower)) {
            $this->standaloneModIds = array_values(array_filter(
                $this->standaloneModIds,
                fn ($id) => !isset($removedModIdsLower[strtolower((string) $id)])
            ));
        }

        $this->syncModsToIniQuietly();

        $this->notifySuccess(
            count($brokenMap) . ' mod(s) fantôme(s) supprimé(s) !',
            'Retiré(s) de ' . $this->profileName . '.ini : ' . implode(', ', $removedLabels) . '. Redémarrez le serveur !'
        );
    }

    /**
     * Retourne les mods déjà repérés localement comme suspects / fantômes (0 MB ou supprimés de Steam).
     *
     * @return array<int, array{workshop_id: string, reason: string}>
     */
    public function getSuspectedGhostMods(): array
    {
        $ghosts = [];
        foreach ($this->managedMods as $mod) {
            if (!($mod['enabled'] ?? true)) {
                continue;
            }
            $wid = (string) ($mod['workshop_id'] ?? '');
            if (!empty($mod['is_broken'])) {
                $ghosts[] = [
                    'workshop_id' => $wid,
                    'reason' => (string) ($mod['broken_reason'] ?? 'Mod fantôme 0 MB / Supprimé'),
                ];
            } elseif (
                ((int) ($mod['file_size'] ?? 0)) <= 0
                && empty($mod['installed_on_disk'])
                && str_starts_with((string) ($mod['title'] ?? ''), 'Workshop #')
            ) {
                $ghosts[] = [
                    'workshop_id' => $wid,
                    'reason' => 'Introuvable ou supprimé sur Steam (0 MB — Non abonné)',
                ];
            }
        }

        return $ghosts;
    }

    /**
     * Scanne les fichiers mod.info / map.info / sandbox-options.txt déjà téléchargés sur Wings (compatible Build 42).
     *
     * @param ?array<int, string> $onlyWorkshopIds Limiter le scan à un sous-ensemble de Workshop IDs (perf sur 100+ mods)
     */
    public function scanDiskForModInfos(bool $showNotification = true, ?array $onlyWorkshopIds = null): void
    {
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        if ($this->workshopDir === null) {
            $this->workshopDir = $repo->detectWorkshopContentDir($server);
        }

        $wids = $onlyWorkshopIds !== null
            ? array_values(array_filter(array_map('strval', $onlyWorkshopIds)))
            : array_values(array_filter(array_map(
                fn ($m) => (string) ($m['workshop_id'] ?? ''),
                $this->managedMods
            )));

        if (empty($wids)) {
            if ($showNotification) {
                $this->notifyWarning('Aucun mod à scanner', 'Ajoutez des mods Steam Workshop avant de lancer un scan serveur.');
            }
            return;
        }

        $scanResult = $repo->scanInstalledWorkshopMods($server, $this->workshopDir, $wids);
        $byWid = $scanResult['by_workshop_id'];

        // Fusionner les options Sandbox découvertes lors d'un scan partiel, ou remplacer lors d'un scan complet
        if ($onlyWorkshopIds !== null && !empty($this->discoveredModSandboxOptions)) {
            $mergedOpts = [];
            foreach ($this->discoveredModSandboxOptions as $existingOpt) {
                $mergedOpts[(string) ($existingOpt['full_key'] ?? '')] = $existingOpt;
            }
            foreach ($scanResult['mod_sandbox_options'] as $newOpt) {
                $mergedOpts[(string) ($newOpt['full_key'] ?? '')] = $newOpt;
            }
            $this->discoveredModSandboxOptions = array_values($mergedOpts);
        } else {
            $this->discoveredModSandboxOptions = $scanResult['mod_sandbox_options'];
        }

        foreach ($this->discoveredModSandboxOptions as $opt) {
            $fullKey = (string) ($opt['full_key'] ?? '');
            if ($fullKey !== '' && data_get($this->sandboxValues, $fullKey) === null && array_key_exists('default', $opt)) {
                data_set($this->sandboxValues, $fullKey, $opt['default']);
            }
        }

        $updatedMods = 0;
        foreach ($this->managedMods as &$mod) {
            $wid = (string) ($mod['workshop_id'] ?? '');
            if (!isset($byWid[$wid])) {
                continue;
            }

            $diskInfo = $byWid[$wid];
            $mod['installed_on_disk'] = true;
            $mod['has_b42_structure'] = (bool) ($diskInfo['has_b42_structure'] ?? false);

            $diskModIds = [];
            $diskReqModIds = [];
            $submodNames = [];
            foreach ($diskInfo['submods'] as $sm) {
                $diskModIds[] = $sm['id'];
                $submodNames[$sm['id']] = $sm['name'];
                foreach ($sm['require'] as $req) {
                    $diskReqModIds[] = $req;
                }
            }

            if (!empty($diskModIds)) {
                $previousModIds = $mod['mod_ids'] ?? [];
                $mod['mod_ids'] = array_values(array_unique($diskModIds));
                $mod['submod_names'] = $submodNames;
                $mod['required_mod_ids'] = array_values(array_unique(array_merge($mod['required_mod_ids'] ?? [], $diskReqModIds)));

                // Garder les sous-mods déjà cochés s'ils existent sur disque, sinon activer le(s) sous-mod(s) principal(aux)
                $validEnabled = array_values(array_intersect($mod['enabled_mod_ids'] ?? [], $mod['mod_ids']));
                if (empty($validEnabled) && ($mod['enabled'] ?? true)) {
                    // Si un seul sous-mod : l'activer d'office. Si plusieurs, activer le premier par défaut si aucun n'était connu
                    $validEnabled = empty($previousModIds) ? [$mod['mod_ids'][0]] : $mod['mod_ids'];
                }
                $mod['enabled_mod_ids'] = $validEnabled;
                $updatedMods++;
            }

            if (!empty($diskInfo['map_folders'])) {
                $mod['map_folders'] = array_values(array_unique(array_merge($mod['map_folders'] ?? [], $diskInfo['map_folders'])));
                $mod['maps_with_spawns'] = $diskInfo['maps_with_spawns'];

                if ($mod['enabled'] ?? true) {
                    foreach ($mod['map_folders'] as $mf) {
                        $this->addMapFolderToOrder($mf);
                    }
                }
            }
        }
        unset($mod);

        if ($updatedMods > 0 && $showNotification) {
            $this->syncModsToIniQuietly();
        }

        if ($showNotification) {
            if ($this->workshopDir === null) {
                $this->notifyWarning(
                    'Dossier Workshop non trouvé',
                    'SteamCMD n’a pas encore créé steamapps/workshop/content/108600 (démarrez le serveur une première fois après avoir ajouté vos mods).'
                );
            } else {
                $optCount = count($this->discoveredModSandboxOptions);
                $this->notifySuccess(
                    'Scan serveur terminé & synchronisé',
                    "{$updatedMods} mod(s) inspecté(s) sur le disque et synchronisé(s) dans {$this->profileName}.ini ({$optCount} option(s) Sandbox de mods détectée(s))."
                );
            }
        }
    }

    public function refreshSteamMetadata(): void
    {
        $wids = array_values(array_filter(array_map(
            fn ($m) => (string) ($m['workshop_id'] ?? ''),
            $this->managedMods
        )));

        if (empty($wids)) {
            $this->notifyWarning('Liste vide', 'Ajoutez d’abord des mods Steam Workshop.');
            return;
        }

        $details = SteamWorkshopClient::fetchPublishedFileDetails($wids);
        $updated = 0;

        foreach ($this->managedMods as &$mod) {
            $wid = (string) ($mod['workshop_id'] ?? '');
            if (!isset($details[$wid])) {
                continue;
            }
            $info = $details[$wid];
            $mod['title'] = $info['title'];
            $mod['preview_url'] = $info['preview_url'];
            $mod['file_size'] = $info['file_size'];
            $mod['is_b42_tagged'] = $info['is_b42_tagged'];

            if (empty($mod['mod_ids']) && !empty($info['detected_mod_ids'])) {
                $mod['mod_ids'] = $info['detected_mod_ids'];
                if (empty($mod['enabled_mod_ids']) && ($mod['enabled'] ?? true)) {
                    $mod['enabled_mod_ids'] = $info['detected_mod_ids'];
                }
            }

            if (!empty($info['detected_map_folders'])) {
                $mod['map_folders'] = array_values(array_unique(array_merge($mod['map_folders'] ?? [], $info['detected_map_folders'])));
                if ($mod['enabled'] ?? true) {
                    foreach ($mod['map_folders'] as $mf) {
                        $this->addMapFolderToOrder($mf);
                    }
                }
            }
            $updated++;
        }
        unset($mod);

        $this->syncModsToIniQuietly();
        $this->notifySuccess('Métadonnées Steam actualisées', "{$updated} fiche(s) Steam Workshop mise(s) à jour et synchronisée(s).");
    }

    public function updatedUseBuild42Backslash(): void
    {
        $this->syncModsToIniQuietly();
    }

    public function autoSortLoadOrder(bool $showNotification = true): void
    {
        $this->managedMods = ModInfoScanner::sortWorkshopItemsByLoadOrder($this->managedMods);
        if ($showNotification) {
            $this->syncModsToIniQuietly();
            $this->notifySuccess(
                'Ordre de chargement optimisé',
                "Les frameworks (ZombieBuddy, tsarslib, ModOptions…) ont été placés en tête et enregistrés dans {$this->profileName}.ini."
            );
        }
    }

    public function toggleModEnabled(string $workshopId): void
    {
        foreach ($this->managedMods as &$mod) {
            if ((string) ($mod['workshop_id'] ?? '') === $workshopId) {
                $mod['enabled'] = !((bool) ($mod['enabled'] ?? true));
                if ($mod['enabled'] && empty($mod['enabled_mod_ids']) && !empty($mod['mod_ids'])) {
                    $mod['enabled_mod_ids'] = [$mod['mod_ids'][0]];
                }
                break;
            }
        }
        unset($mod);
        $this->syncModsToIniQuietly();
    }

    public function toggleSubmodId(string $workshopId, string $submodId): void
    {
        foreach ($this->managedMods as &$mod) {
            if ((string) ($mod['workshop_id'] ?? '') !== $workshopId) {
                continue;
            }

            $enabledList = $mod['enabled_mod_ids'] ?? [];
            if (in_array($submodId, $enabledList, true)) {
                $enabledList = array_values(array_filter($enabledList, fn ($id) => $id !== $submodId));
            } else {
                $enabledList[] = $submodId;
                $mod['enabled'] = true;
            }
            $mod['enabled_mod_ids'] = $enabledList;
            break;
        }
        unset($mod);
        $this->syncModsToIniQuietly();
    }

    public function addManualModIdToWorkshopItem(string $workshopId): void
    {
        $raw = trim((string) ($this->manualModIdInputs[$workshopId] ?? ''));
        $clean = trim(ltrim($raw, '\\/'));
        if ($clean === '') {
            return;
        }

        foreach ($this->managedMods as &$mod) {
            if ((string) ($mod['workshop_id'] ?? '') !== $workshopId) {
                continue;
            }

            if (!in_array($clean, $mod['mod_ids'] ?? [], true)) {
                $mod['mod_ids'][] = $clean;
            }
            if (!in_array($clean, $mod['enabled_mod_ids'] ?? [], true)) {
                $mod['enabled_mod_ids'][] = $clean;
            }
            $mod['enabled'] = true;
            break;
        }
        unset($mod);

        $this->manualModIdInputs[$workshopId] = '';
        $this->syncModsToIniQuietly();
    }

    public function moveMod(string $workshopId, string $direction): void
    {
        $index = null;
        foreach ($this->managedMods as $i => $mod) {
            if ((string) ($mod['workshop_id'] ?? '') === $workshopId) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            return;
        }

        if ($direction === 'top' && $index > 0) {
            $item = $this->managedMods[$index];
            array_splice($this->managedMods, $index, 1);
            array_unshift($this->managedMods, $item);
            $this->syncModsToIniQuietly();
            return;
        }

        $target = $direction === 'up' ? ($index - 1) : ($index + 1);
        if ($target < 0 || $target >= count($this->managedMods)) {
            return;
        }

        $tmp = $this->managedMods[$target];
        $this->managedMods[$target] = $this->managedMods[$index];
        $this->managedMods[$index] = $tmp;
        $this->syncModsToIniQuietly();
    }

    /**
     * Déplace directement un mod vers une position donnée (1..N) sans cliquer 30 fois sur ↑/↓.
     */
    public function moveModToPosition(string $workshopId): void
    {
        $rawPos = $this->modMovePositions[$workshopId] ?? null;
        if (!is_numeric($rawPos)) {
            return;
        }

        $count = count($this->managedMods);
        if ($count <= 1) {
            return;
        }

        $index = null;
        foreach ($this->managedMods as $i => $mod) {
            if ((string) ($mod['workshop_id'] ?? '') === $workshopId) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            return;
        }

        $targetIndex = max(0, min($count - 1, ((int) $rawPos) - 1));
        if ($targetIndex !== $index) {
            $item = $this->managedMods[$index];
            array_splice($this->managedMods, $index, 1);
            array_splice($this->managedMods, $targetIndex, 0, [$item]);
            $this->syncModsToIniQuietly();
        }

        unset($this->modMovePositions[$workshopId]);
    }

    public function removeMod(string $workshopId): void
    {
        $removedMaps = [];
        foreach ($this->managedMods as $mod) {
            if ((string) ($mod['workshop_id'] ?? '') === $workshopId) {
                $removedMaps = $mod['map_folders'] ?? [];
                break;
            }
        }

        $this->managedMods = array_values(array_filter(
            $this->managedMods,
            fn ($m) => (string) ($m['workshop_id'] ?? '') !== $workshopId
        ));

        if (!empty($removedMaps)) {
            $lowerRemoved = array_map('strtolower', $removedMaps);
            $this->customMapsOrder = array_values(array_filter(
                $this->customMapsOrder,
                fn ($map) => !in_array(strtolower($map), $lowerRemoved, true)
            ));
        }
        $this->syncModsToIniQuietly();
    }

    public function addStandaloneModId(): void
    {
        $clean = trim(ltrim(trim($this->newStandaloneModId), '\\/'));
        if ($clean === '') {
            return;
        }
        if (!in_array($clean, $this->standaloneModIds, true)) {
            $this->standaloneModIds[] = $clean;
        }
        $this->newStandaloneModId = '';
        $this->syncModsToIniQuietly();
    }

    public function removeStandaloneModId(string $modId): void
    {
        $this->standaloneModIds = array_values(array_filter(
            $this->standaloneModIds,
            fn ($id) => $id !== $modId
        ));
        $this->syncModsToIniQuietly();
    }

    /**
     * Enregistre WorkshopItems=, Mods= et Map= dans <profile>.ini + sauvegarde l'état .zomboid-manager.json.
     */
    public function saveModsToIni(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        $iniPath = "{$this->serverDir}/{$this->profileName}.ini";
        $currentIni = $repo->tryReadFile($server, $iniPath) ?? $this->rawIniContent;

        $compiled = $this->compileModAndMapLines();

        $this->iniValues['WorkshopItems'] = $compiled['WorkshopItems'];
        $this->iniValues['Mods'] = $compiled['Mods'];
        $this->iniValues['Map'] = $compiled['Map'];

        $updatedIni = IniConfigParser::serialize($currentIni, [
            'WorkshopItems' => $compiled['WorkshopItems'],
            'Mods' => $compiled['Mods'],
            'Map' => $compiled['Map'],
        ]);

        $repo->writeFile($server, $iniPath, $updatedIni, true);
        $this->iniExists = true;
        $this->rawIniContent = $updatedIni;
        $this->persistManagerState();

        // Compter les mods sans Mod ID détecté pour prévenir gentiment l'utilisateur
        $unresolvedCount = 0;
        foreach ($this->managedMods as $m) {
            if (($m['enabled'] ?? true) && empty($m['enabled_mod_ids'])) {
                $unresolvedCount++;
            }
        }

        if ($unresolvedCount > 0) {
            $this->notifyWarning(
                "Enregistré dans {$this->profileName}.ini (Attention : {$unresolvedCount} mod(s) sans Mod ID)",
                "Démarrez le serveur pour que SteamCMD télécharge les nouveaux mods, puis cliquez sur « Scanner les mod.info sur le serveur » pour activer automatiquement leurs Mod IDs !"
            );
        } else {
            $this->notifySuccess(
                'Mods & Maps enregistrés !',
                "Les lignes WorkshopItems=, Mods= et Map= ont été mises à jour dans {$this->profileName}.ini (backup .bak créé)."
            );
        }
    }

    // =========================================================================
    // ONGLET 2 : CARTES (Map=) & VILLES D'APPARITION (spawnregions.lua)
    // =========================================================================

    public function addCustomMapManual(): void
    {
        $clean = trim($this->newCustomMapFolder);
        if ($clean === '') {
            return;
        }
        $this->addMapFolderToOrder($clean);
        $this->newCustomMapFolder = '';
    }

    public function moveCustomMap(int $index, string $direction): void
    {
        $target = $direction === 'up' ? ($index - 1) : ($index + 1);
        if ($target < 0 || $target >= count($this->customMapsOrder)) {
            return;
        }
        $tmp = $this->customMapsOrder[$target];
        $this->customMapsOrder[$target] = $this->customMapsOrder[$index];
        $this->customMapsOrder[$index] = $tmp;
    }

    public function removeCustomMap(int $index): void
    {
        if (isset($this->customMapsOrder[$index])) {
            array_splice($this->customMapsOrder, $index, 1);
        }
    }

    public function toggleSpawnRegionForMap(string $mapFolder): void
    {
        $existingIdx = null;
        foreach ($this->spawnRegions as $idx => $region) {
            if (strtolower($region['name']) === strtolower($mapFolder)) {
                $existingIdx = $idx;
                break;
            }
        }

        if ($existingIdx !== null) {
            array_splice($this->spawnRegions, $existingIdx, 1);
        } else {
            $this->spawnRegions[] = [
                'name' => $mapFolder,
                'file' => "media/maps/{$mapFolder}/spawnpoints.lua",
            ];
        }
    }

    public function addCustomSpawnRegion(): void
    {
        $name = trim($this->newSpawnRegionName);
        if ($name === '') {
            return;
        }
        $file = trim($this->newSpawnRegionFile);
        if ($file === '') {
            $file = "media/maps/{$name}/spawnpoints.lua";
        }

        $this->spawnRegions[] = [
            'name' => $name,
            'file' => $file,
        ];
        $this->newSpawnRegionName = '';
        $this->newSpawnRegionFile = '';
    }

    public function removeSpawnRegion(int $index): void
    {
        if (isset($this->spawnRegions[$index])) {
            array_splice($this->spawnRegions, $index, 1);
        }
    }

    public function saveMapsAndSpawnRegions(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        // 1) Sauvegarder Map= dans <profile>.ini
        $iniPath = "{$this->serverDir}/{$this->profileName}.ini";
        $currentIni = $repo->tryReadFile($server, $iniPath) ?? $this->rawIniContent;
        $mapLine = IniConfigParser::formatMapsList($this->customMapsOrder);
        $this->iniValues['Map'] = $mapLine;
        $updatedIni = IniConfigParser::serialize($currentIni, ['Map' => $mapLine]);
        $repo->writeFile($server, $iniPath, $updatedIni, true);
        $this->iniExists = true;
        $this->rawIniContent = $updatedIni;

        // 2) Sauvegarder <profile>_spawnregions.lua
        $spawnPath = "{$this->serverDir}/{$this->profileName}_spawnregions.lua";
        $spawnLua = LuaSandboxParser::serializeSpawnRegions($this->spawnRegions);
        $repo->writeFile($server, $spawnPath, $spawnLua, true);
        $this->spawnRegionsExists = true;
        $this->rawSpawnRegionsContent = $spawnLua;

        $this->persistManagerState();
        $this->notifySuccess(
            'Cartes & Régions de spawn enregistrées !',
            "Map= (avec Muldraugh, KY en dernier) et {$this->profileName}_spawnregions.lua ont été mis à jour."
        );
    }

    // =========================================================================
    // ONGLET 3 : ÉDITEUR VISUEL <server>.ini
    // =========================================================================

    /**
     * Applique un profil recommandé Build 42 pour éviter les faux-positifs Anti-Cheat avec les mods.
     */
    public function setIniValue(string $key, mixed $value): void
    {
        if ($key !== '') {
            $this->iniValues[$key] = $value;
        }
    }

    public function applyModFriendlyAntiCheat(): void
    {
        $this->iniValues['DoLuaChecksum'] = false;
        $this->iniValues['AntiCheatChecksum'] = '3';
        $this->iniValues['AntiCheatXP'] = '3';
        $this->iniValues['AntiCheatHit'] = '3';
        $this->iniValues['AntiCheatPacketException'] = '4';
        $this->iniValues['AntiCheatNoClip'] = '4';

        $this->notifySuccess(
            'Profil Anti-Cheat spécial Mods appliqué',
            'DoLuaChecksum a été désactivé et les règles sensibles aux mods passées sur "3 — Log uniquement". N’oubliez pas d’enregistrer !'
        );
    }

    public function saveIniSettings(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        $iniPath = "{$this->serverDir}/{$this->profileName}.ini";
        $currentIni = $repo->tryReadFile($server, $iniPath) ?? $this->rawIniContent;

        // S'assurer que Mods, WorkshopItems et Map restent synchronisés avec l'onglet Mods
        $compiled = $this->compileModAndMapLines();
        $payload = $this->iniValues;
        $payload['WorkshopItems'] = $compiled['WorkshopItems'];
        $payload['Mods'] = $compiled['Mods'];
        $payload['Map'] = $compiled['Map'];

        $updatedIni = IniConfigParser::serialize($currentIni, $payload);
        $repo->writeFile($server, $iniPath, $updatedIni, true);

        $this->iniExists = true;
        $this->rawIniContent = $updatedIni;
        $this->notifySuccess(
            "Configuration {$this->profileName}.ini enregistrée !",
            'Vos réglages serveur ont été écrits proprement (sauvegarde .ini.bak créée). Redémarrez le serveur pour appliquer.'
        );
    }

    public function restoreIniBackup(): void
    {
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();
        $iniPath = "{$this->serverDir}/{$this->profileName}.ini";

        if ($repo->restoreBackup($server, $iniPath)) {
            $this->reloadServerEnvironment($this->serverDir, $this->profileName);
            $this->notifySuccess('Backup restauré', "La version précédente de {$this->profileName}.ini a été restaurée.");
        } else {
            $this->notifyWarning('Aucun backup trouvé', "Aucun fichier {$this->profileName}.ini.bak n’existe encore.");
        }
    }

    // =========================================================================
    // ONGLET 4 : ÉDITEUR VISUEL <server>_SandboxVars.lua (BUILD 42)
    // =========================================================================

    public function applySandboxPreset(string $presetKey): void
    {
        $presets = ZomboidSchema::getSandboxPresets();
        if (!isset($presets[$presetKey])) {
            return;
        }

        foreach ($presets[$presetKey]['overrides'] as $dottedKey => $value) {
            data_set($this->sandboxValues, $dottedKey, $value);
        }

        $this->notifySuccess(
            'Préréglage appliqué : ' . $presets[$presetKey]['label'],
            'Vous pouvez ajuster n’importe quelle option avant de cliquer sur « Enregistrer SandboxVars.lua ».'
        );
    }

    public function applyUniformLootMultiplier(): void
    {
        $mult = max(0.0, min(4.0, round($this->bulkLootMultiplier, 2)));
        $lootFields = ZomboidSchema::getSandboxCategories()['loot_b42']['fields'] ?? [];

        foreach (array_keys($lootFields) as $lootKey) {
            data_set($this->sandboxValues, $lootKey, $mult);
        }

        $this->notifySuccess(
            'Butin mis à jour',
            "Toutes les catégories de butin Build 42 ont été réglées sur {$mult}."
        );
    }

    public function saveSandboxSettings(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        // Enregistrer également les types des options Sandbox découvertes dans les mods
        $modTypes = $this->sandboxTypes;
        foreach ($this->discoveredModSandboxOptions as $opt) {
            $fullKey = (string) ($opt['full_key'] ?? '');
            if ($fullKey !== '') {
                $modTypes[$fullKey] = match ($opt['type'] ?? 'string') {
                    'float' => 'float',
                    'int', 'enum' => 'int',
                    'bool' => 'bool',
                    default => 'string',
                };
            }
        }

        $lua = LuaSandboxParser::serializeSandboxVars($this->sandboxValues, $modTypes);
        $sandboxPath = "{$this->serverDir}/{$this->profileName}_SandboxVars.lua";

        $repo->writeFile($server, $sandboxPath, $lua, true);
        $this->sandboxExists = true;
        $this->rawSandboxContent = $lua;

        $this->notifySuccess(
            "Fichier {$this->profileName}_SandboxVars.lua enregistré !",
            'Configuration Sandbox Build 42 (VERSION = 6) sauvegardée sans erreur de syntaxe Lua (.bak créé).'
        );
    }

    public function restoreSandboxBackup(): void
    {
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();
        $sandboxPath = "{$this->serverDir}/{$this->profileName}_SandboxVars.lua";

        if ($repo->restoreBackup($server, $sandboxPath)) {
            $this->reloadServerEnvironment($this->serverDir, $this->profileName);
            $this->notifySuccess('Backup restauré', "La version précédente de {$this->profileName}_SandboxVars.lua a été restaurée.");
        } else {
            $this->notifyWarning('Aucun backup trouvé', "Aucun fichier {$this->profileName}_SandboxVars.lua.bak n’existe encore.");
        }
    }

    // =========================================================================
    // ONGLET 5 : OUTILS, DIAGNOSTIC LOGS, RAM, WIPE & MODPACK JSON
    // =========================================================================

    public function runLogDiagnostic(): void
    {
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        $analysis = LogDiagnosticAnalyzer::analyzeServerLogs($repo, $server, $this->serverDir, $this->managedMods);
        $this->logDiagnostic = $analysis;

        if (!empty($analysis['detected_version'])) {
            $this->detectedGameVersion = (string) $analysis['detected_version'];
        }

        if ($analysis['error'] !== null) {
            $this->notifyWarning('Logs introuvables', $analysis['error']);
        } else {
            $errCount = count($analysis['lua_errors'] ?? []);
            $culpritCount = count($analysis['culprit_mods'] ?? []);
            $this->notifySuccess(
                'Analyse des logs terminée',
                "{$errCount} erreur(s) Lua/Java détectée(s), {$culpritCount} mod(s) suspect(s) identifié(s)."
            );
        }
    }

    public function saveJvmMemorySettings(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }

        if ($this->jvmXmxMb === null || $this->jvmXmxMb < 1024) {
            $this->notifyWarning('Valeur invalide', 'La RAM maximum (-Xmx) doit être d’au moins 1024 Mo.');
            return;
        }

        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        if ($repo->updateJvmMemorySettings($server, (int) $this->jvmXmxMb, $this->jvmXmsMb)) {
            $this->notifySuccess(
                'RAM Java mise à jour !',
                "ProjectZomboid64.json configuré avec -Xmx{$this->jvmXmxMb}m (backup .bak créé). Redémarrez le serveur."
            );
        } else {
            $this->notifyDanger('Erreur', 'Impossible de modifier /ProjectZomboid64.json.');
        }
    }

    public function prepareSteamCmdCleanUpdate(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }

        $server = $this->getServer();
        $repo = new WingsZomboidRepository();
        $this->serverPowerState = $repo->getServerPowerState($server);

        if ($this->serverPowerState === 'running' || $this->serverPowerState === 'starting') {
            $this->notifyDanger('Serveur en ligne !', 'Arrêtez d’abord le serveur avant de nettoyer /java et appmanifest_380870.acf.');
            return;
        }

        $res = $repo->prepareSteamCmdCleanUpdate($server);
        if ($res['ok']) {
            $this->notifySuccess('Prêt pour la mise à jour SteamCMD', $res['message']);
        } else {
            $this->notifyDanger('Erreur', $res['message']);
        }
    }

    public function executeSoftWipeWorld(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }

        if (!$this->confirmSoftWipe) {
            $this->confirmSoftWipe = true;
            $this->notifyWarning(
                'Confirmation requise',
                "Cliquez une seconde fois sur « Confirmer le Soft-Wipe » pour réinitialiser la sauvegarde de « {$this->profileName} »."
            );
            return;
        }

        $server = $this->getServer();
        $repo = new WingsZomboidRepository();
        $this->serverPowerState = $repo->getServerPowerState($server);

        if ($this->serverPowerState === 'running' || $this->serverPowerState === 'starting') {
            $this->confirmSoftWipe = false;
            $this->notifyDanger('Serveur en ligne !', 'Arrêtez impérativement le serveur avant d’effectuer un Soft-Wipe.');
            return;
        }

        $res = $repo->softWipeWorld($server, $this->serverDir, $this->profileName, $this->softWipeIncludePlayersDb);
        $this->confirmSoftWipe = false;

        if ($res['ok']) {
            $this->notifySuccess('Soft-Wipe terminé', $res['message']);
        } else {
            $this->notifyDanger('Échec Soft-Wipe', $res['message']);
        }
    }

    public function exportModpackJson(): void
    {
        $payload = [
            'format' => 'zomboid-studio-b42-v1',
            'exported_at' => date('c'),
            'profile' => $this->profileName,
            'use_b42_backslash' => $this->useBuild42Backslash,
            'managed_mods' => $this->managedMods,
            'standalone_mod_ids' => $this->standaloneModIds,
            'custom_maps_order' => $this->customMapsOrder,
            'spawn_regions' => $this->spawnRegions,
            'sandbox_vars' => $this->sandboxValues,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            $this->modpackJsonBuffer = $json;
            $this->notifySuccess('Modpack exporté', 'Copiez le JSON ci-dessous pour sauvegarder ou partager votre configuration complète.');
        }
    }

    public function importModpackJson(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }

        $raw = trim($this->modpackJsonBuffer);
        if ($raw === '') {
            $this->notifyWarning('JSON vide', 'Collez un JSON exporté par Zomboid Studio avant d’importer.');
            return;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || ($decoded['format'] ?? '') !== 'zomboid-studio-b42-v1') {
            $this->notifyDanger('Format invalide', 'Le JSON ne correspond pas au format « zomboid-studio-b42-v1 ».');
            return;
        }

        if (isset($decoded['use_b42_backslash'])) {
            $this->useBuild42Backslash = (bool) $decoded['use_b42_backslash'];
        }
        if (isset($decoded['managed_mods']) && is_array($decoded['managed_mods'])) {
            $this->managedMods = array_values($decoded['managed_mods']);
        }
        if (isset($decoded['standalone_mod_ids']) && is_array($decoded['standalone_mod_ids'])) {
            $this->standaloneModIds = array_values(array_map('strval', $decoded['standalone_mod_ids']));
        }
        if (isset($decoded['custom_maps_order']) && is_array($decoded['custom_maps_order'])) {
            $this->customMapsOrder = array_values(array_map('strval', $decoded['custom_maps_order']));
        }
        if (isset($decoded['spawn_regions']) && is_array($decoded['spawn_regions'])) {
            $this->spawnRegions = array_values($decoded['spawn_regions']);
        }
        if (isset($decoded['sandbox_vars']) && is_array($decoded['sandbox_vars'])) {
            $this->sandboxValues = array_replace_recursive(
                ZomboidSchema::getDefaultB42SandboxData(),
                $decoded['sandbox_vars']
            );
        }

        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        // Sauvegarder .ini, SandboxVars.lua, spawnregions.lua et état persistant
        $this->saveModsToIni();
        $spawnPath = "{$this->serverDir}/{$this->profileName}_spawnregions.lua";
        $spawnLua = LuaSandboxParser::serializeSpawnRegions($this->spawnRegions);
        $repo->writeFile($server, $spawnPath, $spawnLua, true);
        $this->rawSpawnRegionsContent = $spawnLua;
        $this->spawnRegionsExists = true;

        $sandboxPath = "{$this->serverDir}/{$this->profileName}_SandboxVars.lua";
        $sandboxLua = LuaSandboxParser::serializeSandboxVars($this->sandboxValues, $this->sandboxTypes);
        $repo->writeFile($server, $sandboxPath, $sandboxLua, true);
        $this->rawSandboxContent = $sandboxLua;
        $this->sandboxExists = true;

        $this->notifySuccess(
            'Modpack importé & appliqué !',
            count($this->managedMods) . ' mod(s), ' . count($this->customMapsOrder) . ' carte(s) et SandboxVars.lua ont été appliqués sur ' . $this->profileName . '.'
        );
    }

    // =========================================================================
    // ONGLET 6 : ÉDITEUR BRUT & CHEMINS
    // =========================================================================

    public function saveRawFileContent(): void
    {
        if (!$this->ensureCanUpdateFiles()) {
            return;
        }
        $server = $this->getServer();
        $repo = new WingsZomboidRepository();

        if ($this->rawEditorTarget === 'ini') {
            $path = "{$this->serverDir}/{$this->profileName}.ini";
            $repo->writeFile($server, $path, $this->rawIniContent, true);
        } elseif ($this->rawEditorTarget === 'sandbox') {
            $path = "{$this->serverDir}/{$this->profileName}_SandboxVars.lua";
            $repo->writeFile($server, $path, $this->rawSandboxContent, true);
        } else {
            $path = "{$this->serverDir}/{$this->profileName}_spawnregions.lua";
            $repo->writeFile($server, $path, $this->rawSpawnRegionsContent, true);
        }

        $this->reloadServerEnvironment($this->serverDir, $this->profileName);
        $this->notifySuccess('Fichier brut enregistré', 'Le fichier a été sauvegardé et rechargé dans l’interface visuelle.');
    }

    // =========================================================================
    // MÉTHODES INTERNES & HELPERS POUR LA VUE BLADE
    // =========================================================================

    /**
     * Compile en direct les 3 lignes destinées à <profile>.ini.
     *
     * @return array{WorkshopItems: string, Mods: string, Map: string}
     */
    public function compileModAndMapLines(): array
    {
        $activeWorkshopIds = [];
        $activeModIds = [];
        $activeMaps = $this->customMapsOrder;

        foreach ($this->managedMods as $mod) {
            if (!($mod['enabled'] ?? true)) {
                continue;
            }
            $wid = trim((string) ($mod['workshop_id'] ?? ''));
            if ($wid !== '') {
                $activeWorkshopIds[] = $wid;
            }

            foreach (($mod['enabled_mod_ids'] ?? []) as $mid) {
                $activeModIds[] = (string) $mid;
            }

            foreach (($mod['map_folders'] ?? []) as $mf) {
                if (!in_array($mf, $activeMaps, true)) {
                    $activeMaps[] = (string) $mf;
                }
            }
        }

        foreach ($this->standaloneModIds as $standalone) {
            $activeModIds[] = $standalone;
        }

        return [
            'WorkshopItems' => IniConfigParser::formatWorkshopIds($activeWorkshopIds),
            'Mods' => IniConfigParser::formatModsList($activeModIds, $this->useBuild42Backslash),
            'Map' => IniConfigParser::formatMapsList($activeMaps),
        ];
    }

    /**
     * Retourne la liste des Workshop IDs requis par les mods installés mais absents de la liste actuelle.
     *
     * @return array<int, string>
     */
    public function getMissingDependencyWorkshopIds(): array
    {
        $present = [];
        foreach ($this->managedMods as $mod) {
            $wid = (string) ($mod['workshop_id'] ?? '');
            if ($wid !== '') {
                $present[$wid] = true;
            }
        }

        $missing = [];
        foreach ($this->managedMods as $mod) {
            if (!($mod['enabled'] ?? true)) {
                continue;
            }
            foreach (($mod['required_workshop_ids'] ?? []) as $reqWid) {
                $reqWid = (string) $reqWid;
                if ($reqWid !== '' && !isset($present[$reqWid])) {
                    $missing[] = $reqWid;
                }
            }
        }

        return array_values(array_unique($missing));
    }

    /**
     * Détecte les dépendances internes mod.info (require=...) manquantes parmi les Mod IDs actifs.
     *
     * @return array<int, array{mod: string, requires: string}>
     */
    public function getMissingRequiredModIds(): array
    {
        $activeModIdsLower = [];
        foreach ($this->standaloneModIds as $sId) {
            $activeModIdsLower[strtolower(trim((string) $sId))] = true;
        }
        foreach ($this->managedMods as $mod) {
            if (!($mod['enabled'] ?? true)) {
                continue;
            }
            foreach (($mod['enabled_mod_ids'] ?? []) as $mid) {
                $activeModIdsLower[strtolower(trim((string) $mid))] = true;
            }
        }

        $missing = [];
        $seen = [];
        foreach ($this->managedMods as $mod) {
            if (!($mod['enabled'] ?? true)) {
                continue;
            }
            $modLabel = (string) ($mod['title'] ?? ("Workshop #" . ($mod['workshop_id'] ?? '')));
            foreach (($mod['required_mod_ids'] ?? []) as $reqMid) {
                $reqClean = trim(ltrim(trim((string) $reqMid), '\\/'));
                $lower = strtolower($reqClean);
                if ($reqClean === '' || isset($activeModIdsLower[$lower]) || isset($seen[$lower])) {
                    continue;
                }
                $seen[$lower] = true;
                $missing[] = [
                    'mod' => $modLabel,
                    'requires' => $reqClean,
                ];
            }
        }

        return $missing;
    }

    /**
     * Retourne les mods actifs déjà scannés sur disque qui n'ont aucun dossier Build 42 (42/ ou 42.*) ni versionMin=42.
     *
     * @return array<int, array{workshop_id: string, title: string}>
     */
    public function getLegacyB41SuspectMods(): array
    {
        $suspects = [];
        foreach ($this->managedMods as $mod) {
            if (!($mod['enabled'] ?? true)) {
                continue;
            }
            if (!empty($mod['installed_on_disk']) && array_key_exists('has_b42_structure', $mod) && $mod['has_b42_structure'] === false) {
                $suspects[] = [
                    'workshop_id' => (string) ($mod['workshop_id'] ?? ''),
                    'title' => (string) ($mod['title'] ?? ("Workshop #" . ($mod['workshop_id'] ?? ''))),
                ];
            }
        }

        return $suspects;
    }

    /**
     * Retourne les clés .ini présentes dans le fichier du serveur mais absentes du catalogue connu (zéro perte !).
     *
     * @return array<string, mixed>
     */
    public function getUncataloguedIniFields(): array
    {
        $known = array_flip(ZomboidSchema::MOD_MANAGED_INI_KEYS);
        foreach (ZomboidSchema::getIniCategories() as $cat) {
            foreach (array_keys($cat['fields']) as $k) {
                $known[$k] = true;
            }
        }

        $extra = [];
        foreach ($this->iniValues as $key => $val) {
            if (!isset($known[$key])) {
                $extra[$key] = $val;
            }
        }

        return $extra;
    }

    /**
     * Retourne les sous-tables additionnelles trouvées dans SandboxVars.lua (ex: tables créées par des mods)
     * qui ne font pas partie des tables vanilla ni des options déjà décrites par sandbox-options.txt.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getExtraModSandboxTables(): array
    {
        $vanillaTables = ['Basement', 'ZombieLore', 'ZombieConfig', 'MultiplierConfig'];
        $coveredFullKeys = [];
        foreach ($this->discoveredModSandboxOptions as $opt) {
            $coveredFullKeys[(string) ($opt['full_key'] ?? '')] = true;
        }

        $extraTables = [];
        foreach ($this->sandboxValues as $topKey => $val) {
            if (!is_array($val) || in_array($topKey, $vanillaTables, true)) {
                continue;
            }

            foreach ($val as $subKey => $subVal) {
                if (is_array($subVal)) {
                    continue;
                }
                $full = "{$topKey}.{$subKey}";
                if (!isset($coveredFullKeys[$full])) {
                    $extraTables[$topKey][$subKey] = $subVal;
                }
            }
        }

        return $extraTables;
    }

    /**
     * @param array<string, string> $rawIniValues
     * @return array<string, mixed>
     */
    private function hydrateIniValuesForForm(array $rawIniValues): array
    {
        $boolKeys = [];
        foreach (ZomboidSchema::getIniCategories() as $cat) {
            foreach ($cat['fields'] as $k => $def) {
                if ($def['type'] === 'bool') {
                    $boolKeys[$k] = true;
                }
            }
        }

        $hydrated = [];
        foreach ($rawIniValues as $key => $val) {
            $trim = trim((string) $val);
            if (isset($boolKeys[$key]) || $trim === 'true' || $trim === 'false') {
                // Attention : SteamScoreboard accepte 'true', 'false' ou 'admin' -> garder string si select
                if ($key === 'SteamScoreboard') {
                    $hydrated[$key] = $trim;
                } elseif (isset($boolKeys[$key]) || in_array($trim, ['true', 'false'], true)) {
                    $hydrated[$key] = strtolower($trim) === 'true';
                } else {
                    $hydrated[$key] = $val;
                }
            } else {
                $hydrated[$key] = $val;
            }
        }

        return $hydrated;
    }

    /**
     * Reconstruit l'état complet des mods et maps en combinant :
     * 1) Les lignes réelles WorkshopItems=, Mods=, Map= du fichier <profile>.ini
     * 2) Le cache persistant .zomboid-manager.json
     * 3) Le scan du disque Wings (si les mods sont téléchargés)
     * 4) L'API Steam Workshop pour tout nouveau Workshop ID inconnu
     *
     * @param array<string, string> $rawIniValues
     * @param array<string, mixed> $savedState
     */
    private function hydrateModsAndMapsState(array $rawIniValues, array $savedState): void
    {
        $iniWorkshopIds = IniConfigParser::parseWorkshopIds($rawIniValues['WorkshopItems'] ?? '');
        $iniModIds = IniConfigParser::parseModsList($rawIniValues['Mods'] ?? '');
        $iniMaps = IniConfigParser::parseMapsList($rawIniValues['Map'] ?? '');

        $baseLower = strtolower(IniConfigParser::VANILLA_BASE_MAP);
        $this->customMapsOrder = array_values(array_filter(
            $iniMaps,
            fn ($m) => strtolower($m) !== $baseLower
        ));

        $savedModsByWid = [];
        foreach (($savedState['managed_mods'] ?? []) as $sm) {
            if (is_array($sm) && !empty($sm['workshop_id'])) {
                $savedModsByWid[(string) $sm['workshop_id']] = $sm;
            }
        }

        // Construire la liste ordonnée : d'abord les mods actifs dans le .ini, puis les mods désactivés gardés dans .zomboid-manager.json
        $orderedWids = $iniWorkshopIds;
        foreach (array_keys($savedModsByWid) as $savedWid) {
            if (!in_array((string) $savedWid, $orderedWids, true)) {
                $orderedWids[] = (string) $savedWid;
            }
        }

        // Récupérer sur Steam les fiches de tous les Workshop IDs pas encore en cache (ou dont le Mod ID manquait encore)
        $unknownWids = [];
        foreach ($orderedWids as $wid) {
            if (
                !isset($savedModsByWid[$wid])
                || empty($savedModsByWid[$wid]['title'])
                || (empty($savedModsByWid[$wid]['mod_ids']) && empty($savedModsByWid[$wid]['installed_on_disk']))
            ) {
                $unknownWids[] = $wid;
            }
        }
        $steamDetails = !empty($unknownWids) ? SteamWorkshopClient::fetchPublishedFileDetails($unknownWids) : [];

        $iniModIdsLowerMap = [];
        foreach ($iniModIds as $mId) {
            $iniModIdsLowerMap[strtolower($mId)] = $mId;
        }

        $list = [];
        foreach ($orderedWids as $wid) {
            $inIni = in_array($wid, $iniWorkshopIds, true);
            $saved = $savedModsByWid[$wid] ?? [];
            $steam = $steamDetails[$wid] ?? [];

            $knownModIds = array_values(array_unique(array_merge(
                $saved['mod_ids'] ?? [],
                $steam['detected_mod_ids'] ?? []
            )));

            // Déterminer quels sous-mods sont actuellement activés dans le .ini
            $enabledSubmods = [];
            foreach ($knownModIds as $kId) {
                if (isset($iniModIdsLowerMap[strtolower($kId)])) {
                    $enabledSubmods[] = $kId;
                }
            }
            if (empty($enabledSubmods) && !$inIni && !empty($saved['enabled_mod_ids'])) {
                $enabledSubmods = $saved['enabled_mod_ids'];
            } elseif (empty($enabledSubmods) && $inIni && count($knownModIds) === 1) {
                $enabledSubmods = $knownModIds;
            }

            $list[] = [
                'workshop_id' => $wid,
                'title' => (string) ($saved['title'] ?? $steam['title'] ?? "Workshop #{$wid}"),
                'preview_url' => (string) ($saved['preview_url'] ?? $steam['preview_url'] ?? ''),
                'file_size' => (int) ($saved['file_size'] ?? $steam['file_size'] ?? 0),
                'enabled' => $inIni ? true : ((bool) ($saved['enabled'] ?? false)),
                'installed_on_disk' => (bool) ($saved['installed_on_disk'] ?? false),
                'has_b42_structure' => array_key_exists('has_b42_structure', $saved) ? (bool) $saved['has_b42_structure'] : null,
                'is_b42_tagged' => (bool) ($saved['is_b42_tagged'] ?? $steam['is_b42_tagged'] ?? false),
                'is_broken' => (bool) ($steam['is_broken'] ?? $saved['is_broken'] ?? (isset($unknownWids) && in_array($wid, $unknownWids, true) && empty($steam))),
                'broken_reason' => $steam['broken_reason'] ?? $saved['broken_reason'] ?? ((in_array($wid, $unknownWids, true) && empty($steam)) ? 'Supprimé ou privé sur Steam (0 MB)' : null),
                'mod_ids' => $knownModIds,
                'submod_names' => $saved['submod_names'] ?? [],
                'enabled_mod_ids' => $enabledSubmods,
                'map_folders' => array_values(array_unique(array_merge(
                    $saved['map_folders'] ?? [],
                    $steam['detected_map_folders'] ?? []
                ))),
                'maps_with_spawns' => $saved['maps_with_spawns'] ?? [],
                'required_workshop_ids' => array_values(array_unique(array_merge(
                    $saved['required_workshop_ids'] ?? [],
                    $steam['required_workshop_ids'] ?? []
                ))),
                'required_mod_ids' => $saved['required_mod_ids'] ?? [],
            ];
        }

        $this->managedMods = $list;

        // Performance sur grosses collections (50-150+ mods) :
        // Ne pas rescanner tout le disque à chaque ouverture de page !
        if (count($this->managedMods) <= 15) {
            $toScan = [];
            foreach ($this->managedMods as $m) {
                if (empty($m['installed_on_disk'])) {
                    $toScan[] = (string) $m['workshop_id'];
                }
            }
            if (!empty($toScan)) {
                $this->scanDiskForModInfos(false, $toScan);
            }
        } else {
            // Sur une grande collection, scanner au maximum 8 mods dont aucun Mod ID n'est encore connu
            $toScan = [];
            foreach ($this->managedMods as $m) {
                if (empty($m['mod_ids']) && empty($m['installed_on_disk'])) {
                    $toScan[] = (string) $m['workshop_id'];
                    if (count($toScan) >= 8) {
                        break;
                    }
                }
            }
            if (!empty($toScan)) {
                $this->scanDiskForModInfos(false, $toScan);
            }
        }

        // Identifier les Mod IDs présents dans Mods= qui ne correspondent à aucun Workshop Item connu (mods manuels/locaux)
        $allCoveredLower = [];
        foreach ($this->managedMods as &$m) {
            foreach (($m['mod_ids'] ?? []) as $mid) {
                $lower = strtolower((string) $mid);
                $allCoveredLower[$lower] = true;
                if (($m['enabled'] ?? false) && isset($iniModIdsLowerMap[$lower]) && !in_array($mid, $m['enabled_mod_ids'], true)) {
                    $m['enabled_mod_ids'][] = $mid;
                }
            }
        }
        unset($m);

        $orphans = [];
        foreach ($iniModIds as $iniMid) {
            if (!isset($allCoveredLower[strtolower($iniMid)])) {
                $orphans[] = $iniMid;
            }
        }
        $this->standaloneModIds = $orphans;
    }

    /**
     * @param array<string, mixed> $steamItem
     */
    private function upsertManagedModFromSteam(array $steamItem, bool $enableByDefault = true, bool $prepend = false): bool
    {
        $wid = (string) ($steamItem['workshop_id'] ?? '');
        if ($wid === '') {
            return false;
        }

        foreach ($this->managedMods as &$existing) {
            if ((string) ($existing['workshop_id'] ?? '') === $wid) {
                $existing['title'] = $steamItem['title'] ?: $existing['title'];
                $existing['preview_url'] = $steamItem['preview_url'] ?: $existing['preview_url'];
                $existing['is_b42_tagged'] = $steamItem['is_b42_tagged'] ?? $existing['is_b42_tagged'];
                if (!empty($steamItem['detected_mod_ids'])) {
                    $existing['mod_ids'] = array_values(array_unique(array_merge($existing['mod_ids'] ?? [], $steamItem['detected_mod_ids'])));
                    if ($enableByDefault && empty($existing['enabled_mod_ids'])) {
                        $existing['enabled_mod_ids'] = $existing['mod_ids'];
                    }
                }
                if ($enableByDefault) {
                    $existing['enabled'] = true;
                }
                return false;
            }
        }
        unset($existing);

        $detectedModIds = $steamItem['detected_mod_ids'] ?? [];
        $detectedMaps = $steamItem['detected_map_folders'] ?? [];

        $newEntry = [
            'workshop_id' => $wid,
            'title' => (string) ($steamItem['title'] ?? "Workshop #{$wid}"),
            'preview_url' => (string) ($steamItem['preview_url'] ?? ''),
            'file_size' => (int) ($steamItem['file_size'] ?? 0),
            'enabled' => $enableByDefault,
            'installed_on_disk' => false,
            'is_b42_tagged' => (bool) ($steamItem['is_b42_tagged'] ?? false),
            'mod_ids' => $detectedModIds,
            'submod_names' => [],
            'enabled_mod_ids' => $enableByDefault ? $detectedModIds : [],
            'map_folders' => $detectedMaps,
            'maps_with_spawns' => [],
            'required_workshop_ids' => $steamItem['required_workshop_ids'] ?? [],
            'required_mod_ids' => [],
        ];

        if ($prepend) {
            array_unshift($this->managedMods, $newEntry);
        } else {
            $this->managedMods[] = $newEntry;
        }

        if ($enableByDefault) {
            foreach ($detectedMaps as $mf) {
                $this->addMapFolderToOrder($mf);
            }
        }

        return true;
    }

    private function addMapFolderToOrder(string $mapFolder): void
    {
        $clean = trim($mapFolder);
        if ($clean === '' || strtolower($clean) === strtolower(IniConfigParser::VANILLA_BASE_MAP)) {
            return;
        }

        foreach ($this->customMapsOrder as $existing) {
            if (strtolower($existing) === strtolower($clean)) {
                return;
            }
        }

        $this->customMapsOrder[] = $clean;
    }

    /**
     * Synchronise immédiatement WorkshopItems=, Mods= et Map= dans <profile>.ini + .zomboid-manager.json
     * dès qu'un mod est ajouté, retiré, activé ou réordonné (zéro oubli de sauvegarde !).
     */
    private function syncModsToIniQuietly(): void
    {
        if (!$this->canUpdateFiles) {
            return;
        }
        try {
            $server = $this->getServer();
            $repo = new WingsZomboidRepository();

            $iniPath = "{$this->serverDir}/{$this->profileName}.ini";
            $currentIni = $repo->tryReadFile($server, $iniPath) ?? $this->rawIniContent;
            $compiled = $this->compileModAndMapLines();

            $this->iniValues['WorkshopItems'] = $compiled['WorkshopItems'];
            $this->iniValues['Mods'] = $compiled['Mods'];
            $this->iniValues['Map'] = $compiled['Map'];

            $updatedIni = IniConfigParser::serialize($currentIni, [
                'WorkshopItems' => $compiled['WorkshopItems'],
                'Mods' => $compiled['Mods'],
                'Map' => $compiled['Map'],
            ]);

            $repo->writeFile($server, $iniPath, $updatedIni, false);
            $this->iniExists = true;
            $this->rawIniContent = $updatedIni;
            $this->persistManagerState();
        } catch (\Throwable) {
            // La sauvegarde manuelle reste disponible en cas d'erreur Wings transitoire
        }
    }

    private function persistManagerState(): void
    {
        if (!$this->canUpdateFiles) {
            return;
        }
        try {
            $server = $this->getServer();
            $repo = new WingsZomboidRepository();
            $repo->writeState($server, $this->serverDir, [
                'profile_name' => $this->profileName,
                'use_b42_backslash' => $this->useBuild42Backslash,
                'steam_api_key' => $this->steamApiKey,
                'managed_mods' => $this->managedMods,
            ], $this->profileName);
        } catch (\Throwable) {
            // Ignorer si le conteneur est en cours de création
        }
    }

    private function ensureCanUpdateFiles(): bool
    {
        if (!$this->canUpdateFiles) {
            $this->notifyDanger(
                'Permission refusée',
                'Vous êtes en mode lecture seule (permission file.update requise sur ce serveur).'
            );
            return false;
        }

        return true;
    }

    private function getServer(): object
    {
        $server = Filament::getTenant();
        if ($server === null) {
            throw new \RuntimeException('Aucun serveur Pelican actif détecté dans le contexte Filament.');
        }
        return $server;
    }

    private function notifySuccess(string $title, string $body = ''): void
    {
        Notification::make()->title($title)->body($body)->success()->send();
    }

    private function notifyWarning(string $title, string $body = ''): void
    {
        Notification::make()->title($title)->body($body)->warning()->send();
    }

    private function notifyDanger(string $title, string $body = ''): void
    {
        Notification::make()->title($title)->body($body)->danger()->send();
    }
}
