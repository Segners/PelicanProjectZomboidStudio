<?php

namespace Segners\ZomboidManager\Support;

class WingsZomboidRepository
{
    public const STATE_FILENAME = '.zomboid-manager.json';
    public const LAUNCHER_JSON = 'ProjectZomboid64.json';

    /**
     * Vérifie si l'utilisateur courant peut modifier les fichiers du serveur (permission Pelican file.update).
     */
    public function canUpdateFiles(object $server): bool
    {
        try {
            $user = auth()->user();
            if ($user === null) {
                return false;
            }
            return (bool) $user->can('file.update', $server);
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Vérifie si l'utilisateur courant peut contrôler l'alimentation du serveur.
     */
    public function canControlPower(object $server): bool
    {
        try {
            $user = auth()->user();
            if ($user === null) {
                return false;
            }
            return (bool) (
                $user->can('control.restart', $server)
                || $user->can('control.stop', $server)
                || $user->can('control.start', $server)
                || $user->can('control.console', $server)
            );
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Vérifie si l'utilisateur courant peut supprimer des fichiers du serveur.
     */
    public function canDeleteFiles(object $server): bool
    {
        try {
            $user = auth()->user();
            if ($user === null) {
                return false;
            }
            return (bool) ($user->can('file.delete', $server) || $user->can('file.update', $server));
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Récupère l'état d'alimentation en direct du serveur auprès de Wings ('running', 'offline', 'starting', 'stopping', 'unknown').
     */
    public function getServerPowerState(object $server): string
    {
        $candidates = [
            'App\\Repositories\\Daemon\\DaemonServerRepository',
            'App\\Repositories\\Wings\\DaemonServerRepository',
            'Pterodactyl\\Repositories\\Wings\\DaemonServerRepository',
        ];

        foreach ($candidates as $class) {
            if (!class_exists($class)) {
                continue;
            }

            try {
                $repo = app($class);
                if (method_exists($repo, 'setServer')) {
                    $repo->setServer($server);
                }
                if (method_exists($repo, 'getDetails')) {
                    $details = $repo->getDetails();
                    if (is_array($details) && !empty($details['state'])) {
                        return strtolower((string) $details['state']);
                    }
                    if (is_object($details) && !empty($details->state)) {
                        return strtolower((string) $details->state);
                    }
                }
            } catch (\Throwable) {
                return 'unknown';
            }
        }

        return 'unknown';
    }

    /**
     * Envoie une action d'alimentation ('start', 'stop', 'restart', 'kill') via le repository Wings de Pelican.
     */
    public function sendPowerAction(object $server, string $signal): bool
    {
        $signal = strtolower(trim($signal));
        if (!in_array($signal, ['start', 'stop', 'restart', 'kill'], true)) {
            return false;
        }

        $powerCandidates = [
            'App\\Repositories\\Daemon\\DaemonPowerRepository',
            'App\\Repositories\\Wings\\DaemonPowerRepository',
            'Pterodactyl\\Repositories\\Wings\\DaemonPowerRepository',
        ];

        foreach ($powerCandidates as $class) {
            if (!class_exists($class)) {
                continue;
            }
            try {
                $repo = app($class);
                if (method_exists($repo, 'setServer')) {
                    $repo->setServer($server);
                }
                if (method_exists($repo, 'send')) {
                    $repo->send($signal);
                    return true;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        $serverCandidates = [
            'App\\Repositories\\Daemon\\DaemonServerRepository',
            'App\\Repositories\\Wings\\DaemonServerRepository',
            'Pterodactyl\\Repositories\\Wings\\DaemonServerRepository',
        ];

        foreach ($serverCandidates as $class) {
            if (!class_exists($class)) {
                continue;
            }
            try {
                $repo = app($class);
                if (method_exists($repo, 'setServer')) {
                    $repo->setServer($server);
                }
                if (method_exists($repo, 'power')) {
                    $repo->power($signal);
                    return true;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return false;
    }

    /**
     * Envoie une commande texte à la console du serveur Project Zomboid (ex: save, reloadoptions, players).
     */
    public function sendConsoleCommand(object $server, string $command): bool
    {
        $command = trim($command);
        if ($command === '') {
            return false;
        }

        $candidates = [
            'App\\Repositories\\Daemon\\DaemonCommandRepository',
            'App\\Repositories\\Wings\\DaemonCommandRepository',
            'Pterodactyl\\Repositories\\Wings\\DaemonCommandRepository',
        ];

        foreach ($candidates as $class) {
            if (!class_exists($class)) {
                continue;
            }
            try {
                $repo = app($class);
                if (method_exists($repo, 'setServer')) {
                    $repo->setServer($server);
                }
                if (method_exists($repo, 'send')) {
                    $repo->send($command);
                    return true;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return false;
    }

    /**
     * Supprime une liste de fichiers ou dossiers sur Wings via DaemonFileRepository::deleteFiles.
     *
     * @param array<int, string> $files
     */
    public function deleteFiles(object $server, string $root, array $files): bool
    {
        $files = array_values(array_filter(array_map('trim', $files), fn ($f) => $f !== ''));
        if (empty($files)) {
            return false;
        }

        $trimmedRoot = trim($root, '/');
        $normalizedRoot = $trimmedRoot === '' ? '/' : ('/' . $trimmedRoot);

        try {
            $repo = $this->getFileRepository($server);
            if (!method_exists($repo, 'deleteFiles')) {
                return false;
            }
            $repo->deleteFiles($normalizedRoot, $files);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Déduit le dossier racine de cache/données Zomboid à partir de serverDir.
     * Ex: ".cache/Server" -> ".cache", "Zomboid/Server" -> "Zomboid".
     */
    public function getCacheRootDir(string $serverDir): string
    {
        $clean = trim($serverDir, '/');
        if (preg_match('#^(.*)/Server$#i', $clean, $m) && trim($m[1], '/') !== '') {
            return trim($m[1], '/');
        }
        return '.cache';
    }

    /**
     * Lit les réglages mémoire JVM (-Xmx / -Xms) depuis /ProjectZomboid64.json.
     *
     * @return array{exists: bool, xmx_mb: ?int, xms_mb: ?int}
     */
    public function readJvmMemorySettings(object $server): array
    {
        $result = [
            'exists' => false,
            'xmx_mb' => null,
            'xms_mb' => null,
        ];

        $raw = $this->tryReadFile($server, self::LAUNCHER_JSON);
        if ($raw === null) {
            return $result;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['vmArgs']) || !is_array($decoded['vmArgs'])) {
            return $result;
        }

        $result['exists'] = true;

        foreach ($decoded['vmArgs'] as $arg) {
            $argStr = trim((string) $arg);
            if (preg_match('/^-Xmx(\d+)([MmGg])$/i', $argStr, $m)) {
                $val = (int) $m[1];
                $result['xmx_mb'] = strtolower($m[2]) === 'g' ? ($val * 1024) : $val;
            } elseif (preg_match('/^-Xms(\d+)([MmGg])$/i', $argStr, $m)) {
                $val = (int) $m[1];
                $result['xms_mb'] = strtolower($m[2]) === 'g' ? ($val * 1024) : $val;
            }
        }

        return $result;
    }

    /**
     * Met à jour les paramètres mémoire JVM (-Xmx / -Xms) dans /ProjectZomboid64.json avec backup .bak.
     */
    public function updateJvmMemorySettings(object $server, int $xmxMb, ?int $xmsMb = null): bool
    {
        $raw = $this->tryReadFile($server, self::LAUNCHER_JSON);
        if ($raw === null) {
            return false;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['vmArgs']) || !is_array($decoded['vmArgs'])) {
            return false;
        }

        $xmxMb = max(1024, $xmxMb);
        $newXmxArg = "-Xmx{$xmxMb}m";
        $newXmsArg = ($xmsMb !== null && $xmsMb > 0) ? ('-Xms' . max(512, min($xmsMb, $xmxMb)) . 'm') : null;

        $xmxReplaced = false;
        $xmsReplaced = false;
        $updatedArgs = [];

        foreach ($decoded['vmArgs'] as $arg) {
            $argStr = trim((string) $arg);
            if (preg_match('/^-Xmx\d+[MmGg]$/i', $argStr)) {
                if (!$xmxReplaced) {
                    $updatedArgs[] = $newXmxArg;
                    $xmxReplaced = true;
                }
                continue;
            }
            if (preg_match('/^-Xms\d+[MmGg]$/i', $argStr)) {
                if ($newXmsArg !== null && !$xmsReplaced) {
                    $updatedArgs[] = $newXmsArg;
                    $xmsReplaced = true;
                }
                continue;
            }
            $updatedArgs[] = $arg;
        }

        if (!$xmxReplaced) {
            $updatedArgs[] = $newXmxArg;
        }
        if ($newXmsArg !== null && !$xmsReplaced) {
            $updatedArgs[] = $newXmsArg;
        }

        $decoded['vmArgs'] = array_values($updatedArgs);
        $encoded = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) {
            return false;
        }

        $this->writeFile($server, self::LAUNCHER_JSON, $encoded . "\n", true);
        return true;
    }

    /**
     * Prépare une mise à jour propre SteamCMD en supprimant /java et /steamapps/appmanifest_380870.acf
     * (ne touche ni à .cache ni aux sauvegardes ni aux mods).
     *
     * @return array{ok: bool, removed: array<int, string>, message: string}
     */
    public function prepareSteamCmdCleanUpdate(object $server): array
    {
        $removed = [];

        $rootEntries = $this->tryListDirectory($server, '') ?? [];
        foreach ($rootEntries as $entry) {
            if ($this->isEntryDirectory($entry) && $this->getEntryName($entry) === 'java') {
                if ($this->deleteFiles($server, '', ['java'])) {
                    $removed[] = '/java';
                }
                break;
            }
        }

        $steamAppsEntries = $this->tryListDirectory($server, 'steamapps') ?? [];
        foreach ($steamAppsEntries as $entry) {
            if ($this->isEntryFile($entry) && $this->getEntryName($entry) === 'appmanifest_380870.acf') {
                if ($this->deleteFiles($server, 'steamapps', ['appmanifest_380870.acf'])) {
                    $removed[] = '/steamapps/appmanifest_380870.acf';
                }
                break;
            }
        }

        if (empty($removed)) {
            return [
                'ok' => true,
                'removed' => [],
                'message' => 'Aucun cache /java ou appmanifest_380870.acf trouvé (le serveur est déjà prêt pour un Reinstall propre).',
            ];
        }

        return [
            'ok' => true,
            'removed' => $removed,
            'message' => 'Supprimé : ' . implode(', ', $removed) . '. Vous pouvez maintenant lancer Settings → Reinstall Server dans Pelican (vos sauvegardes dans .cache sont intactes).',
        ];
    }

    /**
     * Effectue un Soft-Wipe sécurisé du monde (supprime la carte sauvegardée tout en conservant .ini, SandboxVars.lua et mods).
     *
     * @return array{ok: bool, removed: array<int, string>, message: string}
     */
    public function softWipeWorld(
        object $server,
        string $serverDir,
        string $profileName,
        bool $alsoDeletePlayersDb = false
    ): array {
        $safeProfile = trim($profileName);
        if ($safeProfile === '' || str_contains($safeProfile, '/') || str_contains($safeProfile, '\\') || str_contains($safeProfile, '..')) {
            return [
                'ok' => false,
                'removed' => [],
                'message' => 'Nom de profil serveur invalide pour le Soft-Wipe.',
            ];
        }

        $cacheRoot = $this->getCacheRootDir($serverDir);
        $removed = [];

        $savesDir = "{$cacheRoot}/Saves/Multiplayer";
        $savesEntries = $this->tryListDirectory($server, $savesDir) ?? [];
        foreach ($savesEntries as $entry) {
            if ($this->isEntryDirectory($entry) && $this->getEntryName($entry) === $safeProfile) {
                if ($this->deleteFiles($server, $savesDir, [$safeProfile])) {
                    $removed[] = "/{$savesDir}/{$safeProfile}";
                }
                break;
            }
        }

        if ($alsoDeletePlayersDb) {
            $dbDir = "{$cacheRoot}/db";
            $dbEntries = $this->tryListDirectory($server, $dbDir) ?? [];
            $dbTargets = [];
            foreach ($dbEntries as $entry) {
                $name = $this->getEntryName($entry);
                if (
                    $this->isEntryFile($entry)
                    && in_array($name, ["{$safeProfile}.db", "{$safeProfile}.db-journal", "{$safeProfile}.db-wal", "{$safeProfile}.db-shm"], true)
                ) {
                    $dbTargets[] = $name;
                }
            }
            if (!empty($dbTargets) && $this->deleteFiles($server, $dbDir, $dbTargets)) {
                foreach ($dbTargets as $t) {
                    $removed[] = "/{$dbDir}/{$t}";
                }
            }
        }

        if (empty($removed)) {
            return [
                'ok' => true,
                'removed' => [],
                'message' => "Aucune sauvegarde trouvée pour « {$safeProfile} » dans /{$savesDir}.",
            ];
        }

        return [
            'ok' => true,
            'removed' => $removed,
            'message' => 'Soft-Wipe terminé ! Supprimé : ' . implode(', ', $removed) . '. Votre .ini, SandboxVars.lua et vos mods sont intacts.',
        ];
    }

    /**
     * Détermine si le serveur Pelican courant est un serveur Project Zomboid.
     */
    public static function isZomboidServer(?object $server): bool
    {
        if ($server === null) {
            return false;
        }

        $haystacks = [];

        try {
            $egg = $server->egg ?? null;
            if ($egg !== null) {
                $haystacks[] = (string) ($egg->name ?? '');
                $haystacks[] = (string) ($egg->description ?? '');

                $tags = $egg->tags ?? [];
                if (is_array($tags)) {
                    $haystacks = array_merge($haystacks, array_map('strval', $tags));
                }

                $features = $egg->features ?? [];
                if (is_array($features)) {
                    $haystacks = array_merge($haystacks, array_map('strval', $features));
                }
            }

            $haystacks[] = (string) ($server->startup ?? '');
            $haystacks[] = (string) ($server->image ?? '');
        } catch (\Throwable) {
            // Ignorer les relations non chargées
        }

        $combined = strtolower(implode(' ', $haystacks));

        foreach (['zomboid', '108600', '380870', 'startserver64', 'projectzomboid'] as $needle) {
            if (str_contains($combined, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Résout l'instance DaemonFileRepository de Pelican (compatible App\Repositories\Daemon et App\Repositories\Wings).
     */
    public function getFileRepository(object $server): object
    {
        $candidates = [
            'App\\Repositories\\Daemon\\DaemonFileRepository',
            'App\\Repositories\\Wings\\DaemonFileRepository',
            'Pterodactyl\\Repositories\\Wings\\DaemonFileRepository',
        ];

        foreach ($candidates as $class) {
            if (class_exists($class)) {
                $repo = app($class);
                if (method_exists($repo, 'setServer')) {
                    $repo->setServer($server);
                }
                return $repo;
            }
        }

        throw new \RuntimeException('Impossible de localiser DaemonFileRepository dans cette version de Pelican.');
    }

    /**
     * Détecte automatiquement le dossier Server/ (ex: .cache/Server ou Zomboid/Server) et le profil (<servername>.ini).
     *
     * @return array{
     *     server_dir: string,
     *     profile_name: string,
     *     available_profiles: array<int, string>,
     *     ini_path: string,
     *     sandbox_path: string,
     *     spawnregions_path: string,
     *     ini_exists: bool,
     *     sandbox_exists: bool,
     *     spawnregions_exists: bool,
     *     workshop_dir: ?string
     * }
     */
    public function detectEnvironment(
        object $server,
        ?string $overrideDir = null,
        ?string $overrideProfile = null
    ): array {
        $guessedName = $this->guessServerProfileFromStartup($server);
        $guessedCacheDir = $this->guessCacheDirFromStartup($server);

        $candidateDirs = [];
        if ($overrideDir !== null && trim($overrideDir) !== '') {
            $candidateDirs[] = trim($overrideDir, '/');
        }
        if ($guessedCacheDir !== null) {
            $candidateDirs[] = trim($guessedCacheDir, '/') . '/Server';
        }
        foreach (['.cache/Server', 'Zomboid/Server', 'Server', 'data/Server'] as $defaultDir) {
            $candidateDirs[] = $defaultDir;
        }
        $candidateDirs = array_values(array_unique($candidateDirs));

        $chosenDir = $candidateDirs[0];
        $availableProfiles = [];
        $dirEntriesMap = [];

        foreach ($candidateDirs as $dir) {
            $entries = $this->tryListDirectory($server, $dir);
            if ($entries === null) {
                continue;
            }

            $dirEntriesMap[$dir] = $entries;
            $profilesInDir = [];
            foreach ($entries as $entry) {
                if (!$this->isEntryFile($entry)) {
                    continue;
                }
                $name = $this->getEntryName($entry);
                if (str_ends_with(strtolower($name), '.ini')) {
                    $base = substr($name, 0, -4);
                    if ($base !== '') {
                        $profilesInDir[] = $base;
                    }
                }
            }

            if (!empty($profilesInDir)) {
                $chosenDir = $dir;
                $availableProfiles = $profilesInDir;
                break;
            }

            // Garder le premier dossier existant même s'il est encore vide
            if (empty($availableProfiles) && $chosenDir === $candidateDirs[0]) {
                $chosenDir = $dir;
            }
        }

        // Choix du profil actif : donner toujours priorité au SERVER_NAME défini dans l'onglet Startup de Pelican !
        $profile = 'servertest';
        if ($overrideProfile !== null && trim($overrideProfile) !== '') {
            $profile = preg_replace('/\.ini$/i', '', trim($overrideProfile)) ?: 'servertest';
        } elseif ($guessedName !== '' && $guessedName !== 'servertest') {
            $profile = $guessedName;
        } elseif (in_array($guessedName, $availableProfiles, true)) {
            $profile = $guessedName;
        } elseif (!empty($availableProfiles)) {
            // Préférer un profil personnalisé plutôt que servertest si plusieurs fichiers .ini coexistent
            $nonDefault = array_values(array_filter($availableProfiles, fn ($p) => strtolower($p) !== 'servertest'));
            $profile = !empty($nonDefault) ? $nonDefault[0] : $availableProfiles[0];
        } elseif ($guessedName !== '') {
            $profile = $guessedName;
        }

        if (!in_array($profile, $availableProfiles, true)) {
            array_unshift($availableProfiles, $profile);
        }

        $entriesInChosen = $dirEntriesMap[$chosenDir] ?? ($this->tryListDirectory($server, $chosenDir) ?? []);
        $existingFilesLower = [];
        foreach ($entriesInChosen as $e) {
            $existingFilesLower[strtolower($this->getEntryName($e))] = true;
        }

        $iniFile = "{$profile}.ini";
        $sandboxFile = "{$profile}_SandboxVars.lua";
        $spawnRegionsFile = "{$profile}_spawnregions.lua";

        return [
            'server_dir' => $chosenDir,
            'profile_name' => $profile,
            'available_profiles' => array_values(array_unique($availableProfiles)),
            'ini_path' => "{$chosenDir}/{$iniFile}",
            'sandbox_path' => "{$chosenDir}/{$sandboxFile}",
            'spawnregions_path' => "{$chosenDir}/{$spawnRegionsFile}",
            'ini_exists' => isset($existingFilesLower[strtolower($iniFile)]),
            'sandbox_exists' => isset($existingFilesLower[strtolower($sandboxFile)]),
            'spawnregions_exists' => isset($existingFilesLower[strtolower($spawnRegionsFile)]),
            'workshop_dir' => $this->detectWorkshopContentDir($server),
        ];
    }

    /**
     * Détecte le dossier steamapps/workshop/content/108600 où SteamCMD télécharge les mods Project Zomboid.
     */
    public function detectWorkshopContentDir(object $server, ?string $customDir = null): ?string
    {
        $candidates = [];
        if ($customDir !== null && trim($customDir) !== '') {
            $candidates[] = trim($customDir, '/');
        }

        $candidates = array_merge($candidates, [
            'steamapps/workshop/content/108600',
            '.steam/steam/steamapps/workshop/content/108600',
            '.local/share/Steam/steamapps/workshop/content/108600',
            '.cache/workshop/content/108600',
            'Zomboid/workshop/content/108600',
        ]);

        foreach (array_unique($candidates) as $dir) {
            $entries = $this->tryListDirectory($server, $dir);
            if ($entries !== null) {
                return $dir;
            }
        }

        return null;
    }

    /**
     * Scanne les dossiers de mods déjà téléchargés sur Wings pour découvrir :
     * - Les vrais Mod IDs (42/, 42.0/, common/, racine)
     * - Les sous-mods multiples éventuels
     * - Les Map Folders (media/maps/*) et s'ils possèdent un spawnpoints.lua
     * - Les options Sandbox ajoutées par les mods (media/sandbox-options.txt)
     *
     * @param array<int, string> $targetWorkshopIds Si vide, scanne tous les dossiers numériques trouvés
     * @return array{
     *     by_workshop_id: array<string, array{
     *         installed_on_disk: bool,
     *         submods: array<int, array{id: string, name: string, require: array<int, string>, version_min: string}>,
     *         map_folders: array<int, string>,
     *         maps_with_spawns: array<int, string>
     *     }>,
     *     mod_sandbox_options: array<int, array<string, mixed>>
     * }
     */
    public function scanInstalledWorkshopMods(
        object $server,
        ?string $workshopDir,
        array $targetWorkshopIds = []
    ): array {
        if ($workshopDir === null || trim($workshopDir) === '') {
            return ['by_workshop_id' => [], 'mod_sandbox_options' => []];
        }

        $rootEntries = $this->tryListDirectory($server, $workshopDir);
        if ($rootEntries === null) {
            return ['by_workshop_id' => [], 'mod_sandbox_options' => []];
        }

        $installedIdsOnDisk = [];
        foreach ($rootEntries as $entry) {
            if ($this->isEntryDirectory($entry)) {
                $name = $this->getEntryName($entry);
                if (preg_match('/^\d+$/', $name)) {
                    $installedIdsOnDisk[$name] = true;
                }
            }
        }

        $idsToScan = !empty($targetWorkshopIds)
            ? array_values(array_filter($targetWorkshopIds, fn ($id) => isset($installedIdsOnDisk[(string) $id])))
            : array_keys($installedIdsOnDisk);

        $byWorkshopId = [];
        $allSandboxOptions = [];

        foreach ($idsToScan as $wid) {
            $wid = (string) $wid;
            $modsPath = "{$workshopDir}/{$wid}/mods";
            $modFolders = $this->tryListDirectory($server, $modsPath);

            if ($modFolders === null) {
                continue;
            }

            $submods = [];
            $mapFolders = [];
            $mapsWithSpawns = [];
            $hasB42Structure = false;

            foreach ($modFolders as $modFolderEntry) {
                if (!$this->isEntryDirectory($modFolderEntry)) {
                    continue;
                }

                $subFolderName = $this->getEntryName($modFolderEntry);
                $subFolderPath = "{$modsPath}/{$subFolderName}";
                $innerEntries = $this->tryListDirectory($server, $subFolderPath) ?? [];

                // Identifier la hiérarchie Build 42 : racine -> common -> 42 / 42.0 / 42.*
                $versionDirs = [];
                $hasCommon = false;
                $hasRootModInfo = false;

                foreach ($innerEntries as $inner) {
                    $iName = $this->getEntryName($inner);
                    if ($this->isEntryFile($inner) && strtolower($iName) === 'mod.info') {
                        $hasRootModInfo = true;
                    } elseif ($this->isEntryDirectory($inner)) {
                        if (strtolower($iName) === 'common') {
                            $hasCommon = true;
                        } elseif (preg_match('/^42(\.\d+)*$/', $iName)) {
                            $versionDirs[] = $iName;
                        }
                    }
                }

                sort($versionDirs, SORT_NATURAL);

                $modInfoLayers = [];
                $searchRootsForMedia = [];

                if ($hasRootModInfo) {
                    $raw = $this->tryReadFile($server, "{$subFolderPath}/mod.info");
                    if ($raw !== null) {
                        $modInfoLayers[] = ModInfoScanner::parseModInfo($raw);
                    }
                }
                $searchRootsForMedia[] = $subFolderPath;

                if ($hasCommon) {
                    $raw = $this->tryReadFile($server, "{$subFolderPath}/common/mod.info");
                    if ($raw !== null) {
                        $modInfoLayers[] = ModInfoScanner::parseModInfo($raw);
                    }
                    $searchRootsForMedia[] = "{$subFolderPath}/common";
                }

                foreach ($versionDirs as $vDir) {
                    $raw = $this->tryReadFile($server, "{$subFolderPath}/{$vDir}/mod.info");
                    if ($raw !== null) {
                        $modInfoLayers[] = ModInfoScanner::parseModInfo($raw);
                    }
                    $searchRootsForMedia[] = "{$subFolderPath}/{$vDir}";
                }

                $mergedInfo = ModInfoScanner::mergeModInfoLayers($modInfoLayers);
                $modId = $mergedInfo['id'] !== '' ? $mergedInfo['id'] : $subFolderName;
                $modName = $mergedInfo['name'] !== '' ? $mergedInfo['name'] : $subFolderName;
                $subHasB42 = !empty($versionDirs) || str_starts_with(trim((string) $mergedInfo['version_min']), '42');
                if ($subHasB42) {
                    $hasB42Structure = true;
                }

                $submods[] = [
                    'id' => $modId,
                    'name' => $modName,
                    'require' => $mergedInfo['require'],
                    'version_min' => $mergedInfo['version_min'],
                    'has_b42' => $subHasB42,
                ];

                // Scanner media/maps et media/sandbox-options.txt dans les dossiers actifs du mod
                foreach (array_unique($searchRootsForMedia) as $mediaBase) {
                    $mapsEntries = $this->tryListDirectory($server, "{$mediaBase}/media/maps");
                    if ($mapsEntries !== null) {
                        foreach ($mapsEntries as $mapEntry) {
                            if (!$this->isEntryDirectory($mapEntry)) {
                                continue;
                            }
                            $mapName = $this->getEntryName($mapEntry);
                            if ($mapName === '' || strtolower($mapName) === strtolower(IniConfigParser::VANILLA_BASE_MAP)) {
                                continue;
                            }
                            $mapFolders[] = $mapName;

                            $mapFiles = $this->tryListDirectory($server, "{$mediaBase}/media/maps/{$mapName}") ?? [];
                            foreach ($mapFiles as $mf) {
                                if ($this->isEntryFile($mf) && strtolower($this->getEntryName($mf)) === 'spawnpoints.lua') {
                                    $mapsWithSpawns[] = $mapName;
                                    break;
                                }
                            }
                        }
                    }

                    $sandboxTxt = $this->tryReadFile($server, "{$mediaBase}/media/sandbox-options.txt");
                    if ($sandboxTxt !== null) {
                        $translations = [];
                        $frTxt = $this->tryReadFile($server, "{$mediaBase}/media/lua/shared/Translate/FR/Sandbox_FR.txt");
                        $enTxt = $this->tryReadFile($server, "{$mediaBase}/media/lua/shared/Translate/EN/Sandbox_EN.txt");
                        if ($enTxt !== null) {
                            $translations = array_merge($translations, ModInfoScanner::parseSandboxTranslations($enTxt));
                        }
                        if ($frTxt !== null) {
                            $translations = array_merge($translations, ModInfoScanner::parseSandboxTranslations($frTxt));
                        }

                        $parsedOpts = ModInfoScanner::parseSandboxOptionsTxt($sandboxTxt, $translations, $modName);
                        foreach ($parsedOpts as $opt) {
                            $opt['mod_name'] = $modName;
                            $opt['mod_id'] = $modId;
                            $allSandboxOptions[$opt['full_key']] = $opt;
                        }
                    }
                }
            }

            // Dédupliquer les submods par ID
            $uniqueSubmods = [];
            foreach ($submods as $sm) {
                $uniqueSubmods[$sm['id']] = $sm;
            }

            $byWorkshopId[$wid] = [
                'installed_on_disk' => true,
                'has_b42_structure' => $hasB42Structure,
                'submods' => array_values($uniqueSubmods),
                'map_folders' => array_values(array_unique($mapFolders)),
                'maps_with_spawns' => array_values(array_unique($mapsWithSpawns)),
            ];
        }

        return [
            'by_workshop_id' => $byWorkshopId,
            'mod_sandbox_options' => array_values($allSandboxOptions),
        ];
    }

    /**
     * Retourne le nom du fichier d'état isolé par profil serveur (ex: .zomboid-manager-ULTIMATEB42.json).
     */
    public function getStateFilename(?string $profileName = null): string
    {
        if ($profileName === null || trim($profileName) === '') {
            return self::STATE_FILENAME;
        }

        $slug = preg_replace('/[^A-Za-z0-9_\-]/', '_', trim($profileName)) ?? '';
        $slug = trim($slug, '_');

        return $slug === '' ? self::STATE_FILENAME : ".zomboid-manager-{$slug}.json";
    }

    /**
     * Lit le fichier d'état persistant isolé par profil (.zomboid-manager-<profil>.json),
     * avec repli automatique sur l'ancien .zomboid-manager.json pour migrer en douceur.
     *
     * @return array<string, mixed>
     */
    public function readState(object $server, string $serverDir, ?string $profileName = null): array
    {
        $dir = trim($serverDir, '/');
        $profilePath = $dir . '/' . $this->getStateFilename($profileName);
        $raw = $this->tryReadFile($server, $profilePath);

        // Migration douce depuis l'ancien fichier unique .zomboid-manager.json
        if (($raw === null || trim($raw) === '') && $profileName !== null && trim($profileName) !== '') {
            $legacyPath = $dir . '/' . self::STATE_FILENAME;
            $raw = $this->tryReadFile($server, $legacyPath);
        }

        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Sauvegarde l'état persistant isolé par profil (.zomboid-manager-<profil>.json) sur le volume du serveur.
     *
     * @param array<string, mixed> $state
     */
    public function writeState(object $server, string $serverDir, array $state, ?string $profileName = null): void
    {
        $path = trim($serverDir, '/') . '/' . $this->getStateFilename($profileName);
        $state['updated_at'] = date('c');
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            $this->writeFile($server, $path, $json . "\n");
        }
    }

    public function tryReadFile(object $server, string $path): ?string
    {
        try {
            $normalized = '/' . ltrim($path, '/');
            $content = $this->getFileRepository($server)->getContent($normalized);
            return is_string($content) ? $content : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function writeFile(object $server, string $path, string $content, bool $createBackup = false): void
    {
        $normalized = '/' . ltrim($path, '/');
        $repo = $this->getFileRepository($server);

        if ($createBackup) {
            $existing = $this->tryReadFile($server, $normalized);
            if ($existing !== null && $existing !== '') {
                try {
                    $repo->putContent($normalized . '.bak', $existing);
                } catch (\Throwable) {
                    // Ne pas bloquer l'enregistrement principal si le backup échoue
                }
            }
        }

        $repo->putContent($normalized, $content);
    }

    public function restoreBackup(object $server, string $path): bool
    {
        $normalized = '/' . ltrim($path, '/');
        $backupContent = $this->tryReadFile($server, $normalized . '.bak');
        if ($backupContent === null) {
            return false;
        }

        $this->writeFile($server, $normalized, $backupContent, false);
        return true;
    }

    /**
     * @return ?array<int, mixed>
     */
    public function tryListDirectory(object $server, string $path): ?array
    {
        try {
            $trimmed = trim($path, '/');
            $normalized = $trimmed === '' ? '/' : ('/' . $trimmed);
            $listing = $this->getFileRepository($server)->getDirectory($normalized);

            if ($listing instanceof \Illuminate\Support\Collection) {
                return $listing->all();
            }

            return is_array($listing) ? $listing : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function guessServerProfileFromStartup(object $server): string
    {
        try {
            $variables = $server->variables ?? [];
            foreach ($variables as $var) {
                $envName = strtoupper((string) (
                    $var->env_variable
                    ?? $var->variable?->env_variable
                    ?? $var['env_variable']
                    ?? ''
                ));

                if (!in_array($envName, ['SERVER_NAME', 'SAVE_NAME', 'SERVERNAME', 'PZ_SERVER_NAME'], true)) {
                    continue;
                }

                // Pelican stocke la valeur serveur dans server_variables.variable_value (via pivot ou relation directe)
                $val = trim((string) (
                    $var->variable_value
                    ?? $var->pivot?->variable_value
                    ?? $var->server_value
                    ?? $var['variable_value']
                    ?? $var['pivot']['variable_value']
                    ?? $var['server_value']
                    ?? $var->default_value
                    ?? $var['default_value']
                    ?? ''
                ));

                if ($val !== '' && !str_contains($val, '{{')) {
                    return $val;
                }
            }

            $startup = (string) ($server->startup ?? '');
            if (preg_match('/-servername\s+["\']?([A-Za-z0-9_\-]+)["\']?/i', $startup, $m)) {
                if (!str_contains($m[1], '{{')) {
                    return $m[1];
                }
            }
        } catch (\Throwable) {
            // Fallback servertest
        }

        return 'servertest';
    }

    private function guessCacheDirFromStartup(object $server): ?string
    {
        try {
            $startup = (string) ($server->startup ?? '');
            if (preg_match('/-cachedir=([^\s"\']+)/i', $startup, $m)) {
                $raw = trim($m[1]);
                $raw = preg_replace('#^/home/container/?#', '', $raw) ?? $raw;
                $raw = trim($raw, '/');
                if ($raw !== '' && !str_contains($raw, '{{')) {
                    return $raw;
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    public function getEntryName(mixed $entry): string
    {
        if (is_array($entry)) {
            return (string) ($entry['name'] ?? '');
        }
        if (is_object($entry)) {
            return (string) ($entry->name ?? '');
        }
        return '';
    }

    public function isEntryDirectory(mixed $entry): bool
    {
        if (is_array($entry)) {
            if (array_key_exists('directory', $entry)) {
                return (bool) $entry['directory'];
            }
            if (array_key_exists('is_file', $entry)) {
                return !((bool) $entry['is_file']);
            }
            if (array_key_exists('file', $entry)) {
                return !((bool) $entry['file']);
            }
            if (isset($entry['mime'])) {
                return $entry['mime'] === 'inode/directory';
            }
        }

        if (is_object($entry)) {
            if (isset($entry->directory)) {
                return (bool) $entry->directory;
            }
            if (isset($entry->file)) {
                return !((bool) $entry->file);
            }
        }

        return false;
    }

    public function isEntryFile(mixed $entry): bool
    {
        return $this->getEntryName($entry) !== '' && !$this->isEntryDirectory($entry);
    }
}
