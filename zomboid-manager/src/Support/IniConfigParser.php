<?php

namespace Segners\ZomboidManager\Support;

class IniConfigParser
{
    public const VANILLA_BASE_MAP = 'Muldraugh, KY';

    /**
     * Parse un fichier <server>.ini de Project Zomboid sans perdre les commentaires ni l'ordre des lignes.
     *
     * @return array{
     *     values: array<string, string>,
     *     comments: array<string, string>,
     *     lines: array<int, array{type: string, raw?: string, key?: string, value?: string}>
     * }
     */
    public static function parse(string $content): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $rawLines = explode("\n", $normalized);

        $values = [];
        $comments = [];
        $lines = [];
        $pendingCommentBuffer = [];

        foreach ($rawLines as $rawLine) {
            $trimmed = trim($rawLine);

            if ($trimmed === '') {
                $pendingCommentBuffer = [];
                $lines[] = [
                    'type' => 'blank',
                    'raw' => $rawLine,
                ];
                continue;
            }

            if (str_starts_with($trimmed, '#')) {
                $commentText = ltrim(substr($trimmed, 1));
                if ($commentText !== '') {
                    $pendingCommentBuffer[] = $commentText;
                }
                $lines[] = [
                    'type' => 'comment',
                    'raw' => $rawLine,
                ];
                continue;
            }

            $eqPos = strpos($rawLine, '=');
            if ($eqPos !== false) {
                $key = trim(substr($rawLine, 0, $eqPos));
                $val = substr($rawLine, $eqPos + 1);

                if ($key !== '') {
                    $values[$key] = $val;
                    if (!empty($pendingCommentBuffer)) {
                        $comments[$key] = implode(' ', $pendingCommentBuffer);
                    }
                    $pendingCommentBuffer = [];
                    $lines[] = [
                        'type' => 'entry',
                        'key' => $key,
                        'value' => $val,
                    ];
                    continue;
                }
            }

            $pendingCommentBuffer = [];
            $lines[] = [
                'type' => 'raw',
                'raw' => $rawLine,
            ];
        }

        return [
            'values' => $values,
            'comments' => $comments,
            'lines' => $lines,
        ];
    }

    /**
     * Réécrit le fichier .ini en conservant exactement tous les commentaires, l'ordre et les clés existantes,
     * tout en ajoutant proprement à la fin les éventuelles nouvelles clés.
     *
     * @param array<string, mixed> $newValues
     */
    public static function serialize(string $originalContent, array $newValues): string
    {
        $parsed = self::parse($originalContent);
        $writtenKeys = [];
        $outputLines = [];

        foreach ($parsed['lines'] as $line) {
            if ($line['type'] === 'entry') {
                $key = $line['key'];
                $writtenKeys[$key] = true;

                if (array_key_exists($key, $newValues)) {
                    $formatted = self::stringifyIniValue($newValues[$key]);
                    $outputLines[] = $key . '=' . $formatted;
                } else {
                    $outputLines[] = $key . '=' . $line['value'];
                }
            } else {
                $outputLines[] = $line['raw'] ?? '';
            }
        }

        // Ajouter les nouvelles clés qui n'existaient pas encore dans le fichier .ini
        $missingKeys = [];
        foreach ($newValues as $key => $val) {
            $key = trim((string) $key);
            if ($key !== '' && !isset($writtenKeys[$key])) {
                $missingKeys[$key] = self::stringifyIniValue($val);
            }
        }

        if (!empty($missingKeys)) {
            if (!empty($outputLines) && trim((string) end($outputLines)) !== '') {
                $outputLines[] = '';
            }
            foreach ($missingKeys as $key => $val) {
                $outputLines[] = $key . '=' . $val;
            }
        }

        return rtrim(implode("\n", $outputLines), "\n") . "\n";
    }

    public static function stringifyIniValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return '';
        }

        return str_replace(["\r", "\n"], ' ', (string) $value);
    }

    /**
     * Extrait les Mod IDs canoniques (sans l'antislash Build 42) depuis la ligne Mods=
     * Ex: "\tsarslib;\Brita;CommonSense" => ["tsarslib", "Brita", "CommonSense"]
     *
     * @return array<int, string>
     */
    public static function parseModsList(string $rawMods): array
    {
        if (trim($rawMods) === '') {
            return [];
        }

        $parts = explode(';', $rawMods);
        $result = [];
        $seen = [];

        foreach ($parts as $part) {
            $clean = trim($part);
            $clean = ltrim($clean, '\\/');
            $clean = trim($clean);

            if ($clean === '') {
                continue;
            }

            $lower = strtolower($clean);
            if (!isset($seen[$lower])) {
                $seen[$lower] = true;
                $result[] = $clean;
            }
        }

        return $result;
    }

    /**
     * Détecte si la ligne Mods= actuelle utilise la syntaxe Build 42 avec antislash (\modId).
     */
    public static function detectsBuild42Backslash(string $rawMods): bool
    {
        $trimmed = trim($rawMods);
        if ($trimmed === '') {
            return true; // Par défaut Build 42
        }

        return str_contains($trimmed, '\\');
    }

    /**
     * Formate la liste des Mod IDs pour la ligne Mods=
     * En Build 42 : Mods=\tsarslib;\Brita
     *
     * @param array<int, string> $modIds
     */
    public static function formatModsList(array $modIds, bool $useBuild42Backslash = true): string
    {
        $formatted = [];
        $seen = [];

        foreach ($modIds as $modId) {
            $clean = trim((string) $modId);
            $clean = ltrim($clean, '\\/');
            $clean = trim($clean);

            if ($clean === '') {
                continue;
            }

            $lower = strtolower($clean);
            if (isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;

            $formatted[] = $useBuild42Backslash ? ('\\' . $clean) : $clean;
        }

        return implode(';', $formatted);
    }

    /**
     * Extrait les Workshop IDs numériques depuis WorkshopItems=
     *
     * @return array<int, string>
     */
    public static function parseWorkshopIds(string $rawWorkshopItems): array
    {
        if (trim($rawWorkshopItems) === '') {
            return [];
        }

        $parts = preg_split('/[;,\s]+/', trim($rawWorkshopItems)) ?: [];
        $result = [];
        $seen = [];

        foreach ($parts as $part) {
            $clean = trim($part);
            if ($clean !== '' && preg_match('/^\d+$/', $clean) && !isset($seen[$clean])) {
                $seen[$clean] = true;
                $result[] = $clean;
            }
        }

        return $result;
    }

    /**
     * Formate la ligne WorkshopItems= (uniquement chiffres séparés par ';' sans espace ni antislash).
     *
     * @param array<int, string|int> $workshopIds
     */
    public static function formatWorkshopIds(array $workshopIds): string
    {
        $cleanIds = [];
        $seen = [];

        foreach ($workshopIds as $id) {
            $str = trim((string) $id);
            if ($str !== '' && preg_match('/^\d+$/', $str) && !isset($seen[$str])) {
                $seen[$str] = true;
                $cleanIds[] = $str;
            }
        }

        return implode(';', $cleanIds);
    }

    /**
     * Extrait les dossiers de cartes depuis Map=
     *
     * @return array<int, string>
     */
    public static function parseMapsList(string $rawMaps): array
    {
        if (trim($rawMaps) === '') {
            return [self::VANILLA_BASE_MAP];
        }

        $parts = explode(';', $rawMaps);
        $maps = [];
        $seen = [];

        foreach ($parts as $part) {
            $clean = trim($part);
            if ($clean === '') {
                continue;
            }
            $lower = strtolower($clean);
            if (!isset($seen[$lower])) {
                $seen[$lower] = true;
                $maps[] = $clean;
            }
        }

        return empty($maps) ? [self::VANILLA_BASE_MAP] : $maps;
    }

    /**
     * Formate la ligne Map= en garantissant que toutes les maps custom passent AVANT "Muldraugh, KY"
     * (règle critique de Project Zomboid pour ne pas écraser les chunks moddés).
     *
     * @param array<int, string> $maps
     */
    public static function formatMapsList(array $maps): string
    {
        $custom = [];
        $seen = [];
        $baseLower = strtolower(self::VANILLA_BASE_MAP);

        foreach ($maps as $map) {
            $clean = trim((string) $map);
            if ($clean === '') {
                continue;
            }
            $lower = strtolower($clean);
            if ($lower === $baseLower || isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;
            $custom[] = $clean;
        }

        $custom[] = self::VANILLA_BASE_MAP;

        return implode(';', $custom);
    }

    /**
     * Génère un fichier <server>.ini Build 42 propre si le serveur n'a pas encore été démarré.
     */
    public static function generateDefaultB42Ini(string $serverName = 'servertest'): string
    {
        return <<<INI
# Configuration serveur Project Zomboid Build 42 générée par Zomboid Studio
PVP=true
PauseEmpty=true
GlobalChat=true
ChatStreams=s,r,a,w,y,sh,f,all
Open=true
ServerWelcomeMessage=Bienvenue sur {$serverName} ! Survivez aussi longtemps que possible.
AutoCreateUserInWhiteList=false
DisplayUserName=true
ShowFirstAndLastName=false
SpawnPoint=0,0,0
SafetySystem=true
ShowSafety=true
SafetyToggleTimer=2
SafetyCooldownTimer=3
SpawnItems=
DefaultPort=16261
UDPPort=16262
ResetID=100000001
Mods=
Map=Muldraugh, KY
DoLuaChecksum=false
DenyLoginOnOverloadedServer=true
Public=false
PublicName={$serverName}
PublicDescription=Serveur Project Zomboid Build 42
MaxPlayers=16
PingLimit=400
HoursForLootRespawn=0
MaxItemsForLootRespawn=4
ConstructionPreventsLootRespawn=true
DropOffWhiteListAfterDeath=false
NoFire=false
AnnounceDeath=true
MinutesPerPage=1.0
SaveWorldEveryMinutes=15
PlayerSafehouse=true
AdminSafehouse=false
SafehouseAllowTrepass=true
SafehouseAllowFire=true
SafehouseAllowLoot=true
SafehouseAllowRespawn=true
SafehouseDaySurvivedToClaim=0
SafeHouseRemovalTime=144
SafehouseAllowNonResidential=false
AllowDestructionBySledgehammer=true
SledgehammerOnlyInSafehouse=false
KickFastPlayers=false
ServerPlayerID=10000001
RCONPort=27015
RCONPassword=
DiscordEnable=false
Password=
MaxAccountsPerUser=0
AllowCoop=true
SleepAllowed=true
SleepNeeded=false
KnockedDownAllowed=true
SneakModeHideFromOtherPlayers=true
WorkshopItems=
SteamScoreboard=true
SteamVAC=true
UPnP=true
VoiceEnable=true
VoiceMinDistance=10.0
VoiceMaxDistance=100.0
Voice3D=true
SpeedLimit=70.0
LoginQueueEnabled=false
LoginQueueConnectTimeout=60
server_browser_announced_ip=
PlayerRespawnWithSelf=false
PlayerRespawnWithOther=false
FastForwardMultiplier=40.0
DisableSafehouseWhenPlayerConnected=false
TrashDeleteAll=false
PVPMeleeWhileHitReaction=false
MouseOverToSeeDisplayName=true
HidePlayersBehindYou=true
PVPMeleeDamageModifier=30.0
PVPFirearmDamageModifier=50.0
CarEngineAttractionModifier=0.5
PlayerBumpPlayer=false
MapRemotePlayerVisibility=1
BackupsCount=5
BackupsOnStart=true
BackupsOnVersionChange=true
BackupsPeriod=0
PerkLogs=true
ClientCommandFilter=-vehicle.*;+vehicle.damageWindow;+vehicle.fixPart;+vehicle.installPart;+vehicle.uninstallPart
ClientActionLogs=ISEnterVehicle;ISExitVehicle;ISTakeEngineParts;
Faction=true
FactionDaySurvivedToCreate=1
FactionPlayersRequiredForTag=1
BadWordListFile=
GoodWordListFile=
BadWordPolicy=3
WarStartDelay=600
WarDuration=3600
WarSafehouseHitPoints=3
AntiCheatSafety=2
AntiCheatSpeed=2
AntiCheatNoClip=4
AntiCheatHit=2
AntiCheatPacketException=4
AntiCheatPermission=2
AntiCheatXP=2
AntiCheatSafeHouse=2
AntiCheatPlayer=2
AntiCheatChecksum=3
INI . "\n";
    }
}
