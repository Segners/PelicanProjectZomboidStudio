# Project Zomboid Studio (Build 42) — Plugin Pelican Panel

![Pelican Panel](https://img.shields.io/badge/Pelican_Panel-Plugin_API_v1-2563EB?style=flat-square)
![Project Zomboid](https://img.shields.io/badge/Project_Zomboid-Build_42-B91C1C?style=flat-square)
![Version](https://img.shields.io/badge/Version-1.1.0-16A34A?style=flat-square)
![License](https://img.shields.io/badge/License-MIT-64748B?style=flat-square)

Plugin **tout-en-un** pour administrer un serveur dédié **Project Zomboid Build 42** directement depuis **Pelican Panel**, sans éditer manuellement `WorkshopItems=`, `Mods=`, `Map=` ou `SandboxVars.lua`.

---

## 📑 Sommaire

- [Fonctionnalités](#-fonctionnalités)
- [Prérequis & Compatibilité](#-prérequis--compatibilité)
- [Installation](#-installation)
- [Configuration optionnelle](#%EF%B8%8F-configuration-optionnelle)
- [Workflow conseillé Build 42](#-workflow-conseillé-build-42)
- [Script compagnon Windows — ZombieBuddy client](#-script-compagnon-windows--zombiebuddy-client)
- [Structure du projet & Développement](#-structure-du-projet--développement)
- [Licence](#-licence)

---

## ✨ Fonctionnalités

### 1. 🧩 Mods & Steam Workshop
- **Sans clé API Steam requise** : s'appuie sur les endpoints publics Steam (`ISteamRemoteStorage` et pages Workshop).
- **Ajout express** : collez une URL Workshop, une liste d'IDs/liens ou **l'URL d'une Collection Steam complète** (expansion automatique).
- **Explorateur Workshop intégré** : recherche et tendances filtrables sur **`Build 42`** avec gestion du contenu 18+.
- **Détection automatique `Mod ID` & `Map Folder`** :
  - Extraction depuis la fiche Steam dès l'ajout.
  - **Scan disque paresseux sur Wings** de l'arborescence Build 42 (`42/`, `42.0/`, `common/`, `mod.info`, `map.info`).
  - Fluide même avec de gros modpacks (**vue compacte** + déplacement direct par numéro de position **`#Pos`**).
- **Syntaxe & diagnostic de sécurité** :
  - Syntaxe Build 42 native (`Mods=\mod1;\mod2`), toggle configurable.
  - **Tri automatique du Load Order**, détection des **dépendances Steam & `require=` manquantes**.
  - **Purge en 1 clic des mods fantômes** (`0 MB / Non abonné`, supprimés ou passés en privé).
  - Alerte **`Pas de dossier 42/`** pour repérer les mods potentiellement incompatibles (Build 41).
- **ZombieBuddy (`#3619862853`) en 1 clic (serveur Linux)** :
  - Place le framework en tête de liste, désactive `DoLuaChecksum`, copie `ZombieBuddy.jar` et injecte `-javaagent` dans `ProjectZomboid64.json`.
  - Choix de la politique : `allow-all`, `deny-new` ou `prompt` (et désactivation en 1 clic).

### 2. 🗺️ Cartes (`Map=`) & Villes de Spawn (`<profil>_spawnregions.lua`)
- Verrouille automatiquement `Muldraugh, KY` **en dernière position** dans `Map=` afin que la carte vanilla n'écrase jamais vos cartes moddées.
- Activation en 1 clic des **5 villes officielles Build 42** (dont *Echo Creek, KY*) ainsi que des cartes et villes de spawn moddées.
- Réordonnancement, ajout manuel et édition directe des entrées de `<profil>_spawnregions.lua`.

### 3. ⚙️ Configuration Serveur (`<profil>.ini`)
- **6 catégories** avec barre de recherche instantanée :
  - Général & Accès
  - PvP, Sommeil & Véhicules
  - Safehouses & Factions
  - Respawn Butin (`.ini`) & Sauvegardes
  - Réseau, RCON & Voix (VOIP)
  - Anti-Cheat Build 42
- Bouton **« Profil Anti-Cheat spécial Mods B42 »** (`DoLuaChecksum=false` et assouplissement des règles sensibles).
- **Parseur sans perte** : conserve les commentaires `#`, l'ordre du fichier et expose automatiquement les clés non cataloguées.
- **Sauvegarde & restauration `.bak`** avant modification.

### 4. 🧟 Sandbox Build 42 (`<profil>_SandboxVars.lua`, `VERSION = 6`)
- **4 préréglages Build 42 en 1 clic** :
  - *Apocalypse B42 (Officiel)*
  - *Survie Coop Équilibré (Recommandé)*
  - *Chill / Craft & Construction B42*
  - *Cauchemar Hardcore (10% Sprinters)*
- **8 catégories complètes** couvrant toutes les nouveautés Build 42 :
  - Monde, Temps & Eau / Électricité
  - Nouveautés Build 42 (fatigue musculaire, caves, rats & élevage)
  - Population & Réapparition Zombie
  - Comportement & Lore Zombie
  - Personnage, Combat & Événements
  - Rareté du Butin Build 42 (`0.0 – 4.0`) + multiplicateur global rapide
  - Multiplicateurs XP Build 42 (`MultiplierConfig`)
  - Véhicules
- **Découverte automatique des options Sandbox des mods** depuis `media/sandbox-options.txt` (tables dynamiques éditables directement).
- **Sauvegarde & restauration `.bak`**.

### 5. 🩺 Outils, Diagnostic & Modpack
- **Contrôle serveur en direct** : badge d'état (`running` / `offline` / …), avertissement si le serveur tourne pendant l'édition, boutons **Start / Stop / Restart** et vérification des permissions Pelican (`file.read`, `file.update`, `control.*`).
- **Console rapide** : raccourcis (`save`, `reloadoptions`, `players`, `quit`) ou commande libre.
- **Analyseur de logs Lua** : lit la fin de `server-console.txt` et du dernier `*_DebugLog-server.txt` pour afficher la version détectée, le statut ZombieBuddy, les dernières stacktraces et les **mods suspects**.
- **RAM JVM (`-Xmx` / `-Xms`)** : édition sécurisée de `ProjectZomboid64.json`.
- **Maintenance** : préparation d'une mise à jour propre SteamCMD et **Soft-Wipe sécurisé** (confirmation en 2 temps, option bases joueurs).
- **Export / Import Modpack JSON** pour partager ou sauvegarder votre liste de mods.
- **Persistance isolée par profil** : `.zomboid-manager-<profil>.json` (migration douce depuis `.zomboid-manager.json`).

### 6. 🛠️ Fichiers Bruts & Chemins
- Éditeur brut pour `<profil>.ini`, `<profil>_SandboxVars.lua` et `<profil>_spawnregions.lua`.
- Sélecteur **multi-profils** et personnalisation des répertoires serveur / Workshop sur Wings.
- Génération en 1 clic de fichiers Build 42 propres si le serveur est vierge.

---

## 📋 Prérequis & Compatibilité

- **Pelican Panel** (Plugin API `v1`, panel `server` sous Filament) connecté à **Wings**.
- **Auto-détection** : l'onglet *Project Zomboid* s'affiche automatiquement pour les serveurs dont l'Egg (nom, description, tags, features), la commande de démarrage ou l'image Docker contient l'un des identifiants suivants : `zomboid`, `108600`, `380870`, `startserver64` ou `projectzomboid`.
- **Permissions utilisateur Pelican** :
  - `file.read` : accès à la page et lecture des configurations.
  - `file.update` : sauvegarde des fichiers, installation ZombieBuddy, RAM JVM.
  - `file.delete` : suppression lors du Soft-Wipe (avec fallback `file.update`).
  - `control.start` / `control.stop` / `control.restart` / `control.console` : contrôles d'alimentation et console rapide.

---

## 🚀 Installation

### Méthode 1 — Import depuis l'interface Admin Pelican (Recommandée)

1. Téléchargez `zomboid-manager.zip` depuis les **Releases GitHub** (ou générez-le localement avec la méthode 2).
2. Dans Pelican, allez dans **Admin → Plugins**.
3. Cliquez sur **Import** et sélectionnez `zomboid-manager.zip`.
4. Activez **Project Zomboid Studio (Build 42)**.
5. Ouvrez un serveur Project Zomboid : l'onglet **Project Zomboid** apparaît dans le menu latéral.

### Méthode 2 — Générer `zomboid-manager.zip` depuis les sources

**Windows (PowerShell)** — inclut les vérifications statiques (UTF-8 sans BOM, `plugin.json`, équilibre des directives Blade et chemins UNIX `/`) :

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\build-zip.ps1
```

**Linux / macOS** :

```bash
cd zomboid-manager && zip -r ../zomboid-manager.zip .
```

> Le fichier `plugin.json` doit se trouver **directement à la racine** de l'archive ZIP.

### Méthode 3 — Installation CLI / Docker

```bash
cp -r zomboid-manager /var/www/pelican/plugins/zomboid-manager

# Installation standard :
cd /var/www/pelican
php artisan p:plugin:install zomboid-manager
php artisan optimize:clear

# Ou sous Docker Compose :
docker compose exec panel php artisan p:plugin:install zomboid-manager
docker compose exec panel php artisan optimize:clear
```

---

## ⚙️ Configuration optionnelle

Le fichier `zomboid-manager/config/zomboid-manager.php` permet d'ajuster :

- **Clé Steam Web API (optionnelle)** via la variable d'environnement :
  ```env
  ZOMBOID_MANAGER_STEAM_API_KEY=votre_cle_api_steam
  ```
- **Format Build 42 par défaut** : `default_b42_backslash` (`true`).
- **Répertoires candidats sur Wings** :
  - Serveur (`candidate_server_dirs`) : `.cache/Server`, `Zomboid/Server`, `Server`, `data/Server`.
  - Workshop (`candidate_workshop_dirs`) : `steamapps/workshop/content/108600`, `.steam/steam/steamapps/workshop/content/108600`, `.local/share/Steam/steamapps/workshop/content/108600`, `.cache/workshop/content/108600`, `Zomboid/workshop/content/108600`.

---

## 💡 Workflow conseillé Build 42

1. **Arrêtez le serveur** avant de modifier votre configuration (un serveur Project Zomboid actif peut réécrire son `.ini` en mémoire lors de l'extinction).
2. Dans **Project Zomboid → Mods & Steam Workshop**, ajoutez vos mods ou collections et ajustez le Load Order.
3. Enregistrez les modifications dans `<profil>.ini`.
4. **Premier démarrage** : laissez SteamCMD télécharger les mods sur le serveur.
5. Revenez dans l'onglet Mods et cliquez sur **Scanner les `mod.info` serveur** pour détecter les sous-mods exacts (`42/mod.info`), les dépendances `require=` et leurs options Sandbox.

---

## 🪟 Script compagnon Windows — ZombieBuddy client

Si votre serveur utilise **ZombieBuddy (`#3619862853`)**, les joueurs doivent également installer l'agent côté client. Le script `scripts/install-zombiebuddy-pc.ps1` automatise cette étape sur Windows :

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\install-zombiebuddy-pc.ps1
```

Ce qu'il fait :
- Détecte automatiquement toutes les bibliothèques Steam (multi-disques via `libraryfolders.vdf` et scan des dossiers standards).
- Localise Project Zomboid ainsi que le mod Workshop `3619862853` (il faut être abonné au mod sur Steam).
- Copie `ZombieBuddy.jar` et `zbNative.dll` dans le dossier du jeu.
- Patche **`ProjectZomboid64.json`** (*Normal Launch*) et **`ProjectZomboid64.bat`** (*Alternate Launch*) avec `-agentlib:zbNative` tout en créant des sauvegardes `.zb-bak`.

---

## 📁 Structure du projet & Développement

```text
.
├── .gitattributes
├── .gitignore
├── LICENSE
├── README.md
├── scripts/
│   ├── build-zip.ps1               # Validation statique + build zomboid-manager.zip
│   ├── deploy.ps1                  # Déploiement SSH/SCP dans un conteneur Docker Pelican
│   └── install-zombiebuddy-pc.ps1  # Installateur ZombieBuddy côté client Windows
└── zomboid-manager/
    ├── plugin.json
    ├── config/
    │   └── zomboid-manager.php
    ├── resources/
    │   └── views/filament/server/pages/
    │       └── zomboid-manager.blade.php
    └── src/
        ├── ZomboidManagerPlugin.php
        ├── Filament/Server/Pages/
        │   ├── BasePelicanServerPage.php
        │   └── ZomboidManager.php
        └── Support/
            ├── IniConfigParser.php
            ├── LogDiagnosticAnalyzer.php
            ├── LuaSandboxParser.php
            ├── ModInfoScanner.php
            ├── SteamWorkshopClient.php
            ├── WingsZomboidRepository.php
            ├── ZombieBuddyInstaller.php
            └── ZomboidSchema.php
```

### Déployer sur votre instance Pelican Docker (SSH)

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\deploy.ps1 -ServerHost "<IP_OU_HOST>" -SshUser "<USER>"
# Optionnel : préciser le nom exact du conteneur Pelican
powershell -ExecutionPolicy Bypass -File .\scripts\deploy.ps1 -ServerHost "<IP_OU_HOST>" -SshUser "<USER>" -ContainerHint "pelican_panel"
```

---

## 📄 Licence

Distribué sous licence [MIT](LICENSE) — © 2027 Segners.
