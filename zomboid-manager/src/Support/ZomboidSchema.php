<?php

namespace Segners\ZomboidManager\Support;

class ZomboidSchema
{
    /**
     * Clés spéciales gérées directement par l'onglet Workshop & Maps (exclues du formulaire .ini générique).
     *
     * @var array<int, string>
     */
    public const MOD_MANAGED_INI_KEYS = [
        'Mods',
        'WorkshopItems',
        'Map',
    ];

    /**
     * Options standard des règles Anti-Cheat Build 42 (échelle numérique 1 à 4).
     *
     * @return array<string, string>
     */
    public static function antiCheatChoices(): array
    {
        return [
            '1' => '1 — Bannir le joueur (Ban)',
            '2' => '2 — Expulser du serveur (Kick)',
            '3' => '3 — Journaliser uniquement (Log, recommandé avec mods)',
            '4' => '4 — Désactivé',
        ];
    }

    /**
     * Catalogue complet des paramètres <server>.ini pour Project Zomboid Build 42, classés par catégories claires.
     *
     * @return array<string, array{
     *     title: string,
     *     description: string,
     *     fields: array<string, array{label: string, type: string, help?: string, options?: array<string, string>, min?: float|int, max?: float|int, step?: float|int}>
     * }>
     */
    public static function getIniCategories(): array
    {
        $ac = self::antiCheatChoices();

        return [
            'general' => [
                'title' => 'Général & Accès',
                'description' => 'Nom du serveur, visibilité dans la liste publique, mot de passe, slots et intégrité Lua.',
                'fields' => [
                    'PublicName' => [
                        'label' => 'Nom public du serveur',
                        'type' => 'text',
                        'help' => 'Nom affiché dans le navigateur de serveurs Project Zomboid et Steam.',
                    ],
                    'PublicDescription' => [
                        'label' => 'Description publique',
                        'type' => 'text',
                        'help' => 'Texte descriptif visible par les joueurs avant de rejoindre.',
                    ],
                    'ServerWelcomeMessage' => [
                        'label' => 'Message de bienvenue en jeu',
                        'type' => 'text',
                        'help' => 'Message affiché dans le chat à la connexion d’un joueur.',
                    ],
                    'Password' => [
                        'label' => 'Mot de passe serveur',
                        'type' => 'text',
                        'help' => 'Laisser vide pour autoriser la connexion sans mot de passe.',
                    ],
                    'MaxPlayers' => [
                        'label' => 'Joueurs maximum',
                        'type' => 'int',
                        'min' => 1,
                        'max' => 128,
                        'help' => 'Nombre maximum de survivants connectés simultanément.',
                    ],
                    'Public' => [
                        'label' => 'Afficher dans la liste publique',
                        'type' => 'bool',
                        'help' => 'Rend le serveur visible dans l’annuaire public en jeu.',
                    ],
                    'Open' => [
                        'label' => 'Serveur ouvert (sans Whitelist stricte)',
                        'type' => 'bool',
                        'help' => 'Si désactivé, seuls les comptes ajoutés manuellement à la whitelist peuvent entrer.',
                    ],
                    'AutoCreateUserInWhiteList' => [
                        'label' => 'Inscrire automatiquement les nouveaux joueurs à la whitelist',
                        'type' => 'bool',
                        'help' => 'Enregistre automatiquement le compte d’un joueur lors de sa première connexion.',
                    ],
                    'DropOffWhiteListAfterDeath' => [
                        'label' => 'Retirer de la whitelist à la mort (Permadeath strict)',
                        'type' => 'bool',
                        'help' => 'Empêche un joueur mort de recréer un personnage tant qu’un admin ne le réautorise pas.',
                    ],
                    'PauseEmpty' => [
                        'label' => 'Mettre le temps en pause quand le serveur est vide',
                        'type' => 'bool',
                        'help' => 'Très recommandé : évite que l’eau/électricité coupe ou que la nourriture pourrisse sans joueur.',
                    ],
                    'DoLuaChecksum' => [
                        'label' => 'Vérification stricte du Checksum Lua (DoLuaChecksum)',
                        'type' => 'bool',
                        'help' => 'Astuce Build 42 : Désactivez cette option (false) si vos joueurs moddés sont expulsés pour "Lua checksum mismatch".',
                    ],
                    'SteamVAC' => [
                        'label' => 'Protection Steam VAC',
                        'type' => 'bool',
                        'help' => 'Exige un compte Steam non banni VAC pour rejoindre.',
                    ],
                    'SteamScoreboard' => [
                        'label' => 'Tableau des joueurs Steam',
                        'type' => 'select',
                        'options' => [
                            'true' => 'Activé pour tous (true)',
                            'false' => 'Désactivé (false)',
                            'admin' => 'Visible par les admins uniquement (admin)',
                        ],
                        'help' => 'Affiche la liste des connectés et leurs avatars Steam.',
                    ],
                ],
            ],
            'gameplay' => [
                'title' => 'PvP, Sommeil & Véhicules',
                'description' => 'Règles de combat entre joueurs, sommeil multijoueur, limite de vitesse et destruction.',
                'fields' => [
                    'PVP' => [
                        'label' => 'Activer le PvP (Dégâts entre joueurs)',
                        'type' => 'bool',
                        'help' => 'Autorise les combats entre survivants.',
                    ],
                    'SafetySystem' => [
                        'label' => 'Système d’icône de sécurité PvP (Crâne)',
                        'type' => 'bool',
                        'help' => 'Si activé avec PVP=true, les joueurs doivent basculer manuellement leur mode PvP.',
                    ],
                    'ShowSafety' => [
                        'label' => 'Afficher l’icône PvP au-dessus des joueurs',
                        'type' => 'bool',
                        'help' => 'Montre clairement qui a activé le mode hostile.',
                    ],
                    'PVPMeleeDamageModifier' => [
                        'label' => 'Modificateur dégâts mêlée PvP (%)',
                        'type' => 'float',
                        'min' => 0,
                        'max' => 500,
                        'step' => 5,
                    ],
                    'PVPFirearmDamageModifier' => [
                        'label' => 'Modificateur dégâts armes à feu PvP (%)',
                        'type' => 'float',
                        'min' => 0,
                        'max' => 500,
                        'step' => 5,
                    ],
                    'SleepAllowed' => [
                        'label' => 'Autoriser le sommeil en multijoueur',
                        'type' => 'bool',
                        'help' => 'Les joueurs peuvent dormir dans un lit (le temps accélère si tous dorment).',
                    ],
                    'SleepNeeded' => [
                        'label' => 'Fatigue obligatoire (sommeil requis)',
                        'type' => 'bool',
                        'help' => 'Les personnages s’épuisent et doivent dormir comme en solo.',
                    ],
                    'FastForwardMultiplier' => [
                        'label' => 'Vitesse d’accélération pendant le sommeil',
                        'type' => 'float',
                        'min' => 1,
                        'max' => 120,
                        'step' => 1,
                    ],
                    'SpeedLimit' => [
                        'label' => 'Limite de vitesse des véhicules (km/h)',
                        'type' => 'float',
                        'min' => 30,
                        'max' => 200,
                        'step' => 5,
                        'help' => 'Augmentez à 100–120 si vous utilisez des mods de voitures sportives.',
                    ],
                    'NoFire' => [
                        'label' => 'Désactiver totalement le feu',
                        'type' => 'bool',
                        'help' => 'Empêche les incendies criminels (Molotov, fours oubliés) de brûler la carte.',
                    ],
                    'AllowDestructionBySledgehammer' => [
                        'label' => 'Autoriser la destruction à la masse (Sledgehammer)',
                        'type' => 'bool',
                    ],
                    'SledgehammerOnlyInSafehouse' => [
                        'label' => 'Masse utilisable uniquement dans sa Safehouse',
                        'type' => 'bool',
                    ],
                    'AnnounceDeath' => [
                        'label' => 'Annoncer les décès dans le chat global',
                        'type' => 'bool',
                    ],
                    'MinutesPerPage' => [
                        'label' => 'Minutes réelles par page de livre lue',
                        'type' => 'float',
                        'min' => 0.01,
                        'max' => 5.0,
                        'step' => 0.05,
                        'help' => '1.0 par défaut. Mettez 0.1 ou 0.2 pour accélérer la lecture en multi !',
                    ],
                    'MapRemotePlayerVisibility' => [
                        'label' => 'Visibilité des joueurs sur la mini-carte / carte',
                        'type' => 'select',
                        'options' => [
                            '1' => '1 — Personne (Caché)',
                            '2' => '2 — Membres de la même faction uniquement',
                            '3' => '3 — Tous les joueurs visibles',
                        ],
                    ],
                    'PlayerRespawnWithSelf' => [
                        'label' => 'Réapparaître sur son propre cadavre après la mort',
                        'type' => 'bool',
                    ],
                    'PlayerRespawnWithOther' => [
                        'label' => 'Réapparaître auprès d’un autre joueur / coéquipier',
                        'type' => 'bool',
                    ],
                ],
            ],
            'safehouse' => [
                'title' => 'Safehouses & Factions',
                'description' => 'Revendication d’abris par les joueurs, protection contre le pillage et système de factions.',
                'fields' => [
                    'PlayerSafehouse' => [
                        'label' => 'Autoriser les joueurs à revendiquer une Safehouse',
                        'type' => 'bool',
                    ],
                    'AdminSafehouse' => [
                        'label' => 'Seuls les admins peuvent attribuer une Safehouse',
                        'type' => 'bool',
                    ],
                    'SafehouseDaySurvivedToClaim' => [
                        'label' => 'Jours survécus requis avant de revendiquer',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 365,
                    ],
                    'SafeHouseRemovalTime' => [
                        'label' => 'Expiration d’une Safehouse inactive (heures réelles)',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 2160,
                        'help' => '144 = 6 jours sans visite du propriétaire.',
                    ],
                    'SafehouseAllowNonResidential' => [
                        'label' => 'Autoriser les bâtiments non-résidentiels (entrepôts, magasins)',
                        'type' => 'bool',
                    ],
                    'SafehouseAllowTrepass' => [
                        'label' => 'Autoriser les intrus à entrer dans la Safehouse',
                        'type' => 'bool',
                    ],
                    'SafehouseAllowLoot' => [
                        'label' => 'Autoriser les intrus à fouiller les conteneurs',
                        'type' => 'bool',
                    ],
                    'SafehouseAllowFire' => [
                        'label' => 'Autoriser les dégâts de feu sur les Safehouses',
                        'type' => 'bool',
                    ],
                    'SafehouseAllowRespawn' => [
                        'label' => 'Autoriser la réapparition dans sa Safehouse',
                        'type' => 'bool',
                    ],
                    'DisableSafehouseWhenPlayerConnected' => [
                        'label' => 'Désactiver la protection quand un membre est en ligne',
                        'type' => 'bool',
                    ],
                    'Faction' => [
                        'label' => 'Activer les Factions',
                        'type' => 'bool',
                    ],
                    'FactionDaySurvivedToCreate' => [
                        'label' => 'Jours survécus requis pour fonder une faction',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 100,
                    ],
                    'FactionPlayersRequiredForTag' => [
                        'label' => 'Membres requis pour afficher le Tag de faction',
                        'type' => 'int',
                        'min' => 1,
                        'max' => 50,
                    ],
                ],
            ],
            'loot_backups' => [
                'title' => 'Respawn Butin (.ini) & Sauvegardes',
                'description' => 'Fréquence d’enregistrement du monde, backups automatiques au démarrage et réapparition serveur.',
                'fields' => [
                    'HoursForLootRespawn' => [
                        'label' => 'Heures en jeu pour le respawn du butin (0 = désactivé)',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 8760,
                    ],
                    'MaxItemsForLootRespawn' => [
                        'label' => 'Seuil max d’objets dans un conteneur pour qu’il respawn',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 50,
                    ],
                    'ConstructionPreventsLootRespawn' => [
                        'label' => 'Les constructions de joueurs bloquent le respawn de la zone',
                        'type' => 'bool',
                    ],
                    'SaveWorldEveryMinutes' => [
                        'label' => 'Sauvegarde auto de la carte toutes les X minutes',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 240,
                    ],
                    'BackupsOnStart' => [
                        'label' => 'Créer un backup complet à chaque démarrage',
                        'type' => 'bool',
                        'help' => 'Attention sur Pelican : peut remplir le disque si le monde est lourd et BackupsCount élevé.',
                    ],
                    'BackupsCount' => [
                        'label' => 'Nombre maximum de backups conservés',
                        'type' => 'int',
                        'min' => 1,
                        'max' => 30,
                    ],
                    'BackupsOnVersionChange' => [
                        'label' => 'Backup automatique lors d’une mise à jour du jeu',
                        'type' => 'bool',
                    ],
                    'BackupsPeriod' => [
                        'label' => 'Période de backup à chaud en minutes (0 = désactivé)',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 1440,
                    ],
                ],
            ],
            'network_chat' => [
                'title' => 'Réseau, RCON & Voix (VOIP)',
                'description' => 'Ports réseau, administration RCON, chat global et chat vocal 3D de proximité.',
                'fields' => [
                    'DefaultPort' => [
                        'label' => 'Port principal UDP',
                        'type' => 'int',
                        'min' => 1024,
                        'max' => 65535,
                        'help' => 'Attention : doit correspondre à l’allocation principale configurée dans Pelican.',
                    ],
                    'UDPPort' => [
                        'label' => 'Port secondaire Steam UDP',
                        'type' => 'int',
                        'min' => 1024,
                        'max' => 65535,
                    ],
                    'RCONPort' => [
                        'label' => 'Port RCON',
                        'type' => 'int',
                        'min' => 1024,
                        'max' => 65535,
                    ],
                    'RCONPassword' => [
                        'label' => 'Mot de passe RCON',
                        'type' => 'text',
                    ],
                    'PingLimit' => [
                        'label' => 'Limite de ping (ms, 0 = désactivé)',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 2000,
                    ],
                    'GlobalChat' => [
                        'label' => 'Activer le Chat Global (/all)',
                        'type' => 'bool',
                    ],
                    'VoiceEnable' => [
                        'label' => 'Activer le Chat Vocal en jeu (VOIP)',
                        'type' => 'bool',
                    ],
                    'Voice3D' => [
                        'label' => 'Audio vocal directionnel 3D',
                        'type' => 'bool',
                    ],
                    'VoiceMinDistance' => [
                        'label' => 'Distance vocale volume plein',
                        'type' => 'float',
                        'min' => 1,
                        'max' => 200,
                    ],
                    'VoiceMaxDistance' => [
                        'label' => 'Portée vocale maximale',
                        'type' => 'float',
                        'min' => 10,
                        'max' => 500,
                    ],
                    'BadWordPolicy' => [
                        'label' => 'Sanction filtre de mots interdits',
                        'type' => 'select',
                        'options' => [
                            '1' => '1 — Bannir',
                            '2' => '2 — Expulser (Kick)',
                            '3' => '3 — Journaliser (Log)',
                            '4' => '4 — Muter / Masquer',
                        ],
                    ],
                ],
            ],
            'anticheat_b42' => [
                'title' => 'Anti-Cheat Build 42',
                'description' => 'Nouveau système Anti-Cheat granulaire de la Build 42 (remplace les anciens AntiCheatProtectionType1–24). Passez sur "3 — Log" si un mod déclenche des expulsions injustifiées.',
                'fields' => [
                    'AntiCheatChecksum' => [
                        'label' => 'AntiCheatChecksum (Fichiers & Scripts)',
                        'type' => 'select',
                        'options' => $ac,
                        'help' => 'Recommandé sur 3 (Log) ou 4 (Désactivé) sur les serveurs très moddés.',
                    ],
                    'AntiCheatXP' => [
                        'label' => 'AntiCheatXP (Gains d’expérience rapides)',
                        'type' => 'select',
                        'options' => $ac,
                        'help' => 'Attention : si vous mettez un multiplicateur XP élevé ou des mods de livres, passez sur 3 (Log).',
                    ],
                    'AntiCheatSpeed' => [
                        'label' => 'AntiCheatSpeed (Vitesse déplacement / Véhicules)',
                        'type' => 'select',
                        'options' => $ac,
                    ],
                    'AntiCheatHit' => [
                        'label' => 'AntiCheatHit (Dégâts & Armes moddées)',
                        'type' => 'select',
                        'options' => $ac,
                        'help' => 'Passez sur 3 (Log) si vous utilisez des mods d’armes à feu (Brita, Firearms B42, etc.).',
                    ],
                    'AntiCheatPlayer' => [
                        'label' => 'AntiCheatPlayer (Sync stats & états joueur)',
                        'type' => 'select',
                        'options' => $ac,
                    ],
                    'AntiCheatPermission' => [
                        'label' => 'AntiCheatPermission (Commandes Admin & Debug)',
                        'type' => 'select',
                        'options' => $ac,
                    ],
                    'AntiCheatSafeHouse' => [
                        'label' => 'AntiCheatSafeHouse (Protection d’abri)',
                        'type' => 'select',
                        'options' => $ac,
                    ],
                    'AntiCheatSafety' => [
                        'label' => 'AntiCheatSafety (Toggle sécurité PvP)',
                        'type' => 'select',
                        'options' => $ac,
                    ],
                    'AntiCheatNoClip' => [
                        'label' => 'AntiCheatNoClip (Traversée des murs)',
                        'type' => 'select',
                        'options' => $ac,
                        'help' => 'Par défaut 4 (Désactivé par The Indie Stone en B42 pour éviter les bugs en caves/étages).',
                    ],
                    'AntiCheatPacketException' => [
                        'label' => 'AntiCheatPacketException (Paquets réseau moddés)',
                        'type' => 'select',
                        'options' => $ac,
                        'help' => 'Garder sur 3 ou 4 avec des mods réseau.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Catalogue complet de <server>_SandboxVars.lua pour Project Zomboid Build 42 (VERSION = 6).
     * Les clés imbriquées sont notées en notation pointée (ex: ZombieLore.Speed, MultiplierConfig.Global).
     *
     * @return array<string, array{
     *     title: string,
     *     description: string,
     *     fields: array<string, array{label: string, type: string, help?: string, options?: array<int|string, string>, min?: float|int, max?: float|int, step?: float|int}>
     * }>
     */
    public static function getSandboxCategories(): array
    {
        return [
            'world_time' => [
                'title' => 'Monde, Temps & Eau / Électricité',
                'description' => 'Durée du jour, date de départ, coupure d’eau et d’électricité, météo et groupes électrogènes.',
                'fields' => [
                    'DayLength' => [
                        'label' => 'Durée d’une journée en jeu',
                        'type' => 'select_int',
                        'options' => [
                            1 => '15 minutes',
                            2 => '30 minutes',
                            3 => '1 heure (Défaut B41)',
                            4 => '1 heure 30 (Défaut Build 42)',
                            5 => '2 heures',
                            6 => '3 heures',
                            7 => '4 heures',
                            8 => '5 heures',
                            9 => '6 heures',
                            10 => '7 heures',
                            11 => '8 heures',
                            12 => '9 heures',
                            13 => '10 heures',
                            14 => '11 heures',
                            15 => '12 heures',
                            26 => 'Temps réel (24 heures)',
                        ],
                    ],
                    'StartMonth' => [
                        'label' => 'Mois de départ',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
                            5 => 'Mai', 6 => 'Juin', 7 => 'Juillet (Défaut)', 8 => 'Août',
                            9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
                        ],
                    ],
                    'StartDay' => [
                        'label' => 'Jour du mois de départ',
                        'type' => 'int',
                        'min' => 1,
                        'max' => 31,
                    ],
                    'StartTime' => [
                        'label' => 'Heure de départ',
                        'type' => 'select_int',
                        'options' => [
                            1 => '07h00', 2 => '09h00 (Défaut)', 3 => '12h00',
                            4 => '14h00', 5 => '17h00', 6 => '21h00',
                            7 => '00h00 (Minuit)', 8 => '02h00', 9 => '05h00',
                        ],
                    ],
                    'WaterShut' => [
                        'label' => 'Tranche de coupure de l’eau',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Immédiate',
                            2 => '0 à 30 jours (Défaut)',
                            3 => '0 à 2 mois',
                            4 => '0 à 6 mois',
                            5 => '0 à 1 an',
                            6 => '0 à 5 ans',
                            7 => '2 à 6 mois',
                            8 => '6 à 12 mois',
                            9 => 'Jamais / Désactivé (B42)',
                        ],
                    ],
                    'WaterShutModifier' => [
                        'label' => 'Jour exact de coupure d’eau (WaterShutModifier)',
                        'type' => 'int',
                        'min' => -1,
                        'max' => 3650,
                        'help' => 'Nombre de jours précis (ex: 14 par défaut). Mettez -1 pour coupé dès le départ.',
                    ],
                    'ElecShut' => [
                        'label' => 'Tranche de coupure de l’électricité',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Immédiate',
                            2 => '0 à 30 jours (Défaut)',
                            3 => '0 à 2 mois',
                            4 => '0 à 6 mois',
                            5 => '0 à 1 an',
                            6 => '0 à 5 ans',
                            7 => '2 à 6 mois',
                            8 => '6 à 12 mois',
                            9 => 'Jamais / Désactivé (B42)',
                        ],
                    ],
                    'ElecShutModifier' => [
                        'label' => 'Jour exact de coupure électrique (ElecShutModifier)',
                        'type' => 'int',
                        'min' => -1,
                        'max' => 3650,
                    ],
                    'NightDarkness' => [
                        'label' => 'Obscurité nocturne',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Noir complet (Pitch Black)',
                            2 => 'Sombre',
                            3 => 'Normale (Défaut)',
                            4 => 'Claire',
                        ],
                    ],
                    'Temperature' => [
                        'label' => 'Température globale',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Très froid', 2 => 'Froid', 3 => 'Normale', 4 => 'Chaud', 5 => 'Très chaud',
                        ],
                    ],
                    'Rain' => [
                        'label' => 'Fréquence de la pluie',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Très sec', 2 => 'Sec', 3 => 'Normale', 4 => 'Pluvieux', 5 => 'Très pluvieux',
                        ],
                    ],
                    'ErosionSpeed' => [
                        'label' => 'Vitesse de l’érosion naturelle (végétation/fissures)',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Très rapide (20 jours)',
                            2 => 'Rapide (50 jours)',
                            3 => 'Normale (100 jours)',
                            4 => 'Lente (200 jours)',
                            5 => 'Très lente (500 jours)',
                        ],
                    ],
                    'FireSpread' => [
                        'label' => 'Propagation du feu',
                        'type' => 'bool',
                    ],
                    'GeneratorSpawning' => [
                        'label' => 'Apparition des groupes électrogènes',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Extrêmement rare', 2 => 'Rare', 3 => 'Parfois (Défaut)',
                            4 => 'Souvent', 5 => 'Très abondant', 6 => 'Aucun',
                        ],
                    ],
                    'GeneratorFuelConsumption' => [
                        'label' => 'Consommation essence des générateurs',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 10.0,
                        'step' => 0.1,
                        'help' => '1.0 par défaut (réduisez à 0.3–0.5 sur un serveur 24/7).',
                    ],
                    'AllowExteriorGenerator' => [
                        'label' => 'Générateurs alimentent l’extérieur (pompes à essence)',
                        'type' => 'bool',
                    ],
                ],
            ],
            'build42_features' => [
                'title' => 'Nouveautés Build 42 (Fatigue musculaire, Caves, Rats & Élevage)',
                'description' => 'Toutes les mécaniques exclusives de la Build 42 : courbatures, sous-sols procéduraux, bâtiments pré-pillés, vermine et animaux.',
                'fields' => [
                    'MuscleStrainFactor' => [
                        'label' => 'Courbatures & Fatigue musculaire (MuscleStrainFactor)',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 10.0,
                        'step' => 0.1,
                        'help' => '1.0 par défaut. Mettez 0.5 pour adoucir ou 0.0 pour désactiver la fatigue musculaire B42.',
                    ],
                    'DiscomfortFactor' => [
                        'label' => 'Inconfort des armures / vêtements lourds (DiscomfortFactor)',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 10.0,
                        'step' => 0.1,
                        'help' => '1.0 par défaut. Mettez 0.0 pour porter des armures lourdes sans malus d’humeur.',
                    ],
                    'WoundInfectionFactor' => [
                        'label' => 'Impact des infections de plaies (WoundInfectionFactor)',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 10.0,
                        'step' => 0.1,
                    ],
                    'Basement.SpawnFrequency' => [
                        'label' => 'Fréquence des Caves & Sous-sols procéduraux',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Jamais',
                            2 => 'Extrêmement rare',
                            3 => 'Rare',
                            4 => 'Parfois (Défaut B42)',
                            5 => 'Fréquent',
                            6 => 'Très fréquent',
                            7 => 'Toujours (partout où possible)',
                        ],
                    ],
                    'MaximumLooted' => [
                        'label' => 'Chance max de bâtiments déjà pré-pillés (%)',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 200,
                        'help' => 'En B42, les bâtiments découverts tard peuvent être déjà fouillés par des PNJ passés avant vous. Mettez 0 pour désactiver !',
                    ],
                    'DaysUntilMaximumLooted' => [
                        'label' => 'Jours avant d’atteindre le pré-pillage maximum',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 3650,
                    ],
                    'MaximumRatIndex' => [
                        'label' => 'Niveau maximum d’infestation de rats / vermine',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 100,
                        'help' => '0 = pas d’infestation de rats dans les bâtiments abandonnés.',
                    ],
                    'DaysUntilMaximumRatIndex' => [
                        'label' => 'Jours avant l’infestation maximale de rats',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 3650,
                    ],
                    'SeeNotLearntRecipe' => [
                        'label' => 'Afficher les recettes de craft non apprises',
                        'type' => 'bool',
                        'help' => 'Permet de voir dans le menu d’artisanat B42 ce qu’il vous manque pour apprendre une recette.',
                    ],
                    'EasyClimbing' => [
                        'label' => 'Escalade simplifiée des clôtures',
                        'type' => 'bool',
                    ],
                    'AnimalRanchChance' => [
                        'label' => 'Apparition d’animaux d’élevage dans les fermes',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Jamais', 2 => 'Très rare', 3 => 'Rare',
                            4 => 'Parfois', 5 => 'Souvent', 6 => 'Toujours (Défaut)',
                        ],
                    ],
                    'AnimalStatsModifier' => [
                        'label' => 'Vitesse évolution faim/soif des animaux',
                        'type' => 'select_int',
                        'options' => [
                            1 => 'Très rapide', 2 => 'Rapide', 3 => 'Normale',
                            4 => 'Lente (Recommandé multi)', 5 => 'Très lente',
                        ],
                    ],
                    'AnimalMetaPredator' => [
                        'label' => 'Attaques de prédateurs nocturnes sur le bétail',
                        'type' => 'bool',
                    ],
                ],
            ],
            'zombies_pop' => [
                'title' => 'Population & Réapparition Zombie',
                'description' => 'Densité globale, pic de population et règles de réapparition (ZombieConfig).',
                'fields' => [
                    'Zombies' => [
                        'label' => 'Préréglage de population Zombie',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Insensée (Insane)',
                            2 => '2 — Très élevée',
                            3 => '3 — Élevée',
                            4 => '4 — Normale (Défaut)',
                            5 => '5 — Faible',
                            6 => '6 — Aucun zombie',
                        ],
                    ],
                    'Distribution' => [
                        'label' => 'Répartition géographique',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Concentrée en ville (Urban Focused)',
                            2 => '2 — Uniforme partout',
                        ],
                    ],
                    'ZombieConfig.PopulationMultiplier' => [
                        'label' => 'Multiplicateur global de population',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 4.0,
                        'step' => 0.05,
                        'help' => '0.65 = Normal Build 42, 1.0 = Élevé, 2.0+ = Horde massive.',
                    ],
                    'ZombieConfig.PopulationStartMultiplier' => [
                        'label' => 'Multiplicateur au Jour 1',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 4.0,
                        'step' => 0.1,
                    ],
                    'ZombieConfig.PopulationPeakMultiplier' => [
                        'label' => 'Multiplicateur au Jour de Pic',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 4.0,
                        'step' => 0.1,
                    ],
                    'ZombieConfig.PopulationPeakDay' => [
                        'label' => 'Jour du pic de population',
                        'type' => 'int',
                        'min' => 1,
                        'max' => 365,
                    ],
                    'ZombieConfig.RespawnHours' => [
                        'label' => 'Heures entre deux vagues de respawn (0 = Aucun respawn !)',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 8760.0,
                        'step' => 1.0,
                        'help' => '72.0 par défaut. Mettez 0.0 pour pouvoir nettoyer définitivement une ville.',
                    ],
                    'ZombieConfig.RespawnUnseenHours' => [
                        'label' => 'Heures sans visite avant qu’un chunk puisse respawn',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 8760.0,
                        'step' => 1.0,
                    ],
                    'ZombieConfig.RespawnMultiplier' => [
                        'label' => 'Fraction de population régénérée par cycle',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 1.0,
                        'step' => 0.05,
                    ],
                    'ZombieConfig.RallyGroupSize' => [
                        'label' => 'Taille des groupes / hordes au repos (0 = dispersés)',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 1000,
                    ],
                    'HoursForCorpseRemoval' => [
                        'label' => 'Disparition automatique des cadavres (heures en jeu)',
                        'type' => 'float',
                        'min' => -1.0,
                        'max' => 2000.0,
                        'step' => 12.0,
                        'help' => '216.0 par défaut (9 jours). Réduire améliore les FPS serveur.',
                    ],
                ],
            ],
            'zombie_lore' => [
                'title' => 'Comportement & Lore Zombie',
                'description' => 'Vitesse (Sprinters / Marcheurs), infection du virus Knox, vue, ouïe et résistance.',
                'fields' => [
                    'ZombieLore.Speed' => [
                        'label' => 'Vitesse des zombies',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Sprinters (Coureurs)',
                            2 => '2 — Marcheurs rapides (Fast Shamblers)',
                            3 => '3 — Traînards lents (Shamblers)',
                            4 => '4 — Aléatoire (Utilise % Sprinters B42)',
                        ],
                    ],
                    'ZombieLore.SprinterPercentage' => [
                        'label' => 'Pourcentage de Sprinters (si Vitesse = Aléatoire)',
                        'type' => 'int',
                        'min' => 0,
                        'max' => 100,
                        'help' => 'Nouveauté B42 : permet par ex. 5% de sprinters parmi les marcheurs !',
                    ],
                    'ZombieLore.Strength' => [
                        'label' => 'Force des zombies',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Surhumaine', 2 => '2 — Normale', 3 => '3 — Faible', 4 => '4 — Aléatoire',
                        ],
                    ],
                    'ZombieLore.Toughness' => [
                        'label' => 'Résistance des zombies',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Coriaces', 2 => '2 — Normale', 3 => '3 — Fragiles', 4 => '4 — Aléatoire',
                        ],
                    ],
                    'ZombieLore.Transmission' => [
                        'label' => 'Transmission du virus zombie',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Sang + Salive (Griffures & Morsures)',
                            2 => '2 — Salive uniquement (Morsures seules !)',
                            3 => '3 — Tout le monde est déjà infecté',
                            4 => '4 — Aucune transmission (Immunité au virus)',
                        ],
                    ],
                    'ZombieLore.Mortality' => [
                        'label' => 'Létalité / Temps avant zombification',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Instantanée', 2 => '2 — 0 à 30 secondes', 3 => '3 — 0 à 1 minute',
                            4 => '4 — 0 à 12 heures', 5 => '5 — 2 à 3 jours (Défaut)',
                            6 => '6 — 1 à 2 semaines', 7 => '7 — Jamais mortel',
                        ],
                    ],
                    'ZombieLore.Cognition' => [
                        'label' => 'Intelligence (Ouverture des portes)',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Naviguer + Ouvrir les portes !',
                            2 => '2 — Naviguer',
                            3 => '3 — Basique (Défaut)',
                            4 => '4 — Aléatoire',
                        ],
                    ],
                    'ZombieLore.Sight' => [
                        'label' => 'Vue',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Aigle', 2 => '2 — Normale', 3 => '3 — Mauvaise', 4 => '4 — Aléatoire',
                        ],
                    ],
                    'ZombieLore.Hearing' => [
                        'label' => 'Ouïe',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Ultra-précise', 2 => '2 — Normale', 3 => '3 — Mauvaise', 4 => '4 — Aléatoire',
                        ],
                    ],
                    'ZombieLore.Memory' => [
                        'label' => 'Mémoire de poursuite',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Longue', 2 => '2 — Normale', 3 => '3 — Courte', 4 => '4 — Aucune', 5 => '5 — Aléatoire',
                        ],
                    ],
                    'ZombieLore.ZombiesDragDown' => [
                        'label' => 'Mise à terre mortelle par un groupe (Drag Down)',
                        'type' => 'bool',
                    ],
                    'ZombieLore.ZombiesFenceLunge' => [
                        'label' => 'Attaque au sol après franchissement de clôture',
                        'type' => 'bool',
                    ],
                    'ZombieLore.TriggerHouseAlarm' => [
                        'label' => 'Les zombies peuvent déclencher les alarmes de maison',
                        'type' => 'bool',
                    ],
                    'ZombieLore.ThumpNoChasing' => [
                        'label' => 'Attaquent les constructions joueurs sans voir personne',
                        'type' => 'bool',
                    ],
                ],
            ],
            'character_combat' => [
                'title' => 'Personnage, Combat & Événements',
                'description' => 'Multi-hit, points de traits gratuits, nutrition, hélicoptère et méta-événements.',
                'fields' => [
                    'MultiHitZombies' => [
                        'label' => 'Coups multiples en mêlée (Multi-Hit)',
                        'type' => 'bool',
                        'help' => 'Permet de repousser/frapper plusieurs zombies d’un coup avec les armes lourdes.',
                    ],
                    'RearVulnerability' => [
                        'label' => 'Vulnérabilité aux attaques dans le dos',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Faible', 2 => '2 — Moyenne', 3 => '3 — Élevée (Défaut)',
                        ],
                    ],
                    'CharacterFreePoints' => [
                        'label' => 'Points de traits bonus à la création du perso',
                        'type' => 'int',
                        'min' => -100,
                        'max' => 100,
                    ],
                    'StarterKit' => [
                        'label' => 'Kit de départ (Sac à dos, batte, eau, chips)',
                        'type' => 'bool',
                    ],
                    'AllClothesUnlocked' => [
                        'label' => 'Débloquer tous les vêtements à la création',
                        'type' => 'bool',
                    ],
                    'Nutrition' => [
                        'label' => 'Système de nutrition & calories (Prise/perte de poids)',
                        'type' => 'bool',
                    ],
                    'StatsDecrease' => [
                        'label' => 'Vitesse de la faim / soif / fatigue',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Très rapide', 2 => '2 — Rapide', 3 => '3 — Normale', 4 => '4 — Lente', 5 => '5 — Très lente',
                        ],
                    ],
                    'Helicopter' => [
                        'label' => 'Événement Hélicoptère',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Jamais',
                            2 => '2 — Une seule fois (Défaut)',
                            3 => '3 — Parfois (Récurrent !)',
                            4 => '4 — Souvent (Récurrent)',
                        ],
                    ],
                    'MetaEvent' => [
                        'label' => 'Méta-événements (coups de feu / cris au loin)',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Jamais', 2 => '2 — Parfois (Défaut)', 3 => '3 — Souvent',
                        ],
                    ],
                ],
            ],
            'loot_b42' => [
                'title' => 'Rareté du Butin Build 42 (0.0 – 4.0)',
                'description' => 'La Build 42 remplace l’ancienne échelle 1–7 par des multiplicateurs décimaux précis (0.4 = Rare, 0.6–0.8 = Normal, 1.5 = Abondant, 3.0+ = Très abondant).',
                'fields' => [
                    'FoodLootNew' => ['label' => 'Nourriture fraîche (FoodLootNew)', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'CannedFoodLootNew' => ['label' => 'Conserves & Non-périssables', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'WeaponLootNew' => ['label' => 'Armes de mêlée', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'RangedWeaponLootNew' => ['label' => 'Armes à feu', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'AmmoLootNew' => ['label' => 'Munitions', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'MedicalLootNew' => ['label' => 'Médicaments & Premiers soins', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'SurvivalGearsLootNew' => ['label' => 'Équipement de survie (Sacs, tentes, pêche)', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'MechanicsLootNew' => ['label' => 'Pièces mécaniques & Auto', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'ToolLootNew' => ['label' => 'Outils (Marteaux, scies, masses)', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'MaterialLootNew' => ['label' => 'Matériaux d’artisanat B42', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'SkillBookLootNew' => ['label' => 'Livres de compétences', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'RecipeResourceLootNew' => ['label' => 'Magazines de recettes & Schémas', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'LiteratureLootNew' => ['label' => 'Littérature & Livres de détente', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'ClothingLootNew' => ['label' => 'Vêtements & Sacs', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'ContainerLootNew' => ['label' => 'Conteneurs & Sacs', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'CookwareLootNew' => ['label' => 'Ustensiles de cuisine', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'FarmingLootNew' => ['label' => 'Graines & Agriculture', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'KeyLootNew' => ['label' => 'Clés', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'MediaLootNew' => ['label' => 'VHS & CDs', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                    'OtherLootNew' => ['label' => 'Autres objets divers', 'type' => 'float', 'min' => 0.0, 'max' => 4.0, 'step' => 0.1],
                ],
            ],
            'xp_b42' => [
                'title' => 'Multiplicateurs XP Build 42 (MultiplierConfig)',
                'description' => 'Contrôlez le multiplicateur d’XP global ou ajustez finement chaque compétence (incluant Forge, Maçonnerie, Poterie et Élevage B42).',
                'fields' => [
                    'MultiplierConfig.Global' => [
                        'label' => 'Multiplicateur XP Global',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 1000.0,
                        'step' => 0.25,
                        'help' => 'Ex: 2.0 double tous les gains d’expérience si GlobalToggle est activé.',
                    ],
                    'MultiplierConfig.GlobalToggle' => [
                        'label' => 'Appliquer le multiplicateur global à toutes les compétences',
                        'type' => 'bool',
                        'help' => 'Désactivez si vous souhaitez utiliser des multiplicateurs différents par métier ci-dessous.',
                    ],
                    'MultiplierConfig.Fitness' => ['label' => 'Forme physique (Fitness)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Strength' => ['label' => 'Force (Strength)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Sprinting' => ['label' => 'Course (Sprinting)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Nimble' => ['label' => 'Vivacité (Nimble)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Aiming' => ['label' => 'Visée (Aiming)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Reloading' => ['label' => 'Rechargement (Reloading)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Woodwork' => ['label' => 'Menuiserie (Carpentry)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Mechanics' => ['label' => 'Mécanique', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.MetalWelding' => ['label' => 'Soudure / Métallurgie', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Blacksmith' => ['label' => 'Forge (Blacksmith — B42)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Masonry' => ['label' => 'Maçonnerie (Masonry — B42)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Pottery' => ['label' => 'Poterie (Pottery — B42)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Carving' => ['label' => 'Sculpture bois/os (Carving — B42)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Husbandry' => ['label' => 'Élevage / Soin animal (Husbandry — B42)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Butchering' => ['label' => 'Boucherie / Dépeçage (Butchering — B42)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Electricity' => ['label' => 'Électricité', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Tailoring' => ['label' => 'Couture (Tailoring)', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Cooking' => ['label' => 'Cuisine', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Farming' => ['label' => 'Agriculture', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                    'MultiplierConfig.Doctor' => ['label' => 'Premiers secours', 'type' => 'float', 'min' => 0.0, 'max' => 100.0, 'step' => 0.5],
                ],
            ],
            'vehicles' => [
                'title' => 'Véhicules',
                'description' => 'Taux d’apparition des voitures, essence disponible, état mécanique et embouteillages.',
                'fields' => [
                    'EnableVehicles' => [
                        'label' => 'Activer les véhicules',
                        'type' => 'bool',
                    ],
                    'CarSpawnRate' => [
                        'label' => 'Taux d’apparition des véhicules',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Aucun', 2 => '2 — Très faible', 3 => '3 — Faible',
                            4 => '4 — Normal (Défaut)', 5 => '5 — Élevé',
                        ],
                    ],
                    'ChanceHasGas' => [
                        'label' => 'Chance d’avoir de l’essence dans le réservoir',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Faible', 2 => '2 — Normale', 3 => '3 — Élevée',
                        ],
                    ],
                    'InitialGas' => [
                        'label' => 'Quantité d’essence initiale',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Très faible', 2 => '2 — Faible', 3 => '3 — Normale',
                            4 => '4 — Élevée', 5 => '5 — Presque plein', 6 => '6 — Plein',
                        ],
                    ],
                    'CarGeneralCondition' => [
                        'label' => 'État mécanique général des voitures',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Très mauvais', 2 => '2 — Mauvais', 3 => '3 — Normal',
                            4 => '4 — Bon', 5 => '5 — Très bon',
                        ],
                    ],
                    'CarGasConsumption' => [
                        'label' => 'Multiplicateur consommation carburant',
                        'type' => 'float',
                        'min' => 0.0,
                        'max' => 10.0,
                        'step' => 0.1,
                    ],
                    'LockedCar' => [
                        'label' => 'Fréquence des portières verrouillées',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Jamais', 2 => '2 — Extrêmement rare', 3 => '3 — Rare',
                            4 => '4 — Parfois', 5 => '5 — Souvent', 6 => '6 — Très souvent',
                        ],
                    ],
                    'CarAlarm' => [
                        'label' => 'Fréquence des alarmes de voiture',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Jamais', 2 => '2 — Extrêmement rare', 3 => '3 — Rare',
                            4 => '4 — Parfois', 5 => '5 — Souvent', 6 => '6 — Très souvent',
                        ],
                    ],
                    'TrafficJam' => [
                        'label' => 'Carambolages / épaves sur les autoroutes',
                        'type' => 'bool',
                    ],
                    'RecentlySurvivorVehicles' => [
                        'label' => 'Véhicules de survivants (bien entretenus)',
                        'type' => 'select_int',
                        'options' => [
                            1 => '1 — Aucun', 2 => '2 — Faible', 3 => '3 — Normal', 4 => '4 — Élevé',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Retourne une carte 'Path.To.Key' => 'float'|'int'|'bool'|'string' pour la sérialisation Lua typée.
     *
     * @return array<string, string>
     */
    public static function getSandboxFlatTypes(): array
    {
        $types = [
            'VERSION' => 'int',
        ];

        foreach (self::getSandboxCategories() as $category) {
            foreach ($category['fields'] as $key => $field) {
                $types[$key] = match ($field['type']) {
                    'float' => 'float',
                    'int', 'select_int' => 'int',
                    'bool' => 'bool',
                    default => 'string',
                };
            }
        }

        return $types;
    }

    /**
     * Préréglages rapides (Presets) Build 42 applicables en un clic dans l'onglet Sandbox.
     *
     * @return array<string, array{label: string, description: string, overrides: array<string, mixed>}>
     */
    public static function getSandboxPresets(): array
    {
        return [
            'apocalypse_b42' => [
                'label' => 'Apocalypse B42 (Officiel)',
                'description' => 'Expérience officielle Build 42 : pas de multi-hit, marcheurs rapides, butin standard 0.6.',
                'overrides' => [
                    'Zombies' => 4,
                    'MultiHitZombies' => false,
                    'MuscleStrainFactor' => 1.0,
                    'DiscomfortFactor' => 1.0,
                    'MaximumLooted' => 50,
                    'ZombieConfig.PopulationMultiplier' => 0.65,
                    'ZombieConfig.RespawnHours' => 72.0,
                    'ZombieLore.Speed' => 2,
                    'ZombieLore.Transmission' => 1,
                    'MultiplierConfig.Global' => 1.0,
                    'MultiplierConfig.GlobalToggle' => true,
                    'FoodLootNew' => 0.6,
                    'CannedFoodLootNew' => 0.6,
                    'WeaponLootNew' => 0.6,
                    'RangedWeaponLootNew' => 0.6,
                    'AmmoLootNew' => 0.6,
                    'MedicalLootNew' => 0.6,
                ],
            ],
            'coop_balanced' => [
                'label' => 'Survie Coop Équilibré (Recommandé)',
                'description' => 'Multi-hit activé, infection par morsure seule, courbatures adoucies (0.6), XP x2 et pas de pré-pillage.',
                'overrides' => [
                    'Zombies' => 4,
                    'MultiHitZombies' => true,
                    'StarterKit' => false,
                    'MuscleStrainFactor' => 0.6,
                    'DiscomfortFactor' => 0.5,
                    'MaximumLooted' => 0,
                    'SeeNotLearntRecipe' => true,
                    'GeneratorFuelConsumption' => 0.5,
                    'ZombieConfig.PopulationMultiplier' => 0.75,
                    'ZombieConfig.RespawnHours' => 0.0,
                    'ZombieLore.Speed' => 2,
                    'ZombieLore.Transmission' => 2,
                    'MultiplierConfig.Global' => 2.0,
                    'MultiplierConfig.GlobalToggle' => true,
                    'FoodLootNew' => 0.8,
                    'CannedFoodLootNew' => 0.8,
                    'WeaponLootNew' => 0.8,
                    'RangedWeaponLootNew' => 0.8,
                    'AmmoLootNew' => 1.0,
                    'MedicalLootNew' => 0.8,
                    'ToolLootNew' => 0.9,
                    'MaterialLootNew' => 1.0,
                ],
            ],
            'chill_builder' => [
                'label' => 'Chill / Craft & Construction B42',
                'description' => 'Idéal pour découvrir la forge, l’élevage et la construction B42 : zombies lents, XP x3, butin abondant.',
                'overrides' => [
                    'Zombies' => 5,
                    'MultiHitZombies' => true,
                    'StarterKit' => true,
                    'AllClothesUnlocked' => true,
                    'CharacterFreePoints' => 8,
                    'MuscleStrainFactor' => 0.2,
                    'DiscomfortFactor' => 0.0,
                    'MaximumLooted' => 0,
                    'MaximumRatIndex' => 0,
                    'WaterShut' => 7,
                    'ElecShut' => 7,
                    'WaterShutModifier' => 180,
                    'ElecShutModifier' => 180,
                    'ZombieConfig.PopulationMultiplier' => 0.35,
                    'ZombieConfig.RespawnHours' => 0.0,
                    'ZombieLore.Speed' => 3,
                    'ZombieLore.Strength' => 3,
                    'ZombieLore.Transmission' => 4,
                    'MultiplierConfig.Global' => 3.0,
                    'MultiplierConfig.GlobalToggle' => true,
                    'FoodLootNew' => 1.4,
                    'CannedFoodLootNew' => 1.4,
                    'WeaponLootNew' => 1.4,
                    'ToolLootNew' => 1.6,
                    'MaterialLootNew' => 1.8,
                    'SkillBookLootNew' => 1.5,
                    'RecipeResourceLootNew' => 1.5,
                ],
            ],
            'hardcore_nightmare' => [
                'label' => 'Cauchemar Hardcore (10% Sprinters)',
                'description' => 'Nuits noires, 10% de sprinters aléatoires, eau/élec coupées rapidement, butin très rare (0.3).',
                'overrides' => [
                    'Zombies' => 3,
                    'MultiHitZombies' => false,
                    'NightDarkness' => 1,
                    'WaterShut' => 2,
                    'ElecShut' => 2,
                    'WaterShutModifier' => 3,
                    'ElecShutModifier' => 3,
                    'MuscleStrainFactor' => 1.2,
                    'MaximumLooted' => 75,
                    'Helicopter' => 3,
                    'ZombieConfig.PopulationMultiplier' => 1.3,
                    'ZombieConfig.RespawnHours' => 72.0,
                    'ZombieLore.Speed' => 4,
                    'ZombieLore.SprinterPercentage' => 10,
                    'ZombieLore.Cognition' => 2,
                    'MultiplierConfig.Global' => 1.0,
                    'MultiplierConfig.GlobalToggle' => true,
                    'FoodLootNew' => 0.3,
                    'CannedFoodLootNew' => 0.3,
                    'WeaponLootNew' => 0.3,
                    'RangedWeaponLootNew' => 0.3,
                    'AmmoLootNew' => 0.3,
                    'MedicalLootNew' => 0.3,
                ],
            ],
        ];
    }

    /**
     * Structure SandboxVars par défaut pour Build 42 (VERSION = 6).
     *
     * @return array<string, mixed>
     */
    public static function getDefaultB42SandboxData(): array
    {
        return [
            'VERSION' => 6,
            'Zombies' => 4,
            'Distribution' => 1,
            'ZombieRespawn' => 2,
            'ZombieMigrate' => true,
            'DayLength' => 4,
            'StartYear' => 1,
            'StartMonth' => 7,
            'StartDay' => 9,
            'StartTime' => 2,
            'WaterShut' => 2,
            'ElecShut' => 2,
            'WaterShutModifier' => 14,
            'ElecShutModifier' => 14,
            'FoodLootNew' => 0.6,
            'LiteratureLootNew' => 0.6,
            'SkillBookLootNew' => 0.6,
            'RecipeResourceLootNew' => 0.6,
            'MedicalLootNew' => 0.6,
            'SurvivalGearsLootNew' => 0.6,
            'CannedFoodLootNew' => 0.6,
            'WeaponLootNew' => 0.6,
            'RangedWeaponLootNew' => 0.6,
            'AmmoLootNew' => 0.6,
            'MechanicsLootNew' => 0.6,
            'OtherLootNew' => 0.6,
            'ClothingLootNew' => 0.6,
            'ContainerLootNew' => 0.6,
            'KeyLootNew' => 0.6,
            'MediaLootNew' => 0.6,
            'MementoLootNew' => 0.6,
            'CookwareLootNew' => 0.6,
            'MaterialLootNew' => 0.6,
            'FarmingLootNew' => 0.6,
            'ToolLootNew' => 0.6,
            'Temperature' => 3,
            'Rain' => 3,
            'ErosionSpeed' => 3,
            'ErosionDays' => 0,
            'Farming' => 3,
            'CompostTime' => 2,
            'StatsDecrease' => 3,
            'NatureAbundance' => 3,
            'Alarm' => 4,
            'LockedHouses' => 6,
            'StarterKit' => false,
            'Nutrition' => true,
            'FoodRotSpeed' => 3,
            'FridgeFactor' => 3,
            'SeenHoursPreventLootRespawn' => 0,
            'WorldItemRemovalList' => 'Base.Hat,Base.Glasses,Base.Maggots',
            'HoursForWorldItemRemoval' => 24.0,
            'ItemRemovalListBlacklistToggle' => false,
            'TimeSinceApo' => 1,
            'PlantResilience' => 3,
            'PlantAbundance' => 3,
            'EndRegen' => 3,
            'Helicopter' => 2,
            'MetaEvent' => 2,
            'SleepingEvent' => 1,
            'GeneratorSpawning' => 3,
            'GeneratorFuelConsumption' => 1.0,
            'AnnotatedMapChance' => 4,
            'CharacterFreePoints' => 0,
            'ConstructionBonusPoints' => 3,
            'NightDarkness' => 3,
            'NightLength' => 3,
            'InjurySeverity' => 2,
            'BoneFracture' => true,
            'HoursForCorpseRemoval' => 216.0,
            'DecayingCorpseHealthImpact' => 3,
            'BloodLevel' => 3,
            'ClothingDegradation' => 3,
            'FireSpread' => true,
            'DaysForRottenFoodRemoval' => -1,
            'AllowExteriorGenerator' => true,
            'MaxFogIntensity' => 1,
            'MaxRainFxIntensity' => 1,
            'EnableSnowOnGround' => true,
            'MultiHitZombies' => false,
            'RearVulnerability' => 3,
            'AttackBlockMovements' => true,
            'AllClothesUnlocked' => false,
            'EnableTaintedWaterText' => true,
            'CarSpawnRate' => 4,
            'ChanceHasGas' => 2,
            'InitialGas' => 3,
            'FuelStationGas' => 5,
            'CarGasConsumption' => 1.0,
            'LockedCar' => 4,
            'CarGeneralCondition' => 3,
            'CarDamageOnImpact' => 3,
            'DamageToPlayerFromHitByACar' => 1,
            'TrafficJam' => true,
            'CarAlarm' => 3,
            'PlayerDamageFromCrash' => true,
            'SirenShutoffHours' => 0.0,
            'RecentlySurvivorVehicles' => 2,
            'EnableVehicles' => true,
            'EnablePoisoning' => 1,
            'MaggotSpawn' => 1,
            'LightBulbLifespan' => 1.0,
            'MuscleStrainFactor' => 1.0,
            'DiscomfortFactor' => 1.0,
            'WoundInfectionFactor' => 0.0,
            'NoBlackClothes' => true,
            'EasyClimbing' => false,
            'MaximumFireFuelHours' => 8,
            'MaximumLooted' => 50,
            'DaysUntilMaximumLooted' => 90,
            'RuralLooted' => 0.5,
            'MaximumDiminishedLoot' => 0,
            'DaysUntilMaximumDiminishedLoot' => 3650,
            'MaximumRatIndex' => 25,
            'DaysUntilMaximumRatIndex' => 90,
            'MetaKnowledge' => 3,
            'SeeNotLearntRecipe' => true,
            'AnimalStatsModifier' => 4,
            'AnimalMetaStatsModifier' => 4,
            'AnimalPregnancyTime' => 2,
            'AnimalAgeModifier' => 3,
            'AnimalMilkIncModifier' => 3,
            'AnimalWoolIncModifier' => 3,
            'AnimalRanchChance' => 6,
            'AnimalGrassRegrowTime' => 240,
            'AnimalMetaPredator' => false,
            'AnimalMatingSeason' => true,
            'AnimalEggHatchTime' => 2,
            'Basement' => [
                'SpawnFrequency' => 4,
            ],
            'ZombieLore' => [
                'Speed' => 2,
                'SprinterPercentage' => 0,
                'Strength' => 2,
                'Toughness' => 2,
                'Transmission' => 1,
                'Mortality' => 5,
                'Reanimate' => 3,
                'Cognition' => 3,
                'CrawlUnderVehicle' => 5,
                'Memory' => 2,
                'Sight' => 2,
                'Hearing' => 2,
                'Smell' => 2,
                'ThumpNoChasing' => false,
                'ThumpOnConstruction' => true,
                'ActiveOnly' => 1,
                'TriggerHouseAlarm' => false,
                'ZombiesDragDown' => true,
                'ZombiesCrawlersDragDown' => false,
                'ZombiesFenceLunge' => true,
                'DisableFakeDead' => 1,
                'ZombiesArmorFactor' => 2.0,
                'ZombiesMaxDefense' => 85,
                'ChanceOfAttachedWeapon' => 6,
                'ZombiesFallDamage' => 1.0,
                'FenceThumpersRequired' => 50,
                'FenceDamageMultiplier' => 1.0,
            ],
            'ZombieConfig' => [
                'PopulationMultiplier' => 0.65,
                'PopulationStartMultiplier' => 1.0,
                'PopulationPeakMultiplier' => 1.5,
                'PopulationPeakDay' => 28,
                'RespawnHours' => 72.0,
                'RespawnUnseenHours' => 16.0,
                'RespawnMultiplier' => 0.1,
                'RedistributeHours' => 12.0,
                'FollowSoundDistance' => 100,
                'RallyGroupSize' => 20,
                'RallyGroupSizeVariance' => 50,
                'RallyTravelDistance' => 20,
                'RallyGroupSeparation' => 15,
                'RallyGroupRadius' => 3,
                'ZombiesCountBeforeDelete' => 300,
            ],
            'MultiplierConfig' => [
                'Global' => 1.0,
                'GlobalToggle' => true,
                'Fitness' => 1.0,
                'Strength' => 1.0,
                'Sprinting' => 1.0,
                'Lightfoot' => 1.0,
                'Nimble' => 1.0,
                'Sneak' => 1.0,
                'Axe' => 1.0,
                'Blunt' => 1.0,
                'SmallBlunt' => 1.0,
                'LongBlade' => 1.0,
                'SmallBlade' => 1.0,
                'Spear' => 1.0,
                'Maintenance' => 1.0,
                'Woodwork' => 1.0,
                'Cooking' => 1.0,
                'Farming' => 1.0,
                'Doctor' => 1.0,
                'Electricity' => 1.0,
                'MetalWelding' => 1.0,
                'Mechanics' => 1.0,
                'Tailoring' => 1.0,
                'Aiming' => 1.0,
                'Reloading' => 1.0,
                'Fishing' => 1.0,
                'Trapping' => 1.0,
                'PlantScavenging' => 1.0,
                'FlintKnapping' => 1.0,
                'Masonry' => 1.0,
                'Pottery' => 1.0,
                'Carving' => 1.0,
                'Husbandry' => 1.0,
                'Tracking' => 1.0,
                'Blacksmith' => 1.0,
                'Butchering' => 1.0,
                'Glassmaking' => 1.0,
            ],
        ];
    }
}
