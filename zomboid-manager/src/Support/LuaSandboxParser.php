<?php

namespace Segners\ZomboidManager\Support;

class LuaSandboxParser
{
    /**
     * Parse un fichier <server>_SandboxVars.lua (Build 42 VERSION = 6 ou Build 41)
     * et retourne un tableau associatif PHP imbriqué + une carte des types numériques ('int' vs 'float').
     *
     * @return array{
     *     data: array<string, mixed>,
     *     types: array<string, string>
     * }
     */
    public static function parseSandboxVars(string $luaContent): array
    {
        $tokens = self::tokenize($luaContent);
        $count = count($tokens);
        $idx = 0;

        // Chercher la première accolade '{' ouvrant SandboxVars = { ... } ou return { ... }
        while ($idx < $count && !($tokens[$idx]['type'] === 'punct' && $tokens[$idx]['value'] === '{')) {
            $idx++;
        }

        if ($idx >= $count) {
            return ['data' => [], 'types' => []];
        }

        $types = [];
        $data = self::parseTable($tokens, $idx, '', $types);

        return [
            'data' => is_array($data) ? $data : [],
            'types' => $types,
        ];
    }

    /**
     * Sérialise proprement le tableau SandboxVars en Lua valide pour Project Zomboid Build 42.
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $knownTypes Carte optionnelle 'Path.To.Key' => 'float'|'int'|'bool'|'string'
     */
    public static function serializeSandboxVars(array $data, array $knownTypes = []): string
    {
        if (!isset($data['VERSION'])) {
            $data = ['VERSION' => 6] + $data;
        } else {
            // S'assurer que VERSION est toujours en première position
            $version = (int) $data['VERSION'];
            unset($data['VERSION']);
            $data = ['VERSION' => $version] + $data;
        }

        $schemaTypes = ZomboidSchema::getSandboxFlatTypes();
        $mergedTypes = array_merge($knownTypes, $schemaTypes);

        $body = self::serializeTable($data, 1, '', $mergedTypes);

        return "SandboxVars = {\n{$body}}\n";
    }

    /**
     * Parse un fichier <server>_spawnregions.lua et retourne la liste des régions de spawn.
     *
     * @return array<int, array{name: string, file?: string, serverfile?: string}>
     */
    public static function parseSpawnRegions(string $luaContent): array
    {
        $tokens = self::tokenize($luaContent);
        $count = count($tokens);
        $idx = 0;

        // Avancer jusqu'à 'return' puis '{'
        while ($idx < $count) {
            if ($tokens[$idx]['type'] === 'ident' && $tokens[$idx]['value'] === 'return') {
                $idx++;
                break;
            }
            $idx++;
        }

        while ($idx < $count && !($tokens[$idx]['type'] === 'punct' && $tokens[$idx]['value'] === '{')) {
            $idx++;
        }

        if ($idx >= $count) {
            return self::getDefaultB42SpawnRegions();
        }

        $types = [];
        $parsed = self::parseTable($tokens, $idx, '', $types);

        $regions = [];
        foreach ($parsed as $item) {
            if (is_array($item) && !empty($item['name'])) {
                $entry = ['name' => (string) $item['name']];
                if (!empty($item['file'])) {
                    $entry['file'] = (string) $item['file'];
                } elseif (!empty($item['serverfile'])) {
                    $entry['serverfile'] = (string) $item['serverfile'];
                }
                $regions[] = $entry;
            }
        }

        return $regions;
    }

    /**
     * Sérialise la liste des régions d'apparition dans le format officiel <server>_spawnregions.lua.
     *
     * @param array<int, array{name: string, file?: string, serverfile?: string}> $regions
     */
    public static function serializeSpawnRegions(array $regions): string
    {
        $lines = [
            'function SpawnRegions()',
            '    return {',
        ];

        foreach ($regions as $region) {
            $name = trim((string) ($region['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $escapedName = self::escapeLuaString($name);

            if (!empty($region['serverfile'])) {
                $escapedFile = self::escapeLuaString((string) $region['serverfile']);
                $lines[] = "        { name = \"{$escapedName}\", serverfile = \"{$escapedFile}\" },";
            } else {
                $file = !empty($region['file'])
                    ? (string) $region['file']
                    : "media/maps/{$name}/spawnpoints.lua";
                $escapedFile = self::escapeLuaString($file);
                $lines[] = "        { name = \"{$escapedName}\", file = \"{$escapedFile}\" },";
            }
        }

        $lines[] = '    }';
        $lines[] = 'end';

        return implode("\n", $lines) . "\n";
    }

    /**
     * Villes d'apparition officielles de Project Zomboid Build 42 (incluant Echo Creek, KY).
     *
     * @return array<int, array{name: string, file: string}>
     */
    public static function getDefaultB42SpawnRegions(): array
    {
        return [
            ['name' => 'Echo Creek, KY', 'file' => 'media/maps/Echo Creek, KY/spawnpoints.lua'],
            ['name' => 'Muldraugh, KY', 'file' => 'media/maps/Muldraugh, KY/spawnpoints.lua'],
            ['name' => 'Riverside, KY', 'file' => 'media/maps/Riverside, KY/spawnpoints.lua'],
            ['name' => 'Rosewood, KY', 'file' => 'media/maps/Rosewood, KY/spawnpoints.lua'],
            ['name' => 'West Point, KY', 'file' => 'media/maps/West Point, KY/spawnpoints.lua'],
        ];
    }

    /**
     * Génère un fichier SandboxVars.lua Build 42 complet (VERSION = 6) avec les valeurs Apocalypse B42 par défaut.
     */
    public static function generateDefaultB42SandboxLua(): string
    {
        return self::serializeSandboxVars(ZomboidSchema::getDefaultB42SandboxData());
    }

    /**
     * Lexer Lua léger supportant commentaires (-- et --[[ ]]), chaînes quotées, booléens, nombres négatifs/flottants et tables.
     *
     * @return array<int, array{type: string, value: mixed, num_type?: string}>
     */
    private static function tokenize(string $src): array
    {
        $tokens = [];
        $len = strlen($src);
        $i = 0;

        while ($i < $len) {
            $ch = $src[$i];

            // Espaces
            if (ctype_space($ch)) {
                $i++;
                continue;
            }

            // Commentaires Lua : --[[ ... ]] ou -- ...
            if ($ch === '-' && ($i + 1 < $len) && $src[$i + 1] === '-') {
                if (($i + 3 < $len) && $src[$i + 2] === '[' && $src[$i + 3] === '[') {
                    $end = strpos($src, ']]', $i + 4);
                    $i = ($end === false) ? $len : ($end + 2);
                } else {
                    $end = strpos($src, "\n", $i + 2);
                    $i = ($end === false) ? $len : ($end + 1);
                }
                continue;
            }

            // Chaînes de caractères "..." ou '...'
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $i++;
                $buf = '';
                while ($i < $len) {
                    $c = $src[$i];
                    if ($c === '\\' && ($i + 1 < $len)) {
                        $next = $src[$i + 1];
                        $buf .= match ($next) {
                            'n' => "\n",
                            'r' => "\r",
                            't' => "\t",
                            '\\' => '\\',
                            '"' => '"',
                            "'" => "'",
                            default => $next,
                        };
                        $i += 2;
                        continue;
                    }
                    if ($c === $quote) {
                        $i++;
                        break;
                    }
                    $buf .= $c;
                    $i++;
                }
                $tokens[] = ['type' => 'string', 'value' => $buf];
                continue;
            }

            // Ponctuation
            if (in_array($ch, ['{', '}', '=', ',', ';', '[', ']'], true)) {
                $tokens[] = ['type' => 'punct', 'value' => $ch];
                $i++;
                continue;
            }

            // Nombres (entiers ou flottants, signés ou non)
            if (
                ctype_digit($ch)
                || (($ch === '-' || $ch === '+') && ($i + 1 < $len) && (ctype_digit($src[$i + 1]) || $src[$i + 1] === '.'))
                || ($ch === '.' && ($i + 1 < $len) && ctype_digit($src[$i + 1]))
            ) {
                $start = $i;
                if ($src[$i] === '-' || $src[$i] === '+') {
                    $i++;
                }
                $isFloat = false;
                while ($i < $len) {
                    $c = $src[$i];
                    if (ctype_digit($c)) {
                        $i++;
                    } elseif ($c === '.' && !$isFloat) {
                        $isFloat = true;
                        $i++;
                    } elseif (($c === 'e' || $c === 'E') && ($i + 1 < $len)) {
                        $isFloat = true;
                        $i++;
                        if ($src[$i] === '+' || $src[$i] === '-') {
                            $i++;
                        }
                    } else {
                        break;
                    }
                }
                $rawNum = substr($src, $start, $i - $start);
                $tokens[] = [
                    'type' => 'number',
                    'value' => $isFloat ? (float) $rawNum : (int) $rawNum,
                    'num_type' => $isFloat ? 'float' : 'int',
                ];
                continue;
            }

            // Identifiants et mots-clés (true, false, nil)
            if (ctype_alpha($ch) || $ch === '_') {
                $start = $i;
                while ($i < $len && (ctype_alnum($src[$i]) || $src[$i] === '_')) {
                    $i++;
                }
                $word = substr($src, $start, $i - $start);
                if ($word === 'true') {
                    $tokens[] = ['type' => 'bool', 'value' => true];
                } elseif ($word === 'false') {
                    $tokens[] = ['type' => 'bool', 'value' => false];
                } elseif ($word === 'nil') {
                    $tokens[] = ['type' => 'nil', 'value' => null];
                } else {
                    $tokens[] = ['type' => 'ident', 'value' => $word];
                }
                continue;
            }

            // Caractère inconnu : ignorer sans bloquer
            $i++;
        }

        return $tokens;
    }

    /**
     * @param array<int, array{type: string, value: mixed, num_type?: string}> $tokens
     * @param array<string, string> $types
     * @return array<int|string, mixed>
     */
    private static function parseTable(array $tokens, int &$idx, string $prefix, array &$types): array
    {
        $count = count($tokens);
        $result = [];
        $autoIndex = 0;

        // Consommer '{'
        if ($idx < $count && $tokens[$idx]['type'] === 'punct' && $tokens[$idx]['value'] === '{') {
            $idx++;
        }

        while ($idx < $count) {
            $tok = $tokens[$idx];

            // Fin de table '}'
            if ($tok['type'] === 'punct' && $tok['value'] === '}') {
                $idx++;
                break;
            }

            // Séparateurs ',' ou ';'
            if ($tok['type'] === 'punct' && ($tok['value'] === ',' || $tok['value'] === ';')) {
                $idx++;
                continue;
            }

            // Cas 1 : ["clé"] = valeur
            if ($tok['type'] === 'punct' && $tok['value'] === '[') {
                $idx++;
                $keyVal = null;
                if ($idx < $count && ($tokens[$idx]['type'] === 'string' || $tokens[$idx]['type'] === 'number')) {
                    $keyVal = $tokens[$idx]['value'];
                    $idx++;
                }
                if ($idx < $count && $tokens[$idx]['type'] === 'punct' && $tokens[$idx]['value'] === ']') {
                    $idx++;
                }
                if ($idx < $count && $tokens[$idx]['type'] === 'punct' && $tokens[$idx]['value'] === '=') {
                    $idx++;
                }
                if ($keyVal !== null) {
                    $childPath = $prefix === '' ? (string) $keyVal : ($prefix . '.' . $keyVal);
                    $result[$keyVal] = self::parseValue($tokens, $idx, $childPath, $types);
                    continue;
                }
            }

            // Cas 2 : Identifiant = valeur
            if (
                $tok['type'] === 'ident'
                && ($idx + 1 < $count)
                && $tokens[$idx + 1]['type'] === 'punct'
                && $tokens[$idx + 1]['value'] === '='
            ) {
                $key = (string) $tok['value'];
                $idx += 2;
                $childPath = $prefix === '' ? $key : ($prefix . '.' . $key);
                $result[$key] = self::parseValue($tokens, $idx, $childPath, $types);
                continue;
            }

            // Cas 3 : Élément séquentiel (ex: { name = "Muldraugh, KY", ... } dans SpawnRegions)
            $childPath = $prefix === '' ? (string) $autoIndex : ($prefix . '.' . $autoIndex);
            $result[$autoIndex] = self::parseValue($tokens, $idx, $childPath, $types);
            $autoIndex++;
        }

        return $result;
    }

    /**
     * @param array<int, array{type: string, value: mixed, num_type?: string}> $tokens
     * @param array<string, string> $types
     */
    private static function parseValue(array $tokens, int &$idx, string $path, array &$types): mixed
    {
        if ($idx >= count($tokens)) {
            return null;
        }

        $tok = $tokens[$idx];

        if ($tok['type'] === 'punct' && $tok['value'] === '{') {
            $types[$path] = 'table';
            return self::parseTable($tokens, $idx, $path, $types);
        }

        $idx++;

        return match ($tok['type']) {
            'number' => (function () use ($tok, $path, &$types) {
                $types[$path] = $tok['num_type'] ?? (is_float($tok['value']) ? 'float' : 'int');
                return $tok['value'];
            })(),
            'bool' => (function () use ($tok, $path, &$types) {
                $types[$path] = 'bool';
                return (bool) $tok['value'];
            })(),
            'string' => (function () use ($tok, $path, &$types) {
                $types[$path] = 'string';
                return (string) $tok['value'];
            })(),
            default => $tok['value'],
        };
    }

    /**
     * @param array<int|string, mixed> $table
     * @param array<string, string> $types
     */
    private static function serializeTable(array $table, int $depth, string $prefix, array $types): string
    {
        $indent = str_repeat('    ', $depth);
        $lines = [];
        $isList = array_is_list($table);

        foreach ($table as $key => $value) {
            $path = $prefix === '' ? (string) $key : ($prefix . '.' . $key);
            $expectedType = $types[$path] ?? null;

            $formattedKey = '';
            if (!$isList) {
                $keyStr = (string) $key;
                if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $keyStr)) {
                    $formattedKey = $keyStr . ' = ';
                } else {
                    $formattedKey = '["' . self::escapeLuaString($keyStr) . '"] = ';
                }
            }

            if (is_array($value)) {
                if (empty($value)) {
                    $lines[] = "{$indent}{$formattedKey}{},";
                } else {
                    $inner = self::serializeTable($value, $depth + 1, $path, $types);
                    $lines[] = "{$indent}{$formattedKey}{\n{$inner}{$indent}},";
                }
                continue;
            }

            $formattedVal = self::formatScalar($value, $expectedType);
            $lines[] = "{$indent}{$formattedKey}{$formattedVal},";
        }

        return empty($lines) ? '' : (implode("\n", $lines) . "\n");
    }

    private static function formatScalar(mixed $value, ?string $expectedType): string
    {
        if ($expectedType === 'bool' || is_bool($value)) {
            if (is_string($value)) {
                $boolVal = in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
                return $boolVal ? 'true' : 'false';
            }
            return ((bool) $value) ? 'true' : 'false';
        }

        if ($expectedType === 'float') {
            $num = is_numeric($value) ? (float) $value : 0.0;
            $formatted = rtrim(rtrim(number_format($num, 4, '.', ''), '0'), '.');
            if (!str_contains($formatted, '.')) {
                $formatted .= '.0';
            }
            return $formatted;
        }

        if ($expectedType === 'int') {
            return (string) (is_numeric($value) ? (int) round((float) $value) : 0);
        }

        if ($expectedType === 'string') {
            return '"' . self::escapeLuaString((string) $value) . '"';
        }

        // Inférence automatique si la clé vient d'un mod inconnu
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            $formatted = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
            if (!str_contains($formatted, '.')) {
                $formatted .= '.0';
            }
            return $formatted;
        }

        if (is_string($value)) {
            $trim = trim($value);
            if ($trim === 'true' || $trim === 'false') {
                return $trim;
            }
            return '"' . self::escapeLuaString($value) . '"';
        }

        if ($value === null) {
            return '""';
        }

        return '"' . self::escapeLuaString((string) $value) . '"';
    }

    private static function escapeLuaString(string $str): string
    {
        return str_replace(
            ['\\', '"', "\r", "\n"],
            ['\\\\', '\\"', '', '\\n'],
            $str
        );
    }
}
