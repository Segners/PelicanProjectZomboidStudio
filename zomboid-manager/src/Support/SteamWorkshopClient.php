<?php

namespace Segners\ZomboidManager\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SteamWorkshopClient
{
    public const ZOMBOID_APP_ID = 108600;

    private const PUBLISHED_FILE_DETAILS_URL = 'https://api.steampowered.com/ISteamRemoteStorage/GetPublishedFileDetails/v1/';
    private const COLLECTION_DETAILS_URL = 'https://api.steampowered.com/ISteamRemoteStorage/GetCollectionDetails/v1/';
    private const QUERY_FILES_URL = 'https://api.steampowered.com/IPublishedFileService/QueryFiles/v1/';
    private const WORKSHOP_BROWSE_URL = 'https://steamcommunity.com/workshop/browse/';
    private const WORKSHOP_ITEM_URL = 'https://steamcommunity.com/sharedfiles/filedetails/';

    /**
     * Extrait tous les identifiants numériques Steam Workshop depuis un texte libre
     * (URLs Workshop, URLs de collections, liste d'IDs séparés par ';', virgules ou retours à la ligne).
     *
     * @return array<int, string>
     */
    public static function extractIdsFromInput(string $input): array
    {
        $ids = [];

        // 1) Extraire les ?id=123456789 depuis les URLs Steam
        if (preg_match_all('/[?&]id=(\d{7,12})/i', $input, $urlMatches)) {
            foreach ($urlMatches[1] as $id) {
                $ids[] = $id;
            }
        }

        // 2) Supprimer les URLs déjà traitées puis extraire les IDs numériques bruts
        $withoutUrls = preg_replace('#https?://\S+#i', ' ', $input) ?? $input;
        if (preg_match_all('/\b(\d{7,12})\b/', $withoutUrls, $rawMatches)) {
            foreach ($rawMatches[1] as $id) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Résout une liste d'IDs Steam qui peuvent être soit des Mods individuels, soit des Collections Steam entières !
     * Fonctionne SANS clé API Steam grâce aux endpoints publics ISteamRemoteStorage.
     *
     * @param array<int, string> $inputIds
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     collections_expanded: int,
     *     errors: array<int, string>
     * }
     */
    public static function resolveItemsAndCollections(array $inputIds, bool $fetchDependencies = true): array
    {
        $inputIds = array_values(array_unique(array_filter(array_map('trim', $inputIds), fn ($v) => preg_match('/^\d+$/', $v) === 1)));
        if (empty($inputIds)) {
            return ['items' => [], 'collections_expanded' => 0, 'errors' => []];
        }

        $expandedIds = [];
        $collectionsExpanded = 0;
        $errors = [];

        // Étape 1 : Vérifier si certains IDs correspondent à une Collection Steam Workshop
        $collectionMap = self::fetchCollectionChildren($inputIds);
        foreach ($inputIds as $id) {
            if (!empty($collectionMap[$id])) {
                $collectionsExpanded++;
                foreach ($collectionMap[$id] as $childId) {
                    $expandedIds[] = $childId;
                }
            } else {
                $expandedIds[] = $id;
            }
        }

        $expandedIds = array_values(array_unique($expandedIds));

        // Étape 2 : Récupérer les métadonnées détaillées par lots de 50
        $detailsById = self::fetchPublishedFileDetails($expandedIds);

        // Étape 3 : Pour les ajouts ciblés (<= 10 mods), détecter aussi les dépendances requises (#RequiredItems)
        $shouldScrapeDeps = $fetchDependencies && count($expandedIds) <= 10;

        $items = [];
        $skippedBroken = 0;
        foreach ($expandedIds as $wid) {
            $detail = $detailsById[$wid] ?? null;
            if ($detail === null || !empty($detail['is_broken'])) {
                $skippedBroken++;
                $reason = $detail['broken_reason'] ?? 'supprimé, privé ou vide (0 MB)';
                $errors[] = "Mod #{$wid} ignoré ({$reason}).";
                continue;
            }

            if ($shouldScrapeDeps && empty($detail['required_workshop_ids'])) {
                $detail['required_workshop_ids'] = self::fetchRequiredItemsFromHtml($wid);
            }

            $items[] = $detail;
        }

        return [
            'items' => $items,
            'collections_expanded' => $collectionsExpanded,
            'skipped_broken' => $skippedBroken,
            'errors' => $errors,
        ];
    }

    /**
     * Vérifie en direct auprès de Steam (sans cache) quels Workshop IDs d'un serveur sont morts,
     * supprimés, passés en privé, bannis, ou sont des IDs de collection / coquilles vides (0 MB "Non abonné").
     *
     * @param array<int, string> $workshopIds
     * @return array<string, string> Carte [workshop_id => raison_du_blocage]
     */
    public static function findBrokenOrGhostWorkshopIds(array $workshopIds): array
    {
        $workshopIds = array_values(array_unique(array_filter(
            array_map('trim', $workshopIds),
            fn ($id) => preg_match('/^\d+$/', $id) === 1
        )));

        if (empty($workshopIds)) {
            return [];
        }

        $broken = [];

        foreach (array_chunk($workshopIds, 50) as $chunk) {
            $form = ['itemcount' => count($chunk)];
            foreach (array_values($chunk) as $index => $wid) {
                $form["publishedfileids[{$index}]"] = (string) $wid;
            }

            try {
                $response = Http::asForm()
                    ->timeout(15)
                    ->withUserAgent('Pelican-ZomboidStudio/1.0')
                    ->post(self::PUBLISHED_FILE_DETAILS_URL, $form);

                if (!$response->successful()) {
                    continue;
                }

                $details = $response->json('response.publishedfiledetails', []);
                if (!is_array($details)) {
                    continue;
                }

                $seenInChunk = [];
                foreach ($details as $raw) {
                    if (!is_array($raw)) {
                        continue;
                    }
                    $wid = (string) ($raw['publishedfileid'] ?? '');
                    if ($wid === '') {
                        continue;
                    }
                    $seenInChunk[$wid] = true;

                    $reason = self::detectBrokenReason($raw);
                    if ($reason !== null) {
                        $broken[$wid] = $reason;
                    }
                }

                foreach ($chunk as $expectedWid) {
                    $expectedWid = (string) $expectedWid;
                    if (!isset($seenInChunk[$expectedWid])) {
                        $broken[$expectedWid] = 'Introuvable sur Steam Workshop';
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $broken;
    }

    /**
     * Identifie si un élément retourné par GetPublishedFileDetails provoquera le bug "0 MB / Non abonné" en jeu.
     *
     * @param array<string, mixed> $raw
     */
    public static function detectBrokenReason(array $raw): ?string
    {
        $resultCode = (int) ($raw['result'] ?? 0);
        if ($resultCode !== 1) {
            return "Supprimé ou introuvable sur Steam (code {$resultCode})";
        }

        if ((int) ($raw['banned'] ?? 0) !== 0) {
            return 'Mod banni du Steam Workshop';
        }

        if (array_key_exists('visibility', $raw) && (int) $raw['visibility'] !== 0) {
            return 'Mod privé / réservé aux amis (non téléchargeable)';
        }

        // creator_app_id = 766 signifie que c'est une Collection Steam (0 MB) mise par erreur dans WorkshopItems= !
        $creatorApp = (int) ($raw['creator_app_id'] ?? 0);
        $consumerApp = (int) ($raw['consumer_app_id'] ?? 0);
        if ($creatorApp === 766) {
            return 'ID de Collection Steam au lieu d’un mod (0 MB)';
        }
        if ($consumerApp !== 0 && $consumerApp !== self::ZOMBOID_APP_ID) {
            return "Élément d'un autre jeu Steam (AppID {$consumerApp})";
        }

        $title = trim((string) ($raw['title'] ?? ''));
        $fileSize = (int) ($raw['file_size'] ?? 0);
        if ($title === '' || $fileSize <= 0) {
            return 'Mod fantôme vide (Taille 0 MB)';
        }

        return null;
    }

    /**
     * Récupère les détails d'un lot de Workshop IDs via ISteamRemoteStorage/GetPublishedFileDetails/v1/ (sans clé API).
     *
     * @param array<int, string> $workshopIds
     * @return array<string, array<string, mixed>>
     */
    public static function fetchPublishedFileDetails(array $workshopIds): array
    {
        $workshopIds = array_values(array_unique(array_filter($workshopIds, fn ($id) => preg_match('/^\d+$/', (string) $id) === 1)));
        if (empty($workshopIds)) {
            return [];
        }

        $results = [];
        $uncached = [];

        foreach ($workshopIds as $wid) {
            $cached = Cache::get("zomboid_manager_ws_detail_v2_{$wid}");
            if (is_array($cached)) {
                $results[$wid] = $cached;
            } else {
                $uncached[] = $wid;
            }
        }

        foreach (array_chunk($uncached, 50) as $chunk) {
            $form = ['itemcount' => count($chunk)];
            foreach (array_values($chunk) as $index => $wid) {
                $form["publishedfileids[{$index}]"] = (string) $wid;
            }

            try {
                $response = Http::asForm()
                    ->timeout(12)
                    ->withUserAgent('Pelican-ZomboidStudio/1.0')
                    ->post(self::PUBLISHED_FILE_DETAILS_URL, $form);

                if (!$response->successful()) {
                    continue;
                }

                $details = $response->json('response.publishedfiledetails', []);
                if (!is_array($details)) {
                    continue;
                }

                foreach ($details as $raw) {
                    if (!is_array($raw)) {
                        continue;
                    }
                    $wid = (string) ($raw['publishedfileid'] ?? '');
                    $resultCode = (int) ($raw['result'] ?? 0);
                    if ($wid === '' || $resultCode !== 1) {
                        continue;
                    }

                    $normalized = self::normalizeSteamFileDetail($raw);
                    $results[$wid] = $normalized;
                    Cache::put("zomboid_manager_ws_detail_v2_{$wid}", $normalized, now()->addHours(2));
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $results;
    }

    /**
     * Recherche des mods directement sur le Steam Workshop Project Zomboid (AppID 108600).
     * Fonctionne nativement SANS clé API Steam (et utilise IPublishedFileService si une clé est fournie).
     *
     * @return array{items: array<int, array<string, mixed>>, error: ?string}
     */
    public static function searchWorkshop(
        string $query = '',
        string $sort = 'trend',
        bool $onlyBuild42Tag = true,
        string $steamApiKey = ''
    ): array {
        $query = trim($query);
        $steamApiKey = trim($steamApiKey);

        if ($steamApiKey !== '') {
            $apiResult = self::searchViaSteamWebApi($query, $sort, $onlyBuild42Tag, $steamApiKey);
            if ($apiResult !== null) {
                return ['items' => $apiResult, 'error' => null];
            }
        }

        // Mode sans clé API : lecture de la page publique Workshop + enrichissement JSON via GetPublishedFileDetails
        $browseSort = match ($sort) {
            'mostsubscribed' => 'mostsubscribed',
            'lastupdated' => 'lastupdated',
            'recent' => 'mostrecent',
            default => ($query !== '' ? 'textsearch' : 'trend'),
        };

        $cacheKey = 'zomboid_manager_ws_search_v2_' . md5(implode('|', [$query, $browseSort, $onlyBuild42Tag ? 'b42' : 'all']));
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached)) {
            return ['items' => $cached, 'error' => null];
        }

        $foundIds = self::scrapeWorkshopBrowseIds($query, $browseSort, $onlyBuild42Tag, $httpError);

        // Si le filtre strict "Build 42" ne renvoie rien sur une recherche texte (ex: mod taggé [B42] dans le titre sans tag Steam), retenter sans le filtre de tag
        if (empty($foundIds) && $httpError === null && $onlyBuild42Tag && $query !== '') {
            $foundIds = self::scrapeWorkshopBrowseIds($query, $browseSort, false, $httpError);
        }

        if ($httpError !== null) {
            return ['items' => [], 'error' => $httpError];
        }

        if (empty($foundIds)) {
            return ['items' => [], 'error' => null];
        }

        $detailsMap = self::fetchPublishedFileDetails($foundIds);
        $ordered = [];
        foreach ($foundIds as $id) {
            if (isset($detailsMap[$id])) {
                $ordered[] = $detailsMap[$id];
            }
        }

        if (!empty($ordered)) {
            Cache::put($cacheKey, $ordered, now()->addMinutes(15));
        }

        return ['items' => $ordered, 'error' => null];
    }

    /**
     * Scrape la page publique Steam Workshop en passant les cookies de vérification d'âge (requis pour Project Zomboid AppID 108600 !).
     *
     * @return array<int, string>
     */
    private static function scrapeWorkshopBrowseIds(
        string $query,
        string $browseSort,
        bool $onlyBuild42Tag,
        ?string &$errorOut = null
    ): array {
        $errorOut = null;

        $queryParams = [
            'appid' => self::ZOMBOID_APP_ID,
            'browsesort' => $browseSort,
            'section' => 'readytouseitems',
            'actualsort' => $browseSort,
            'p' => 1,
        ];

        if ($browseSort === 'trend') {
            $queryParams['days'] = 7;
        }
        if ($query !== '') {
            $queryParams['searchtext'] = $query;
        }

        $url = self::WORKSHOP_BROWSE_URL . '?' . http_build_query($queryParams);
        if ($onlyBuild42Tag) {
            $url .= '&requiredtags%5B%5D=Build+42';
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Accept-Language' => 'fr-FR,fr;q=0.9,en-US;q=0.8,en;q=0.7',
                    // Indispensable pour AppID 108600 (Project Zomboid est classé Mature/Gore sur Steam Community : sans ces cookies, Steam renvoie l'écran d'avertissement d'âge vide !)
                    'Cookie' => 'birthtime=631152000; lastagecheckage=1-January-1990; mature_content=1; wants_mature_content=1',
                ])
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36')
                ->get($url);

            if (!$response->successful()) {
                $errorOut = 'Steam Workshop a répondu avec le code HTTP ' . $response->status() . '.';
                return [];
            }

            $html = $response->body();
            $foundIds = [];

            if (preg_match_all('/data-publishedfileid="(\d{7,12})"/i', $html, $matches)) {
                foreach ($matches[1] as $id) {
                    $foundIds[] = $id;
                }
            }

            if (empty($foundIds) && preg_match_all('/sharedfile_(\d{7,12})/i', $html, $matches)) {
                foreach ($matches[1] as $id) {
                    $foundIds[] = $id;
                }
            }

            if (empty($foundIds) && preg_match_all('/(?:sharedfiles|workshop)\/filedetails\/\?id=(\d{7,12})/i', $html, $matches)) {
                foreach ($matches[1] as $id) {
                    $foundIds[] = $id;
                }
            }

            return array_slice(array_values(array_unique($foundIds)), 0, 18);
        } catch (\Throwable $e) {
            $errorOut = 'Impossible de contacter Steam Workshop depuis le conteneur Pelican : ' . $e->getMessage();
            return [];
        }
    }

    /**
     * Vérifie si des IDs correspondent à des Collections Steam et retourne la liste ordonnée de leurs enfants.
     *
     * @param array<int, string> $candidateIds
     * @return array<string, array<int, string>>
     */
    public static function fetchCollectionChildren(array $candidateIds): array
    {
        if (empty($candidateIds)) {
            return [];
        }

        $form = ['collectioncount' => count($candidateIds)];
        foreach (array_values($candidateIds) as $index => $cid) {
            $form["publishedfileids[{$index}]"] = (string) $cid;
        }

        $collections = [];
        try {
            $response = Http::asForm()
                ->timeout(10)
                ->withUserAgent('Pelican-ZomboidStudio/1.0')
                ->post(self::COLLECTION_DETAILS_URL, $form);

            if (!$response->successful()) {
                return [];
            }

            $details = $response->json('response.collectiondetails', []);
            if (!is_array($details)) {
                return [];
            }

            foreach ($details as $col) {
                $cid = (string) ($col['publishedfileid'] ?? '');
                $children = $col['children'] ?? [];
                if ($cid === '' || empty($children) || !is_array($children)) {
                    continue;
                }

                // Trier par sortorder si présent
                usort($children, fn ($a, $b) => ((int) ($a['sortorder'] ?? 0)) <=> ((int) ($b['sortorder'] ?? 0)));

                $childIds = [];
                foreach ($children as $child) {
                    $childWid = (string) ($child['publishedfileid'] ?? '');
                    if ($childWid !== '' && preg_match('/^\d+$/', $childWid)) {
                        $childIds[] = $childWid;
                    }
                }

                if (!empty($childIds)) {
                    $collections[$cid] = array_values(array_unique($childIds));
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $collections;
    }

    /**
     * Récupère les mods requis (#RequiredItems) depuis la fiche publique Steam d'un mod (sans clé API).
     *
     * @return array<int, string>
     */
    public static function fetchRequiredItemsFromHtml(string $workshopId): array
    {
        $cacheKey = "zomboid_manager_ws_reqs_{$workshopId}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $reqs = [];
        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'Cookie' => 'birthtime=631152000; lastagecheckage=1-January-1990; mature_content=1; wants_mature_content=1',
                ])
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36')
                ->get(self::WORKSHOP_ITEM_URL, ['id' => $workshopId]);

            if ($response->successful()) {
                $html = $response->body();
                $reqPos = strpos($html, 'id="RequiredItems"');
                if ($reqPos !== false) {
                    $slice = substr($html, $reqPos, 6000);
                    $endDiv = strpos($slice, '</div></div>');
                    if ($endDiv !== false) {
                        $slice = substr($slice, 0, $endDiv);
                    }
                    if (preg_match_all('/filedetails\/\?id=(\d{7,12})/i', $slice, $m)) {
                        foreach ($m[1] as $reqId) {
                            if ($reqId !== $workshopId) {
                                $reqs[] = $reqId;
                            }
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Silencieux : les dépendances restent optionnelles si Steam bloque temporairement
        }

        $reqs = array_values(array_unique($reqs));
        Cache::put($cacheKey, $reqs, now()->addHours(6));

        return $reqs;
    }

    /**
     * @return ?array<int, array<string, mixed>>
     */
    private static function searchViaSteamWebApi(
        string $query,
        string $sort,
        bool $onlyBuild42Tag,
        string $steamApiKey
    ): ?array {
        // query_type : 3 = RankedByTrend, 1 = RankedByPublicationDate, 12 = RankedByTextSearch, 9 = RankedByTotalUniqueSubscriptions
        $queryType = match ($sort) {
            'mostsubscribed' => 9,
            'lastupdated', 'recent' => 1,
            default => ($query !== '' ? 12 : 3),
        };

        $params = [
            'key' => $steamApiKey,
            'query_type' => $queryType,
            'page' => 1,
            'numperpage' => 18,
            'appid' => self::ZOMBOID_APP_ID,
            'return_short_description' => 'true',
            'return_metadata' => 'true',
            'return_tags' => 'true',
            'return_children' => 'true',
        ];

        if ($queryType === 3) {
            $params['days'] = 7;
        }
        if ($query !== '') {
            $params['search_text'] = $query;
        }
        if ($onlyBuild42Tag) {
            $params['requiredtags[0]'] = 'Build 42';
        }

        try {
            $response = Http::timeout(10)->get(self::QUERY_FILES_URL, $params);
            if (!$response->successful()) {
                return null;
            }

            $files = $response->json('response.publishedfiledetails', []);
            if (!is_array($files)) {
                return null;
            }

            $normalized = [];
            foreach ($files as $raw) {
                if (is_array($raw) && !empty($raw['publishedfileid'])) {
                    $normalized[] = self::normalizeSteamFileDetail($raw);
                }
            }

            return $normalized;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function normalizeSteamFileDetail(array $raw): array
    {
        $wid = (string) ($raw['publishedfileid'] ?? '');
        $description = (string) ($raw['description'] ?? $raw['short_description'] ?? '');
        $extracted = ModInfoScanner::extractFromSteamDescription($description);

        $tags = [];
        if (!empty($raw['tags']) && is_array($raw['tags'])) {
            foreach ($raw['tags'] as $t) {
                $tagName = is_array($t) ? (string) ($t['tag'] ?? '') : (string) $t;
                if ($tagName !== '') {
                    $tags[] = $tagName;
                }
            }
        }

        $requiredWorkshopIds = [];
        if (!empty($raw['children']) && is_array($raw['children'])) {
            foreach ($raw['children'] as $child) {
                $cWid = is_array($child) ? (string) ($child['publishedfileid'] ?? '') : '';
                if ($cWid !== '' && preg_match('/^\d+$/', $cWid)) {
                    $requiredWorkshopIds[] = $cWid;
                }
            }
        }

        $isBuild42Tagged = false;
        foreach ($tags as $tag) {
            if (stripos($tag, '42') !== false) {
                $isBuild42Tagged = true;
                break;
            }
        }

        $brokenReason = self::detectBrokenReason($raw);

        return [
            'workshop_id' => $wid,
            'title' => (string) ($raw['title'] ?? "Workshop #{$wid}"),
            'preview_url' => (string) ($raw['preview_url'] ?? ''),
            'file_size' => (int) ($raw['file_size'] ?? 0),
            'time_updated' => (int) ($raw['time_updated'] ?? 0),
            'subscriptions' => (int) ($raw['subscriptions'] ?? 0),
            'app_id' => (int) ($raw['consumer_app_id'] ?? $raw['creator_app_id'] ?? self::ZOMBOID_APP_ID),
            'is_broken' => $brokenReason !== null,
            'broken_reason' => $brokenReason,
            'tags' => $tags,
            'is_b42_tagged' => $isBuild42Tagged,
            'detected_mod_ids' => $extracted['mod_ids'],
            'detected_map_folders' => $extracted['map_folders'],
            'required_workshop_ids' => array_values(array_unique($requiredWorkshopIds)),
            'workshop_url' => "https://steamcommunity.com/sharedfiles/filedetails/?id={$wid}",
        ];
    }
}
