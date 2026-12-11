<?php
require_once __DIR__ . '/session_config.php';
require_once 'funtion.php';

if (!isset($conn) || !$conn) {
    $conn = mysqli_connect(
        "localhost",
        "root",
        "",
        "db_picteranime"
    );

    if (!$conn) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }

    mysqli_set_charset($conn, "utf8mb4");
}

$baseApi       = "https://www.sankavollerei.web.id";
$isDebugDetail = isset($_GET['debug']) && $_GET['debug'] === '1';
$debugTrace    = [];

function curlDefaultOpts($ch, $timeout = 3) {
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json, text/plain, */*',
            'Referer: https://www.sankavollerei.web.id/'
        ]
    ]);
}

function httpGetJson($url, $timeout = 3) {
    $ch = curl_init($url);
    curlDefaultOpts($ch, $timeout);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res !== false && $code === 200) {
        $decoded = json_decode($res, true);
        return is_array($decoded) ? $decoded : [];
    }
    return [];
}

function httpGetMultiJson(array $urls, $timeout = 3) {
    if (empty($urls)) return [];
    $mh = curl_multi_init();
    $handles = [];

    foreach ($urls as $key => $url) {
        $ch = curl_init($url);
        curlDefaultOpts($ch, $timeout);
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = ['ch' => $ch, 'url' => $url];
    }

    $running = null;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($status > CURLM_OK) break;
        if ($running > 0) {
            curl_multi_select($mh, 0.2);
        }
    } while ($running > 0);

    $results = [];
    foreach ($handles as $key => $item) {
        $ch   = $item['ch'];
        $res  = curl_multi_getcontent($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $decoded = [];
        if ($res !== false && $code === 200) {
            $tmp = json_decode($res, true);
            if (is_array($tmp)) $decoded = $tmp;
        }
        $results[$key] = ['url' => $item['url'], 'json' => $decoded];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }

    curl_multi_close($mh);
    return $results;
}

function normalizeSlugKey($str) {
    $s = strtolower(trim((string)$str));
    $s = preg_replace('/-(subtitle-indonesia|sub-indo|sub|indonesia|batch|movie|episode-\d+)$/i', '', $s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim((string)$s, '-');
}

function slugToQuery($slug) {
    $clean = str_replace('-', ' ', normalizeSlugKey($slug));
    $words = preg_split('/\s+/', trim($clean));
    if (empty($words) || $words[0] === '') return '';
    return implode(' ', array_slice($words, 0, min(3, count($words))));
}

function buildSlugVariants($slug) {
    $raw = strtolower(trim((string)$slug));
    if ($raw === '') return [];

    $variants = [$raw];

    $stripped = preg_replace('/-(subtitle-indonesia|sub-indo|sub|indonesia|batch|movie)$/i', '', $raw);
    $stripped = trim((string)$stripped, '-');
    if ($stripped !== '' && !in_array($stripped, $variants, true)) {
        $variants[] = $stripped;
    }

    $clean = preg_replace('/[^a-z0-9]+/', '-', $stripped ?: $raw);
    $clean = trim((string)$clean, '-');
    if ($clean !== '' && !in_array($clean, $variants, true)) {
        $variants[] = $clean;
    }

    return array_slice($variants, 0, 2);
}

function normalizeDetailPayload($decoded) {
    if (!is_array($decoded) || empty($decoded)) return [];
    $data = $decoded['data'] ?? $decoded;
    if (!is_array($data)) return [];
    foreach (['anime', 'detail', 'movie', 'schedule', 'batch', 'info'] as $nestedKey) {
        if (isset($data[$nestedKey]) && is_array($data[$nestedKey])) {
            $data = array_merge($data[$nestedKey], $data);
            break;
        }
    }
    return $data;
}

function extractSlugFromItem($item) {
    if (!is_array($item)) return '';
    foreach (['animeId', 'slug', 'movieId', 'batchId', 'id', 'url', 'link'] as $k) {
        if (!empty($item[$k]) && is_string($item[$k])) {
            $val = trim($item[$k]);
            if (filter_var($val, FILTER_VALIDATE_URL)) {
                $path = trim(parse_url($val, PHP_URL_PATH) ?? '', '/');
                $parts = explode('/', $path);
                return end($parts) ?: '';
            }
            return trim($val, '/');
        }
    }
    return '';
}

function extractEpisodesFromData($data) {
    $candidates = [
        $data['episodeList'] ?? null,
        $data['episodes'] ?? null,
        $data['episode_list'] ?? null,
        $data['listEpisode'] ?? null,
        $data['list_episode'] ?? null,
    ];

    foreach ($candidates as $list) {
        if (!is_array($list) || empty($list)) continue;
        $normalized = [];
        foreach ($list as $idx => $ep) {
            if (!is_array($ep)) continue;
            $epId = trim((string)($ep['episodeId'] ?? $ep['slug'] ?? $ep['id'] ?? ''));
            $epTitle = $ep['title'] ?? $ep['name'] ?? $ep['episode'] ?? ('Episode ' . ($idx + 1));
            $directStream = $ep['streamUrl'] ?? $ep['embedUrl'] ?? $ep['url'] ?? $ep['link'] ?? '';
            if ($epId !== '' || $directStream !== '') {
                $normalized[] = [
                    'title'     => $epTitle,
                    'episodeId' => $epId,
                    'streamUrl' => $directStream,
                ];
            }
        }
        if (!empty($normalized)) {
            return $normalized;
        }
    }

    foreach (['batchSlug', 'batchId', 'batchUrl', 'downloadUrl', 'url', 'link'] as $bKey) {
        if (!empty($data[$bKey]) && is_string($data[$bKey])) {
            return [[
                'title'     => 'Batch Pack',
                'episodeId' => trim($data[$bKey]),
                'streamUrl' => filter_var($data[$bKey], FILTER_VALIDATE_URL) ? trim($data[$bKey]) : '',
            ]];
        }
    }

    return [];
}

function tryFetchBySlugsParallel($baseApi, array $candSlugs, &$trace = null, $isDebug = false) {
    $urlMap = [];
    foreach ($candSlugs as $candSlug) {
        $enc = rawurlencode($candSlug);
        $urlMap["anime:{$candSlug}"]      = "{$baseApi}/anime/anime/{$enc}";
        $urlMap["animekompi:{$candSlug}"] = "{$baseApi}/anime/animekompi/anime/{$enc}";
        $urlMap["alqanime:{$candSlug}"]   = "{$baseApi}/anime/alqanime/detail/{$enc}";
    }

    $responses = httpGetMultiJson($urlMap, 3);
    foreach ($responses as $key => $entry) {
        $data     = normalizeDetailPayload($entry['json'] ?? []);
        $hasTitle = !empty($data['title']);
        $eps      = extractEpisodesFromData($data);

        if ($isDebug && is_array($trace)) {
            $trace[] = [
                'key'       => $key,
                'url'       => $entry['url'],
                'ada_title' => $hasTitle ? 'YA' : 'TIDAK',
                'jml_eps'   => count($eps),
                'keys'      => is_array($data) ? array_keys($data) : [],
            ];
        }

        if ($hasTitle) {
            $data['episodeList'] = $eps;
            return $data;
        }
    }
    return [];
}

function resolveSlugViaSearch($baseApi, $queryText, $originalSlug, &$trace = null, $isDebug = false) {
    $q = trim((string)$queryText);
    if ($q === '') return '';

    $searchUrl = "{$baseApi}/anime/search/" . rawurlencode($q);
    $resSearch = httpGetJson($searchUrl, 3);
    $list      = $resSearch['data']['animeList']
              ?? $resSearch['data']['list']
              ?? (is_array($resSearch['data'] ?? null) && array_is_list($resSearch['data']) ? $resSearch['data'] : []);

    if (!is_array($list) || empty($list)) {
        if ($isDebug && is_array($trace)) {
            $trace[] = ['search_query' => $q, 'hasil' => 0];
        }
        return '';
    }

    $targetKey = normalizeSlugKey($originalSlug);
    $bestSlug  = '';

    foreach ($list as $item) {
        if (!is_array($item)) continue;
        $foundSlug = extractSlugFromItem($item);
        if ($foundSlug === '') continue;

        if ($bestSlug === '') $bestSlug = $foundSlug;

        $foundKey = normalizeSlugKey($foundSlug);
        $titleKey = normalizeSlugKey($item['title'] ?? '');
        if (
            ($targetKey !== '' && ($foundKey === $targetKey || $titleKey === $targetKey)) ||
            ($targetKey !== '' && strpos($foundKey, $targetKey) !== false)
        ) {
            $bestSlug = $foundSlug;
            break;
        }
    }

    if ($isDebug && is_array($trace)) {
        $trace[] = ['search_query' => $q, 'hasil' => count($list), 'slug_terpilih' => $bestSlug];
    }

    return $bestSlug;
}

function flattenScheduleItems($payload) {
    $items = [];
    if (!is_array($payload)) return $items;

    $stack = [$payload['data'] ?? $payload];
    while (!empty($stack)) {
        $curr = array_pop($stack);
        if (!is_array($curr)) continue;

        if (isset($curr['title']) && is_string($curr['title'])) {
            $items[] = $curr;
            continue;
        }

        foreach ($curr as $val) {
            if (is_array($val)) {
                $stack[] = $val;
            }
        }
    }
    return $items;
}

function getCachedScheduleItems($baseApi, $cacheDir) {
    $schedCache = $cacheDir . '/schedule_all.json';
    if (file_exists($schedCache) && (time() - filemtime($schedCache)) < 1800) {
        $cached = json_decode(file_get_contents($schedCache), true);
        if (is_array($cached) && !empty($cached)) return $cached;
    }

    $json = httpGetJson("{$baseApi}/anime/schedule", 3);
    $collected = flattenScheduleItems($json);
    if (!empty($collected)) {
        @file_put_contents($schedCache, json_encode($collected), LOCK_EX);
    }
    return $collected;
}

function matchItemBySlugOrTitle($items, $slug) {
    $targetKey = normalizeSlugKey($slug);
    if ($targetKey === '') return [];

    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $itemSlugKey  = normalizeSlugKey(extractSlugFromItem($item));
        $titleSlugKey = normalizeSlugKey($item['title'] ?? '');

        if (
            ($itemSlugKey !== '' && ($itemSlugKey === $targetKey || strpos($itemSlugKey, $targetKey) !== false || strpos($targetKey, $itemSlugKey) !== false)) ||
            ($titleSlugKey !== '' && ($titleSlugKey === $targetKey || strpos($titleSlugKey, $targetKey) !== false || strpos($targetKey, $titleSlugKey) !== false))
        ) {
            return $item;
        }
    }
    return [];
}

function getCachedAlqanimeMovies($baseApi, $cacheDir) {
    $listCache = $cacheDir . '/alqanime_movies_p1.json';
    if (file_exists($listCache) && (time() - filemtime($listCache)) < 1800) {
        $cached = json_decode(file_get_contents($listCache), true);
        if (is_array($cached) && !empty($cached)) return $cached;
    }

    $json = httpGetJson("{$baseApi}/anime/alqanime/movie?page=1", 3);
    $raw  = $json['data']['movies']
         ?? $json['data']['animeList']
         ?? $json['data']['list']
         ?? $json['data']['data']
         ?? $json['movies']
         ?? (isset($json['data']) && is_array($json['data']) && array_is_list($json['data']) ? $json['data'] : []);

    $collected = is_array($raw) ? array_values(array_filter($raw, 'is_array')) : [];
    if (!empty($collected)) {
        @file_put_contents($listCache, json_encode($collected), LOCK_EX);
    }
    return $collected;
}

function fetchDetailApi($slug) {
    global $baseApi, $isDebugDetail, $debugTrace;

    $cacheDir = __DIR__ . '/cache_detail';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);

    $cacheFile = $cacheDir . '/' . md5('v9_' . $slug) . '.json';
    $oldStale  = null;

    if (!$isDebugDetail && file_exists($cacheFile)) {
        $age = time() - filemtime($cacheFile);
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['title'])) {
            if ($age < 1800) return $cached;
            $oldStale = $cached;
        }
        if (is_array($cached) && !empty($cached['_empty_miss']) && $age < 120) {
            return [];
        }
    }

    $data = tryFetchBySlugsParallel($baseApi, buildSlugVariants($slug), $debugTrace, $isDebugDetail);
    if (!empty($data)) {
        @file_put_contents($cacheFile, json_encode($data), LOCK_EX);
        return $data;
    }

    $resolvedSlug = resolveSlugViaSearch($baseApi, slugToQuery($slug), $slug, $debugTrace, $isDebugDetail);
    if ($resolvedSlug !== '') {
        $resolvedData = tryFetchBySlugsParallel($baseApi, [$resolvedSlug], $debugTrace, $isDebugDetail);
        if (!empty($resolvedData)) {
            @file_put_contents($cacheFile, json_encode($resolvedData), LOCK_EX);
            return $resolvedData;
        }
    }

    $schedItem = matchItemBySlugOrTitle(getCachedScheduleItems($baseApi, $cacheDir), $slug);
    if (!empty($schedItem)) {
        $data = normalizeDetailPayload($schedItem);
        $data['episodeList'] = extractEpisodesFromData($data);
        @file_put_contents($cacheFile, json_encode($data), LOCK_EX);
        return $data;
    }

    $movieItem = matchItemBySlugOrTitle(getCachedAlqanimeMovies($baseApi, $cacheDir), $slug);
    if (!empty($movieItem)) {
        $data = normalizeDetailPayload($movieItem);
        if (empty($data['type'])) $data['type'] = 'Movie';
        $data['episodeList'] = extractEpisodesFromData($data);
        @file_put_contents($cacheFile, json_encode($data), LOCK_EX);
        return $data;
    }

    if ($oldStale !== null) {
        return $oldStale;
    }

    @file_put_contents($cacheFile, json_encode(['_empty_miss' => 1]), LOCK_EX);
    return [];
}

function findLocalAnimeBySlug($conn, $slug) {
    $cleanKey = str_replace('-', ' ', normalizeSlugKey($slug));
    if ($cleanKey === '') return null;

    $stmt = @$conn->prepare("
        SELECT * FROM anime_list
        WHERE LOWER(title) = ? OR LOWER(title) LIKE ?
        LIMIT 1
    ");
    if ($stmt) {
        $likeVal = '%' . $cleanKey . '%';
        $stmt->bind_param("ss", $cleanKey, $likeVal);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) return $row;
    }
    return null;
}

// ==================== 1. DETEKSI MODE (API SLUG VS DATABASE ID) ====================
$rawId = trim((string)($_GET['id'] ?? ''));
$slug  = trim((string)($_GET['slug'] ?? $_GET['animeId'] ?? ''));

if ($slug === '' && $rawId !== '' && !ctype_digit($rawId)) {
    $slug = $rawId;
}

$id      = ($slug === '' && ctype_digit($rawId)) ? intval($rawId) : 0;
$isApi   = ($slug !== '');
$user_id = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

$anime             = null;
$uploaded_episodes = [];
$max_episode       = 0;
$api_episodes      = [];

if ($isApi) {
    $apiData = fetchDetailApi($slug);
    if (!empty($apiData)) {
        $rawSynopsis = $apiData['synopsis'] ?? '';
        if (is_array($rawSynopsis)) {
            $rawSynopsis = !empty($rawSynopsis['paragraphs'])
                ? implode("\n\n", $rawSynopsis['paragraphs'])
                : 'Belum ada sinopsis untuk anime ini.';
        }

        $anime = [
            'id'        => 0,
            'slug'      => $slug,
            'title'     => $apiData['title'] ?? 'Anime Tidak Ditemukan',
            'synopsis'  => $rawSynopsis ?: 'Belum ada sinopsis untuk anime ini.',
            'image_url' => $apiData['poster'] ?? $apiData['image'] ?? $apiData['thumbnail'] ?? 'https://placehold.co/300x400/131b2e/8b5cf6?text=PicterAnime',
            'score'     => !empty($apiData['score']) ? $apiData['score'] : 'N/A',
            'type'      => $apiData['type'] ?? 'TV Series',
            'status'    => $apiData['status'] ?? 'Sub Indo'
        ];

        $rawEpList    = $apiData['episodeList'] ?? [];
        $api_episodes = is_array($rawEpList) ? array_reverse($rawEpList) : [];
    } else {
        $localRow = findLocalAnimeBySlug($conn, $slug);
        if ($localRow) {
            $isApi = false;
            $id    = intval($localRow['id']);
            $anime = $localRow;
            $anime['type']   = $anime['type'] ?? 'TV Series';
            $anime['status'] = $anime['status'] ?? 'Sub Indo';
        }
    }
} elseif ($id > 0) {
    $result = mysqli_query($conn, "SELECT * FROM anime_list WHERE id = $id LIMIT 1");
    if ($result && mysqli_num_rows($result) > 0) {
        $anime = mysqli_fetch_assoc($result);
        $anime['type']   = $anime['type'] ?? 'TV Series';
        $anime['status'] = $anime['status'] ?? 'Sub Indo';
    }
}

if (!$isApi && $id > 0) {
    $epQuery = mysqli_query($conn, "SELECT episode_number FROM episodes WHERE anime_id = $id ORDER BY episode_number ASC");
    while ($epQuery && $ep = mysqli_fetch_assoc($epQuery)) {
        $uploaded_episodes[] = intval($ep['episode_number']);
    }
    $max_episode = !empty($uploaded_episodes) ? max($uploaded_episodes) : 0;
}

if (!$anime) {
    $anime = [
        'id'        => 0,
        'title'     => 'Anime Tidak Ditemukan',
        'synopsis'  => 'Maaf, data anime tidak ditemukan atau server API sedang sibuk. Silakan muat ulang halaman.',
        'image_url' => 'https://placehold.co/300x400/131b2e/8b5cf6?text=Not+Found',
        'score'     => '0.0',
        'type'      => 'TV Series',
        'status'    => 'Sub Indo'
    ];
}

// ==================== 2. PROSES KLIK EPISODE ====================
if (isset($_GET['action']) && $_GET['action'] === 'play') {
    if ($user_id <= 0) {
        header("Location: login.php");
        exit;
    }

    if ($isApi && !empty($_GET['ep_slug'])) {
        $epSlug = trim($_GET['ep_slug']);
        header("Location: watch.php?ep_slug=" . urlencode($epSlug));
        exit;
    } elseif (!$isApi && $id > 0 && isset($_GET['ep'])) {
        $target_ep = max(1, intval($_GET['ep']));
        header("Location: watch.php?id={$id}&ep={$target_ep}");
        exit;
    }
}

$favTargetId = $isApi ? $slug : ($id > 0 ? (string)$id : '');
$isFavorited = false;
if ($user_id > 0 && $favTargetId !== '') {
    $cekFav = @$conn->prepare("SELECT id FROM favorites WHERE user_id = ? AND anime_id = ? LIMIT 1");
    if ($cekFav) {
        $cekFav->bind_param("is", $user_id, $favTargetId);
        $cekFav->execute();
        $isFavorited = $cekFav->get_result()->num_rows > 0;
        $cekFav->close();
    }
}

// Tentukan link tombol "Mulai Nonton" untuk dipakai di desktop & mobile bottom bar
$primaryWatchHref = '';
$primaryWatchExternal = false;
$primaryWatchLabel = 'Mulai Nonton';

if ($isApi && !empty($api_episodes)) {
    $firstEp = $api_episodes[0];
    $firstEpSlug = $firstEp['episodeId'] ?? '';
    $firstStream = $firstEp['streamUrl'] ?? '';
    if ($firstStream !== '' && filter_var($firstStream, FILTER_VALIDATE_URL)) {
        $primaryWatchHref = $firstStream;
        $primaryWatchExternal = true;
    } elseif ($firstEpSlug !== '') {
        $primaryWatchHref = 'watch.php?ep_slug=' . urlencode($firstEpSlug);
    }
} elseif (!$isApi && !empty($uploaded_episodes)) {
    $primaryWatchHref = 'watch.php?id=' . intval($anime['id']) . '&ep=' . intval($uploaded_episodes[0]);
    $primaryWatchLabel = 'Mulai Nonton (Ep ' . intval($uploaded_episodes[0]) . ')';
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title><?= htmlspecialchars($anime['title']); ?> - PicterAnime</title>
    <script>
        document.documentElement.classList.toggle('dark', localStorage.getItem('theme') !== 'light');
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        darkBg: '#0b0f19',
                        cardBg: '#131b2e',
                        primaryNeon: '#8b5cf6',
                        accentNeon: '#8b5cf6',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        html { scroll-behavior: smooth; -webkit-tap-highlight-color: transparent; }
        body {
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
            overscroll-behavior-y: contain;
            touch-action: manipulation;
        }
        button, a { -webkit-tap-highlight-color: transparent; user-select: none; }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #0b0f19; }
        ::-webkit-scrollbar-thumb { background: #1f293d; border-radius: 4px; }

        /* ==================== PURE CSS INSTANT LOADER & CURTAIN ==================== */
        #pageLoader {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: #0b0f19;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: opacity 0.35s ease, visibility 0.35s ease;
        }
        #pageLoader.loader-done {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }
        #pageTransitionCurtain {
            position: fixed;
            inset: 0;
            z-index: 9998;
            background: linear-gradient(180deg, #0b0f19 0%, #17122b 100%);
            border-bottom: 2px solid #8b5cf6;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transform-origin: top;
            transform: scaleY(0);
            pointer-events: none;
            transition: transform 0.36s cubic-bezier(0.77, 0, 0.175, 1);
        }
        #pageTransitionCurtain.is-entering {
            transform-origin: bottom;
            transform: scaleY(1);
        }
        .pure-ring-wrap {
            position: relative;
            width: 72px;
            height: 72px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
        }
        .pure-ring-outer {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            border: 3px solid rgba(139, 92, 246, 0.18);
            border-top-color: #8b5cf6;
            animation: pureSpin 0.85s linear infinite;
        }
        .pure-ring-inner {
            position: absolute;
            inset: 10px;
            border-radius: 50%;
            border: 3px solid transparent;
            border-bottom-color: #a78bfa;
            animation: pureSpin 1.2s linear infinite reverse;
        }
        .pure-play-core {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #8b5cf6;
            box-shadow: 0 0 20px rgba(139, 92, 246, 0.65);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .pure-play-triangle {
            width: 0;
            height: 0;
            margin-left: 3px;
            border-top: 6px solid transparent;
            border-bottom: 6px solid transparent;
            border-left: 10px solid #ffffff;
        }
        @keyframes pureSpin { to { transform: rotate(360deg); } }
        @keyframes loaderBar {
            0% { width: 0%; transform: translateX(-20%); }
            50% { width: 75%; }
            100% { width: 100%; transform: translateX(0%); }
        }
        .animate-loader-bar { animation: loaderBar 1.2s ease-in-out infinite; }

        /* ==================== ANIMASI UI ==================== */
        @keyframes navDrop {
            0% { opacity: 0; transform: translateY(-100%); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes cardEntrance {
            0% { opacity: 0; transform: translateY(24px) scale(0.98); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes posterFloat {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-8px) rotate(0.6deg); }
        }
        @keyframes shineSweep {
            0% { transform: translateX(-160%) skewX(-22deg); opacity: 0; }
            25% { opacity: 1; }
            100% { transform: translateX(280%) skewX(-22deg); opacity: 0; }
        }
        @keyframes heartBurst {
            0% { transform: scale(1); }
            35% { transform: scale(1.42) rotate(-10deg); }
            65% { transform: scale(0.9) rotate(8deg); }
            100% { transform: scale(1) rotate(0deg); }
        }
        @keyframes orbDrift1 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(50px, 30px) scale(1.16); }
        }
        @keyframes orbDrift2 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(-45px, -30px) scale(1.14); }
        }
        @keyframes sparkFloat {
            0% { transform: translateY(100vh) scale(0) rotate(0deg); opacity: 0; }
            15% { opacity: 0.65; }
            85% { opacity: 0.45; }
            100% { transform: translateY(-12vh) scale(1.2) rotate(360deg); opacity: 0; }
        }
        @keyframes epReveal {
            0% { opacity: 0; transform: translateY(14px) scale(0.94); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes themeSpin {
            0% { transform: rotate(0deg) scale(1); }
            50% { transform: rotate(180deg) scale(1.22); }
            100% { transform: rotate(360deg) scale(1); }
        }
        @keyframes modalPopIn {
            0% { opacity: 0; transform: scale(0.88) translateY(18px); }
            65% { opacity: 1; transform: scale(1.02) translateY(-2px); }
            100% { opacity: 1; transform: scale(1) translateY(0); }
        }

        #scrollProgressBar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            width: 0%;
            z-index: 999;
            background: #8b5cf6;
            box-shadow: 0 0 12px rgba(139, 92, 246, 0.75);
            pointer-events: none;
            transition: width 0.08s linear;
        }

        header {
            animation: navDrop 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
            transition: box-shadow 0.35s ease, border-color 0.35s ease;
        }
        header.header-scrolled {
            box-shadow: 0 10px 30px -10px rgba(139, 92, 246, 0.25);
            border-bottom-color: rgba(139, 92, 246, 0.35) !important;
        }

        .detail-card-anim {
            animation: cardEntrance 0.65s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        .poster-3d-box {
            position: relative;
            overflow: hidden;
            transform-style: preserve-3d;
            will-change: transform;
            animation: posterFloat 5.5s ease-in-out infinite;
        }
        @media (hover: hover) and (pointer: fine) {
            .poster-3d-box::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                width: 50%;
                height: 100%;
                background: linear-gradient(
                    to right,
                    rgba(255, 255, 255, 0) 0%,
                    rgba(255, 255, 255, 0.25) 50%,
                    rgba(255, 255, 255, 0) 100%
                );
                transform: translateX(-160%) skewX(-22deg);
                z-index: 20;
                pointer-events: none;
            }
            .poster-3d-box:hover::before {
                animation: shineSweep 0.9s cubic-bezier(0.22, 1, 0.36, 1);
            }
        }

        .heart-burst-anim { animation: heartBurst 0.55s cubic-bezier(0.34, 1.56, 0.64, 1) both; }
        .ep-item-anim { opacity: 0; animation: epReveal 0.45s cubic-bezier(0.22, 1, 0.36, 1) forwards; }
        #loginPromptModal:not(.hidden) > div { animation: modalPopIn 0.35s cubic-bezier(0.34, 1.56, 0.64, 1) both; }
        .bg-orb-1 { animation: orbDrift1 15s ease-in-out infinite; }
        .bg-orb-2 { animation: orbDrift2 19s ease-in-out infinite; }
        .spark-dot { position: absolute; border-radius: 9999px; pointer-events: none; animation: sparkFloat linear infinite; }
        .theme-spin { animation: themeSpin 0.5s cubic-bezier(0.34, 1.56, 0.64, 1); }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        /* ==================== ANDROID APK NATIVE MOBILE UI ==================== */
        @media (max-width: 767px) {
            body {
                padding-top: env(safe-area-inset-top, 0px);
                padding-bottom: calc(82px + env(safe-area-inset-bottom, 0px));
            }
            header {
                position: sticky;
                top: 0;
                z-index: 100;
                background: rgba(11, 15, 25, 0.94) !important;
                border-bottom: 1px solid rgba(148, 163, 184, 0.14) !important;
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
            }
            header > div {
                height: 58px !important;
                padding-left: 12px !important;
                padding-right: 12px !important;
            }
            #posterTiltCard {
                animation: none !important;
                transform: none !important;
            }
            #ambientParticles { display: none !important; }
            #scrollProgressBar { height: 2px !important; }
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen selection:bg-[#8b5cf6] selection:text-white transition-colors duration-300 relative">

    <!-- ==================== 1. SMOOTH PAGE TRANSITION CURTAIN ==================== -->
    <div id="pageTransitionCurtain" aria-hidden="true">
        <div class="pure-ring-wrap">
            <div class="pure-ring-outer"></div>
            <div class="pure-ring-inner"></div>
            <div class="pure-play-core">
                <div class="pure-play-triangle"></div>
            </div>
        </div>
        <span style="color:#f8fafc;font-size:12px;font-weight:800;letter-spacing:2px;text-transform:uppercase;">
            Memuat <span style="color:#8b5cf6;">Halaman...</span>
        </span>
    </div>

    <!-- ==================== 2. PURE CSS INSTANT PAGE LOADER ==================== -->
    <div id="pageLoader">
        <div class="pure-ring-wrap">
            <div class="pure-ring-outer"></div>
            <div class="pure-ring-inner"></div>
            <div class="pure-play-core">
                <div class="pure-play-triangle"></div>
            </div>
        </div>
        <p style="color:#f8fafc;font-size:13px;font-weight:800;letter-spacing:2px;text-transform:uppercase;margin-bottom:10px;">
            Picter <span style="color:#8b5cf6;">Anime</span>
        </p>
        <div style="width:150px;height:4px;background:#1e293b;border-radius:999px;overflow:hidden;">
            <div class="animate-loader-bar" style="height:100%;background:#8b5cf6;border-radius:999px;"></div>
        </div>
    </div>

    <!-- ==================== TOP SCROLL PROGRESS BAR ==================== -->
    <div id="scrollProgressBar" aria-hidden="true"></div>

    <!-- ==================== AMBIENT BACKGROUND ORBS & SPARKS ==================== -->
    <div id="ambientParticles" class="fixed inset-0 pointer-events-none overflow-hidden z-0" aria-hidden="true">
        <div class="bg-orb-1 absolute -top-32 -left-32 w-96 h-96 rounded-full bg-[#8b5cf6]/15 dark:bg-[#8b5cf6]/20 blur-3xl"></div>
        <div class="bg-orb-2 absolute bottom-0 -right-32 w-[28rem] h-[28rem] rounded-full bg-[#8b5cf6]/10 dark:bg-[#8b5cf6]/15 blur-3xl"></div>
    </div>

    <!-- ==================== APP BAR / HEADER (DESKTOP & ANDROID) ==================== -->
    <header class="sticky top-0 z-50 bg-white/90 dark:bg-darkBg/90 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 h-16 md:h-20 flex items-center justify-between gap-2">
            <!-- Tombol Back App Bar Khusus Android -->
            <div class="flex items-center gap-2.5 min-w-0 flex-1 md:flex-initial">
                <a href="index.php" aria-label="Kembali ke Beranda" class="md:hidden w-9 h-9 rounded-xl bg-slate-800/80 border border-slate-700/80 text-slate-100 flex items-center justify-center active:scale-90 transition-transform flex-shrink-0">
                    <i class="fa-solid fa-arrow-left text-xs"></i>
                </a>
                <span class="md:hidden text-sm font-extrabold text-white truncate">
                    <?= htmlspecialchars($anime['title']); ?>
                </span>

                <!-- Logo Desktop -->
                <a href="index.php" class="hidden md:flex items-center gap-3 group">
                    <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-24 w-auto object-contain transition-transform duration-300 group-hover:scale-105 group-hover:drop-shadow-[0_0_12px_rgba(139,92,246,0.5)]">
                </a>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                <button id="themeToggleBtn" type="button" class="w-9 h-9 md:w-10 md:h-10 rounded-xl md:rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-[#8b5cf6] active:scale-90 transition-all" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun text-xs md:text-sm"></i>
                </button>
                <a href="index.php" class="hidden md:flex group px-5 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800/80 dark:hover:bg-slate-700 hover:-translate-x-0.5 text-slate-800 dark:text-slate-200 text-sm font-semibold rounded-xl border border-slate-300 dark:border-slate-700 items-center gap-2 transition-all">
                    <i class="fa-solid fa-arrow-left transition-transform group-hover:-translate-x-1"></i> Kembali
                </a>
            </div>
        </div>
    </header>

    <!-- ==================== HERO BACKDROP MOBILE (KHAS APK ANDROID) ==================== -->
    <div class="md:hidden relative w-full h-44 overflow-hidden bg-slate-950 -mb-24 pointer-events-none">
        <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="" class="w-full h-full object-cover opacity-40 scale-125 blur-xl">
        <div class="absolute inset-0 bg-gradient-to-b from-darkBg/30 via-darkBg/70 to-darkBg"></div>
    </div>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="relative z-10 max-w-6xl mx-auto px-3 sm:px-6 lg:px-8 py-4 md:py-10">
        <div class="detail-card-anim bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-4 sm:p-6 md:p-8 shadow-2xl flex flex-col md:flex-row gap-5 md:gap-8">
            
            <!-- Kolom Poster & Aksi Desktop -->
            <div class="w-full md:w-72 flex-shrink-0 flex flex-col gap-4">
                <div id="posterTiltCard" class="poster-3d-box w-40 sm:w-48 md:w-full mx-auto rounded-2xl overflow-hidden border-2 border-white/15 md:border-slate-200 md:dark:border-slate-700 hover:border-[#8b5cf6]/70 shadow-2xl aspect-[3/4] transition-colors duration-300">
                    <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" class="w-full h-full object-cover md:hover:scale-105 transition-transform duration-500">
                </div>

                <!-- Tombol Aksi Khusus Tablet/Desktop (Mobile pakai Sticky Bottom Bar) -->
                <?php if ($favTargetId !== ''): ?>
                <div class="hidden md:flex flex-col gap-2.5">
                    <?php if ($primaryWatchHref !== ''): ?>
                        <a href="<?= htmlspecialchars($primaryWatchHref); ?>" <?= $primaryWatchExternal ? 'target="_blank" rel="noopener noreferrer"' : ''; ?> class="group w-full py-3 bg-[#8b5cf6] hover:bg-[#7c3aed] hover:scale-[1.02] active:scale-95 text-white font-extrabold text-xs rounded-xl shadow-lg shadow-[#8b5cf6]/35 transition-all flex items-center justify-center gap-2">
                            <i class="fa-solid fa-play transition-transform duration-300 group-hover:scale-125"></i> <?= htmlspecialchars($primaryWatchLabel); ?>
                        </a>
                    <?php endif; ?>

                    <button type="button"
                        data-fav-btn="1"
                        data-id="<?= htmlspecialchars($favTargetId); ?>"
                        data-title="<?= htmlspecialchars($anime['title']); ?>"
                        data-image="<?= htmlspecialchars($anime['image_url']); ?>"
                        data-score="<?= htmlspecialchars($anime['score'] ?? '8.5'); ?>"
                        class="fav-action-btn w-full py-3 border font-bold text-xs rounded-xl shadow hover:scale-[1.02] active:scale-95 transition-all flex items-center justify-center gap-2 cursor-pointer <?= $isFavorited ? 'bg-[#8b5cf6]/15 border-[#8b5cf6] text-[#8b5cf6]' : 'bg-slate-100 dark:bg-slate-900 hover:bg-slate-200 dark:hover:bg-slate-800 border-slate-300 dark:border-slate-700 hover:border-[#8b5cf6] text-slate-800 dark:text-slate-200 hover:text-[#8b5cf6]'; ?>">
                        <i class="<?= $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart text-[#8b5cf6] transition-transform fav-icon"></i>
                        <span class="fav-text"><?= $isFavorited ? 'Tersimpan di Favorit' : 'Tambah ke Favorit'; ?></span>
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Kolom Info, Sinopsis & Daftar Episode -->
            <div class="flex-grow flex flex-col justify-between min-w-0">
                <div>
                    <!-- Badge Info -->
                    <div class="flex items-center justify-center md:justify-start gap-2 mb-3 flex-wrap">
                        <span class="px-2.5 py-1 bg-amber-400/15 border border-amber-400/30 text-amber-500 dark:text-amber-400 rounded-full text-[11px] font-bold flex items-center gap-1">
                            <i class="fa-solid fa-star animate-pulse"></i> <?= htmlspecialchars($anime['score'] ?? '8.0'); ?>
                        </span>
                        <span class="px-2.5 py-1 bg-[#8b5cf6]/15 border border-[#8b5cf6]/30 text-[#8b5cf6] rounded-full text-[11px] font-bold">
                            <?= htmlspecialchars($anime['type']); ?>
                        </span>
                        <span class="px-2.5 py-1 bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-full text-[11px] font-medium">
                            <?= htmlspecialchars($anime['status']); ?>
                        </span>
                    </div>

                    <h1 class="text-xl sm:text-3xl md:text-4xl font-extrabold text-center md:text-left text-slate-900 dark:text-white mb-4 leading-snug break-words">
                        <?= htmlspecialchars($anime['title']); ?>
                    </h1>

                    <!-- Sinopsis dengan Expand/Collapse di Mobile -->
                    <div class="mb-5 md:mb-6">
                        <div class="flex items-center justify-between mb-1.5">
                            <h3 class="text-xs md:text-sm font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Sinopsis:</h3>
                            <button type="button" id="toggleSynopsisBtn" class="md:hidden text-[11px] font-bold text-[#8b5cf6] active:scale-95">
                                Selengkapnya
                            </button>
                        </div>
                        <p id="synopsisText" class="text-slate-700 dark:text-slate-300 text-xs sm:text-sm md:text-base leading-relaxed whitespace-pre-line line-clamp-4 md:line-clamp-none transition-all">
                            <?= htmlspecialchars($anime['synopsis']); ?>
                        </p>
                    </div>
                </div>

                <!-- Daftar Episode -->
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h3 id="episodeSection" class="text-xs md:text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-list text-[#8b5cf6]"></i> Daftar Episode
                        </h3>
                        <span class="text-[11px] font-semibold text-slate-400">
                            <?= $isApi ? count($api_episodes) . ' Episode' : count($uploaded_episodes) . ' Episode'; ?>
                        </span>
                    </div>

                    <?php if ($isApi): ?>
                        <?php if (!empty($api_episodes)): ?>
                            <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-2 sm:gap-2.5 max-h-72 md:max-h-60 overflow-y-auto p-2 bg-slate-100 dark:bg-slate-950/50 rounded-2xl border border-slate-200 dark:border-slate-800/80">
                                <?php foreach ($api_episodes as $epIdx => $epItem): 
                                    $epSlug = trim((string)($epItem['episodeId'] ?? ''));
                                    $epStream = trim((string)($epItem['streamUrl'] ?? ''));
                                    $isDirectUrl = ($epStream !== '' && filter_var($epStream, FILTER_VALIDATE_URL));
                                    if ($epSlug === '' && !$isDirectUrl) continue;
                                    $epLabel = $epItem['title'] ?? 'Episode';
                                    if (preg_match('/Episode\s+\d+/i', $epLabel, $matches)) {
                                        $epShort = $matches[0];
                                    } else {
                                        $epShort = $epLabel;
                                    }
                                    $epHref = $isDirectUrl ? $epStream : ('watch.php?ep_slug=' . urlencode($epSlug));
                                ?>
                                    <a href="<?= htmlspecialchars($epHref); ?>"
                                       <?= $isDirectUrl ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>
                                       title="<?= htmlspecialchars($epLabel); ?>"
                                       style="animation-delay: <?= min($epIdx * 30, 500); ?>ms;"
                                       class="ep-item-anim min-h-[42px] py-2.5 px-2 bg-white dark:bg-slate-900 hover:bg-[#8b5cf6] hover:text-white active:bg-[#8b5cf6] active:text-white active:scale-95 border border-slate-200 dark:border-slate-700/80 hover:border-[#8b5cf6] rounded-xl text-[11px] sm:text-xs font-bold text-slate-800 dark:text-slate-300 transition-all flex items-center justify-center text-center shadow-sm">
                                        <?= htmlspecialchars($epShort); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-xs text-slate-500 dark:text-slate-400 p-4 bg-slate-100 dark:bg-slate-950/40 rounded-2xl border border-slate-200 dark:border-slate-800/80">Belum ada episode tersedia untuk anime ini.</p>
                        <?php endif; ?>

                    <?php else: ?>
                        <?php if ($max_episode > 0): ?>
                            <div class="grid grid-cols-4 sm:grid-cols-6 gap-2 sm:gap-2.5 max-h-60 md:max-h-48 overflow-y-auto p-2 bg-slate-100 dark:bg-slate-950/50 rounded-2xl border border-slate-200 dark:border-slate-800/80">
                                <?php for ($i = 1; $i <= $max_episode; $i++): ?>
                                    <?php if (in_array($i, $uploaded_episodes)): ?>
                                        <a href="watch.php?id=<?= intval($anime['id']); ?>&ep=<?= $i; ?>" style="animation-delay: <?= min($i * 30, 500); ?>ms;" class="ep-item-anim min-h-[44px] py-2 px-2 bg-white dark:bg-slate-900 hover:bg-[#8b5cf6] hover:text-white active:bg-[#8b5cf6] active:text-white active:scale-95 border border-slate-200 dark:border-slate-700/80 hover:border-[#8b5cf6] rounded-xl text-xs font-bold text-slate-800 dark:text-slate-300 transition-all flex flex-col items-center justify-center gap-0.5 group">
                                            <span class="text-[9px] text-slate-400 group-hover:text-white/80">Ep</span>
                                            <span><?= $i; ?></span>
                                        </a>
                                    <?php else: ?>
                                        <div style="animation-delay: <?= min($i * 25, 450); ?>ms;" class="ep-item-anim min-h-[44px] py-2 px-2 bg-slate-200/50 dark:bg-slate-950 border border-slate-200 dark:border-slate-900 rounded-xl text-xs font-bold text-slate-400 dark:text-slate-600 flex flex-col items-center justify-center gap-0.5 cursor-not-allowed opacity-50 select-none" title="Episode belum di-upload">
                                            <span class="text-[9px]">Ep</span>
                                            <span><?= $i; ?></span>
                                        </div>
                                    <?php endif; ?>
                                <?php endfor; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-xs text-slate-500 dark:text-slate-400 p-4 bg-slate-100 dark:bg-slate-950/40 rounded-2xl border border-slate-200 dark:border-slate-800/80">Belum ada episode tersedia untuk anime ini.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (!empty($isDebugDetail)): ?>
            <div class="mt-8 bg-slate-900 text-slate-100 border border-amber-400/40 rounded-2xl p-5 text-xs overflow-x-auto">
                <p class="font-extrabold text-amber-400 mb-2">Debug Detail API (slug: <?= htmlspecialchars($slug); ?>)</p>
                <pre class="text-[11px] leading-relaxed"><?= htmlspecialchars(json_encode($debugTrace, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
            </div>
        <?php endif; ?>
    </main>

    <!-- ==================== STICKY BOTTOM ACTION BAR (KHUSUS ANDROID APK) ==================== -->
    <?php if ($favTargetId !== ''): ?>
    <div class="md:hidden fixed bottom-0 inset-x-0 z-50 bg-white/95 dark:bg-darkBg/95 backdrop-blur-xl border-t border-slate-200 dark:border-slate-800/90 px-3 pt-2.5" style="padding-bottom: calc(10px + env(safe-area-inset-bottom, 0px));">
        <div class="flex items-center gap-2.5 max-w-lg mx-auto">
            <button type="button"
                data-fav-btn="1"
                data-id="<?= htmlspecialchars($favTargetId); ?>"
                data-title="<?= htmlspecialchars($anime['title']); ?>"
                data-image="<?= htmlspecialchars($anime['image_url']); ?>"
                data-score="<?= htmlspecialchars($anime['score'] ?? '8.5'); ?>"
                aria-label="Favorit"
                class="fav-action-btn h-12 px-4 rounded-2xl border font-bold text-xs active:scale-90 transition-all flex items-center justify-center gap-2 flex-shrink-0 <?= $isFavorited ? 'bg-[#8b5cf6]/15 border-[#8b5cf6] text-[#8b5cf6]' : 'bg-slate-100 dark:bg-slate-900 border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-200'; ?>">
                <i class="<?= $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart text-base text-[#8b5cf6] fav-icon"></i>
                <span class="fav-text"><?= $isFavorited ? 'Favorit' : 'Simpan'; ?></span>
            </button>

            <?php if ($primaryWatchHref !== ''): ?>
                <a href="<?= htmlspecialchars($primaryWatchHref); ?>" <?= $primaryWatchExternal ? 'target="_blank" rel="noopener noreferrer"' : ''; ?> class="flex-1 h-12 rounded-2xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-95 text-white font-extrabold text-xs shadow-lg shadow-[#8b5cf6]/35 flex items-center justify-center gap-2 transition-all">
                    <i class="fa-solid fa-play"></i>
                    <span><?= htmlspecialchars($primaryWatchLabel); ?></span>
                </a>
            <?php else: ?>
                <a href="#episodeSection" class="flex-1 h-12 rounded-2xl bg-slate-800 text-slate-300 font-bold text-xs flex items-center justify-center gap-2">
                    <i class="fa-solid fa-list"></i>
                    <span>Pilih Episode</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ==================== MODAL LOGIN FAVORIT (PENGGANTI ALERT BROWSER) ==================== -->
    <div id="loginPromptModal" class="hidden fixed inset-0 z-[110] flex items-center justify-center p-4 bg-black/75 backdrop-blur-md">
        <div class="relative w-full max-w-sm bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl overflow-hidden">
            <div class="p-6 text-center">
                <div class="w-14 h-14 mx-auto mb-4 rounded-2xl bg-[#8b5cf6]/15 border border-[#8b5cf6]/30 text-[#8b5cf6] flex items-center justify-center text-2xl shadow-lg shadow-[#8b5cf6]/20">
                    <i class="fa-solid fa-heart"></i>
                </div>
                <h3 class="text-lg font-extrabold text-slate-900 dark:text-white">Simpan ke Favorit</h3>
                <p id="loginPromptText" class="text-xs text-slate-600 dark:text-slate-300 mt-2 leading-relaxed">
                    Silakan masuk ke akun PicterAnime terlebih dahulu untuk menyimpan anime ke daftar favoritmu.
                </p>
                <div class="mt-6 flex items-center gap-2.5">
                    <button type="button" id="closeLoginPromptBtn" class="flex-1 py-3 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-all active:scale-95 cursor-pointer">
                        Nanti Saja
                    </button>
                    <a href="login.php" class="flex-1 py-3 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] text-white text-xs font-extrabold shadow-lg shadow-[#8b5cf6]/30 transition-all active:scale-95 flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-right-to-bracket"></i> Masuk Sekarang
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // ==================== FAST PAGE LOADER (ANTI BLANK) ====================
        (function () {
            const loader = document.getElementById('pageLoader');
            if (!loader) return;

            function hideLoader() {
                if (loader.dataset.hidden) return;
                loader.dataset.hidden = '1';
                loader.classList.add('loader-done');
                setTimeout(() => loader.remove(), 400);
            }

            if (document.readyState === 'interactive' || document.readyState === 'complete') {
                setTimeout(hideLoader, 150);
            } else {
                document.addEventListener('DOMContentLoaded', () => setTimeout(hideLoader, 150));
            }
            setTimeout(hideLoader, 1200);
        })();

        // ==================== SCROLL PROGRESS, TRANSITION, SPARKS & 3D TILT ====================
        document.addEventListener('DOMContentLoaded', () => {
            const mainHeader  = document.querySelector('header');
            const progressBar = document.getElementById('scrollProgressBar');

            window.addEventListener('scroll', () => {
                if (mainHeader) {
                    mainHeader.classList.toggle('header-scrolled', window.scrollY > 30);
                }
                if (progressBar) {
                    const docHeight = document.documentElement.scrollHeight - window.innerHeight;
                    const scrolled = docHeight > 0 ? (window.scrollY / docHeight) * 100 : 0;
                    progressBar.style.width = scrolled + '%';
                }
            }, { passive: true });

            // Expand/Collapse Sinopsis di Mobile
            const toggleSynBtn = document.getElementById('toggleSynopsisBtn');
            const synText      = document.getElementById('synopsisText');
            if (toggleSynBtn && synText) {
                let expanded = false;
                toggleSynBtn.addEventListener('click', () => {
                    expanded = !expanded;
                    synText.classList.toggle('line-clamp-4', !expanded);
                    toggleSynBtn.textContent = expanded ? 'Ringkas' : 'Selengkapnya';
                });
            }

            // Smooth Page Transition Curtain saat klik tautan internal
            const curtain = document.getElementById('pageTransitionCurtain');
            if (curtain) {
                document.querySelectorAll('a[href]').forEach(link => {
                    const href = link.getAttribute('href');
                    if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank') return;

                    link.addEventListener('click', (e) => {
                        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
                        e.preventDefault();
                        curtain.classList.add('is-entering');
                        setTimeout(() => {
                            window.location.href = href;
                        }, 330);
                    });
                });

                window.addEventListener('pageshow', (e) => {
                    if (e.persisted) curtain.classList.remove('is-entering');
                });
            }

            // Ambient Floating Sparks (Desktop)
            const particleContainer = document.getElementById('ambientParticles');
            if (particleContainer && window.innerWidth >= 768) {
                const colors = ['rgba(139,92,246,0.55)', 'rgba(167,139,250,0.5)', 'rgba(56,189,248,0.45)', 'rgba(251,191,36,0.45)'];
                for (let i = 0; i < 14; i++) {
                    const dot = document.createElement('span');
                    const size = Math.floor(Math.random() * 5) + 3;
                    dot.className = 'spark-dot';
                    dot.style.width = size + 'px';
                    dot.style.height = size + 'px';
                    dot.style.left = (Math.random() * 100) + '%';
                    dot.style.background = colors[i % colors.length];
                    dot.style.boxShadow = `0 0 ${size * 3}px ${colors[i % colors.length]}`;
                    dot.style.animationDuration = (Math.random() * 12 + 12) + 's';
                    dot.style.animationDelay = '-' + (Math.random() * 15) + 's';
                    particleContainer.appendChild(dot);
                }
            }

            // 3D Poster Tilt (Desktop)
            const posterCard = document.getElementById('posterTiltCard');
            if (posterCard && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
                posterCard.addEventListener('mousemove', (e) => {
                    const rect = posterCard.getBoundingClientRect();
                    const x = e.clientX - rect.left;
                    const y = e.clientY - rect.top;
                    const centerX = rect.width / 2;
                    const centerY = rect.height / 2;
                    const rotateX = ((y - centerY) / centerY) * -8;
                    const rotateY = ((x - centerX) / centerX) * 8;
                    posterCard.style.animation = 'none';
                    posterCard.style.transform = `perspective(900px) rotateX(${rotateX.toFixed(2)}deg) rotateY(${rotateY.toFixed(2)}deg) scale(1.02)`;
                });
                posterCard.addEventListener('mouseleave', () => {
                    posterCard.style.transform = '';
                    posterCard.style.animation = 'posterFloat 5.5s ease-in-out infinite';
                });
            }
        });

        // ==================== THEME TOGGLE ====================
        const themeToggleBtn = document.getElementById('themeToggleBtn');
        const themeIcon = document.getElementById('themeIcon');
        const htmlEl = document.documentElement;

        function updateThemeIcon() {
            const isDark = htmlEl.classList.contains('dark');
            themeIcon.classList.toggle('fa-sun', isDark);
            themeIcon.classList.toggle('fa-moon', !isDark);
        }
        updateThemeIcon();

        themeToggleBtn?.addEventListener('click', () => {
            htmlEl.classList.toggle('dark');
            localStorage.setItem('theme', htmlEl.classList.contains('dark') ? 'dark' : 'light');
            updateThemeIcon();
            themeIcon.classList.remove('theme-spin');
            void themeIcon.offsetWidth;
            themeIcon.classList.add('theme-spin');
        });

        // ==================== CUSTOM LOGIN MODAL & TOGGLE FAVORITE (DESKTOP + MOBILE) ====================
        const loginPromptModal    = document.getElementById('loginPromptModal');
        const loginPromptText     = document.getElementById('loginPromptText');
        const closeLoginPromptBtn = document.getElementById('closeLoginPromptBtn');

        function openLoginPrompt(msg) {
            if (!loginPromptModal) return;
            if (msg && loginPromptText) loginPromptText.textContent = msg;
            loginPromptModal.classList.remove('hidden');
        }

        closeLoginPromptBtn?.addEventListener('click', () => {
            loginPromptModal?.classList.add('hidden');
        });

        loginPromptModal?.addEventListener('click', (e) => {
            if (e.target === loginPromptModal) {
                loginPromptModal.classList.add('hidden');
            }
        });

        function syncAllFavButtons(isAdded) {
            document.querySelectorAll('.fav-action-btn').forEach(btn => {
                const icon = btn.querySelector('.fav-icon');
                const text = btn.querySelector('.fav-text');
                const isMobileBar = btn.classList.contains('h-12');

                if (isAdded) {
                    btn.classList.remove('bg-slate-100', 'dark:bg-slate-900', 'border-slate-300', 'dark:border-slate-700', 'text-slate-800', 'dark:text-slate-200');
                    btn.classList.add('bg-[#8b5cf6]/15', 'border-[#8b5cf6]', 'text-[#8b5cf6]');
                    if (icon) icon.className = 'fa-solid fa-heart text-[#8b5cf6] heart-burst-anim fav-icon' + (isMobileBar ? ' text-base' : '');
                    if (text) text.textContent = isMobileBar ? 'Favorit' : 'Tersimpan di Favorit';
                } else {
                    btn.classList.remove('bg-[#8b5cf6]/15', 'border-[#8b5cf6]', 'text-[#8b5cf6]');
                    btn.classList.add('bg-slate-100', 'dark:bg-slate-900', 'border-slate-300', 'dark:border-slate-700', 'text-slate-800', 'dark:text-slate-200');
                    if (icon) icon.className = 'fa-regular fa-heart text-[#8b5cf6] fav-icon' + (isMobileBar ? ' text-base' : '');
                    if (text) text.textContent = isMobileBar ? 'Simpan' : 'Tambah ke Favorit';
                }
            });
        }

        document.querySelectorAll('[data-fav-btn]').forEach(btn => {
            btn.addEventListener('click', function () {
                const formData = new FormData();
                formData.append('anime_id', this.dataset.id);
                formData.append('title', this.dataset.title);
                formData.append('image_url', this.dataset.image);
                formData.append('score', this.dataset.score);

                fetch('toggle_favorite.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'unauthorized') {
                        openLoginPrompt(data.message || 'Silakan login terlebih dahulu untuk menyimpan favorit!');
                        return;
                    }
                    if (data.status === 'added') {
                        syncAllFavButtons(true);
                    } else if (data.status === 'removed') {
                        syncAllFavButtons(false);
                    }
                })
                .catch(() => {});
            });
        });
    </script>

</body>
</html>