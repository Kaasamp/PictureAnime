<?php

/**
 * Mengambil dan memetakan daftar anime dari gateway.gencipta.com dengan local caching.
 */
function fetchGenciptaAnimeList(int $page = 1, string $search = '', string $genre = '', int $ttl = 600): array
{
    $page    = max(1, $page);
    $search  = trim($search);
    $genre   = trim($genre);
    $baseUrl = 'https://gateway.gencipta.com/api/anime/list';

    $query = array_filter([
        'page'   => $page,
        'search' => $search !== '' ? $search : null,
        'genre'  => $genre !== '' ? $genre : null,
    ], fn($v) => $v !== null);

    $url       = $baseUrl . '?' . http_build_query($query);
    $cacheDir  = __DIR__ . '/cache_api';
    $cacheFile = $cacheDir . '/gencipta_' . md5($url) . '.json';
    $rawJson   = null;

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }

    // 1. Gunakan cache jika masih berlaku
    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $rawJson = json_decode((string)file_get_contents($cacheFile), true);
    }

    // 2. Request ke API jika cache tidak ada atau kedaluwarsa
    if (!is_array($rawJson)) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_USERAGENT      => 'PicterAnimeClient/1.0',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response !== false && $httpCode === 200) {
            $decoded = json_decode($response, true);
            if (is_array($decoded)) {
                $rawJson = $decoded;
                @file_put_contents($cacheFile, json_encode($decoded, JSON_UNESCAPED_SLASHES), LOCK_EX);
            }
        }
    }

    // 3. Fallback ke cache lama jika API gagal merespons
    if (!is_array($rawJson)) {
        $rawJson = is_file($cacheFile)
            ? (json_decode((string)file_get_contents($cacheFile), true) ?? [])
            : [];
    }

    // 4. Ekstrak array daftar anime
    $dataNode = $rawJson['data'] ?? $rawJson;
    $items    = [];

    foreach (['animeList', 'list', 'results'] as $key) {
        if (isset($dataNode[$key]) && is_array($dataNode[$key])) {
            $items = $dataNode[$key];
            break;
        }
    }

    if (empty($items) && is_array($dataNode) && array_is_list($dataNode)) {
        $items = $dataNode;
    }

    // 5. Normalisasi format item
    $normalized = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $slug = trim((string)($item['slug'] ?? $item['animeId'] ?? $item['id'] ?? $item['endpoint'] ?? ''), '/');
        if ($slug === '') {
            continue;
        }

        $title    = $item['title'] ?? $item['judul'] ?? $item['name'] ?? 'Tanpa Judul';
        $poster   = $item['poster'] ?? $item['image'] ?? $item['image_url'] ?? $item['thumbnail'] ?? $item['cover'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime';
        $score    = $item['score'] ?? $item['rating'] ?? null;
        $hasScore = is_numeric($score) && (float)$score > 0;
        $epNumber = preg_replace('/[^0-9]/', '', (string)($item['episodes'] ?? $item['episode'] ?? $item['latest_episode'] ?? ''));

        $badgeType = $hasScore
            ? '★ ' . $score
            : ($epNumber !== '' ? 'Ep ' . $epNumber : ($item['type'] ?? 'Sub Indo'));

        $normalized[] = [
            'id'           => $slug,
            'title'        => $title,
            'image_url'    => $poster,
            'status'       => $item['status'] ?? 'Ongoing',
            'rating'       => $hasScore ? (string)$score : 'Sub Indo',
            'rating_trend' => 'same',
            'type'         => $badgeType,
            'synopsis'     => $item['synopsis'] ?? $item['sinopsis'] ?? 'Streaming ' . $title . ' Subtitle Indonesia di PicterAnime.',
            'detail_url'   => 'detail.php?slug=' . urlencode($slug),
            'is_api'       => true,
        ];
    }

    // 6. Hitung pagination
    $pag        = $rawJson['pagination'] ?? $dataNode['pagination'] ?? $rawJson['meta'] ?? [];
    $totalPages = (int)($pag['totalPages'] ?? $pag['last_page'] ?? $pag['lastPage'] ?? $pag['total_pages'] ?? 0);
    $hasNext    = (bool)($pag['hasNextPage'] ?? $pag['has_next'] ?? false);

    if ($totalPages <= 0) {
        $totalPages = $hasNext ? $page + 1 : $page;
    }

    return [
        'items'       => $normalized,
        'currentPage' => $page,
        'totalPages'  => max(1, $totalPages),
    ];
}