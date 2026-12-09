<?php
session_start();
require_once 'funtion.php';

if (!isset($conn) || !$conn) {
    $conn = mysqli_connect("localhost", "root", "", "db_picteranime");
    if (!$conn) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }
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
        $urlMap["anime:{$candSlug}"]     = "{$baseApi}/anime/anime/{$enc}";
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
    if (!$isDebugDetail && file_exists($cacheFile)) {
        $age = time() - filemtime($cacheFile);
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['title']) && $age < 1800) {
            return $cached;
        }
        if (is_array($cached) && !empty($cached['_empty_miss']) && $age < 300) {
            return [];
        }
    }

    // 1. Cek paralel beberapa endpoint & varian slug sekaligus
    $data = tryFetchBySlugsParallel($baseApi, buildSlugVariants($slug), $debugTrace, $isDebugDetail);
    if (!empty($data)) {
        @file_put_contents($cacheFile, json_encode($data), LOCK_EX);
        return $data;
    }

    // 2. Cari slug lewat endpoint search
    $resolvedSlug = resolveSlugViaSearch($baseApi, slugToQuery($slug), $slug, $debugTrace, $isDebugDetail);
    if ($resolvedSlug !== '') {
        $resolvedData = tryFetchBySlugsParallel($baseApi, [$resolvedSlug], $debugTrace, $isDebugDetail);
        if (!empty($resolvedData)) {
            @file_put_contents($cacheFile, json_encode($resolvedData), LOCK_EX);
            return $resolvedData;
        }
    }

    // 3. Fallback ke jadwal / movie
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
            'image_url' => $apiData['poster'] ?? $apiData['image'] ?? $apiData['thumbnail'] ?? 'https://placehold.co/300x400/131b2e/ffffff?text=Not+Found',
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
        'image_url' => 'https://placehold.co/300x400/131b2e/ffffff?text=Not+Found',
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
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($anime['title']); ?> - Picter Anime</title>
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
                        accentNeon: '#ec4899',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; overflow-x: hidden; }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #0b0f19; }
        ::-webkit-scrollbar-thumb { background: #1f293d; border-radius: 4px; }

        /* ==================== ULTRA SMOOTH WA-STYLE ANIMATION SUITE ==================== */
        @keyframes navDrop {
            0% { opacity: 0; transform: translateY(-100%); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes cardEntrance {
            0% { opacity: 0; transform: translateY(28px) scale(0.97); }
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
        @keyframes btnShimmer {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        @keyframes textGradientFlow {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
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

        /* Top Scroll Progress Bar */
        #scrollProgressBar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            width: 0%;
            z-index: 999;
            background: linear-gradient(90deg, #8b5cf6, #ec4899, #38bdf8, #8b5cf6);
            background-size: 300% 100%;
            animation: textGradientFlow 4s linear infinite;
            box-shadow: 0 0 12px rgba(139, 92, 246, 0.7);
            pointer-events: none;
            transition: width 0.08s linear;
        }

        header {
            animation: navDrop 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        .detail-card-anim {
            animation: cardEntrance 0.7s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        .poster-3d-box {
            position: relative;
            overflow: hidden;
            transform-style: preserve-3d;
            will-change: transform;
            animation: posterFloat 5.5s ease-in-out infinite;
        }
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

        .gradient-btn-anim {
            background-size: 220% 220%;
            animation: btnShimmer 3.8s ease infinite;
        }

        .title-gradient-flow {
            background: linear-gradient(90deg, currentColor, #8b5cf6, #ec4899, currentColor);
            background-size: 250% auto;
            -webkit-background-clip: text;
            background-clip: text;
            animation: textGradientFlow 6s ease infinite;
        }

        .heart-burst-anim {
            animation: heartBurst 0.55s cubic-bezier(0.34, 1.56, 0.64, 1) both;
        }

        .ep-item-anim {
            opacity: 0;
            animation: epReveal 0.45s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }

        .bg-orb-1 { animation: orbDrift1 15s ease-in-out infinite; }
        .bg-orb-2 { animation: orbDrift2 19s ease-in-out infinite; }

        .spark-dot {
            position: absolute;
            border-radius: 9999px;
            pointer-events: none;
            animation: sparkFloat linear infinite;
        }

        .theme-spin {
            animation: themeSpin 0.5s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen selection:bg-primaryNeon selection:text-white transition-colors duration-300 relative">

    <!-- ==================== TOP SCROLL PROGRESS BAR ==================== -->
    <div id="scrollProgressBar" aria-hidden="true"></div>

    <!-- ==================== AMBIENT BACKGROUND ORBS & SPARKS ==================== -->
    <div id="ambientParticles" class="fixed inset-0 pointer-events-none overflow-hidden z-0" aria-hidden="true">
        <div class="bg-orb-1 absolute -top-32 -left-32 w-96 h-96 rounded-full bg-primaryNeon/15 dark:bg-primaryNeon/20 blur-3xl"></div>
        <div class="bg-orb-2 absolute bottom-0 -right-32 w-[28rem] h-[28rem] rounded-full bg-accentNeon/15 dark:bg-accentNeon/15 blur-3xl"></div>
    </div>

    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/80 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer group" onclick="window.location.href='index.php'">
                <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-20 sm:h-24 w-auto object-contain transition-transform duration-300 group-hover:scale-105 group-hover:drop-shadow-[0_0_12px_rgba(139,92,246,0.5)]">
            </div>
            <div class="flex items-center gap-3">
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon hover:scale-105 active:scale-95 transition-all" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>
                <a href="index.php" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800/80 dark:hover:bg-slate-700 hover:-translate-x-0.5 text-slate-800 dark:text-slate-200 text-sm font-semibold rounded-xl border border-slate-300 dark:border-slate-700 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-arrow-left transition-transform group-hover:-translate-x-1"></i> Kembali
                </a>
            </div>
        </div>
    </header>

    <main class="relative z-10 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="detail-card-anim bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 sm:p-8 shadow-2xl flex flex-col md:flex-row gap-8">
            
            <div class="w-full md:w-72 flex-shrink-0 flex flex-col gap-4">
                <div id="posterTiltCard" class="poster-3d-box rounded-2xl overflow-hidden border border-slate-200 dark:border-slate-700 hover:border-primaryNeon/70 shadow-xl aspect-[3/4] transition-colors duration-300">
                    <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" class="w-full h-full object-cover hover:scale-105 transition-transform duration-500">
                </div>

                <?php if ($favTargetId !== ''): ?>
                <div class="flex flex-col gap-2.5">
                    <?php if ($isApi && !empty($api_episodes)): 
                        $firstEp = $api_episodes[0];
                        $firstEpSlug = $firstEp['episodeId'] ?? '';
                        $firstStream = $firstEp['streamUrl'] ?? '';
                        $watchHref = $firstStream !== '' && filter_var($firstStream, FILTER_VALIDATE_URL)
                            ? $firstStream
                            : ($firstEpSlug !== '' ? 'watch.php?ep_slug=' . urlencode($firstEpSlug) : '');
                        if ($watchHref !== ''):
                    ?>
                        <a href="<?= htmlspecialchars($watchHref); ?>" <?= $firstStream !== '' && filter_var($firstStream, FILTER_VALIDATE_URL) ? 'target="_blank" rel="noopener noreferrer"' : ''; ?> class="group w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim hover:opacity-95 hover:scale-[1.02] active:scale-95 text-white font-extrabold text-xs rounded-xl shadow-lg shadow-primaryNeon/30 transition-all flex items-center justify-center gap-2">
                            <i class="fa-solid fa-play transition-transform duration-300 group-hover:scale-125"></i> Mulai Nonton
                        </a>
                    <?php endif; ?>
                    <?php elseif (!$isApi && !empty($uploaded_episodes)): ?>
                        <a href="watch.php?id=<?= intval($anime['id']); ?>&ep=<?= intval($uploaded_episodes[0]); ?>" class="group w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim hover:opacity-95 hover:scale-[1.02] active:scale-95 text-white font-extrabold text-xs rounded-xl shadow-lg shadow-primaryNeon/30 transition-all flex items-center justify-center gap-2">
                            <i class="fa-solid fa-play transition-transform duration-300 group-hover:scale-125"></i> Mulai Nonton (Ep <?= intval($uploaded_episodes[0]); ?>)
                        </a>
                    <?php endif; ?>

                    <button type="button" id="favBtn"
                        data-id="<?= htmlspecialchars($favTargetId); ?>"
                        data-title="<?= htmlspecialchars($anime['title']); ?>"
                        data-image="<?= htmlspecialchars($anime['image_url']); ?>"
                        data-score="<?= htmlspecialchars($anime['score'] ?? '8.5'); ?>"
                        class="w-full py-3 border font-bold text-xs rounded-xl shadow hover:scale-[1.02] active:scale-95 transition-all flex items-center justify-center gap-2 cursor-pointer <?= $isFavorited ? 'bg-accentNeon/15 border-accentNeon text-accentNeon' : 'bg-slate-100 dark:bg-slate-900 hover:bg-slate-200 dark:hover:bg-slate-800 border-slate-300 dark:border-slate-700 hover:border-accentNeon text-slate-800 dark:text-slate-200 hover:text-accentNeon'; ?>">
                        <i class="<?= $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart text-accentNeon transition-transform" id="favIcon"></i>
                        <span id="favText"><?= $isFavorited ? 'Tersimpan di Favorit' : 'Tambah ke Favorit'; ?></span>
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <div class="flex-grow flex flex-col justify-between">
                <div>
                    <div class="flex items-center gap-3 mb-3 flex-wrap">
                        <span class="px-3 py-1 bg-amber-400/15 border border-amber-400/30 text-amber-500 dark:text-amber-400 rounded-full text-xs font-bold flex items-center gap-1.5 hover:scale-105 transition-transform">
                            <i class="fa-solid fa-star animate-pulse"></i> <?= htmlspecialchars($anime['score'] ?? '8.0'); ?>
                        </span>
                        <span class="px-3 py-1 bg-purple-500/15 border border-purple-500/30 text-purple-600 dark:text-purple-400 rounded-full text-xs font-bold hover:scale-105 transition-transform">
                            <?= htmlspecialchars($anime['type']); ?>
                        </span>
                        <span class="px-3 py-1 bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-full text-xs font-medium hover:scale-105 transition-transform">
                            <?= htmlspecialchars($anime['status']); ?>
                        </span>
                    </div>

                    <h1 class="text-2xl sm:text-4xl font-extrabold text-slate-900 dark:text-white mb-4"><?= htmlspecialchars($anime['title']); ?></h1>

                    <h3 class="text-sm font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Sinopsis:</h3>
                    <p class="text-slate-700 dark:text-slate-300 text-sm sm:text-base leading-relaxed mb-6 whitespace-pre-line">
                        <?= htmlspecialchars($anime['synopsis']); ?>
                    </p>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-list text-primaryNeon"></i> Daftar Episode
                        </h3>
                    </div>

                    <?php if ($isApi): ?>
                        <?php if (!empty($api_episodes)): ?>
                            <div class="grid grid-cols-3 sm:grid-cols-5 gap-2.5 max-h-60 overflow-y-auto p-2 bg-slate-100 dark:bg-slate-950/40 rounded-2xl border border-slate-200 dark:border-slate-800/80">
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
                                       style="animation-delay: <?= min($epIdx * 35, 600); ?>ms;"
                                       class="ep-item-anim py-2.5 px-2 bg-white dark:bg-slate-900 hover:bg-primaryNeon hover:text-white hover:-translate-y-0.5 hover:scale-[1.03] active:scale-95 hover:shadow-md hover:shadow-primaryNeon/30 border border-slate-200 dark:border-slate-700/80 hover:border-primaryNeon rounded-xl text-xs font-bold text-slate-800 dark:text-slate-300 transition-all flex items-center justify-center text-center shadow-sm">
                                        <?= htmlspecialchars($epShort); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-xs text-slate-500 dark:text-slate-400 p-4 bg-slate-100 dark:bg-slate-950/40 rounded-2xl border border-slate-200 dark:border-slate-800/80">Belum ada episode tersedia untuk anime ini.</p>
                        <?php endif; ?>

                    <?php else: ?>
                        <?php if ($max_episode > 0): ?>
                            <div class="grid grid-cols-4 sm:grid-cols-6 gap-2.5 max-h-48 overflow-y-auto p-2 bg-slate-100 dark:bg-slate-950/40 rounded-2xl border border-slate-200 dark:border-slate-800/80">
                                <?php for ($i = 1; $i <= $max_episode; $i++): ?>
                                    <?php if (in_array($i, $uploaded_episodes)): ?>
                                        <a href="watch.php?id=<?= intval($anime['id']); ?>&ep=<?= $i; ?>" style="animation-delay: <?= min($i * 35, 600); ?>ms;" class="ep-item-anim py-2.5 px-2 bg-white dark:bg-slate-900 hover:bg-primaryNeon hover:text-white hover:-translate-y-0.5 hover:scale-[1.04] active:scale-95 hover:shadow-md hover:shadow-primaryNeon/30 border border-slate-200 dark:border-slate-700/80 hover:border-primaryNeon rounded-xl text-xs font-bold text-slate-800 dark:text-slate-300 transition-all flex flex-col items-center justify-center gap-1 group">
                                            <span class="text-[10px] text-slate-400 group-hover:text-white/80">Ep</span>
                                            <span><?= $i; ?></span>
                                        </a>
                                    <?php else: ?>
                                        <div style="animation-delay: <?= min($i * 25, 500); ?>ms;" class="ep-item-anim py-2.5 px-2 bg-slate-200/50 dark:bg-slate-950 border border-slate-200 dark:border-slate-900 rounded-xl text-xs font-bold text-slate-400 dark:text-slate-600 flex flex-col items-center justify-center gap-1 cursor-not-allowed opacity-50 select-none" title="Episode belum di-upload">
                                            <span class="text-[10px]">Ep</span>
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

    <script>
        // ==================== SCROLL PROGRESS, SPARKS & 3D POSTER TILT ====================
        document.addEventListener('DOMContentLoaded', () => {
            const progressBar = document.getElementById('scrollProgressBar');
            window.addEventListener('scroll', () => {
                if (!progressBar) return;
                const docHeight = document.documentElement.scrollHeight - window.innerHeight;
                const scrolled = docHeight > 0 ? (window.scrollY / docHeight) * 100 : 0;
                progressBar.style.width = scrolled + '%';
            }, { passive: true });

            const particleContainer = document.getElementById('ambientParticles');
            if (particleContainer && window.innerWidth >= 640) {
                const colors = ['rgba(139,92,246,0.55)', 'rgba(236,72,153,0.55)', 'rgba(56,189,248,0.45)', 'rgba(251,191,36,0.45)'];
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

            const posterCard = document.getElementById('posterTiltCard');
            if (posterCard && window.matchMedia('(hover: hover)').matches) {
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

        document.getElementById('favBtn')?.addEventListener('click', function () {
            const btn  = this;
            const icon = document.getElementById('favIcon');
            const text = document.getElementById('favText');

            const formData = new FormData();
            formData.append('anime_id', btn.dataset.id);
            formData.append('title', btn.dataset.title);
            formData.append('image_url', btn.dataset.image);
            formData.append('score', btn.dataset.score);

            fetch('toggle_favorite.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'unauthorized') {
                    alert(data.message);
                    window.location.href = 'login.php';
                    return;
                }
                if (data.status === 'added') {
                    btn.className = 'w-full py-3 border font-bold text-xs rounded-xl shadow hover:scale-[1.02] active:scale-95 transition-all flex items-center justify-center gap-2 cursor-pointer bg-accentNeon/15 border-accentNeon text-accentNeon';
                    icon.className = 'fa-solid fa-heart text-accentNeon heart-burst-anim';
                    text.textContent = 'Tersimpan di Favorit';
                } else if (data.status === 'removed') {
                    btn.className = 'w-full py-3 border font-bold text-xs rounded-xl shadow hover:scale-[1.02] active:scale-95 transition-all flex items-center justify-center gap-2 cursor-pointer bg-slate-100 dark:bg-slate-900 hover:bg-slate-200 dark:hover:bg-slate-800 border-slate-300 dark:border-slate-700 hover:border-accentNeon text-slate-800 dark:text-slate-200 hover:text-accentNeon';
                    icon.className = 'fa-regular fa-heart text-accentNeon';
                    text.textContent = 'Tambah ke Favorit';
                }
            })
            .catch(() => {});
        });
    </script>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

</body>
</html>