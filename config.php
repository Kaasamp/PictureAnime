<?php
define('ANIMEDOC_BASE_URL', 'https://api.animedoc.cloud');
define('ANIMEDOC_API_KEY', 'ad_live_sWJ2chguzsXWAjL2XnklhN6WUlAdso_a36-G0J1EaFc');

$GLOBALS['animedoc_last_error'] = '';

/**
 * Request ke AnimeDoc API dengan sistem cache lokal (default 3600 detik / 1 jam)
 */
function fetchAnimeDoc(string $endpoint, string $method = 'GET', array $payload = [], int $cacheTtl = 3600): array
{
    $cacheDir = __DIR__ . '/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }

    $cacheKey  = md5($method . $endpoint . json_encode($payload));
    $cacheFile = $cacheDir . '/animedoc_' . $cacheKey . '.json';

    // Pakai cache jika masih valid
    if ($cacheTtl > 0 && file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTtl) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }
    }

    $ch = curl_init();
    $headers = [
        'X-API-Key: ' . ANIMEDOC_API_KEY,
        'Accept: application/json',
        'Content-Type: application/json',
        'User-Agent: PicterAnime/1.0'
    ];

    $options = [
        CURLOPT_URL            => ANIMEDOC_BASE_URL . $endpoint,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ];

    if (strtoupper($method) === 'POST') {
        $options[CURLOPT_POST]       = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($payload);
    }

    curl_setopt_array($ch, $options);
    $response  = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlError) {
        $GLOBALS['animedoc_last_error'] = "cURL Error: " . $curlError;
        return file_exists($cacheFile) ? (json_decode(file_get_contents($cacheFile), true) ?? []) : [];
    }

    if ($httpCode !== 200 || !$response) {
        $GLOBALS['animedoc_last_error'] = "HTTP Status: " . $httpCode . " | Response: " . substr((string)$response, 0, 150);
        return file_exists($cacheFile) ? (json_decode(file_get_contents($cacheFile), true) ?? []) : [];
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        $GLOBALS['animedoc_last_error'] = "Format JSON tidak valid dari server.";
        return [];
    }

    if ($cacheTtl > 0 && !empty($data)) {
        file_put_contents($cacheFile, json_encode($data));
    }

    return $data;
}

/**
 * Mengambil & merapikan katalog anime dari struktur JSON AnimeDoc
 */
function getAnimeDocCatalog(): array
{
    $response   = fetchAnimeDoc('/api/v2/anime/home/');
    $root       = $response['data'] ?? $response;
    $catalog    = [];
    $seenTitles = []; // Penanda judul agar tidak dobel

    $extractItem = function (array $item, string $category) use (&$catalog, &$seenTitles) {
        $id    = (string)($item['subjectId'] ?? $item['id'] ?? $item['animeId'] ?? '');
        $title = trim((string)($item['title'] ?? ''));

        if ($id === '' || $title === '') {
            return;
        }

        // Normalisasi judul (huruf kecil & hapus tag seperti (Dub)/(Sub)) untuk mencegah duplikat
        $normalizedTitle = strtolower(preg_replace('/\s*\((dub|sub)\)\s*/i', '', $title));

        if (isset($catalog[$id]) || isset($seenTitles[$normalizedTitle])) {
            return;
        }

        $seenTitles[$normalizedTitle] = true;

        $image = '';
        if (is_string($item['cover'] ?? null)) {
            $image = $item['cover'];
        } elseif (is_array($item['cover'] ?? null)) {
            $image = $item['cover']['url'] ?? $item['cover']['thumbnail'] ?? '';
        }
        if ($image === '') {
            $image = $item['poster'] ?? $item['image'] ?? $item['thumbnail'] ?? '';
        }

        $score = $item['imdbRatingValue'] ?? $item['score'] ?? $item['rating'] ?? '8.5';
        if ($score === '' || $score === null) {
            $score = '8.5';
        }

        $catalog[$id] = [
            'id'          => $id,
            'detail_path' => $item['detailPath'] ?? '',
            'title'       => $title,
            'image_url'   => $image,
            'score'       => (string)$score,
            'category'    => $category,
            'sub_type'    => $item['subType'] ?? $item['language'] ?? 'Sub Eng'
        ];
    };

    if (is_array($root)) {
        $listKeys = ['operatingList', 'rows', 'sections', 'lists'];
        foreach ($listKeys as $key) {
            if (!empty($root[$key]) && is_array($root[$key])) {
                foreach ($root[$key] as $section) {
                    $sectionTitle = $section['title'] ?? $section['name'] ?? 'Popular & Latest';
                    $items = $section['subjects'] ?? $section['items'] ?? $section['list'] ?? [];
                    if (is_array($items)) {
                        foreach ($items as $item) {
                            if (is_array($item)) {
                                $extractItem($item, $sectionTitle);
                            }
                        }
                    }
                }
            }
        }

        $directKeys = ['banners', 'items', 'subjects', 'popular', 'latest'];
        foreach ($directKeys as $key) {
            if (!empty($root[$key]) && is_array($root[$key])) {
                $label = ($key === 'banners') ? 'Featured' : ucfirst($key);
                foreach ($root[$key] as $item) {
                    if (is_array($item)) {
                        $extractItem($item, $label);
                    }
                }
            }
        }
    }

    return array_values($catalog);
}
?>