<?php

namespace Segners\ZomboidManager\Support;

use Illuminate\Support\Facades\Http;

class ZombieBuddyInstaller
{
    public const WORKSHOP_ID = '3619862853';
    public const MOD_ID = 'ZombieBuddy';
    public const LAUNCHER_JSON = 'ProjectZomboid64.json';
    public const ROOT_JAR_NAME = 'ZombieBuddy.jar';

    /**
     * Inspecte l'état actuel de ZombieBuddy sur le serveur dédié Linux (Pelican / Wings).
     *
     * @return array{
     *     launcher_json_exists: bool,
     *     agent_active: bool,
     *     current_vm_arg: ?string,
     *     current_policy: string,
     *     root_jar_exists: bool,
     *     workshop_jar_path: ?string
     * }
     */
    public static function inspectStatus(
        WingsZomboidRepository $repo,
        object $server,
        ?string $workshopDir
    ): array {
        $status = [
            'launcher_json_exists' => false,
            'agent_active' => false,
            'current_vm_arg' => null,
            'current_policy' => 'allow-all',
            'root_jar_exists' => self::fileExistsWithMinSize($repo, $server, '', self::ROOT_JAR_NAME, 1024),
            'workshop_jar_path' => self::findWorkshopJarPath($repo, $server, $workshopDir),
        ];

        $jsonRaw = $repo->tryReadFile($server, self::LAUNCHER_JSON);
        if ($jsonRaw !== null) {
            $status['launcher_json_exists'] = true;
            $decoded = json_decode($jsonRaw, true);
            if (is_array($decoded) && !empty($decoded['vmArgs']) && is_array($decoded['vmArgs'])) {
                foreach ($decoded['vmArgs'] as $arg) {
                    $argStr = (string) $arg;
                    if (stripos($argStr, '-javaagent:') === 0 && stripos($argStr, 'ZombieBuddy') !== false) {
                        $status['agent_active'] = true;
                        $status['current_vm_arg'] = $argStr;
                        if (preg_match('/policy=([a-z\-]+)/i', $argStr, $m)) {
                            $status['current_policy'] = strtolower($m[1]);
                        }
                        break;
                    }
                }
            }
        }

        return $status;
    }

    /**
     * Active ZombieBuddy (-javaagent) sur le serveur dédié Linux en gérant intelligemment le cycle SteamCMD.
     *
     * @return array{
     *     status: 'enabled'|'needs_first_boot'|'error',
     *     vm_arg?: string,
     *     jar_source?: string,
     *     message: string
     * }
     */
    public static function enableOnServer(
        WingsZomboidRepository $repo,
        object $server,
        ?string $workshopDir,
        string $policy = 'allow-all'
    ): array {
        $policy = in_array($policy, ['allow-all', 'deny-new', 'prompt'], true) ? $policy : 'allow-all';

        $jsonRaw = $repo->tryReadFile($server, self::LAUNCHER_JSON);
        if ($jsonRaw === null) {
            return [
                'status' => 'error',
                'message' => 'Fichier /ProjectZomboid64.json introuvable à la racine du serveur (le serveur dédié Project Zomboid est-il installé ?).',
            ];
        }

        $decoded = json_decode($jsonRaw, true);
        if (!is_array($decoded) || !isset($decoded['vmArgs']) || !is_array($decoded['vmArgs'])) {
            return [
                'status' => 'error',
                'message' => 'Structure JSON inattendue dans /ProjectZomboid64.json (clé "vmArgs" absente).',
            ];
        }

        // 1) Localiser ZombieBuddy.jar (priorité au Workshop téléchargé par SteamCMD pour toujours avoir la version à jour)
        $workshopJarPath = self::findWorkshopJarPath($repo, $server, $workshopDir);
        $targetJarForJvm = null;
        $jarSourceLabel = '';

        if ($workshopJarPath !== null) {
            // Copier la dernière version depuis le Workshop vers /ZombieBuddy.jar
            $copiedOk = self::copyJarToRoot($repo, $server, $workshopJarPath);
            if ($copiedOk) {
                $targetJarForJvm = self::ROOT_JAR_NAME;
                $jarSourceLabel = "copié depuis /{$workshopJarPath}";
            } else {
                // Fallback direct vers le chemin relatif du Workshop (supporté nativement par la JVM)
                $targetJarForJvm = ltrim($workshopJarPath, '/');
                $jarSourceLabel = "lié directement à /{$workshopJarPath}";
            }
        } elseif (self::fileExistsWithMinSize($repo, $server, '', self::ROOT_JAR_NAME, 1024)) {
            $targetJarForJvm = self::ROOT_JAR_NAME;
            $jarSourceLabel = 'présent à la racine (/ZombieBuddy.jar)';
        } else {
            // Tenter un téléchargement direct depuis GitHub Releases au cas où un asset ZombieBuddy.jar est publié
            if (self::tryDownloadJarFromGithubRelease($repo, $server)) {
                $targetJarForJvm = self::ROOT_JAR_NAME;
                $jarSourceLabel = 'téléchargé depuis GitHub Releases';
            }
        }

        // Si ZombieBuddy.jar n'est toujours pas sur le disque : NE PAS ajouter -javaagent tout de suite sinon Java refusera de démarrer !
        if ($targetJarForJvm === null) {
            return [
                'status' => 'needs_first_boot',
                'message' => 'Étape 1/2 effectuée : ZombieBuddy (3619862853) a été placé en #1 dans votre .ini et DoLuaChecksum désactivé ! Démarrez maintenant votre serveur une première fois pour que SteamCMD télécharge ZombieBuddy.jar, puis recliquez sur ce bouton pour activer -javaagent.',
            ];
        }

        // 2) Injecter proprement -javaagent en tête de "vmArgs" dans ProjectZomboid64.json (sans le "--" client !)
        $vmArg = "-javaagent:{$targetJarForJvm}=policy={$policy},frontend=console";

        $cleanedVmArgs = [];
        foreach ($decoded['vmArgs'] as $existingArg) {
            $argStr = (string) $existingArg;
            if (stripos($argStr, '-javaagent:') === 0 && stripos($argStr, 'ZombieBuddy') !== false) {
                continue;
            }
            $cleanedVmArgs[] = $existingArg;
        }

        array_unshift($cleanedVmArgs, $vmArg);
        $decoded['vmArgs'] = array_values($cleanedVmArgs);

        $updatedJson = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($updatedJson)) {
            return [
                'status' => 'error',
                'message' => 'Impossible de sérialiser ProjectZomboid64.json.',
            ];
        }

        $repo->writeFile($server, self::LAUNCHER_JSON, $updatedJson . "\n", true);

        // 3) Si un script StartServer64.sh / start-server.sh appelle directement jre64/bin/java (rare sur Pelican, mais possible sur certains Eggs custom)
        self::patchShellScriptsIfDirectJava($repo, $server, $vmArg);

        return [
            'status' => 'enabled',
            'vm_arg' => $vmArg,
            'jar_source' => $jarSourceLabel,
            'message' => "ZombieBuddy est actif côté serveur ({$jarSourceLabel}) ! Argument JVM injecté dans ProjectZomboid64.json : {$vmArg}. Redémarrez le serveur pour appliquer.",
        ];
    }

    /**
     * Désactive proprement l'agent Java ZombieBuddy dans ProjectZomboid64.json (et scripts .sh éventuels).
     *
     * @return array{status: string, message: string}
     */
    public static function disableOnServer(WingsZomboidRepository $repo, object $server): array
    {
        $jsonRaw = $repo->tryReadFile($server, self::LAUNCHER_JSON);
        if ($jsonRaw === null) {
            return [
                'status' => 'error',
                'message' => 'Fichier /ProjectZomboid64.json introuvable.',
            ];
        }

        $decoded = json_decode($jsonRaw, true);
        if (is_array($decoded) && isset($decoded['vmArgs']) && is_array($decoded['vmArgs'])) {
            $decoded['vmArgs'] = array_values(array_filter(
                $decoded['vmArgs'],
                fn ($arg) => !(stripos((string) $arg, '-javaagent:') === 0 && stripos((string) $arg, 'ZombieBuddy') !== false)
            ));

            $updatedJson = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (is_string($updatedJson)) {
                $repo->writeFile($server, self::LAUNCHER_JSON, $updatedJson . "\n", true);
            }
        }

        self::unpatchShellScripts($repo, $server);

        return [
            'status' => 'disabled',
            'message' => 'L’argument -javaagent de ZombieBuddy a été retiré de ProjectZomboid64.json.',
        ];
    }

    /**
     * Cherche ZombieBuddy.jar dans le dossier Steam Workshop 3619862853 sur Wings.
     */
    public static function findWorkshopJarPath(
        WingsZomboidRepository $repo,
        object $server,
        ?string $workshopDir
    ): ?string {
        if ($workshopDir === null || trim($workshopDir) === '') {
            $workshopDir = $repo->detectWorkshopContentDir($server);
        }
        if ($workshopDir === null) {
            return null;
        }

        $base = trim($workshopDir, '/') . '/' . self::WORKSHOP_ID;
        if ($repo->tryListDirectory($server, $base) === null) {
            return null;
        }

        // Chemins standards connus de ZombieBuddy (B42 & multi-layout)
        $knownDirs = [
            "{$base}/mods/ZombieBuddy/libs",
            "{$base}/mods/ZombieBuddy/42/libs",
            "{$base}/mods/ZombieBuddy/42.0/libs",
            "{$base}/mods/ZombieBuddy/common/libs",
            "{$base}/mods/ZombieBuddy",
        ];

        foreach ($knownDirs as $dir) {
            if (self::fileExistsWithMinSize($repo, $server, $dir, self::ROOT_JAR_NAME, 1024)) {
                return "{$dir}/" . self::ROOT_JAR_NAME;
            }
        }

        // Scan récursif léger jusqu'à profondeur 4 si l'auteur change de sous-dossier
        return self::findFileRecursive($repo, $server, $base, self::ROOT_JAR_NAME, 0, 4);
    }

    private static function copyJarToRoot(
        WingsZomboidRepository $repo,
        object $server,
        string $sourceJarPath
    ): bool {
        $bytes = $repo->tryReadFile($server, $sourceJarPath);
        // Vérifier l'en-tête magique ZIP/JAR "PK\x03\x04"
        if ($bytes === null || strlen($bytes) < 1024 || !str_starts_with($bytes, "PK\x03\x04")) {
            return false;
        }

        $expectedSize = strlen($bytes);
        try {
            $repo->writeFile($server, self::ROOT_JAR_NAME, $bytes, false);
        } catch (\Throwable) {
            return false;
        }

        // Vérifier que la taille écrite sur le disque Wings correspond exactement à l'octet près
        return self::fileExistsWithExactSize($repo, $server, '', self::ROOT_JAR_NAME, $expectedSize);
    }

    private static function tryDownloadJarFromGithubRelease(
        WingsZomboidRepository $repo,
        object $server
    ): bool {
        try {
            $resp = Http::timeout(8)
                ->withUserAgent('Pelican-ZomboidStudio/1.0')
                ->get('https://api.github.com/repos/zed-0xff/ZombieBuddy/releases/latest');

            if (!$resp->successful()) {
                return false;
            }

            $assets = $resp->json('assets', []);
            if (!is_array($assets)) {
                return false;
            }

            $jarUrl = null;
            foreach ($assets as $asset) {
                $name = (string) ($asset['name'] ?? '');
                if (strcasecmp($name, 'ZombieBuddy.jar') === 0 && !empty($asset['browser_download_url'])) {
                    $jarUrl = (string) $asset['browser_download_url'];
                    break;
                }
            }

            if ($jarUrl === null) {
                return false;
            }

            $jarResp = Http::timeout(20)
                ->withUserAgent('Pelican-ZomboidStudio/1.0')
                ->get($jarUrl);

            if (!$jarResp->successful()) {
                return false;
            }

            $bytes = $jarResp->body();
            if (strlen($bytes) < 1024 || !str_starts_with($bytes, "PK\x03\x04")) {
                return false;
            }

            $repo->writeFile($server, self::ROOT_JAR_NAME, $bytes, false);
            return self::fileExistsWithExactSize($repo, $server, '', self::ROOT_JAR_NAME, strlen($bytes));
        } catch (\Throwable) {
            return false;
        }
    }

    private static function patchShellScriptsIfDirectJava(
        WingsZomboidRepository $repo,
        object $server,
        string $vmArg
    ): void {
        foreach (['StartServer64.sh', 'start-server.sh'] as $scriptName) {
            $raw = $repo->tryReadFile($server, $scriptName);
            if ($raw === null || !str_contains($raw, 'jre64/bin/java')) {
                continue;
            }

            // Forcer les fins de ligne LF UNIX (\n)
            $normalized = str_replace(["\r\n", "\r"], "\n", $raw);
            // Retirer un ancien -javaagent ZombieBuddy éventuel
            $normalized = preg_replace('/\s*"-javaagent:[^"]*ZombieBuddy[^"]*"|\s*-javaagent:\S*ZombieBuddy\S*/i', '', $normalized) ?? $normalized;
            // Insérer juste après jre64/bin/java
            $patched = preg_replace('#(jre64/bin/java\b)#', '$1 "' . $vmArg . '"', $normalized, 1);
            if (is_string($patched) && $patched !== $raw) {
                $repo->writeFile($server, $scriptName, $patched, true);
            }
        }
    }

    private static function unpatchShellScripts(WingsZomboidRepository $repo, object $server): void
    {
        foreach (['StartServer64.sh', 'start-server.sh'] as $scriptName) {
            $raw = $repo->tryReadFile($server, $scriptName);
            if ($raw === null || stripos($raw, 'ZombieBuddy') === false) {
                continue;
            }

            $normalized = str_replace(["\r\n", "\r"], "\n", $raw);
            $cleaned = preg_replace('/\s*"-javaagent:[^"]*ZombieBuddy[^"]*"|\s*-javaagent:\S*ZombieBuddy\S*/i', '', $normalized);
            if (is_string($cleaned) && $cleaned !== $normalized) {
                $repo->writeFile($server, $scriptName, $cleaned, false);
            }
        }
    }

    private static function findFileRecursive(
        WingsZomboidRepository $repo,
        object $server,
        string $dir,
        string $targetName,
        int $depth,
        int $maxDepth
    ): ?string {
        if ($depth > $maxDepth) {
            return null;
        }

        $entries = $repo->tryListDirectory($server, $dir);
        if ($entries === null) {
            return null;
        }

        $subdirs = [];
        foreach ($entries as $entry) {
            $name = is_array($entry) ? (string) ($entry['name'] ?? '') : (string) ($entry->name ?? '');
            if ($name === '') {
                continue;
            }

            $isDir = false;
            if (is_array($entry)) {
                $isDir = ($entry['directory'] ?? null) === true
                    || ($entry['is_file'] ?? null) === false
                    || ($entry['file'] ?? null) === false
                    || (($entry['mime'] ?? '') === 'inode/directory');
            } elseif (is_object($entry)) {
                $isDir = ($entry->directory ?? false) === true || (($entry->file ?? true) === false);
            }

            if (!$isDir && strcasecmp($name, $targetName) === 0) {
                return trim($dir, '/') . '/' . $name;
            }
            if ($isDir) {
                $subdirs[] = trim($dir, '/') . '/' . $name;
            }
        }

        foreach ($subdirs as $sub) {
            $found = self::findFileRecursive($repo, $server, $sub, $targetName, $depth + 1, $maxDepth);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function fileExistsWithMinSize(
        WingsZomboidRepository $repo,
        object $server,
        string $dir,
        string $fileName,
        int $minBytes
    ): bool {
        $size = self::getFileSizeInDir($repo, $server, $dir, $fileName);
        return $size !== null && $size >= $minBytes;
    }

    private static function fileExistsWithExactSize(
        WingsZomboidRepository $repo,
        object $server,
        string $dir,
        string $fileName,
        int $exactBytes
    ): bool {
        $size = self::getFileSizeInDir($repo, $server, $dir, $fileName);
        return $size !== null && $size === $exactBytes;
    }

    private static function getFileSizeInDir(
        WingsZomboidRepository $repo,
        object $server,
        string $dir,
        string $fileName
    ): ?int {
        $entries = $repo->tryListDirectory($server, $dir);
        if ($entries === null) {
            return null;
        }

        foreach ($entries as $entry) {
            $name = is_array($entry) ? (string) ($entry['name'] ?? '') : (string) ($entry->name ?? '');
            if (strcasecmp($name, $fileName) === 0) {
                $size = is_array($entry) ? ($entry['size'] ?? null) : ($entry->size ?? null);
                return is_numeric($size) ? (int) $size : 0;
            }
        }

        return null;
    }
}
