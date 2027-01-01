<x-filament-panels::page>
@php
    $compiledPreview = $this->compileModAndMapLines();
    $missingDepIds = $this->getMissingDependencyWorkshopIds();
    $missingReqModIds = $this->getMissingRequiredModIds();
    $legacyB41Mods = $this->getLegacyB41SuspectMods();
    $suspectedGhosts = $this->getSuspectedGhostMods();
    $powerLabel = match ($serverPowerState) {
        'running' => '🟢 En ligne',
        'starting' => '🟡 Démarrage...',
        'stopping' => '🟡 Arrêt...',
        'offline' => '⚪ Éteint',
        default => '⚫ État inconnu',
    };
    $isServerRunning = in_array($serverPowerState, ['running', 'starting'], true);
    $installedWidSet = [];
    $activeWorkshopCount = 0;
    $activeSubmodCount = count($this->standaloneModIds);

    foreach ($this->managedMods as $m) {
        $w = (string) ($m['workshop_id'] ?? '');
        if ($w !== '') {
            $installedWidSet[$w] = true;
        }
        if ($m['enabled'] ?? true) {
            $activeWorkshopCount++;
            $activeSubmodCount += count($m['enabled_mod_ids'] ?? []);
        }
    }

    $iniCategories = \Segners\ZomboidManager\Support\ZomboidSchema::getIniCategories();
    $uncataloguedIni = $this->getUncataloguedIniFields();
    $sandboxCategories = \Segners\ZomboidManager\Support\ZomboidSchema::getSandboxCategories();
    $sandboxPresets = \Segners\ZomboidManager\Support\ZomboidSchema::getSandboxPresets();
    $extraModTables = $this->getExtraModSandboxTables();
    $vanillaSpawns = \Segners\ZomboidManager\Support\LuaSandboxParser::getDefaultB42SpawnRegions();
    $activeSpawnNamesLower = array_map(fn ($r) => strtolower((string) ($r['name'] ?? '')), $this->spawnRegions);
@endphp

<style>
    .pz-studio {
        --pz-bg-card: #ffffff;
        --pz-bg-subtle: #f8fafc;
        --pz-bg-input: #ffffff;
        --pz-border: #e2e8f0;
        --pz-text: #0f172a;
        --pz-muted: #64748b;
        --pz-accent: #10b981;
        --pz-accent-hover: #059669;
        --pz-accent-soft: rgba(16, 185, 129, 0.12);
        --pz-warn-soft: rgba(245, 158, 11, 0.14);
        --pz-warn-text: #b45309;
        --pz-danger-soft: rgba(239, 68, 68, 0.12);
        --pz-danger-text: #dc2626;
        color: var(--pz-text);
        font-size: 0.9rem;
    }
    .dark .pz-studio {
        --pz-bg-card: #18181b;
        --pz-bg-subtle: #111114;
        --pz-bg-input: #09090b;
        --pz-border: #27272a;
        --pz-text: #f4f4f5;
        --pz-muted: #a1a1aa;
        --pz-accent: #10b981;
        --pz-accent-hover: #34d399;
        --pz-accent-soft: rgba(16, 185, 129, 0.16);
        --pz-warn-soft: rgba(245, 158, 11, 0.16);
        --pz-warn-text: #fbbf24;
        --pz-danger-soft: rgba(239, 68, 68, 0.16);
        --pz-danger-text: #f87171;
    }

    .pz-card {
        background: var(--pz-bg-card);
        border: 1px solid var(--pz-border);
        border-radius: 0.75rem;
        padding: 1.15rem;
        margin-bottom: 1rem;
    }
    .pz-header-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.85rem;
        padding: 0.95rem 1.2rem;
        background: var(--pz-bg-card);
        border: 1px solid var(--pz-border);
        border-radius: 0.75rem;
        margin-bottom: 1rem;
    }
    .pz-badges {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .pz-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.25rem 0.65rem;
        border-radius: 9999px;
        font-size: 0.76rem;
        font-weight: 600;
        border: 1px solid var(--pz-border);
        background: var(--pz-bg-subtle);
    }
    .pz-badge-green {
        background: var(--pz-accent-soft);
        color: var(--pz-accent);
        border-color: rgba(16, 185, 129, 0.35);
    }
    .pz-badge-warn {
        background: var(--pz-warn-soft);
        color: var(--pz-warn-text);
        border-color: rgba(245, 158, 11, 0.35);
    }
    .pz-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 0.45rem;
        margin-bottom: 1.1rem;
        border-bottom: 1px solid var(--pz-border);
        padding-bottom: 0.7rem;
    }
    .pz-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.55rem 1rem;
        border-radius: 0.55rem;
        font-weight: 600;
        font-size: 0.86rem;
        border: 1px solid transparent;
        background: transparent;
        color: var(--pz-muted);
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .pz-tab-btn:hover {
        color: var(--pz-text);
        background: var(--pz-bg-subtle);
    }
    .pz-tab-btn.active {
        background: var(--pz-accent-soft);
        color: var(--pz-accent);
        border-color: rgba(16, 185, 129, 0.35);
    }
    .pz-subtabs {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin-bottom: 1rem;
    }
    .pz-subtab-btn {
        padding: 0.4rem 0.8rem;
        border-radius: 0.5rem;
        font-size: 0.8rem;
        font-weight: 600;
        border: 1px solid var(--pz-border);
        background: var(--pz-bg-subtle);
        color: var(--pz-muted);
        cursor: pointer;
    }
    .pz-subtab-btn.active {
        background: var(--pz-accent);
        color: #052e16;
        border-color: var(--pz-accent);
    }
    .pz-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        padding: 0.5rem 0.95rem;
        border-radius: 0.5rem;
        font-weight: 600;
        font-size: 0.83rem;
        border: 1px solid var(--pz-border);
        background: var(--pz-bg-subtle);
        color: var(--pz-text);
        cursor: pointer;
        transition: all 0.15s ease;
        white-space: nowrap;
    }
    .pz-btn:hover {
        border-color: var(--pz-muted);
    }
    .pz-btn:disabled {
        opacity: 0.55;
        cursor: not-allowed;
    }
    .pz-btn-primary {
        background: #10b981;
        border-color: #059669;
        color: #042f2e;
    }
    .pz-btn-primary:hover {
        background: #34d399;
        border-color: #10b981;
    }
    .pz-btn-warn {
        background: var(--pz-warn-soft);
        border-color: rgba(245, 158, 11, 0.4);
        color: var(--pz-warn-text);
    }
    .pz-btn-danger {
        background: var(--pz-danger-soft);
        border-color: rgba(239, 68, 68, 0.35);
        color: var(--pz-danger-text);
    }
    .pz-btn-sm {
        padding: 0.28rem 0.6rem;
        font-size: 0.76rem;
    }
    .pz-input, .pz-select, .pz-textarea {
        width: 100%;
        background: var(--pz-bg-input);
        color: var(--pz-text);
        border: 1px solid var(--pz-border);
        border-radius: 0.5rem;
        padding: 0.48rem 0.75rem;
        font-size: 0.85rem;
        outline: none;
    }
    .pz-input:focus, .pz-select:focus, .pz-textarea:focus {
        border-color: var(--pz-accent);
        box-shadow: 0 0 0 2px var(--pz-accent-soft);
    }
    .pz-grid-2 {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(310px, 1fr));
        gap: 0.9rem;
    }
    .pz-grid-3 {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
        gap: 0.85rem;
    }
    .pz-field-box {
        background: var(--pz-bg-subtle);
        border: 1px solid var(--pz-border);
        border-radius: 0.6rem;
        padding: 0.8rem 0.95rem;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 0.45rem;
    }
    .pz-field-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }
    .pz-field-label {
        font-weight: 600;
        font-size: 0.84rem;
    }
    .pz-field-key {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 0.72rem;
        color: var(--pz-muted);
    }
    .pz-help {
        font-size: 0.76rem;
        color: var(--pz-muted);
        line-height: 1.35;
    }
    .pz-mod-row {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.9rem;
        padding: 0.85rem 1rem;
        border: 1px solid var(--pz-border);
        border-radius: 0.65rem;
        background: var(--pz-bg-subtle);
        margin-bottom: 0.6rem;
    }
    .pz-mod-row.disabled {
        opacity: 0.58;
    }
    .pz-mod-thumb {
        width: 68px;
        height: 68px;
        border-radius: 0.5rem;
        object-fit: cover;
        background: #27272a;
        border: 1px solid var(--pz-border);
        flex-shrink: 0;
    }
    .pz-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        padding: 0.2rem 0.58rem;
        border-radius: 0.4rem;
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 0.75rem;
        border: 1px solid var(--pz-border);
        background: var(--pz-bg-card);
        color: var(--pz-muted);
        cursor: pointer;
    }
    .pz-chip.active {
        background: var(--pz-accent-soft);
        border-color: rgba(16, 185, 129, 0.45);
        color: var(--pz-accent);
        font-weight: 600;
    }
    .pz-code-preview {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 0.76rem;
        background: var(--pz-bg-subtle);
        border: 1px solid var(--pz-border);
        border-radius: 0.5rem;
        padding: 0.65rem 0.85rem;
        overflow-x: auto;
        white-space: pre-wrap;
        word-break: break-all;
    }
    .pz-alert {
        padding: 0.85rem 1rem;
        border-radius: 0.65rem;
        margin-bottom: 1rem;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }
    .pz-alert-warn {
        background: var(--pz-warn-soft);
        border: 1px solid rgba(245, 158, 11, 0.4);
        color: var(--pz-warn-text);
    }
</style>

<div class="pz-studio">
    {{-- Barre d'état supérieure --}}
    <div class="pz-header-bar">
        <div class="pz-badges">
            <span class="pz-badge pz-badge-green">☣️ Build 42 Studio</span>
            <span class="pz-badge {{ $isServerRunning ? 'pz-badge-warn' : '' }}">{{ $powerLabel }}</span>
            @if(!empty($detectedGameVersion))
                <span class="pz-badge">🎮 v{{ $detectedGameVersion }}</span>
            @endif
            @if(!$canUpdateFiles)
                <span class="pz-badge pz-badge-warn">🔒 Lecture seule</span>
            @endif
            <span class="pz-badge">📁 /{{ $serverDir }}</span>
            <span class="pz-badge">📝 {{ $profileName }}.ini</span>
            <span class="pz-badge">{{ $activeWorkshopCount }} Workshop · {{ $activeSubmodCount }} Mod ID(s)</span>
            <span class="pz-badge">{{ count($customMapsOrder) }} Map(s) custom</span>
            @if(count($availableProfiles) > 1)
                <select wire:change="switchProfile($event.target.value)" class="pz-select" style="width: auto; padding: 0.2rem 0.6rem; font-size: 0.78rem;">
                    @foreach($availableProfiles as $prof)
                        <option value="{{ $prof }}" @selected($prof === $profileName)>Profil : {{ $prof }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        <div style="display: flex; flex-wrap: wrap; gap: 0.4rem; align-items: center;">
            @if($canControlPower)
                @if($isServerRunning)
                    <button type="button" wire:click="sendServerPower('restart')" wire:loading.attr="disabled" class="pz-btn pz-btn-warn pz-btn-sm">
                        🔄 Restart
                    </button>
                    <button type="button" wire:click="sendServerPower('stop')" wire:loading.attr="disabled" class="pz-btn pz-btn-danger pz-btn-sm">
                        ⏹ Stop
                    </button>
                @else
                    <button type="button" wire:click="sendServerPower('start')" wire:loading.attr="disabled" class="pz-btn pz-btn-primary pz-btn-sm">
                        ▶ Start
                    </button>
                @endif
            @endif
            <button type="button" wire:click="reloadServerEnvironment" wire:loading.attr="disabled" class="pz-btn pz-btn-sm">
                🔄 Recharger
            </button>
        </div>
    </div>

    {{-- Avertissement si le serveur tourne pendant l'édition --}}
    @if($isServerRunning)
        <div class="pz-alert pz-alert-warn">
            <div>
                <strong>⚠️ Serveur actuellement {{ $serverPowerState === 'starting' ? 'en démarrage' : 'en ligne' }} :</strong>
                arrêtez le serveur avant de modifier vos mods ou configs pour éviter que Project Zomboid n'écrase <code>{{ $profileName }}.ini</code> lors de son extinction.
            </div>
            @if($canControlPower)
                <button type="button" wire:click="sendServerPower('stop')" wire:loading.attr="disabled" class="pz-btn pz-btn-danger pz-btn-sm">
                    ⏹ Arrêter le serveur
                </button>
            @endif
        </div>
    @endif

    {{-- Alerte serveur tout neuf (fichiers pas encore générés) --}}
    @if(!$iniExists || !$sandboxExists)
        <div class="pz-alert pz-alert-warn">
            <div>
                <strong>Serveur neuf ou fichiers manquants :</strong>
                @if(!$iniExists) <code>{{ $profileName }}.ini</code> @endif
                @if(!$sandboxExists) <code>{{ $profileName }}_SandboxVars.lua</code> @endif
                n'existent pas encore dans <code>/{{ $serverDir }}</code>. Vous pouvez les générer immédiatement au format Build 42 !
            </div>
            <button type="button" wire:click="initializeFreshBuild42Configs" class="pz-btn pz-btn-primary">
                ✨ Générer les fichiers Build 42 propres
            </button>
        </div>
    @endif

    {{-- Navigation par onglets principaux --}}
    <div class="pz-tabs">
        <button type="button" wire:click="$set('activeTab', 'mods')" class="pz-tab-btn {{ $activeTab === 'mods' ? 'active' : '' }}">
            🧩 Mods & Steam Workshop
        </button>
        <button type="button" wire:click="$set('activeTab', 'maps')" class="pz-tab-btn {{ $activeTab === 'maps' ? 'active' : '' }}">
            🗺️ Cartes & Villes de Spawn ({{ count($spawnRegions) }})
        </button>
        <button type="button" wire:click="$set('activeTab', 'ini')" class="pz-tab-btn {{ $activeTab === 'ini' ? 'active' : '' }}">
            ⚙️ Configuration Serveur (.ini)
        </button>
        <button type="button" wire:click="$set('activeTab', 'sandbox')" class="pz-tab-btn {{ $activeTab === 'sandbox' ? 'active' : '' }}">
            🧟 Sandbox Build 42 (.lua)
        </button>
        <button type="button" wire:click="$set('activeTab', 'tools')" class="pz-tab-btn {{ $activeTab === 'tools' ? 'active' : '' }}">
            🩺 Outils, Diagnostic & Modpack
        </button>
        <button type="button" wire:click="$set('activeTab', 'raw')" class="pz-tab-btn {{ $activeTab === 'raw' ? 'active' : '' }}">
            🛠️ Fichiers Bruts & Chemins
        </button>
    </div>

    {{-- =================================================================== --}}
    {{-- ONGLET 1 : MODS & STEAM WORKSHOP                                    --}}
    {{-- =================================================================== --}}
    @if($activeTab === 'mods')
        {{-- Alerte Mods Fantômes / Supprimés de Steam (0 MB / Non abonné) --}}
        @if(!empty($suspectedGhosts))
            <div class="pz-alert" style="background: var(--pz-danger-soft); border: 1px solid rgba(239, 68, 68, 0.45); color: var(--pz-danger-text);">
                <div>
                    <strong>👻 {{ count($suspectedGhosts) }} mod(s) fantôme(s) ou supprimé(s) du Workshop détecté(s) (« Taille 0 MB — Non abonné ») :</strong>
                    {{ implode(', ', array_map(fn ($g) => '#' . $g['workshop_id'] . ' (' . $g['reason'] . ')', $suspectedGhosts)) }}.
                    Ces IDs morts empêchent les joueurs de se connecter au serveur !
                </div>
                <button type="button" wire:click="purgeGhostOrBrokenMods" wire:loading.attr="disabled" wire:target="purgeGhostOrBrokenMods" class="pz-btn pz-btn-danger">
                    <span wire:loading.remove wire:target="purgeGhostOrBrokenMods">🧹 Purger ces mods fantômes en 1 clic</span>
                    <span wire:loading wire:target="purgeGhostOrBrokenMods">⏳ Nettoyage Steam...</span>
                </button>
            </div>
        @endif

        {{-- Alerte dépendances manquantes --}}
        @if(!empty($missingDepIds))
            <div class="pz-alert pz-alert-warn">
                <div>
                    <strong>⚠️ {{ count($missingDepIds) }} dépendance(s) Steam Workshop manquante(s) :</strong>
                    Certains de vos mods réclament d'autres mods/frameworks ({{ implode(', ', $missingDepIds) }}) pour fonctionner en Build 42.
                </div>
                <button type="button" wire:click="installMissingDependencies" wire:loading.attr="disabled" class="pz-btn pz-btn-primary">
                    📦 Ajouter toutes les dépendances en 1 clic
                </button>
            </div>
        @endif

        {{-- Alerte dépendances internes require= manquantes --}}
        @if(!empty($missingReqModIds))
            <div class="pz-alert pz-alert-warn">
                <div>
                    <strong>⚠️ {{ count($missingReqModIds) }} prérequis <code>require=</code> manquant(s) dans <code>Mods=</code> :</strong>
                    {{ implode(', ', array_map(fn ($r) => $r['requires'] . ' (requis par ' . $r['mod'] . ')', array_slice($missingReqModIds, 0, 8))) }}
                    @if(count($missingReqModIds) > 8) … @endif
                </div>
            </div>
        @endif

        {{-- Alerte mods potentiellement Build 41 (sans dossier 42/ sur le disque) --}}
        @if(!empty($legacyB41Mods))
            <div class="pz-alert pz-alert-warn">
                <div>
                    <strong>⚠️ {{ count($legacyB41Mods) }} mod(s) potentiellement incompatibles Build 42 :</strong>
                    aucun dossier <code>42/</code> ni <code>versionMin=42</code> détecté sur disque pour :
                    {{ implode(', ', array_map(fn ($l) => $l['title'] . ' (#' . $l['workshop_id'] . ')', array_slice($legacyB41Mods, 0, 6))) }}
                    @if(count($legacyB41Mods) > 6) … @endif
                </div>
            </div>
        @endif

        <div class="pz-grid-2">
            {{-- Bloc A : Ajout rapide par Lien / ID / Collection Steam --}}
            <div class="pz-card">
                <div style="font-weight: 700; font-size: 0.98rem; margin-bottom: 0.3rem;">
                    ➕ Ajout express (Lien Mod, Liste d'IDs ou Collection Steam entière)
                </div>
                <p class="pz-help" style="margin-bottom: 0.7rem;">
                    Collez un ou plusieurs liens Steam Workshop — ou même le lien d'une <strong>Collection Steam complète</strong> : les <code>Workshop ID</code>, <code>Mod ID</code> et <code>Map Folder</code> sont extraits automatiquement !
                </p>
                <form wire:submit.prevent="addModsFromInput" style="display: flex; gap: 0.5rem;">
                    <input
                        type="text"
                        wire:model="quickAddInput"
                        placeholder="https://steamcommunity.com/sharedfiles/filedetails/?id=..."
                        class="pz-input"
                    />
                    <button type="submit" wire:loading.attr="disabled" wire:target="addModsFromInput" class="pz-btn pz-btn-primary">
                        <span wire:loading.remove wire:target="addModsFromInput">Importer</span>
                        <span wire:loading wire:target="addModsFromInput">⏳ Import...</span>
                    </button>
                </form>
            </div>

            {{-- Bloc B : Recherche directe sur le Steam Workshop --}}
            <div class="pz-card">
                <div style="font-weight: 700; font-size: 0.98rem; margin-bottom: 0.3rem;">
                    🔎 Explorateur Steam Workshop intégré (sans clé API)
                </div>
                <p class="pz-help" style="margin-bottom: 0.7rem;">
                    Cherchez un mod Project Zomboid ou parcourez les tendances Build 42 de la semaine sans quitter Pelican.
                </p>
                <form wire:submit.prevent="searchSteamWorkshop" style="display: flex; flex-wrap: wrap; gap: 0.45rem; align-items: center;">
                    <input
                        type="text"
                        wire:model="workshopSearchQuery"
                        placeholder="Ex: Common Sense, KI5, RV Interior (ou vide pour le Top B42)..."
                        class="pz-input"
                        style="flex: 1; min-width: 170px;"
                    />
                    <select wire:model="workshopSearchSort" class="pz-select" style="width: auto;">
                        <option value="trend">🔥 Tendances 7j</option>
                        <option value="mostsubscribed">⭐ Plus abonnés</option>
                        <option value="lastupdated">🕒 Mis à jour</option>
                    </select>
                    <label style="display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.8rem; cursor: pointer;">
                        <input type="checkbox" wire:model="workshopOnlyBuild42" />
                        Tag B42
                    </label>
                    <button type="submit" wire:loading.attr="disabled" wire:target="searchSteamWorkshop" class="pz-btn pz-btn-primary">
                        <span wire:loading.remove wire:target="searchSteamWorkshop">🔎 Chercher</span>
                        <span wire:loading wire:target="searchSteamWorkshop">⏳ Steam...</span>
                    </button>
                </form>
            </div>
        </div>

        {{-- Résultats de l'explorateur Steam Workshop --}}
        @if($workshopSearchError)
            <div class="pz-alert pz-alert-warn">{{ $workshopSearchError }}</div>
        @endif

        @if(!empty($workshopSearchResults))
            <div class="pz-card">
                <div class="pz-field-row" style="margin-bottom: 0.85rem;">
                    <strong>Résultats Steam Workshop ({{ count($workshopSearchResults) }})</strong>
                    <button type="button" wire:click="clearWorkshopSearch" class="pz-btn pz-btn-sm">Fermer les résultats</button>
                </div>
                <div class="pz-grid-3">
                    @foreach($workshopSearchResults as $res)
                        @php
                            $rWid = (string) ($res['workshop_id'] ?? '');
                            $alreadyAdded = isset($installedWidSet[$rWid]);
                        @endphp
                        <div class="pz-field-box" style="gap: 0.6rem;">
                            <div style="display: flex; gap: 0.7rem; align-items: flex-start;">
                                @if(!empty($res['preview_url']))
                                    <img src="{{ $res['preview_url'] }}" alt="" class="pz-mod-thumb" style="width: 56px; height: 56px;" loading="lazy" />
                                @endif
                                <div style="min-width: 0; flex: 1;">
                                    <div style="font-weight: 700; font-size: 0.85rem; line-height: 1.25; margin-bottom: 0.25rem;">
                                        <a href="{{ $res['workshop_url'] }}" target="_blank" rel="noopener" style="text-decoration: underline;">
                                            {{ $res['title'] }}
                                        </a>
                                    </div>
                                    <div class="pz-field-key">#{{ $rWid }}</div>
                                    @if(!empty($res['is_b42_tagged']))
                                        <span class="pz-badge pz-badge-green" style="margin-top: 0.25rem; padding: 0.1rem 0.45rem; font-size: 0.68rem;">Build 42</span>
                                    @endif
                                </div>
                            </div>

                            @if(!empty($res['detected_mod_ids']))
                                <div class="pz-help">
                                    Mod ID : <code>{{ implode(', ', array_slice($res['detected_mod_ids'], 0, 3)) }}</code>
                                </div>
                            @endif

                            <div style="display: flex; justify-content: flex-end;">
                                @if($alreadyAdded)
                                    <span class="pz-badge pz-badge-green">✓ Déjà dans la liste</span>
                                @else
                                    <button type="button" wire:click="addModFromSearchResult('{{ $rWid }}')" wire:loading.attr="disabled" class="pz-btn pz-btn-primary pz-btn-sm">
                                        + Ajouter au serveur
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @elseif($hasSearchedWorkshop && !$workshopSearchError)
            <div class="pz-card" style="text-align: center; color: var(--pz-muted);">
                Aucun mod trouvé sur Steam Workshop pour <strong>« {{ $workshopSearchQuery }} »</strong>. Essayez un autre mot-clé ou décochez « Tag B42 ».
            </div>
        @endif

        {{-- Intégration 1-Clic : Agent Java ZombieBuddy (3619862853) --}}
        @php
            $zbActive = (bool) ($zombieBuddyStatus['agent_active'] ?? false);
            $zbInList = isset($installedWidSet['3619862853']);
            $zbJarReady = !empty($zombieBuddyStatus['workshop_jar_path']) || !empty($zombieBuddyStatus['root_jar_exists']);
        @endphp
        <div class="pz-card" style="border-color: {{ $zbActive ? 'rgba(16, 185, 129, 0.45)' : 'var(--pz-border)' }};">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.85rem;">
                <div style="flex: 1; min-width: 260px;">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; margin-bottom: 0.3rem;">
                        <span style="font-weight: 700; font-size: 0.95rem;">🧬 Framework Java Agent — ZombieBuddy (<code>#3619862853</code>)</span>
                        @if($zbActive)
                            <span class="pz-badge pz-badge-green">🟢 -javaagent Actif sur le serveur</span>
                        @elseif($zbInList && !$zbJarReady)
                            <span class="pz-badge pz-badge-warn">🟡 Étape 1/2 : dans le .ini — démarrez 1 fois le serveur puis recliquez pour activer -javaagent</span>
                        @elseif($zbJarReady)
                            <span class="pz-badge pz-badge-warn">🟡 ZombieBuddy.jar détecté — prêt à injecter -javaagent</span>
                        @else
                            <span class="pz-badge">⚪ Non installé</span>
                        @endif
                    </div>
                    <div class="pz-help">
                        Configure en 1 clic <code>WorkshopItems=3619862853</code> + <code>Mods=\ZombieBuddy</code> en <strong>#1</strong>, passe <code>DoLuaChecksum=false</code>, copie <code>ZombieBuddy.jar</code> et injecte <code>-javaagent</code> dans <code>ProjectZomboid64.json</code> sans bloquer la console dédiée.
                        @if($zbActive && !empty($zombieBuddyStatus['current_vm_arg']))
                            <br />JVM actuel : <code>{{ $zombieBuddyStatus['current_vm_arg'] }}</code>
                        @endif
                    </div>
                </div>

                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.45rem;">
                    <select wire:model="zombieBuddyPolicy" class="pz-select" style="width: auto; font-size: 0.8rem;" title="Politique de sécurité ZombieBuddy sur serveur sans interface graphique">
                        <option value="allow-all">Policy : allow-all (Recommandé serveur dédié)</option>
                        <option value="deny-new">Policy : deny-new (Strict)</option>
                        <option value="prompt">Policy : prompt (Console)</option>
                    </select>

                    <button type="button" wire:click="setupZombieBuddyOneClick" wire:loading.attr="disabled" wire:target="setupZombieBuddyOneClick" class="pz-btn pz-btn-primary">
                        <span wire:loading.remove wire:target="setupZombieBuddyOneClick">
                            ⚡ {{ $zbActive ? 'Mettre à jour ZombieBuddy' : ($zbInList && !$zbJarReady ? 'Finaliser -javaagent (Étape 2/2)' : 'Installer & Activer ZombieBuddy (1-Clic)') }}
                        </span>
                        <span wire:loading wire:target="setupZombieBuddyOneClick">⏳ Configuration...</span>
                    </button>

                    @if($zbActive)
                        <button type="button" wire:click="disableZombieBuddyOneClick" wire:loading.attr="disabled" class="pz-btn pz-btn-danger pz-btn-sm">
                            Désactiver -javaagent
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- Liste des Mods du serveur & Ordre de chargement --}}
        <div class="pz-card">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.9rem;">
                <div>
                    <div style="font-weight: 700; font-size: 1rem;">
                        📦 Mods configurés & Ordre de chargement ({{ count($managedMods) }})
                    </div>
                    <div class="pz-help">
                        Activez/désactivez les sous-mods en un clic, réordonnez-les, puis cliquez sur <strong>Enregistrer les Mods</strong>.
                    </div>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 0.45rem; align-items: center;">
                    <label class="pz-badge" style="cursor: pointer;" title="En Build 42, chaque Mod ID dans Mods= doit être précédé d'un antislash (\modId)">
                        <input type="checkbox" wire:model.live="useBuild42Backslash" />
                        Syntaxe B42 (<code>\ModID</code>)
                    </label>
                    <label class="pz-badge" style="cursor: pointer;" title="Affichage condensé sur une ligne pour gérer rapidement 50 à 150+ mods">
                        <input type="checkbox" wire:model.live="compactModsView" />
                        📋 Vue compacte
                    </label>
                    <button type="button" wire:click="scanDiskForModInfos" wire:loading.attr="disabled" class="pz-btn pz-btn-sm" title="Lit directement les fichiers 42/mod.info et common/mod.info téléchargés sur le serveur">
                        🔍 Scanner les mod.info serveur
                    </button>
                    <button type="button" wire:click="refreshSteamMetadata" wire:loading.attr="disabled" class="pz-btn pz-btn-sm">
                        ☁️ Actualiser Steam
                    </button>
                    <button type="button" wire:click="purgeGhostOrBrokenMods" wire:loading.attr="disabled" wire:target="purgeGhostOrBrokenMods" class="pz-btn pz-btn-warn pz-btn-sm" title="Vérifie en direct tous vos Workshop IDs sur Steam et retire tout mod supprimé, privé ou vide (0 MB / Non abonné)">
                        <span wire:loading.remove wire:target="purgeGhostOrBrokenMods">🧹 Purger mods 0 MB</span>
                        <span wire:loading wire:target="purgeGhostOrBrokenMods">⏳ Vérif Steam...</span>
                    </button>
                    <button type="button" wire:click="autoSortLoadOrder" class="pz-btn pz-btn-sm" title="Place les frameworks (tsarslib, ModOptions…) et prérequis en premier">
                        ⚡ Tri auto Load Order
                    </button>
                    <button type="button" wire:click="saveModsToIni" wire:loading.attr="disabled" class="pz-btn pz-btn-primary">
                        💾 Enregistrer les Mods dans {{ $profileName }}.ini
                    </button>
                </div>
            </div>

            @if(count($managedMods) > 4)
                <div style="margin-bottom: 0.8rem;">
                    <input
                        type="text"
                        wire:model.live.debounce.200ms="modFilterQuery"
                        placeholder="Filtrer vos mods installés par nom, Mod ID ou Workshop ID..."
                        class="pz-input"
                    />
                </div>
            @endif

            @forelse($managedMods as $index => $mod)
                @php
                    $wid = (string) ($mod['workshop_id'] ?? '');
                    $isEnabled = (bool) ($mod['enabled'] ?? true);
                    $modIds = $mod['mod_ids'] ?? [];
                    $enabledModIds = $mod['enabled_mod_ids'] ?? [];
                    $mapFolders = $mod['map_folders'] ?? [];
                    $submodNames = $mod['submod_names'] ?? [];

                    if ($modFilterQuery !== '') {
                        $needle = strtolower(trim($modFilterQuery));
                        $hay = strtolower(($mod['title'] ?? '') . ' ' . $wid . ' ' . implode(' ', $modIds));
                        if (!str_contains($hay, $needle)) {
                            continue;
                        }
                    }
                @endphp

                <div class="pz-mod-row {{ !$isEnabled ? 'disabled' : '' }}" wire:key="managed-mod-{{ $wid }}" style="{{ $compactModsView ? 'padding: 0.45rem 0.75rem; margin-bottom: 0.35rem; align-items: center;' : '' }}">
                    <div style="display: flex; gap: {{ $compactModsView ? '0.5rem' : '0.85rem' }}; flex: 1; min-width: 240px; align-items: {{ $compactModsView ? 'center' : 'flex-start' }};">
                        @if(!$compactModsView)
                            @if(!empty($mod['preview_url']))
                                <img src="{{ $mod['preview_url'] }}" alt="" class="pz-mod-thumb" loading="lazy" />
                            @else
                                <div class="pz-mod-thumb" style="display: flex; align-items: center; justify-content: center; font-weight: 700; color: #a1a1aa;">
                                    PZ
                                </div>
                            @endif
                        @endif

                        <div style="flex: 1; min-width: 0;">
                            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem; margin-bottom: {{ $compactModsView ? '0.15rem' : '0.3rem' }};">
                                <span class="pz-field-key">#{{ $index + 1 }}</span>
                                <a href="https://steamcommunity.com/sharedfiles/filedetails/?id={{ $wid }}" target="_blank" rel="noopener" style="font-weight: 700; font-size: {{ $compactModsView ? '0.84rem' : '0.93rem' }}; text-decoration: underline;">
                                    {{ $mod['title'] ?? "Workshop #{$wid}" }}
                                </a>
                                <span class="pz-field-key">({{ $wid }})</span>

                                @if(!empty($mod['is_b42_tagged']))
                                    <span class="pz-badge pz-badge-green" style="padding: 0.06rem 0.4rem; font-size: 0.68rem;">B42</span>
                                @endif
                                @if(!empty($mod['installed_on_disk']))
                                    <span class="pz-badge" style="padding: 0.06rem 0.4rem; font-size: 0.68rem;" title="mod.info vérifié sur le disque Wings">✓ Sur disque</span>
                                @endif
                                @if(!empty($mod['installed_on_disk']) && array_key_exists('has_b42_structure', $mod) && $mod['has_b42_structure'] === false)
                                    <span class="pz-badge pz-badge-warn" style="padding: 0.06rem 0.45rem; font-size: 0.68rem;" title="Aucun dossier 42/ ni versionMin=42 trouvé sur le disque — vérifiez la compatibilité Build 42">
                                        ⚠️ Pas de dossier 42/
                                    </span>
                                @endif
                                @if(!empty($mod['is_broken']))
                                    <span class="pz-badge" style="background: var(--pz-danger-soft); color: var(--pz-danger-text); border-color: rgba(239,68,68,0.45); padding: 0.08rem 0.5rem; font-size: 0.7rem;">
                                        👻 {{ $mod['broken_reason'] ?? 'Supprimé / 0 MB (bloque la connexion)' }}
                                    </span>
                                @endif
                            </div>

                            {{-- Chips de sélection des sous-mods (Mod IDs) --}}
                            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem; margin-top: {{ $compactModsView ? '0.15rem' : '0.35rem' }};">
                                @if(!$compactModsView)
                                    <span class="pz-help" style="margin-right: 0.2rem;">Mod ID(s) :</span>
                                @endif
                                @forelse($modIds as $subId)
                                    @php
                                        $subActive = in_array($subId, $enabledModIds, true);
                                        $displayId = $useBuild42Backslash ? ('\\' . $subId) : $subId;
                                        $subLabel = $submodNames[$subId] ?? '';
                                    @endphp
                                    <button
                                        type="button"
                                        wire:click="toggleSubmodId(@js($wid), @js($subId))"
                                        class="pz-chip {{ $subActive ? 'active' : '' }}"
                                        title="{{ $subLabel !== '' ? $subLabel . ' — ' : '' }}Cliquer pour activer/désactiver ce sous-mod"
                                    >
                                        {{ $subActive ? '✓' : '○' }} {{ $displayId }}
                                    </button>
                                @empty
                                    <span class="pz-badge pz-badge-warn">
                                        ⚠️ Mod ID non détecté
                                    </span>
                                @endforelse

                                @if(!$compactModsView)
                                    {{-- Mini champ d'ajout manuel d'un Mod ID si nécessaire --}}
                                    <span style="display: inline-flex; gap: 0.25rem; align-items: center;">
                                        <input
                                            type="text"
                                            wire:model="manualModIdInputs.{{ $wid }}"
                                            wire:keydown.enter="addManualModIdToWorkshopItem('{{ $wid }}')"
                                            placeholder="+ Mod ID..."
                                            class="pz-input"
                                            style="width: 120px; padding: 0.18rem 0.45rem; font-size: 0.75rem;"
                                        />
                                        <button type="button" wire:click="addManualModIdToWorkshopItem('{{ $wid }}')" class="pz-btn pz-btn-sm" style="padding: 0.18rem 0.45rem;">+</button>
                                    </span>
                                @endif
                            </div>

                            @if(!$compactModsView && !empty($mapFolders))
                                <div class="pz-help" style="margin-top: 0.35rem;">
                                    🗺️ Carte(s) détectée(s) : <code>{{ implode(' ; ', $mapFolders) }}</code>
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- Contrôles d'ordre et activation --}}
                    <div style="display: flex; align-items: center; gap: 0.3rem;">
                        <span style="display: inline-flex; align-items: center; gap: 0.2rem;" title="Saisir le numéro de position cible puis valider">
                            <input
                                type="number"
                                min="1"
                                max="{{ count($managedMods) }}"
                                wire:model="modMovePositions.{{ $wid }}"
                                wire:keydown.enter="moveModToPosition('{{ $wid }}')"
                                placeholder="#{{ $index + 1 }}"
                                class="pz-input"
                                style="width: 56px; padding: 0.22rem 0.35rem; font-size: 0.74rem; text-align: center;"
                            />
                            <button type="button" wire:click="moveModToPosition('{{ $wid }}')" class="pz-btn pz-btn-sm" style="padding: 0.22rem 0.42rem;" title="Aller à cette position">↵</button>
                        </span>
                        <button type="button" wire:click="toggleModEnabled('{{ $wid }}')" class="pz-btn pz-btn-sm {{ $isEnabled ? 'pz-btn-primary' : '' }}">
                            {{ $isEnabled ? 'Actif' : 'Off' }}
                        </button>
                        <button type="button" wire:click="moveMod('{{ $wid }}', 'top')" class="pz-btn pz-btn-sm" title="Placer tout en haut (framework)">⤒</button>
                        <button type="button" wire:click="moveMod('{{ $wid }}', 'up')" class="pz-btn pz-btn-sm" title="Monter">↑</button>
                        <button type="button" wire:click="moveMod('{{ $wid }}', 'down')" class="pz-btn pz-btn-sm" title="Descendre">↓</button>
                        <button type="button" wire:click="removeMod('{{ $wid }}')" class="pz-btn pz-btn-danger pz-btn-sm" title="Retirer">✕</button>
                    </div>
                </div>
            @empty
                <div style="text-align: center; padding: 2rem 1rem; color: var(--pz-muted);">
                    Aucun mod Steam Workshop configuré pour le moment. Collez un lien ou utilisez la recherche ci-dessus !
                </div>
            @endforelse

            {{-- Mods locaux / sans Workshop ID --}}
            <div style="margin-top: 1rem; padding-top: 0.85rem; border-top: 1px solid var(--pz-border);">
                <div class="pz-field-row" style="flex-wrap: wrap;">
                    <div>
                        <span style="font-weight: 600; font-size: 0.84rem;">Mods locaux / Mod IDs indépendants (hors Steam Workshop)</span>
                        <div class="pz-help">Pour activer un mod déposé manuellement par SFTP dans <code>Zomboid/mods/</code>.</div>
                    </div>
                    <div style="display: flex; gap: 0.4rem;">
                        <input
                            type="text"
                            wire:model="newStandaloneModId"
                            wire:keydown.enter="addStandaloneModId"
                            placeholder="NomDuModId"
                            class="pz-input"
                            style="width: 190px;"
                        />
                        <button type="button" wire:click="addStandaloneModId" class="pz-btn pz-btn-sm">+ Ajouter</button>
                    </div>
                </div>
                @if(!empty($standaloneModIds))
                    <div style="display: flex; flex-wrap: wrap; gap: 0.4rem; margin-top: 0.55rem;">
                        @foreach($standaloneModIds as $sId)
                            <span class="pz-chip active">
                                {{ $useBuild42Backslash ? ('\\' . $sId) : $sId }}
                                <button type="button" wire:click="removeStandaloneModId(@js($sId))" style="margin-left: 0.3rem; color: var(--pz-danger-text);">✕</button>
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Aperçu en direct des 3 lignes générées --}}
        <div class="pz-card">
            <div style="font-weight: 700; margin-bottom: 0.5rem;">👁️ Aperçu exact des lignes générées pour <code>{{ $profileName }}.ini</code></div>
            <div class="pz-code-preview">WorkshopItems={{ $compiledPreview['WorkshopItems'] }}
Mods={{ $compiledPreview['Mods'] }}
Map={{ $compiledPreview['Map'] }}</div>
        </div>
    @endif

    {{-- =================================================================== --}}
    {{-- ONGLET 2 : CARTES (Map=) & VILLES DE SPAWN (spawnregions.lua)       --}}
    {{-- =================================================================== --}}
    @if($activeTab === 'maps')
        <div class="pz-card" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
            <div>
                <div style="font-weight: 700; font-size: 1rem;">🗺️ Ordre de chargement des Cartes & Points d'apparition Build 42</div>
                <div class="pz-help">
                    Dans Project Zomboid, les cartes moddées doivent toujours être placées <strong>avant</strong> <code>Muldraugh, KY</code>, qui est verrouillée automatiquement en dernière position.
                </div>
            </div>
            <button type="button" wire:click="saveMapsAndSpawnRegions" wire:loading.attr="disabled" class="pz-btn pz-btn-primary">
                💾 Enregistrer Map= et {{ $profileName }}_spawnregions.lua
            </button>
        </div>

        <div class="pz-grid-2">
            {{-- Colonne Gauche : Ordre de Map= --}}
            <div class="pz-card">
                <div style="font-weight: 700; margin-bottom: 0.6rem;">1. Priorité des cartes (<code>Map=</code>)</div>
                <div style="display: flex; gap: 0.45rem; margin-bottom: 0.8rem;">
                    <input
                        type="text"
                        wire:model="newCustomMapFolder"
                        wire:keydown.enter="addCustomMapManual"
                        placeholder="Nom exact du dossier dans media/maps/..."
                        class="pz-input"
                    />
                    <button type="button" wire:click="addCustomMapManual" class="pz-btn">+ Ajouter</button>
                </div>

                @foreach($customMapsOrder as $idx => $mapName)
                    @php
                        $hasSpawnActive = in_array(strtolower($mapName), $activeSpawnNamesLower, true);
                    @endphp
                    <div class="pz-field-box" style="margin-bottom: 0.5rem;">
                        <div class="pz-field-row">
                            <div>
                                <span class="pz-field-key">#{{ $idx + 1 }}</span>
                                <strong style="margin-left: 0.35rem;">{{ $mapName }}</strong>
                            </div>
                            <div style="display: flex; gap: 0.3rem;">
                                <button
                                    type="button"
                                    wire:click="toggleSpawnRegionForMap(@js($mapName))"
                                    class="pz-btn pz-btn-sm {{ $hasSpawnActive ? 'pz-btn-primary' : '' }}"
                                    title="Autoriser les joueurs à choisir cette ville au spawn"
                                >
                                    {{ $hasSpawnActive ? '✓ Spawn actif' : '+ Spawn' }}
                                </button>
                                <button type="button" wire:click="moveCustomMap({{ $idx }}, 'up')" class="pz-btn pz-btn-sm">↑</button>
                                <button type="button" wire:click="moveCustomMap({{ $idx }}, 'down')" class="pz-btn pz-btn-sm">↓</button>
                                <button type="button" wire:click="removeCustomMap({{ $idx }})" class="pz-btn pz-btn-danger pz-btn-sm">✕</button>
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="pz-field-box" style="border-style: dashed; opacity: 0.85;">
                    <div class="pz-field-row">
                        <div>
                            <span class="pz-badge pz-badge-green">Verrouillé en dernier</span>
                            <strong style="margin-left: 0.4rem;">{{ \Segners\ZomboidManager\Support\IniConfigParser::VANILLA_BASE_MAP }}</strong>
                        </div>
                        <span class="pz-help">Carte de base Knox Country</span>
                    </div>
                </div>
            </div>

            {{-- Colonne Droite : Villes d'apparition (<profile>_spawnregions.lua) --}}
            <div class="pz-card">
                <div style="font-weight: 700; margin-bottom: 0.4rem;">2. Villes de Spawn (<code>{{ $profileName }}_spawnregions.lua</code>)</div>
                <div class="pz-help" style="margin-bottom: 0.75rem;">
                    Activez ou désactivez en un clic les villes officielles Build 42 (dont la nouvelle ville <strong>Echo Creek, KY</strong>) :
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 0.4rem; margin-bottom: 0.9rem;">
                    @foreach($vanillaSpawns as $vSpawn)
                        @php
                            $vActive = in_array(strtolower($vSpawn['name']), $activeSpawnNamesLower, true);
                        @endphp
                        <button
                            type="button"
                            wire:click="toggleSpawnRegionForMap(@js($vSpawn['name']))"
                            class="pz-chip {{ $vActive ? 'active' : '' }}"
                        >
                            {{ $vActive ? '✓' : '+' }} {{ $vSpawn['name'] }}
                        </button>
                    @endforeach
                </div>

                @foreach($spawnRegions as $sIdx => $region)
                    <div class="pz-field-box" style="margin-bottom: 0.45rem;">
                        <div class="pz-field-row">
                            <div style="min-width: 0;">
                                <strong>{{ $region['name'] }}</strong>
                                <div class="pz-field-key">{{ $region['file'] ?? $region['serverfile'] ?? '' }}</div>
                            </div>
                            <button type="button" wire:click="removeSpawnRegion({{ $sIdx }})" class="pz-btn pz-btn-danger pz-btn-sm">✕</button>
                        </div>
                    </div>
                @endforeach

                <div style="margin-top: 0.85rem; padding-top: 0.75rem; border-top: 1px solid var(--pz-border);">
                    <div class="pz-help" style="margin-bottom: 0.4rem;">Ajouter une région d'apparition personnalisée :</div>
                    <div style="display: flex; flex-wrap: wrap; gap: 0.4rem;">
                        <input type="text" wire:model="newSpawnRegionName" placeholder="Nom affiché (ex: Raven Creek)" class="pz-input" style="flex: 1;" />
                        <input type="text" wire:model="newSpawnRegionFile" placeholder="media/maps/RavenCreek/spawnpoints.lua" class="pz-input" style="flex: 1;" />
                        <button type="button" wire:click="addCustomSpawnRegion" class="pz-btn">+ Ajouter</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- =================================================================== --}}
    {{-- ONGLET 3 : ÉDITEUR VISUEL <server>.ini                              --}}
    {{-- =================================================================== --}}
    @if($activeTab === 'ini')
        <div class="pz-card">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.85rem;">
                <div style="flex: 1; min-width: 240px;">
                    <input
                        type="text"
                        wire:model.live.debounce.200ms="iniSearchQuery"
                        placeholder="🔎 Rechercher un paramètre dans {{ $profileName }}.ini (ex: checksum, pvp, safehouse, vitesse, anticheat...)"
                        class="pz-input"
                    />
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 0.45rem;">
                    <button type="button" wire:click="applyModFriendlyAntiCheat" class="pz-btn pz-btn-warn" title="Désactive DoLuaChecksum et règle l'Anti-Cheat B42 sur Log pour éviter d'expulser les joueurs moddés">
                        🛡️ Profil Anti-Cheat spécial Mods B42
                    </button>
                    <button type="button" wire:click="restoreIniBackup" class="pz-btn">
                        ↩️ Restaurer .bak
                    </button>
                    <button type="button" wire:click="saveIniSettings" wire:loading.attr="disabled" class="pz-btn pz-btn-primary">
                        💾 Enregistrer {{ $profileName }}.ini
                    </button>
                </div>
            </div>

            @if(trim($iniSearchQuery) === '')
                <div class="pz-subtabs">
                    @foreach($iniCategories as $catKey => $catDef)
                        <button
                            type="button"
                            wire:click="$set('activeIniCategory', '{{ $catKey }}')"
                            class="pz-subtab-btn {{ $activeIniCategory === $catKey ? 'active' : '' }}"
                        >
                            {{ $catDef['title'] }}
                        </button>
                    @endforeach
                    @if(!empty($uncataloguedIni))
                        <button
                            type="button"
                            wire:click="$set('activeIniCategory', '_extra')"
                            class="pz-subtab-btn {{ $activeIniCategory === '_extra' ? 'active' : '' }}"
                        >
                            Autres options ({{ count($uncataloguedIni) }})
                        </button>
                    @endif
                </div>
            @endif

            @php
                $iniNeedle = strtolower(trim($iniSearchQuery));
            @endphp

            @foreach($iniCategories as $catKey => $catDef)
                @if($iniNeedle === '' && $activeIniCategory !== $catKey)
                    @continue
                @endif

                @php
                    $visibleFields = [];
                    foreach ($catDef['fields'] as $fKey => $fDef) {
                        if ($iniNeedle !== '') {
                            $hay = strtolower($fKey . ' ' . $fDef['label'] . ' ' . ($fDef['help'] ?? '') . ' ' . ($iniComments[$fKey] ?? ''));
                            if (!str_contains($hay, $iniNeedle)) {
                                continue;
                            }
                        }
                        $visibleFields[$fKey] = $fDef;
                    }
                @endphp

                @if(!empty($visibleFields))
                    <div style="margin-bottom: 1.1rem;">
                        <div style="font-weight: 700; font-size: 0.96rem; margin-bottom: 0.2rem;">{{ $catDef['title'] }}</div>
                        <div class="pz-help" style="margin-bottom: 0.75rem;">{{ $catDef['description'] }}</div>

                        <div class="pz-grid-2">
                            @foreach($visibleFields as $fKey => $fDef)
                                <div class="pz-field-box" wire:key="ini-field-{{ $fKey }}">
                                    <div class="pz-field-row">
                                        <div>
                                            <div class="pz-field-label">{{ $fDef['label'] }}</div>
                                            <div class="pz-field-key">{{ $fKey }}</div>
                                        </div>

                                        @if($fDef['type'] === 'bool')
                                            <input type="checkbox" wire:model="iniValues.{{ $fKey }}" style="width: 1.15rem; height: 1.15rem; accent-color: #10b981; cursor: pointer;" />
                                        @endif
                                    </div>

                                    @if($fDef['type'] === 'select')
                                        <select wire:model="iniValues.{{ $fKey }}" class="pz-select">
                                            @foreach(($fDef['options'] ?? []) as $optVal => $optLabel)
                                                <option value="{{ $optVal }}">{{ $optLabel }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($fDef['type'] === 'int' || $fDef['type'] === 'float')
                                        <input
                                            type="number"
                                            wire:model="iniValues.{{ $fKey }}"
                                            @if(isset($fDef['min'])) min="{{ $fDef['min'] }}" @endif
                                            @if(isset($fDef['max'])) max="{{ $fDef['max'] }}" @endif
                                            step="{{ $fDef['step'] ?? ($fDef['type'] === 'float' ? '0.1' : '1') }}"
                                            class="pz-input"
                                        />
                                    @elseif($fDef['type'] !== 'bool')
                                        <input type="text" wire:model="iniValues.{{ $fKey }}" class="pz-input" />
                                    @endif

                                    @if(!empty($fDef['help']))
                                        <div class="pz-help">{{ $fDef['help'] }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach

            {{-- Clés additionnelles du .ini non répertoriées --}}
            @if(!empty($uncataloguedIni) && ($iniNeedle !== '' || $activeIniCategory === '_extra'))
                <div>
                    <div style="font-weight: 700; font-size: 0.96rem; margin-bottom: 0.25rem;">Autres clés détectées dans {{ $profileName }}.ini</div>
                    <div class="pz-help" style="margin-bottom: 0.75rem;">Toutes les options supplémentaires présentes dans votre fichier sont préservées et modifiables ici.</div>
                    <div class="pz-grid-2">
                        @foreach($uncataloguedIni as $uKey => $uVal)
                            @php
                                if ($iniNeedle !== '' && !str_contains(strtolower($uKey . ' ' . ($iniComments[$uKey] ?? '')), $iniNeedle)) {
                                    continue;
                                }
                            @endphp
                            <div class="pz-field-box" wire:key="ini-extra-{{ md5($uKey) }}">
                                <div class="pz-field-row">
                                    <div>
                                        <div class="pz-field-label">{{ $uKey }}</div>
                                        <div class="pz-field-key">{{ $uKey }}</div>
                                    </div>
                                    @if(is_bool($uVal))
                                        <input type="checkbox" @checked($uVal) wire:change="setIniValue(@js($uKey), $event.target.checked)" style="width: 1.15rem; height: 1.15rem; accent-color: #10b981;" />
                                    @endif
                                </div>
                                @if(!is_bool($uVal))
                                    <input type="text" value="{{ $uVal }}" wire:change="setIniValue(@js($uKey), $event.target.value)" class="pz-input" />
                                @endif
                                @if(!empty($iniComments[$uKey]))
                                    <div class="pz-help">{{ \Illuminate\Support\Str::limit($iniComments[$uKey], 160) }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- =================================================================== --}}
    {{-- ONGLET 4 : ÉDITEUR SANDBOX BUILD 42 (<server>_SandboxVars.lua)      --}}
    {{-- =================================================================== --}}
    @if($activeTab === 'sandbox')
        {{-- Préréglages Build 42 en 1 clic --}}
        <div class="pz-card">
            <div style="font-weight: 700; margin-bottom: 0.55rem;">⚡ Préréglages rapides Build 42 (Presets 1-clic)</div>
            <div class="pz-grid-2">
                @foreach($sandboxPresets as $pKey => $preset)
                    <div class="pz-field-box">
                        <div class="pz-field-row">
                            <strong>{{ $preset['label'] }}</strong>
                            <button type="button" wire:click="applySandboxPreset('{{ $pKey }}')" class="pz-btn pz-btn-sm">
                                Appliquer
                            </button>
                        </div>
                        <div class="pz-help">{{ $preset['description'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="pz-card">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.85rem;">
                <div style="flex: 1; min-width: 240px;">
                    <input
                        type="text"
                        wire:model.live.debounce.200ms="sandboxSearchQuery"
                        placeholder="🔎 Rechercher dans SandboxVars.lua (ex: sprinter, muscle, cave, rat, xp, forge, loot, eau...)"
                        class="pz-input"
                    />
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 0.45rem;">
                    <button type="button" wire:click="restoreSandboxBackup" class="pz-btn">
                        ↩️ Restaurer .bak
                    </button>
                    <button type="button" wire:click="saveSandboxSettings" wire:loading.attr="disabled" class="pz-btn pz-btn-primary">
                        💾 Enregistrer {{ $profileName }}_SandboxVars.lua
                    </button>
                </div>
            </div>

            @php
                $sbNeedle = strtolower(trim($sandboxSearchQuery));
                $hasModOptions = !empty($discoveredModSandboxOptions) || !empty($extraModTables);
            @endphp

            @if($sbNeedle === '')
                <div class="pz-subtabs">
                    @foreach($sandboxCategories as $sCatKey => $sCatDef)
                        <button
                            type="button"
                            wire:click="$set('activeSandboxCategory', '{{ $sCatKey }}')"
                            class="pz-subtab-btn {{ $activeSandboxCategory === $sCatKey ? 'active' : '' }}"
                        >
                            {{ $sCatDef['title'] }}
                        </button>
                    @endforeach
                    <button
                        type="button"
                        wire:click="$set('activeSandboxCategory', '_mods')"
                        class="pz-subtab-btn {{ $activeSandboxCategory === '_mods' ? 'active' : '' }}"
                    >
                        🧩 Options des Mods ({{ count($discoveredModSandboxOptions) + count($extraModTables) }})
                    </button>
                </div>
            @endif

            @foreach($sandboxCategories as $sCatKey => $sCatDef)
                @if($sbNeedle === '' && $activeSandboxCategory !== $sCatKey)
                    @continue
                @endif

                @php
                    $visibleSbFields = [];
                    foreach ($sCatDef['fields'] as $fKey => $fDef) {
                        if ($sbNeedle !== '') {
                            $hay = strtolower($fKey . ' ' . $fDef['label'] . ' ' . ($fDef['help'] ?? ''));
                            if (!str_contains($hay, $sbNeedle)) {
                                continue;
                            }
                        }
                        $visibleSbFields[$fKey] = $fDef;
                    }
                @endphp

                @if(!empty($visibleSbFields))
                    <div style="margin-bottom: 1.1rem;">
                        <div class="pz-field-row" style="flex-wrap: wrap; margin-bottom: 0.65rem;">
                            <div>
                                <div style="font-weight: 700; font-size: 0.96rem;">{{ $sCatDef['title'] }}</div>
                                <div class="pz-help">{{ $sCatDef['description'] }}</div>
                            </div>

                            @if($sCatKey === 'loot_b42')
                                <div style="display: flex; align-items: center; gap: 0.4rem;">
                                    <span class="pz-help">Tout régler sur :</span>
                                    <input type="number" wire:model="bulkLootMultiplier" min="0" max="4" step="0.1" class="pz-input" style="width: 82px;" />
                                    <button type="button" wire:click="applyUniformLootMultiplier" class="pz-btn pz-btn-sm">Appliquer partout</button>
                                </div>
                            @endif
                        </div>

                        <div class="pz-grid-2">
                            @foreach($visibleSbFields as $fKey => $fDef)
                                <div class="pz-field-box" wire:key="sb-field-{{ str_replace('.', '-', $fKey) }}">
                                    <div class="pz-field-row">
                                        <div>
                                            <div class="pz-field-label">{{ $fDef['label'] }}</div>
                                            <div class="pz-field-key">{{ $fKey }}</div>
                                        </div>
                                        @if($fDef['type'] === 'bool')
                                            <input type="checkbox" wire:model="sandboxValues.{{ $fKey }}" style="width: 1.15rem; height: 1.15rem; accent-color: #10b981; cursor: pointer;" />
                                        @endif
                                    </div>

                                    @if($fDef['type'] === 'select_int')
                                        <select wire:model="sandboxValues.{{ $fKey }}" class="pz-select">
                                            @foreach(($fDef['options'] ?? []) as $optVal => $optLabel)
                                                <option value="{{ $optVal }}">{{ $optLabel }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($fDef['type'] === 'int' || $fDef['type'] === 'float')
                                        <input
                                            type="number"
                                            wire:model="sandboxValues.{{ $fKey }}"
                                            @if(isset($fDef['min'])) min="{{ $fDef['min'] }}" @endif
                                            @if(isset($fDef['max'])) max="{{ $fDef['max'] }}" @endif
                                            step="{{ $fDef['step'] ?? ($fDef['type'] === 'float' ? '0.1' : '1') }}"
                                            class="pz-input"
                                        />
                                    @elseif($fDef['type'] !== 'bool')
                                        <input type="text" wire:model="sandboxValues.{{ $fKey }}" class="pz-input" />
                                    @endif

                                    @if(!empty($fDef['help']))
                                        <div class="pz-help">{{ $fDef['help'] }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach

            {{-- Sous-onglet : Options Sandbox découvertes dans les Mods installés --}}
            @if($sbNeedle !== '' || $activeSandboxCategory === '_mods')
                <div>
                    <div class="pz-field-row" style="margin-bottom: 0.7rem;">
                        <div>
                            <div style="font-weight: 700; font-size: 0.96rem;">🧩 Options Sandbox ajoutées par vos Mods</div>
                            <div class="pz-help">
                                Détectées automatiquement depuis les fichiers <code>media/sandbox-options.txt</code> de vos mods téléchargés et les tables Lua de <code>{{ $profileName }}_SandboxVars.lua</code>.
                            </div>
                        </div>
                        <button type="button" wire:click="scanDiskForModInfos" class="pz-btn pz-btn-sm">
                            🔍 Rescanner les mods installés
                        </button>
                    </div>

                    @if(!$hasModOptions)
                        <div style="padding: 1.5rem; text-align: center; color: var(--pz-muted);" class="pz-field-box">
                            Aucune option Sandbox de mod détectée pour l'instant. Une fois vos mods téléchargés par le serveur au démarrage, cliquez sur « Rescanner les mods installés » !
                        </div>
                    @else
                        <div class="pz-grid-2">
                            @foreach($discoveredModSandboxOptions as $opt)
                                @php
                                    $fullKey = (string) $opt['full_key'];
                                    if ($sbNeedle !== '' && !str_contains(strtolower($fullKey . ' ' . $opt['label'] . ' ' . ($opt['mod_name'] ?? '')), $sbNeedle)) {
                                        continue;
                                    }
                                @endphp
                                <div class="pz-field-box" wire:key="mod-sb-{{ str_replace('.', '-', $fullKey) }}">
                                    <div class="pz-field-row">
                                        <div>
                                            <div class="pz-field-label">{{ $opt['label'] }}</div>
                                            <div class="pz-field-key">{{ $fullKey }} @if(!empty($opt['mod_name'])) · {{ $opt['mod_name'] }} @endif</div>
                                        </div>
                                        @if($opt['type'] === 'bool')
                                            <input type="checkbox" wire:model="sandboxValues.{{ $fullKey }}" style="width: 1.15rem; height: 1.15rem; accent-color: #10b981;" />
                                        @endif
                                    </div>

                                    @if($opt['type'] === 'enum' && !empty($opt['choices']))
                                        <select wire:model="sandboxValues.{{ $fullKey }}" class="pz-select">
                                            @foreach($opt['choices'] as $cVal => $cLabel)
                                                <option value="{{ $cVal }}">{{ $cLabel }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($opt['type'] === 'int' || $opt['type'] === 'float' || $opt['type'] === 'enum')
                                        <input
                                            type="number"
                                            wire:model="sandboxValues.{{ $fullKey }}"
                                            @if($opt['min'] !== null) min="{{ $opt['min'] }}" @endif
                                            @if($opt['max'] !== null) max="{{ $opt['max'] }}" @endif
                                            step="{{ $opt['type'] === 'float' ? '0.1' : '1' }}"
                                            class="pz-input"
                                        />
                                    @elseif($opt['type'] !== 'bool')
                                        <input type="text" wire:model="sandboxValues.{{ $fullKey }}" class="pz-input" />
                                    @endif

                                    @if(!empty($opt['tooltip']))
                                        <div class="pz-help">{{ $opt['tooltip'] }}</div>
                                    @endif
                                </div>
                            @endforeach

                            @foreach($extraModTables as $ns => $entries)
                                @foreach($entries as $sKey => $sVal)
                                    @php
                                        $fullKey = "{$ns}.{$sKey}";
                                        if ($sbNeedle !== '' && !str_contains(strtolower($fullKey), $sbNeedle)) {
                                            continue;
                                        }
                                    @endphp
                                    <div class="pz-field-box" wire:key="extra-sb-{{ $ns }}-{{ $sKey }}">
                                        <div class="pz-field-row">
                                            <div>
                                                <div class="pz-field-label">{{ $sKey }}</div>
                                                <div class="pz-field-key">{{ $fullKey }}</div>
                                            </div>
                                            @if(is_bool($sVal))
                                                <input type="checkbox" wire:model="sandboxValues.{{ $fullKey }}" style="width: 1.15rem; height: 1.15rem; accent-color: #10b981;" />
                                            @endif
                                        </div>
                                        @if(is_int($sVal) || is_float($sVal))
                                            <input type="number" wire:model="sandboxValues.{{ $fullKey }}" step="{{ is_float($sVal) ? '0.1' : '1' }}" class="pz-input" />
                                        @elseif(!is_bool($sVal))
                                            <input type="text" wire:model="sandboxValues.{{ $fullKey }}" class="pz-input" />
                                        @endif
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- =================================================================== --}}
    {{-- ONGLET 5 : OUTILS, DIAGNOSTIC LOGS & MODPACK JSON                   --}}
    {{-- =================================================================== --}}
    @if($activeTab === 'tools')
        {{-- Bloc A : Diagnostic des erreurs Lua / Java --}}
        <div class="pz-card">
            <div class="pz-field-row" style="flex-wrap: wrap; margin-bottom: 0.75rem;">
                <div>
                    <div style="font-weight: 700; font-size: 1rem;">🩺 Diagnostic des erreurs Lua & Logs serveur</div>
                    <div class="pz-help">
                        Lit la fin de <code>server-console.txt</code> et du dernier <code>DebugLog-server.txt</code> pour identifier la version du jeu, ZombieBuddy et les mods provoquant des stacktraces.
                    </div>
                </div>
                <button type="button" wire:click="runLogDiagnostic" wire:loading.attr="disabled" wire:target="runLogDiagnostic" class="pz-btn pz-btn-primary">
                    <span wire:loading.remove wire:target="runLogDiagnostic">🔍 Analyser les derniers logs serveur</span>
                    <span wire:loading wire:target="runLogDiagnostic">⏳ Analyse en cours...</span>
                </button>
            </div>

            @if(!empty($logDiagnostic))
                @if(!empty($logDiagnostic['error']))
                    <div class="pz-alert pz-alert-warn">{{ $logDiagnostic['error'] }}</div>
                @else
                    <div class="pz-badges" style="margin-bottom: 0.85rem;">
                        <span class="pz-badge">📄 {{ $logDiagnostic['source_file'] ?? 'Logs' }}</span>
                        @if(!empty($logDiagnostic['detected_version']))
                            <span class="pz-badge pz-badge-green">🎮 Version détectée : {{ $logDiagnostic['detected_version'] }}</span>
                        @endif
                        <span class="pz-badge {{ !empty($logDiagnostic['zombiebuddy_loaded']) ? 'pz-badge-green' : '' }}">
                            🧬 ZombieBuddy : {{ !empty($logDiagnostic['zombiebuddy_loaded']) ? 'Chargé dans les logs' : 'Non détecté' }}
                        </span>
                        <span class="pz-badge {{ count($logDiagnostic['lua_errors'] ?? []) > 0 ? 'pz-badge-warn' : 'pz-badge-green' }}">
                            {{ count($logDiagnostic['lua_errors'] ?? []) }} erreur(s) unique(s)
                        </span>
                    </div>

                    @if(!empty($logDiagnostic['culprit_mods']))
                        <div class="pz-field-box" style="margin-bottom: 0.85rem;">
                            <div style="font-weight: 700; font-size: 0.88rem; margin-bottom: 0.35rem;">🎯 Mods suspects cités dans les stacktraces</div>
                            <div style="display: flex; flex-wrap: wrap; gap: 0.45rem;">
                                @foreach($logDiagnostic['culprit_mods'] as $culprit)
                                    <span class="pz-badge pz-badge-warn">
                                        {{ $culprit['label'] }} · <strong>{{ $culprit['count'] }}x</strong>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if(!empty($logDiagnostic['lua_errors']))
                        <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                            @foreach($logDiagnostic['lua_errors'] as $err)
                                <div class="pz-code-preview">{{ $err['snippet'] }}</div>
                            @endforeach
                        </div>
                    @else
                        <div class="pz-field-box" style="color: var(--pz-accent); font-weight: 600;">
                            ✅ Aucune erreur Lua / Java récente détectée dans les derniers 80 Ko des logs !
                        </div>
                    @endif
                @endif
            @endif
        </div>

        <div class="pz-grid-2">
            {{-- Bloc B : Commandes Console rapides --}}
            <div class="pz-card">
                <div style="font-weight: 700; font-size: 0.96rem; margin-bottom: 0.3rem;">⌨️ Console rapide (Serveur en ligne)</div>
                <p class="pz-help" style="margin-bottom: 0.7rem;">
                    Envoyez les commandes d'administration Project Zomboid sans quitter cette page.
                </p>

                <div style="display: flex; flex-wrap: wrap; gap: 0.4rem; margin-bottom: 0.75rem;">
                    <button type="button" wire:click="runQuickConsoleCommand('save')" class="pz-btn pz-btn-sm">💾 save</button>
                    <button type="button" wire:click="runQuickConsoleCommand('reloadoptions')" class="pz-btn pz-btn-sm">🔄 reloadoptions</button>
                    <button type="button" wire:click="runQuickConsoleCommand('players')" class="pz-btn pz-btn-sm">👥 players</button>
                    <button type="button" wire:click="runQuickConsoleCommand('quit')" class="pz-btn pz-btn-danger pz-btn-sm">⏹ quit (propre)</button>
                </div>

                <form wire:submit.prevent="runQuickConsoleCommand" style="display: flex; gap: 0.45rem;">
                    <input type="text" wire:model="consoleCommandInput" placeholder="Ex: servermsg &quot;Redémarrage dans 5 min !&quot;" class="pz-input" />
                    <button type="submit" class="pz-btn pz-btn-primary">Envoyer</button>
                </form>
            </div>

            {{-- Bloc C : Mémoire RAM Java (ProjectZomboid64.json) --}}
            <div class="pz-card">
                <div style="font-weight: 700; font-size: 0.96rem; margin-bottom: 0.3rem;">🧠 Mémoire RAM Java (<code>ProjectZomboid64.json</code>)</div>
                <p class="pz-help" style="margin-bottom: 0.7rem;">
                    Ajustez <code>-Xmx</code> (et <code>-Xms</code> optionnel) sans éditer le JSON à la main. Comptez ~6–8 Go minimum pour Build 42 moddé.
                </p>

                @if(!$jvmJsonExists)
                    <div class="pz-badge pz-badge-warn">Fichier /ProjectZomboid64.json non trouvé</div>
                @else
                    <div style="display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: flex-end;">
                        <div style="flex: 1; min-width: 120px;">
                            <label class="pz-field-label">RAM Max <code>-Xmx</code> (Mo)</label>
                            <input type="number" wire:model="jvmXmxMb" min="1024" max="131072" step="512" placeholder="8192" class="pz-input" style="margin-top: 0.25rem;" />
                        </div>
                        <div style="flex: 1; min-width: 120px;">
                            <label class="pz-field-label">RAM Min <code>-Xms</code> (Mo, opt.)</label>
                            <input type="number" wire:model="jvmXmsMb" min="512" max="131072" step="512" placeholder="Optionnel" class="pz-input" style="margin-top: 0.25rem;" />
                        </div>
                        <button type="button" wire:click="saveJvmMemorySettings" class="pz-btn pz-btn-primary">
                            💾 Enregistrer RAM
                        </button>
                    </div>
                @endif
            </div>
        </div>

        <div class="pz-grid-2">
            {{-- Bloc D : Maintenance 1-Clic SteamCMD & Soft-Wipe --}}
            <div class="pz-card">
                <div style="font-weight: 700; font-size: 0.96rem; margin-bottom: 0.5rem;">🧹 Maintenance serveur (Serveur éteint requis)</div>

                <div class="pz-field-box" style="margin-bottom: 0.75rem;">
                    <div style="font-weight: 600; font-size: 0.86rem;">🔄 Préparer mise à jour propre SteamCMD</div>
                    <div class="pz-help">
                        Supprime uniquement <code>/java</code> et <code>/steamapps/appmanifest_380870.acf</code> pour forcer Pelican <em>Reinstall</em> à retélécharger la dernière version Build 42 (ne touche pas à <code>.cache</code> ni aux sauvegardes).
                    </div>
                    <div style="display: flex; justify-content: flex-end;">
                        <button type="button" wire:click="prepareSteamCmdCleanUpdate" wire:loading.attr="disabled" class="pz-btn pz-btn-warn pz-btn-sm">
                            Préparer mise à jour SteamCMD
                        </button>
                    </div>
                </div>

                <div class="pz-field-box" style="border-color: rgba(239, 68, 68, 0.4);">
                    <div style="font-weight: 600; font-size: 0.86rem; color: var(--pz-danger-text);">🔥 Soft-Wipe du monde (<code>{{ $profileName }}</code>)</div>
                    <div class="pz-help">
                        Efface la sauvegarde de la carte dans <code>Saves/Multiplayer/{{ $profileName }}</code> pour repartir à zéro tout en conservant <code>.ini</code>, <code>SandboxVars.lua</code> et tous vos mods.
                    </div>
                    <label style="display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.8rem; cursor: pointer;">
                        <input type="checkbox" wire:model="softWipeIncludePlayersDb" />
                        Effacer aussi la base des personnages joueurs (<code>db/{{ $profileName }}.db</code>)
                    </label>
                    <div style="display: flex; gap: 0.45rem; justify-content: flex-end; flex-wrap: wrap;">
                        @if($confirmSoftWipe)
                            <button type="button" wire:click="$set('confirmSoftWipe', false)" class="pz-btn pz-btn-sm">Annuler</button>
                        @endif
                        <button type="button" wire:click="executeSoftWipeWorld" wire:loading.attr="disabled" class="pz-btn pz-btn-danger pz-btn-sm">
                            {{ $confirmSoftWipe ? '⚠️ Confirmer le Soft-Wipe définitif' : 'Soft-Wipe du monde' }}
                        </button>
                    </div>
                </div>
            </div>

            {{-- Bloc E : Export / Import Modpack JSON --}}
            <div class="pz-card">
                <div class="pz-field-row" style="flex-wrap: wrap; margin-bottom: 0.5rem;">
                    <div>
                        <div style="font-weight: 700; font-size: 0.96rem;">📦 Export / Import Modpack (JSON)</div>
                        <div class="pz-help">Sauvegardez ou partagez vos mods, ordre de chargement, cartes, spawns et SandboxVars.</div>
                    </div>
                    <div style="display: flex; gap: 0.4rem;">
                        <button type="button" wire:click="exportModpackJson" class="pz-btn pz-btn-sm">📤 Exporter</button>
                        <button type="button" wire:click="importModpackJson" class="pz-btn pz-btn-primary pz-btn-sm">📥 Importer</button>
                    </div>
                </div>
                <textarea
                    wire:model="modpackJsonBuffer"
                    rows="10"
                    placeholder="Cliquez sur « Exporter » pour générer le JSON complet, ou collez un JSON ici puis cliquez sur « Importer »..."
                    class="pz-textarea"
                    style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.74rem;"
                ></textarea>
            </div>
        </div>
    @endif

    {{-- =================================================================== --}}
    {{-- ONGLET 6 : FICHIERS BRUTS, CHEMINS & PARAMÈTRES                     --}}
    {{-- =================================================================== --}}
    @if($activeTab === 'raw')
        <div class="pz-card">
            <div style="font-weight: 700; margin-bottom: 0.65rem;">🧭 Chemins détectés sur Wings & Clé API Steam optionnelle</div>
            <div class="pz-grid-3">
                <div>
                    <label class="pz-field-label">Dossier Server/ du conteneur</label>
                    <input type="text" wire:model="serverDir" placeholder=".cache/Server" class="pz-input" style="margin-top: 0.3rem;" />
                    <div class="pz-help" style="margin-top: 0.25rem;">Standard Pelican : <code>.cache/Server</code> ou <code>Zomboid/Server</code></div>
                </div>
                <div>
                    <label class="pz-field-label">Nom du profil serveur (<code>-servername</code>)</label>
                    <input type="text" wire:model="profileName" placeholder="servertest" class="pz-input" style="margin-top: 0.3rem;" />
                    <div class="pz-help" style="margin-top: 0.25rem;">Cible <code>{{ $profileName }}.ini</code> et <code>{{ $profileName }}_SandboxVars.lua</code></div>
                </div>
                <div>
                    <label class="pz-field-label">Clé Steam Web API (Optionnelle)</label>
                    <input type="password" wire:model="steamApiKey" placeholder="Optionnel (fonctionne sans clé)" class="pz-input" style="margin-top: 0.3rem;" />
                    <div class="pz-help" style="margin-top: 0.25rem;">Dossier Workshop détecté : <code>{{ $workshopDir ? '/' . $workshopDir : 'Non créé (1er boot requis)' }}</code></div>
                </div>
            </div>
            <div style="margin-top: 0.85rem; display: flex; justify-content: flex-end;">
                <button type="button" wire:click="applyCustomPaths" class="pz-btn pz-btn-primary">
                    Appliquer & Recharger ces chemins
                </button>
            </div>
        </div>

        <div class="pz-card">
            <div class="pz-field-row" style="flex-wrap: wrap; margin-bottom: 0.75rem;">
                <div class="pz-subtabs" style="margin-bottom: 0;">
                    <button type="button" wire:click="$set('rawEditorTarget', 'ini')" class="pz-subtab-btn {{ $rawEditorTarget === 'ini' ? 'active' : '' }}">
                        {{ $profileName }}.ini
                    </button>
                    <button type="button" wire:click="$set('rawEditorTarget', 'sandbox')" class="pz-subtab-btn {{ $rawEditorTarget === 'sandbox' ? 'active' : '' }}">
                        {{ $profileName }}_SandboxVars.lua
                    </button>
                    <button type="button" wire:click="$set('rawEditorTarget', 'spawnregions')" class="pz-subtab-btn {{ $rawEditorTarget === 'spawnregions' ? 'active' : '' }}">
                        {{ $profileName }}_spawnregions.lua
                    </button>
                </div>

                <button type="button" wire:click="saveRawFileContent" class="pz-btn pz-btn-primary">
                    💾 Enregistrer le fichier brut
                </button>
            </div>

            @if($rawEditorTarget === 'ini')
                <textarea wire:model="rawIniContent" rows="22" class="pz-textarea" style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.78rem;"></textarea>
            @elseif($rawEditorTarget === 'sandbox')
                <textarea wire:model="rawSandboxContent" rows="22" class="pz-textarea" style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.78rem;"></textarea>
            @else
                <textarea wire:model="rawSpawnRegionsContent" rows="16" class="pz-textarea" style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.78rem;"></textarea>
            @endif
        </div>
    @endif
</div>
</x-filament-panels::page>
