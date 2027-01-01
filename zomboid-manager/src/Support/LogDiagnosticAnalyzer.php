<?php

namespace Segners\ZomboidManager\Support;

class LogDiagnosticAnalyzer
{
    private const MAX_TAIL_BYTES = 80000;
    private const MAX_ERRORS = 25;

    /**
     * Analyse les derniers logs serveur (server-console.txt et *_DebugLog-server.txt)
     * pour détecter la version de Project Zomboid, ZombieBuddy et les mods provoquant des erreurs Lua.
     *
     * @param array<int, array<string, mixed>> $managedMods
     * @return array{
     *     source_file: ?string,
     *     detected_version: ?string,
     *     zombiebuddy_loaded: bool,
     *     lua_errors: array<int, array{header: string, snippet: string}>,
     *     culprit_mods: array<int, array{identifier: string, label: string, count: int}>,
     *     error: ?string
     * }
     */
    public static function analyzeServerLogs(
        WingsZomboidRepository $repo,
        object $server,
        string $serverDir,
        array $managedMods = []
    ): array {
        $result = [
            'source_file' => null,
            'detected_version' => null,
            'zombiebuddy_loaded' => false,
            'lua_errors' => [],
            'culprit_mods' => [],
            'error' => null,
        ];

        $cacheRoot = $repo->getCacheRootDir($serverDir);
        $sourcePath = null;
        $rawContent = null;

        // 1) Priorité à <cacheRoot>/server-console.txt
        $consolePath = "{$cacheRoot}/server-console.txt";
        $consoleRaw = $repo->tryReadFile($server, $consolePath);
        if ($consoleRaw !== null && trim($consoleRaw) !== '') {
            $sourcePath = '/' . ltrim($consolePath, '/');
            $rawContent = $consoleRaw;
        }

        // 2) Sinon (ou en complément), chercher le fichier *_DebugLog-server.txt le plus récent dans <cacheRoot>/Logs
        $logsDir = "{$cacheRoot}/Logs";
        $logEntries = $repo->tryListDirectory($server, $logsDir);
        if ($logEntries !== null) {
            $debugLogs = [];
            foreach ($logEntries as $entry) {
                if (!$repo->isEntryFile($entry)) {
                    continue;
                }
                $name = $repo->getEntryName($entry);
                if (stripos($name, 'DebugLog-server') !== false && str_ends_with(strtolower($name), '.txt')) {
                    $mtime = is_array($entry)
                        ? (string) ($entry['modified_at'] ?? $entry['created_at'] ?? '')
                        : (string) ($entry->modified_at ?? $entry->created_at ?? '');
                    $debugLogs[] = [
                        'name' => $name,
                        'mtime' => $mtime,
                        'path' => "{$logsDir}/{$name}",
                    ];
                }
            }

            if (!empty($debugLogs)) {
                usort($debugLogs, function (array $a, array $b): int {
                    if ($a['mtime'] !== '' && $b['mtime'] !== '' && $a['mtime'] !== $b['mtime']) {
                        return strcmp($b['mtime'], $a['mtime']);
                    }
                    return strcmp($b['name'], $a['name']);
                });

                $newest = $debugLogs[0];
                $debugRaw = $repo->tryReadFile($server, $newest['path']);
                if ($debugRaw !== null && trim($debugRaw) !== '') {
                    if ($rawContent === null) {
                        $sourcePath = '/' . ltrim($newest['path'], '/');
                        $rawContent = $debugRaw;
                    } else {
                        // Conserver server-console.txt comme source principale mais analyser aussi la fin du DebugLog
                        $sourcePath .= ' + /' . ltrim($newest['path'], '/');
                        $rawContent = substr($rawContent, -self::MAX_TAIL_BYTES) . "\n" . substr($debugRaw, -self::MAX_TAIL_BYTES);
                    }
                }
            }
        }

        if ($rawContent === null || trim($rawContent) === '') {
            $result['error'] = "Aucun fichier log trouvé dans /{$cacheRoot}/server-console.txt ni dans /{$logsDir}/. Démarrez le serveur au moins une fois pour générer les logs.";
            return $result;
        }

        $result['source_file'] = $sourcePath;

        // Détecter la version depuis le début (ou l'ensemble) du fichier avant de tronquer
        $headSlice = strlen($rawContent) > 25000 ? substr($rawContent, 0, 25000) : $rawContent;
        $tailSlice = strlen($rawContent) > self::MAX_TAIL_BYTES ? substr($rawContent, -self::MAX_TAIL_BYTES) : $rawContent;

        if (preg_match('/version\s*=\s*([0-9]+\.[0-9]+(?:\.[0-9]+)?)/i', $headSlice, $m)) {
            $result['detected_version'] = $m[1];
        } elseif (preg_match('/Project\s+Zomboid[^\r\n]{0,60}(42\.\d+(?:\.\d+)?)/i', $headSlice, $m)) {
            $result['detected_version'] = $m[1];
        } elseif (preg_match('/version\s*=\s*([0-9]+\.[0-9]+(?:\.[0-9]+)?)/i', $tailSlice, $m)) {
            $result['detected_version'] = $m[1];
        }

        if (stripos($headSlice, 'ZombieBuddy') !== false || stripos($tailSlice, 'ZombieBuddy') !== false) {
            $result['zombiebuddy_loaded'] = true;
        }

        // Indexer les mods connus pour des correspondances propres Mod ID / Workshop ID -> Titre
        $knownLabels = [];
        $knownModIdLookup = [];
        foreach ($managedMods as $mod) {
            $wid = (string) ($mod['workshop_id'] ?? '');
            $title = (string) ($mod['title'] ?? '');
            if ($wid !== '' && $title !== '') {
                $knownLabels[$wid] = "{$title} (#{$wid})";
            }
            foreach (($mod['mod_ids'] ?? []) as $mid) {
                $midStr = trim((string) $mid);
                if ($midStr !== '' && strlen($midStr) >= 3) {
                    $knownModIdLookup[strtolower($midStr)] = [
                        'identifier' => $midStr,
                        'label' => $title !== '' ? "{$midStr} — {$title}" : $midStr,
                    ];
                }
            }
        }

        // Parcourir les lignes de la fin des logs à la recherche d'erreurs Lua et exceptions
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $tailSlice));
        $lineCount = count($lines);
        $errorPattern = '/(?:STACK TRACE|ERROR:|KahluaException|attempted index|Object tried to call nil|java\.lang\.[A-Za-z]*Exception|NullPointerException)/i';

        $seenErrors = [];
        $collectedErrors = [];
        $culpritCounts = [];
        $culpritLabels = [];

        for ($i = 0; $i < $lineCount; $i++) {
            $line = trim($lines[$i]);
            if ($line === '' || !preg_match($errorPattern, $line)) {
                continue;
            }

            // Capturer jusqu'à 3 lignes de contexte suivant la ligne d'erreur
            $contextLines = [$line];
            for ($offset = 1; $offset <= 3 && ($i + $offset) < $lineCount; $offset++) {
                $nextTrim = trim($lines[$i + $offset]);
                if ($nextTrim !== '') {
                    $contextLines[] = $nextTrim;
                }
            }
            $snippet = implode("\n", $contextLines);

            // Clé de déduplication (ignorer les horodatages en début de ligne)
            $normKey = strtolower(preg_replace('/^\[[^\]]+\]\s*/', '', $line) ?? $line);
            $normKey = substr($normKey, 0, 140);

            if (!isset($seenErrors[$normKey])) {
                $seenErrors[$normKey] = true;
                $collectedErrors[] = [
                    'header' => strlen($line) > 180 ? (substr($line, 0, 177) . '...') : $line,
                    'snippet' => strlen($snippet) > 650 ? (substr($snippet, 0, 647) . '...') : $snippet,
                ];
            }

            // Extraire les mods potentiellement coupables dans le snippet
            $matchedInSnippet = [];

            if (preg_match_all('#workshop/content/108600/(\d{7,12})#i', $snippet, $wMatches)) {
                foreach ($wMatches[1] as $wid) {
                    $matchedInSnippet[$wid] = $knownLabels[$wid] ?? "Workshop #{$wid}";
                }
            }

            if (preg_match_all('#/mods/([^/\s\\\\:]+)#i', $snippet, $mMatches)) {
                foreach ($mMatches[1] as $modFolder) {
                    $folderKey = strtolower(trim($modFolder));
                    if ($folderKey === '' || in_array($folderKey, ['media', 'lua', 'client', 'server', 'shared', '42', 'common'], true)) {
                        continue;
                    }
                    if (isset($knownModIdLookup[$folderKey])) {
                        $info = $knownModIdLookup[$folderKey];
                        $matchedInSnippet[$info['identifier']] = $info['label'];
                    } else {
                        $matchedInSnippet[$modFolder] = $modFolder;
                    }
                }
            }

            // Chercher également un Mod ID exact dans la stacktrace
            $lowerSnippet = strtolower($snippet);
            foreach ($knownModIdLookup as $lowerMid => $info) {
                if (isset($matchedInSnippet[$info['identifier']])) {
                    continue;
                }
                if (strlen($lowerMid) >= 5 && str_contains($lowerSnippet, $lowerMid)) {
                    $matchedInSnippet[$info['identifier']] = $info['label'];
                }
            }

            foreach ($matchedInSnippet as $ident => $label) {
                $culpritCounts[$ident] = ($culpritCounts[$ident] ?? 0) + 1;
                $culpritLabels[$ident] = $label;
            }
        }

        // Garder les 25 dernières erreurs uniques
        if (count($collectedErrors) > self::MAX_ERRORS) {
            $collectedErrors = array_slice($collectedErrors, -self::MAX_ERRORS);
        }
        $result['lua_errors'] = array_reverse($collectedErrors);

        // Trier les mods suspects du plus fréquent au moins fréquent
        arsort($culpritCounts);
        $culprits = [];
        foreach (array_slice($culpritCounts, 0, 12, true) as $ident => $count) {
            $culprits[] = [
                'identifier' => (string) $ident,
                'label' => (string) ($culpritLabels[$ident] ?? $ident),
                'count' => (int) $count,
            ];
        }
        $result['culprit_mods'] = $culprits;

        return $result;
    }
}
