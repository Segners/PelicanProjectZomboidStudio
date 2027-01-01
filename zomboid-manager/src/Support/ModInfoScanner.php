<?php

namespace Segners\ZomboidManager\Support;

class ModInfoScanner
{
    /**
     * Frameworks et bibliothèques Project Zomboid connus qui doivent être chargés en premier.
     *
     * @var array<int, string>
     */
    public const KNOWN_FRAMEWORKS = [
        'zombiebuddy',
        'modoptions',
        'tsarslib',
        'moodleframework',
        'radialmenuapi',
        'itemtweakerapi',
        'professionframework',
        'easyconfigchucked',
        'tchernoslib',
        'errorMagnifier',
        'starlitlibrary',
        'neatui_framework',
        'cleanui',
    ];

    /**
     * Parse le contenu d'un fichier mod.info (compatible Build 41 & Build 42).
     *
     * @return array{
     *     id: string,
     *     name: string,
     *     description: string,
     *     require: array<int, string>,
     *     version_min: string,
     *     version_max: string
     * }
     */
    public static function parseModInfo(string $content): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = explode("\n", $normalized);

        $info = [
            'id' => '',
            'name' => '',
            'description' => '',
            'require' => [],
            'version_min' => '',
            'version_max' => '',
        ];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '//')) {
                continue;
            }

            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = strtolower(trim(substr($trimmed, 0, $eqPos)));
            $val = trim(substr($trimmed, $eqPos + 1));

            switch ($key) {
                case 'id':
                    $info['id'] = ltrim($val, '\\/');
                    break;
                case 'name':
                    $info['name'] = $val;
                    break;
                case 'description':
                    $info['description'] = $val;
                    break;
                case 'versionmin':
                    $info['version_min'] = $val;
                    break;
                case 'versionmax':
                    $info['version_max'] = $val;
                    break;
                case 'require':
                    $reqs = preg_split('/[,;]+/', $val) ?: [];
                    foreach ($reqs as $req) {
                        $cleanReq = trim(ltrim(trim($req), '\\/'));
                        if ($cleanReq !== '') {
                            $info['require'][] = $cleanReq;
                        }
                    }
                    break;
            }
        }

        $info['require'] = array_values(array_unique($info['require']));

        return $info;
    }

    /**
     * Fusionne plusieurs mod.info d'un même sous-dossier de mod Build 42
     * (ex: common/mod.info + 42/mod.info + 42.0/mod.info + mod.info racine).
     *
     * @param array<int, array<string, mixed>> $layers Du moins prioritaire (racine/common) au plus prioritaire (42/42.0)
     * @return array{id: string, name: string, description: string, require: array<int, string>, version_min: string}
     */
    public static function mergeModInfoLayers(array $layers): array
    {
        $merged = [
            'id' => '',
            'name' => '',
            'description' => '',
            'require' => [],
            'version_min' => '',
        ];

        foreach ($layers as $layer) {
            if (!empty($layer['id'])) {
                $merged['id'] = (string) $layer['id'];
            }
            if (!empty($layer['name'])) {
                $merged['name'] = (string) $layer['name'];
            }
            if (!empty($layer['description'])) {
                $merged['description'] = (string) $layer['description'];
            }
            if (!empty($layer['version_min'])) {
                $merged['version_min'] = (string) $layer['version_min'];
            }
            if (!empty($layer['require']) && is_array($layer['require'])) {
                $merged['require'] = array_values(array_unique(array_merge($merged['require'], $layer['require'])));
            }
        }

        return $merged;
    }

    /**
     * Extrait intelligemment les Mod IDs et Map Folders mentionnés dans la description Steam Workshop
     * (avant même que le mod ne soit téléchargé sur le serveur !).
     *
     * @return array{
     *     mod_ids: array<int, string>,
     *     map_folders: array<int, string>,
     *     workshop_ids: array<int, string>
     * }
     */
    public static function extractFromSteamDescription(string $description): array
    {
        if (trim($description) === '') {
            return ['mod_ids' => [], 'map_folders' => [], 'workshop_ids' => []];
        }

        // Supprimer les balises BBCode inline ([b], [i], [u], [code]...) sans casser la ligne !
        $clean = preg_replace('/\[\/?(?:b|i|u|strike|spoiler|code|noparse)(?:=[^\]]*)?\]/i', '', $description) ?? $description;
        // Remplacer les cellules de tableaux [td]/[th] par un espace pour garder "Mod ID: xxx" sur la même ligne
        $clean = preg_replace('/\[\/?(?:td|th)(?:=[^\]]*)?\]/i', ' ', $clean) ?? $clean;
        // Remplacer les balises BBCode de bloc par un saut de ligne
        $clean = preg_replace('/\[\/?(?:h1|h2|h3|quote|list|\*|table|tr|hr)(?:=[^\]]*)?\]/i', "\n", $clean) ?? $clean;
        $clean = preg_replace('/\[url(?:=[^\]]*)?\](.*?)\[\/url\]/is', '$1', $clean) ?? $clean;
        $clean = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = str_replace(["\r\n", "\r"], "\n", $clean);

        $modIds = [];
        $mapFolders = [];
        $workshopIds = [];

        $lines = array_values(array_filter(array_map('trim', explode("\n", $clean)), fn ($l) => $l !== ''));
        $lineCount = count($lines);

        for ($idx = 0; $idx < $lineCount; $idx++) {
            $trim = $lines[$idx];

            // Si "Mod ID:" est seul en fin de ligne, regarder la ligne suivante
            if (preg_match('/^(?:[-*•>\s]*)?Mod\s*IDs?\s*[:=]$/i', $trim) && isset($lines[$idx + 1])) {
                $nextLine = $lines[$idx + 1];
                if (!preg_match('/^(Workshop|Mod|Map)\s*(ID|Folder)/i', $nextLine) && strlen($nextLine) <= 80) {
                    $trim .= ' ' . $nextLine;
                    $idx++;
                }
            }

            if (preg_match('/^(?:[-*•>\s]*)?Map\s*Folders?\s*[:=]$/i', $trim) && isset($lines[$idx + 1])) {
                $nextLine = $lines[$idx + 1];
                if (!preg_match('/^(Workshop|Mod|Map)\s*(ID|Folder)/i', $nextLine) && strlen($nextLine) <= 80) {
                    $trim .= ' ' . $nextLine;
                    $idx++;
                }
            }

            // Détection "Mod ID: xxx" même précédé d'un emoji, d'un pipe "|" ou placé sur la même ligne que "Workshop ID: 12345 Mod ID: Viewpoint"
            if (preg_match_all('/Mod\s*ID(?:\(s\)|s)?\s*[:=]\s*([^\r\n|]+)/i', $trim, $allModMatches)) {
                $matchedModId = false;
                foreach ($allModMatches[1] as $rawSegment) {
                    // Couper si "Workshop ID:" ou "Map Folder:" suit sur la même ligne
                    $segment = preg_split('/\b(?:Workshop\s*ID|Map\s*Folder)\b/i', $rawSegment)[0] ?? $rawSegment;
                    $candidates = preg_split('/[;,]+/', trim($segment)) ?: [];
                    foreach ($candidates as $cand) {
                        $id = trim(ltrim(trim($cand), '\\/'));
                        $id = preg_replace('/\s+\(.*?\)$/', '', $id) ?? $id;
                        $id = trim($id, " \t\"'`");
                        if ($id !== '' && strlen($id) <= 80 && !preg_match('/^(none|n\/a|tbd)$/i', $id)) {
                            $modIds[] = $id;
                            $matchedModId = true;
                        }
                    }
                }
            }

            // Détection directe d'un exemple "Mods=\ModA;\ModB" dans la description
            if (preg_match('/\bMods\s*=\s*([^\r\n]+)/i', $trim, $m)) {
                foreach (IniConfigParser::parseModsList($m[1]) as $parsedId) {
                    if (strlen($parsedId) <= 80) {
                        $modIds[] = $parsedId;
                    }
                }
            }

            // Détection "Map Folder: xxx" même précédé d'un emoji ou sur une ligne partagée
            if (preg_match_all('/Map\s*Folder(?:\(s\)|s)?\s*[:=]\s*([^\r\n|]+)/i', $trim, $allMapMatches)) {
                foreach ($allMapMatches[1] as $rawMapSeg) {
                    $segment = preg_split('/\b(?:Workshop\s*ID|Mod\s*ID)\b/i', $rawMapSeg)[0] ?? $rawMapSeg;
                    $candidates = preg_split('/[;]+/', trim($segment)) ?: [];
                    foreach ($candidates as $cand) {
                        $folder = trim($cand, " \t\"'`");
                        if (
                            $folder !== ''
                            && strlen($folder) <= 80
                            && strtolower($folder) !== strtolower(IniConfigParser::VANILLA_BASE_MAP)
                            && !preg_match('/^(none|n\/a|-)$/i', $folder)
                        ) {
                            $mapFolders[] = $folder;
                        }
                    }
                }
            }

            // Détection "Workshop ID: 123456789"
            if (preg_match('/Workshop\s*ID\s*[:=]\s*(\d{7,12})/i', $trim, $m)) {
                $workshopIds[] = $m[1];
            }
        }

        return [
            'mod_ids' => array_values(array_unique($modIds)),
            'map_folders' => array_values(array_unique($mapFolders)),
            'workshop_ids' => array_values(array_unique($workshopIds)),
        ];
    }

    /**
     * Parse un fichier media/sandbox-options.txt d'un mod Project Zomboid
     * afin d'afficher automatiquement ses options dans l'éditeur visuel SandboxVars.lua !
     *
     * @param array<string, string> $translations Clés optionnelles issues de Sandbox_FR.txt / Sandbox_EN.txt
     * @return array<int, array{
     *     namespace: string,
     *     key: string,
     *     full_key: string,
     *     type: string,
     *     min: float|int|null,
     *     max: float|int|null,
     *     default: mixed,
     *     num_values: int|null,
     *     label: string,
     *     tooltip: string,
     *     choices: array<int, string>
     * }>
     */
    public static function parseSandboxOptionsTxt(string $content, array $translations = [], string $fallbackModTitle = ''): array
    {
        $options = [];
        // Supprimer les commentaires /* ... */ ou -- ...
        $clean = preg_replace('/\/\*.*?\*\//s', '', $content) ?? $content;

        if (!preg_match_all('/option\s+([A-Za-z0-9_]+)\.([A-Za-z0-9_]+)\s*\{([^}]*)\}/s', $clean, $matches, PREG_SET_ORDER)) {
            return [];
        }

        foreach ($matches as $match) {
            $namespace = trim($match[1]);
            $key = trim($match[2]);
            $body = $match[3];

            $props = [];
            foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $body)) as $line) {
                $trim = rtrim(trim($line), ',');
                if ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '#')) {
                    continue;
                }
                $eq = strpos($trim, '=');
                if ($eq !== false) {
                    $pKey = strtolower(trim(substr($trim, 0, $eq)));
                    $pVal = trim(substr($trim, $eq + 1), " \t\"'");
                    $props[$pKey] = $pVal;
                }
            }

            $rawType = strtolower($props['type'] ?? 'string');
            $mappedType = match ($rawType) {
                'boolean' => 'bool',
                'integer' => 'int',
                'double', 'float' => 'float',
                'enum' => 'enum',
                default => 'string',
            };

            $defaultRaw = $props['default'] ?? '';
            $defaultVal = match ($mappedType) {
                'bool' => in_array(strtolower($defaultRaw), ['true', '1'], true),
                'int', 'enum' => is_numeric($defaultRaw) ? (int) $defaultRaw : 1,
                'float' => is_numeric($defaultRaw) ? (float) $defaultRaw : 1.0,
                default => $defaultRaw,
            };

            $transKey = $props['translation'] ?? "{$namespace}_{$key}";
            $label = $translations["Sandbox_{$transKey}"]
                ?? $translations[$transKey]
                ?? self::humanizeIdentifier($key);
            $tooltip = $translations["Sandbox_{$transKey}_tooltip"]
                ?? ($fallbackModTitle !== '' ? "Option ajoutée par le mod {$fallbackModTitle} ({$namespace}.{$key})" : "{$namespace}.{$key}");

            $numValues = isset($props['numvalues']) && is_numeric($props['numvalues'])
                ? (int) $props['numvalues']
                : null;

            $choices = [];
            if ($mappedType === 'enum' && $numValues !== null && $numValues > 0) {
                for ($v = 1; $v <= $numValues; $v++) {
                    $choices[$v] = $translations["Sandbox_{$transKey}_option{$v}"] ?? "Option {$v}";
                }
            }

            $options[] = [
                'namespace' => $namespace,
                'key' => $key,
                'full_key' => "{$namespace}.{$key}",
                'type' => $mappedType,
                'min' => isset($props['min']) && is_numeric($props['min']) ? ($mappedType === 'float' ? (float) $props['min'] : (int) $props['min']) : null,
                'max' => isset($props['max']) && is_numeric($props['max']) ? ($mappedType === 'float' ? (float) $props['max'] : (int) $props['max']) : null,
                'default' => $defaultVal,
                'num_values' => $numValues,
                'label' => $label,
                'tooltip' => $tooltip,
                'choices' => $choices,
            ];
        }

        return $options;
    }

    /**
     * Parse un fichier de traduction Sandbox_FR.txt ou Sandbox_EN.txt.
     *
     * @return array<string, string>
     */
    public static function parseSandboxTranslations(string $content): array
    {
        $map = [];
        if (preg_match_all('/([A-Za-z0-9_]+)\s*=\s*"((?:[^"\\\\]|\\\\.)*)"/s', $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $val = str_replace(['\\"', '\\n'], ['"', ' '], $m[2]);
                $map[trim($m[1])] = trim($val);
            }
        }
        return $map;
    }

    /**
     * Trie automatiquement une liste d'entrées Workshop selon :
     * 1) Les frameworks connus (tsarslib, ModOptions, MoodleFramework, etc.)
     * 2) Les dépendances Steam Workshop (required_workshop_ids)
     * 3) Les dépendances internes mod.info (require=\modA)
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public static function sortWorkshopItemsByLoadOrder(array $items): array
    {
        if (count($items) <= 1) {
            return array_values($items);
        }

        $byWorkshopId = [];
        $modIdToWorkshopId = [];
        $frameworkLower = array_map('strtolower', self::KNOWN_FRAMEWORKS);

        foreach ($items as $item) {
            $wid = (string) ($item['workshop_id'] ?? '');
            if ($wid === '') {
                continue;
            }
            $byWorkshopId[$wid] = $item;
            foreach (($item['mod_ids'] ?? []) as $mid) {
                $modIdToWorkshopId[strtolower((string) $mid)] = $wid;
            }
        }

        // Pré-trier en mettant les frameworks connus en tête tout en conservant l'ordre relatif
        $orderedKeys = array_keys($byWorkshopId);
        usort($orderedKeys, function (string $a, string $b) use ($byWorkshopId, $frameworkLower, $orderedKeys): int {
            $aIsFw = self::itemContainsFramework($byWorkshopId[$a], $frameworkLower);
            $bIsFw = self::itemContainsFramework($byWorkshopId[$b], $frameworkLower);
            if ($aIsFw !== $bIsFw) {
                return $aIsFw ? -1 : 1;
            }
            return array_search($a, $orderedKeys, true) <=> array_search($b, $orderedKeys, true);
        });

        // Tri topologique DFS (les dépendances passent toujours avant le mod qui en dépend)
        $visited = [];
        $sorted = [];

        $visit = function (string $wid) use (&$visit, &$visited, &$sorted, $byWorkshopId, $modIdToWorkshopId): void {
            if (isset($visited[$wid])) {
                return;
            }
            $visited[$wid] = true;

            $item = $byWorkshopId[$wid] ?? null;
            if ($item === null) {
                return;
            }

            // Dépendances Workshop explicites
            foreach (($item['required_workshop_ids'] ?? []) as $reqWid) {
                $reqWid = (string) $reqWid;
                if ($reqWid !== $wid && isset($byWorkshopId[$reqWid])) {
                    $visit($reqWid);
                }
            }

            // Dépendances mod.info (require=...)
            foreach (($item['required_mod_ids'] ?? []) as $reqMid) {
                $targetWid = $modIdToWorkshopId[strtolower((string) $reqMid)] ?? null;
                if ($targetWid !== null && $targetWid !== $wid && isset($byWorkshopId[$targetWid])) {
                    $visit($targetWid);
                }
            }

            $sorted[] = $item;
        };

        foreach ($orderedKeys as $wid) {
            $visit($wid);
        }

        return $sorted;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<int, string> $frameworkLower
     */
    private static function itemContainsFramework(array $item, array $frameworkLower): bool
    {
        foreach (($item['mod_ids'] ?? []) as $mid) {
            if (in_array(strtolower((string) $mid), $frameworkLower, true)) {
                return true;
            }
        }
        return false;
    }

    public static function humanizeIdentifier(string $ident): string
    {
        $spaced = preg_replace('/(?<!^)[A-Z]/', ' $0', str_replace('_', ' ', $ident)) ?? $ident;
        return ucfirst(trim($spaced));
    }
}
