<?php

return [
    // Clé Steam Web API optionnelle (le plugin fonctionne sans clé grâce aux endpoints publics Steam)
    'steam_api_key' => env('ZOMBOID_MANAGER_STEAM_API_KEY', ''),

    // Activer par défaut le format Build 42 avec antislash devant chaque Mod ID (Mods=\mod1;\mod2)
    'default_b42_backslash' => true,

    // Dossiers candidats où chercher les fichiers <server>.ini et <server>_SandboxVars.lua sur Wings
    'candidate_server_dirs' => [
        '.cache/Server',
        'Zomboid/Server',
        'Server',
        'data/Server',
    ],

    // Dossiers candidats où chercher les mods téléchargés par SteamCMD (AppID 108600)
    'candidate_workshop_dirs' => [
        'steamapps/workshop/content/108600',
        '.steam/steam/steamapps/workshop/content/108600',
        '.local/share/Steam/steamapps/workshop/content/108600',
        '.cache/workshop/content/108600',
        'Zomboid/workshop/content/108600',
    ],
];
