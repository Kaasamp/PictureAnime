
<?php
/**
 * PIC TER ANIME - ANIMEDOC CONFIG
 * PHP 8+ | cURL required
 */

define('ANIMEDOC_BASE_URL', 'https://api.animedoc.cloud');

// Masukkan API Key BARU hasil rotasi di sini.
define('ad_live_sWJ2chguzsXWAjL2XnklhN6WUlAdso_a36-G0J1EaFc', '');

$GLOBALS['animedoc_last_error'] = '';

// ========================================
// HTTP REQUEST + CACHE
// ========================================

function fetchAnimeDoc(
    string $endpoint,
    string $method = 'GET',
    array $payload = [],
    int $cacheTtl = 3600
): array {

    $cacheDir = __DIR__ . '/cache';

    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }

    $method = strtoupper($method);

    $cacheKey = md5(
        $method . $endpoint . json_encode($payload)
    );

    $cacheFile = $cacheDir . '/animedoc_' . $cacheKey . '.json';

    // CACHE
    if (
        $cacheTtl > 0 &&
        file_exists($cacheFile) &&
        (time() - filemtime($cacheFile)) < $cacheTtl
    ) {
        $cached = json_decode(file_get_contents($cacheFile), true);

        if (is_array($cached)) {
            return $cached;
        }
    }

    if (!function_exists('curl_init')) {
        $GLOBALS['animedoc_last_error'] = 'PHP cURL belum aktif.';
        return [];
    }

    $url = ANIMEDOC_BASE_URL . $endpoint;

    $ch = curl_init();

    $headers = [
        'X-API-Key: ' . ANIMEDOC_API_KEY,
        'Accept: application/json',
        'Content-Type: application/json',
        'User-Agent: PicterAnime/1.0'
    ];

    $options = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ];

    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($payload);
    }

    curl_setopt_array($ch, $options);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false || $curlError) {
        $GLOBALS['animedoc_last_error'] = 'cURL Error: ' . $curlError;
        return [];
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        $GLOBALS['animedoc_last_error'] =
            'HTTP ' . $httpCode . ': ' . substr($response, 0, 300);

        return [];
    }

    $data = json_decode($response, true);

    if (!is_array($data)) {
        $GLOBALS['animedoc_last_error'] = 'JSON API tidak valid.';
        return [];
    }

    $GLOBALS['animedoc_last_error'] = '';

    if ($cacheTtl > 0) {
        file_put_contents(
            $cacheFile,
            json_encode($data, JSON_UNESCAPED_SLASHES)
        );
    }

    return $data;
}

// ========================================
// KATALOG ANIME
// ========================================

function getAnimeDocCatalog(): array
{
    $response = fetchAnimeDoc('/api/v2/anime/home/');

    $root = $response['data'] ?? $response;

    $catalog = [];
    $seenTitles = [];

    $extractItem = function (
        array $item,
        string $category
    ) use (&$catalog, &$seenTitles) {

        $id = (string)(
            $item['subjectId'] ??
            $item['id'] ??
            $item['animeId'] ??
            ''
        );

        $title = trim((string)($item['title'] ?? ''));

        if ($id === '' || $title === '') {
            return;
        }

        $normalized = strtolower(
            preg_replace('/\s*\((dub|sub)\)\s*/i', '', $title)
        );

        if (isset($catalog[$id]) || isset($seenTitles[$normalized])) {
            return;
        }

        $seenTitles[$normalized] = true;

        $cover = $item['cover'] ?? '';

        if (is_array($cover)) {
            $cover = $cover['url'] ?? $cover['thumbnail'] ?? '';
        }

        if (!$cover) {
            $cover = $item['poster']
                ?? $item['image']
                ?? $item['thumbnail']
                ?? '';
        }

        $catalog[$id] = [
            'id' => $id,
            'detail_path' => $item['detailPath'] ?? '',
            'title' => $title,
            'image_url' => $cover,
            'score' => (string)(
                $item['imdbRatingValue']
                ?? $item['score']
                ?? $item['rating']
                ?? ''
            ),
            'category' => $category,
            'sub_type' => $item['subType']
                ?? $item['language']
                ?? ''
        ];
    };

    if (!is_array($root)) {
        return [];
    }

    foreach (['operatingList', 'rows', 'sections', 'lists'] as $key) {

        if (empty($root[$key]) || !is_array($root[$key])) {
            continue;
        }

        foreach ($root[$key] as $section) {

            $sectionTitle = $section['title']
                ?? $section['name']
                ?? 'Popular & Latest';

            $items = $section['subjects']
                ?? $section['items']
                ?? $section['list']
                ?? [];

            foreach ($items as $item) {
                if (is_array($item)) {
                    $extractItem($item, $sectionTitle);
                }
            }
        }
    }

    foreach (['banners', 'items', 'subjects', 'popular', 'latest'] as $key) {

        if (empty($root[$key]) || !is_array($root[$key])) {
            continue;
        }

        foreach ($root[$key] as $item) {
            if (is_array($item)) {
                $extractItem($item, ucfirst($key));
            }
        }
    }

    return array_values($catalog);
}

// ========================================
// PENCARIAN ANIME
// ========================================

function searchAnimeDoc(
    string $keyword,
    int $page = 1,
    int $perPage = 10
): array {

    return fetchAnimeDoc(
        '/api/v2/anime/search/',
        'POST',
        [
            'keyword' => $keyword,
            'page' => $page,
            'perPage' => $perPage
        ],
        600
    );
}

// ========================================
// DETAIL ANIME
// ========================================

function getAnimeDocDetail(array $params): array
{
    $query = http_build_query($params);

    return fetchAnimeDoc(
        '/api/v2/anime/detail/?' . $query,
        'GET',
        [],
        3600
    );
}

// ========================================
// SUMBER VIDEO EPISODE
// ========================================

function getAnimeDocMedia(array $params): array
{
    $query = http_build_query($params);

    return fetchAnimeDoc(
        '/api/v2/anime/media-sources/?' . $query,
        'GET',
        [],
        1800
    );
}

/**
 * Mengambil URL embed streaming berdasarkan serverId
 */
function getAnimeStreamServer(string $serverId): string
{
    if (empty($serverId)) {
        return '';
    }

    // Sesuaikan prefix path (/api/v2/anime/server/ atau /anime/server/) sesuai base URL API kamu
    $response = fetchAnimeDoc('/anime/server/' . urlencode($serverId));
    $root     = $response['data'] ?? $response;

    // Ambil URL embed dari berbagai kemungkinan key JSON
    if (is_string($root)) {
        return $root;
    }

    return $root['url'] 
        ?? $root['embedUrl'] 
        ?? $root['streamUrl'] 
        ?? $root['link'] 
        ?? '';
}

// ========================================
// ANIME YANG BISA DIPUTAR
// ========================================

function getAnimeDocPlayable(): array
{
    return fetchAnimeDoc(
        '/api/v2/anime/playable/',
        'GET',
        [],
        3600
    );
}

// ========================================
// SAMPLE VIDEO
// ========================================

function getAnimeDocSample(): array
{
    return fetchAnimeDoc(
        '/api/v2/anime/sample/',
        'GET',
        [],
        3600
    );
}

// ========================================
// INFORMASI PAKET DAN KUOTA
// ========================================

function getAnimeDocUsage(): array
{
    return fetchAnimeDoc(
        '/api/v2/account/usage/',
        'GET',
        [],
        300
    );
}
