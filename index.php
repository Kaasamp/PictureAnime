<?php
require_once __DIR__ . '/session_config.php';
require_once 'funtion.php';
ensureBorderSchema($conn);

// ==================== 1. HELPER FUNCTIONS ====================
function tableExists($conn, $tableName) {
    $safe = mysqli_real_escape_string($conn, $tableName);
    $res  = mysqli_query($conn, "SHOW TABLES LIKE '$safe'");
    return ($res && mysqli_num_rows($res) > 0);
}

function getAnimeStatusBadge($rawStatus) {
    $s = strtolower(trim((string)$rawStatus));
    if ($s === '') return ['label' => '', 'class' => 'hidden'];

    if (strpos($s, 'ongoing') !== false || strpos($s, 'currently airing') !== false) {
        return ['label' => 'Ongoing', 'class' => 'bg-emerald-500/90 text-white border-emerald-400/40'];
    }
    if (strpos($s, 'complet') !== false || strpos($s, 'finished') !== false || strpos($s, 'tamat') !== false) {
        return ['label' => 'Completed', 'class' => 'bg-[#8b5cf6]/90 text-white border-[#8b5cf6]/40'];
    }
    if (strpos($s, 'movie') !== false) {
        return ['label' => 'Movie', 'class' => 'bg-purple-600/90 text-white border-purple-400/40'];
    }
    if (strpos($s, 'upcoming') !== false || strpos($s, 'soon') !== false) {
        return ['label' => 'Upcoming', 'class' => 'bg-sky-500/90 text-white border-sky-400/40'];
    }
    return ['label' => htmlspecialchars($rawStatus), 'class' => 'bg-amber-500/90 text-white border-amber-400/40'];
}

function fetchAnimeApiCached($url, $ttl = 1800, $timeout = 3) {
    $cacheDir = __DIR__ . '/cache_api';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/' . md5($url) . '.json';

    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached)) return $cached;
    }

    $ch = curl_init($url);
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
    $res      = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res !== false && $httpCode === 200) {
        $decoded = json_decode($res, true);
        if (is_array($decoded)) {
            @file_put_contents($cacheFile, json_encode($decoded), LOCK_EX);
            return $decoded;
        }
    }

    if (file_exists($cacheFile)) {
        return json_decode(file_get_contents($cacheFile), true) ?? [];
    }
    return [];
}

function extractItemSlug($item) {
    if (!is_array($item)) return '';
    foreach (['animeId', 'slug', 'movieId', 'id', 'url', 'link'] as $k) {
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

function buildPageUrl($params, $anchor = '') {
    $query = http_build_query(array_filter($params, function ($v) {
        return $v !== null && $v !== '';
    }));
    return ($query !== '' ? '?' . $query : '?') . ($anchor !== '' ? '#' . $anchor : '');
}

// ==================== 2. CEK USER LOGIN & RANK ====================
$navUser   = null;
$navRank   = null;
$navBorder = null;
$isPremium = false;

$sessId   = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$sessUser = $_SESSION['username'] ?? $_SESSION['user'] ?? null;

if (!empty($sessId)) {
    $uidInt = (int)$sessId;
    $stmtU  = @$conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    if ($stmtU) {
        $stmtU->bind_param("i", $uidInt);
        $stmtU->execute();
        $navUser = $stmtU->get_result()->fetch_assoc() ?: null;
        $stmtU->close();
    }
} elseif (!empty($sessUser)) {
    $uStr   = trim((string)$sessUser);
    $stmtU  = @$conn->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
    if ($stmtU) {
        $stmtU->bind_param("s", $uStr);
        $stmtU->execute();
        $navUser = $stmtU->get_result()->fetch_assoc() ?: null;
        $stmtU->close();
        if ($navUser) {
            $_SESSION['user_id'] = $navUser['id'];
        }
    }
}

if ($navUser) {
    $navRank   = getUserRankData((int)($navUser['xp'] ?? 0));
    $navBorder = getActiveBorderData($conn, $navUser);
    $isPremium = (
        !empty($navUser['premium_until']) &&
        strtotime($navUser['premium_until']) > time()
    );
}

// ==================== 3. AMBIL DATA API ====================
$baseApi           = 'https://www.sankavollerei.web.id';
$searchKeyword     = trim($_GET['q'] ?? '');
$isSearching       = ($searchKeyword !== '');
$searchResultsList = [];
$apiAnimeList      = [];
$completedApiList  = [];
$movieApiList      = [];
$upcomingApiList   = [];
$apiPage           = isset($_GET['api_page']) ? max(1, (int)$_GET['api_page']) : 1;
$totalApiPage      = 1;

$resSettings    = fetchAnimeApiCached("{$baseApi}/anime/animekompi/settings", 900, 3);
$settingsData   = $resSettings['data'] ?? $resSettings ?? [];
$isApiOnline    = !empty($resSettings) && empty($settingsData['maintenance']);
$apiNotice      = $settingsData['announcement'] ?? $settingsData['notice'] ?? $settingsData['message'] ?? '';
$backendVersion = $settingsData['version'] ?? 'v10';

$resGenres = fetchAnimeApiCached("{$baseApi}/anime/genre", 3600, 3);
$genres    = $resGenres['data']['genreList']
          ?? $resGenres['data']['genres']
          ?? (is_array($resGenres['data'] ?? null) ? $resGenres['data'] : []);

if ($isSearching) {
    $resSearch     = fetchAnimeApiCached("{$baseApi}/anime/search/" . rawurlencode($searchKeyword), 600, 4);
    $rawSearchList = $resSearch['data']['animeList'] ?? (is_array($resSearch['data'] ?? null) ? $resSearch['data'] : []);

    foreach ($rawSearchList as $item) {
        $slug = extractItemSlug($item);
        if ($slug === '') continue;

        $searchResultsList[] = [
            'id'         => $slug,
            'title'      => $item['title'] ?? 'Tanpa Judul',
            'image_url'  => $item['poster'] ?? $item['image'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime',
            'status'     => $item['status'] ?? 'Sub Indo',
            'type'       => !empty($item['score']) ? '★ ' . $item['score'] : (!empty($item['episodes']) ? 'Ep ' . $item['episodes'] : 'TV'),
            'detail_url' => 'detail.php?slug=' . urlencode($slug),
        ];
    }
} else {
    $resOngoing    = fetchAnimeApiCached("{$baseApi}/anime/ongoing-anime?page=" . $apiPage, 1200, 3);
    $apiOngoingRaw = $resOngoing['data']['animeList'] ?? [];
    $pagination    = $resOngoing['pagination'] ?? $resOngoing['data']['pagination'] ?? [];
    $totalApiPage  = max(1, (int)($pagination['totalPages'] ?? $pagination['lastPage'] ?? ($apiPage + (!empty($apiOngoingRaw) ? 1 : 0))));

    $homeData = fetchAnimeApiCached("{$baseApi}/anime/home", 1200, 3);
    if (empty($apiOngoingRaw)) {
        $apiOngoingRaw = $homeData['data']['ongoing']['animeList'] ?? [];
        $totalApiPage  = 1;
    }

    foreach ($apiOngoingRaw as $item) {
        $slug = extractItemSlug($item);
        if ($slug === '') continue;

        $apiAnimeList[] = [
            'id'           => $slug,
            'title'        => $item['title'] ?? 'Tanpa Judul',
            'image_url'    => $item['poster'] ?? $item['image'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime',
            'status'       => 'Ongoing',
            'rating'       => 'Sub Indo',
            'rating_trend' => 'same',
            'type'         => !empty($item['episodes']) ? 'Ep ' . $item['episodes'] : ($item['releaseDay'] ?? 'TV'),
            'synopsis'     => 'Jadwal rilis setiap hari ' . ($item['releaseDay'] ?? '-') . '. Update terbaru: ' . ($item['latestReleaseDate'] ?? 'Baru saja') . '.',
            'detail_url'   => 'detail.php?slug=' . urlencode($slug),
            'is_api'       => true
        ];
    }

    $apiCompletedRaw = $homeData['data']['completed']['animeList'] ?? [];
    foreach (array_slice($apiCompletedRaw, 0, 10) as $item) {
        $slug = extractItemSlug($item);
        if ($slug === '') continue;

        $completedApiList[] = [
            'id'         => $slug,
            'title'      => $item['title'] ?? 'Tanpa Judul',
            'image_url'  => $item['poster'] ?? $item['image'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime',
            'status'     => 'Completed',
            'type'       => !empty($item['score']) ? '★ ' . $item['score'] : (!empty($item['episodes']) ? $item['episodes'] . ' Ep' : 'Tamat'),
            'detail_url' => 'detail.php?slug=' . urlencode($slug),
        ];
    }

    $resMovie    = fetchAnimeApiCached("{$baseApi}/anime/stream/movie/", 1800, 3);
    $apiMovieRaw = $resMovie['data']['animeList'] ?? (is_array($resMovie['data'] ?? null) ? $resMovie['data'] : []);
    if (empty($apiMovieRaw)) {
        $resAlqMovie = fetchAnimeApiCached("{$baseApi}/anime/alqanime/movie?page=1", 1800, 3);
        $apiMovieRaw = $resAlqMovie['data']['movies']
                    ?? $resAlqMovie['data']['animeList']
                    ?? $resAlqMovie['data']['list']
                    ?? $resAlqMovie['movies']
                    ?? (is_array($resAlqMovie['data'] ?? null) ? $resAlqMovie['data'] : []);
    }

    foreach (array_slice((array)$apiMovieRaw, 0, 10) as $item) {
        if (!is_array($item)) continue;
        $slug = extractItemSlug($item);
        if ($slug === '') continue;

        $movieApiList[] = [
            'id'         => $slug,
            'title'      => $item['title'] ?? 'Tanpa Judul',
            'image_url'  => $item['poster'] ?? $item['image'] ?? $item['thumbnail'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=Movie',
            'status'     => 'Movie',
            'type'       => !empty($item['score']) ? '★ ' . $item['score'] : 'Movie',
            'detail_url' => 'detail.php?slug=' . urlencode($slug),
        ];
    }

    $resUpcoming = fetchAnimeApiCached("{$baseApi}/anime/animekompi/upcoming?page=1", 1800, 3);
    $rawUpcoming = $resUpcoming['data']['animeList']
                ?? $resUpcoming['data']['upcoming']
                ?? $resUpcoming['animeList']
                ?? (is_array($resUpcoming['data'] ?? null) ? $resUpcoming['data'] : []);

    foreach (array_slice((array)$rawUpcoming, 0, 10) as $item) {
        if (!is_array($item)) continue;
        $slug = extractItemSlug($item);
        if ($slug === '') continue;

        $upcomingApiList[] = [
            'id'         => $slug,
            'title'      => $item['title'] ?? 'Tanpa Judul',
            'image_url'  => $item['poster'] ?? $item['image'] ?? $item['thumbnail'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=Upcoming',
            'status'     => 'Upcoming',
            'type'       => $item['releaseDate'] ?? $item['season'] ?? $item['type'] ?? 'Segera Tayang',
            'detail_url' => 'detail.php?slug=' . urlencode($slug),
        ];
    }
}

$baseQuery = [
    'api_page' => $apiPage > 1 ? $apiPage : null,
];

$watchHistory  = ($navUser && tableExists($conn, 'watch_history')) ? getWatchHistory($conn, $navUser['id'], 4) : [];
$featuredAnime = $apiAnimeList[0] ?? $completedApiList[0] ?? $upcomingApiList[0] ?? null;
$currentUsernameJs = $navUser['username'] ?? '';
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <title>PicterAnime - Streaming Anime Sub Indo</title>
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        html { scroll-behavior: smooth; -webkit-tap-highlight-color: transparent; }
        body {
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
            touch-action: manipulation;
            padding-bottom: calc(4.6rem + env(safe-area-inset-bottom, 0px));
        }
        @media (min-width: 768px) {
            body { padding-bottom: 0; }
        }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

        /* ==================== PURE CSS INSTANT PAGE LOADER ==================== */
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
        @keyframes pureSpin {
            to { transform: rotate(360deg); }
        }

        /* ==================== PREMIUM BADGE ==================== */
        .premium-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 9px;
            border-radius: 9999px;
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            color: #241500;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.5px;
            box-shadow: 0 2px 12px rgba(245, 158, 11, 0.35);
            line-height: 1;
            flex-shrink: 0;
        }

        /* ==================== ANIMATIONS ==================== */
        @keyframes floatSlow {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-10px) rotate(0.8deg); }
        }
        @keyframes auraPulse {
            0%, 100% { opacity: 0.28; transform: scale(1) rotate(0deg); }
            50% { opacity: 0.52; transform: scale(1.1) rotate(2deg); }
        }
        @keyframes shineSweep {
            0% { transform: translateX(-160%) skewX(-22deg); opacity: 0; }
            25% { opacity: 1; }
            100% { transform: translateX(280%) skewX(-22deg); opacity: 0; }
        }
        @keyframes modalPopIn {
            0% { opacity: 0; transform: scale(0.86) translateY(22px); }
            65% { opacity: 1; transform: scale(1.02) translateY(-3px); }
            100% { opacity: 1; transform: scale(1) translateY(0); }
        }
        @keyframes dropdownSlideIn {
            0% { opacity: 0; transform: translateY(-12px) scale(0.95); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes chatBubbleIn {
            0% { opacity: 0; transform: translateX(18px) translateY(6px) scale(0.95); }
            100% { opacity: 1; transform: translateX(0) translateY(0) scale(1); }
        }
        @keyframes mentionToastSlide {
            0% { opacity: 0; transform: translateY(-18px) scale(0.94); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes navDrop {
            0% { opacity: 0; transform: translateY(-100%); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes orbDrift1 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(55px, 35px) scale(1.18); }
        }
        @keyframes orbDrift2 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(-45px, -35px) scale(1.15); }
        }
        @keyframes orbDrift3 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(30px, -40px) scale(1.2); }
        }
        @keyframes sparkFloat {
            0% { transform: translateY(100vh) scale(0) rotate(0deg); opacity: 0; }
            15% { opacity: 0.7; }
            85% { opacity: 0.5; }
            100% { transform: translateY(-12vh) scale(1.2) rotate(360deg); opacity: 0; }
        }
        @keyframes rippleRing {
            0% { transform: scale(0.85); opacity: 0.75; }
            100% { transform: scale(1.65); opacity: 0; }
        }
        @keyframes textGradientFlow {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        @keyframes loaderBar {
            0% { width: 0%; transform: translateX(-20%); }
            50% { width: 75%; }
            100% { width: 100%; transform: translateX(0%); }
        }
        @keyframes eqBounce {
            0%, 100% { height: 4px; }
            50% { height: 13px; }
        }

        .animate-loader-bar { animation: loaderBar 1.2s ease-in-out infinite; }
        .mention-toast-anim { animation: mentionToastSlide 0.35s cubic-bezier(0.22, 1, 0.36, 1) both; }

        /* 1. SMOOTH PAGE TRANSITION CURTAIN */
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
            transition: transform 0.38s cubic-bezier(0.77, 0, 0.175, 1);
        }
        #pageTransitionCurtain.is-entering {
            transform-origin: bottom;
            transform: scaleY(1);
        }

        /* 2. NAVBAR DYNAMIC GLASS SHRINK & 4. MAGNETIC PILL INDICATOR */
        header {
            animation: navDrop 0.65s cubic-bezier(0.22, 1, 0.36, 1) both;
            transition: background-color 0.35s ease, box-shadow 0.35s ease, border-color 0.35s ease;
        }
        header.header-scrolled {
            box-shadow: 0 10px 30px -10px rgba(139, 92, 246, 0.25);
            border-bottom-color: rgba(139, 92, 246, 0.35) !important;
        }
        @media (min-width: 768px) {
            header > div:first-child { transition: height 0.35s cubic-bezier(0.22, 1, 0.36, 1); }
            header.header-scrolled > div:first-child { height: 4.1rem !important; }
        }
        header nav { position: relative; }
        header nav a {
            position: relative;
            z-index: 1;
            padding: 6px 12px;
            transition: color 0.25s ease, transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1);
        }
        header nav a:hover { transform: translateY(-1px); }
        #navSlidingPill {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            height: 32px;
            border-radius: 9999px;
            background: rgba(139, 92, 246, 0.14);
            border: 1px solid rgba(139, 92, 246, 0.35);
            pointer-events: none;
            opacity: 0;
            transition: left 0.32s cubic-bezier(0.22, 1, 0.36, 1),
                        width 0.32s cubic-bezier(0.22, 1, 0.36, 1),
                        opacity 0.25s ease;
            z-index: 0;
        }

        .live-eq {
            display: inline-flex;
            align-items: flex-end;
            gap: 2px;
            height: 13px;
        }
        .live-eq span {
            width: 2.5px;
            background: #34d399;
            border-radius: 9999px;
            animation: eqBounce 0.8s ease-in-out infinite;
        }
        .live-eq span:nth-child(2) { animation-delay: 0.2s; }
        .live-eq span:nth-child(3) { animation-delay: 0.4s; }

        .search-spark {
            position: fixed;
            width: 4px;
            height: 4px;
            border-radius: 9999px;
            background: #8b5cf6;
            box-shadow: 0 0 8px #8b5cf6;
            pointer-events: none;
            z-index: 9999;
            transition: transform 0.55s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.55s ease;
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

        .anim-reveal {
            opacity: 0;
            transform: translateY(24px) scale(0.97);
            transition: opacity 0.6s cubic-bezier(0.22, 1, 0.36, 1),
                        transform 0.6s cubic-bezier(0.22, 1, 0.36, 1),
                        border-color 0.3s ease,
                        box-shadow 0.35s ease;
        }
        .anim-reveal.is-visible {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        .anime-card-3d {
            position: relative;
            overflow: hidden;
            transform-style: preserve-3d;
            will-change: transform;
        }
        .anime-card-3d:active { transform: scale(0.97); }
        @media (hover: hover) and (pointer: fine) {
            .anime-card-3d::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                width: 50%;
                height: 100%;
                background: linear-gradient(
                    to right,
                    rgba(255, 255, 255, 0) 0%,
                    rgba(255, 255, 255, 0.24) 50%,
                    rgba(255, 255, 255, 0) 100%
                );
                transform: translateX(-160%) skewX(-22deg);
                z-index: 25;
                pointer-events: none;
            }
            .anime-card-3d:hover::before { animation: shineSweep 0.9s cubic-bezier(0.22, 1, 0.36, 1); }
            .anime-card-3d::after {
                content: '';
                position: absolute;
                inset: 0;
                border-radius: inherit;
                padding: 1.5px;
                background: linear-gradient(135deg, rgba(139, 92, 246, 0.85), rgba(167, 139, 250, 0.75), rgba(139, 92, 246, 0.85));
                -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
                -webkit-mask-composite: xor;
                mask-composite: exclude;
                opacity: 0;
                transition: opacity 0.35s ease;
                pointer-events: none;
                z-index: 30;
            }
            .anime-card-3d:hover::after { opacity: 1; }
        }

        .play-btn-ring { position: relative; }
        .play-btn-ring::after {
            content: '';
            position: absolute;
            inset: -4px;
            border-radius: 9999px;
            border: 2px solid rgba(255, 255, 255, 0.65);
            opacity: 0;
            pointer-events: none;
        }
        .group:hover .play-btn-ring::after { animation: rippleRing 1.3s cubic-bezier(0.16, 1, 0.3, 1) infinite; }
        .group:hover .play-btn-ring i {
            transform: scale(1.22);
            transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        .hero-float { animation: floatSlow 5.5s ease-in-out infinite; }
        .hero-aura { animation: auraPulse 8s ease-in-out infinite; }
        .hero-title-flow {
            background: linear-gradient(90deg, #ffffff, #e9d5ff, #ddd6fe, #ffffff);
            background-size: 250% auto;
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            animation: textGradientFlow 6s ease infinite;
        }

        .spark-dot { position: absolute; border-radius: 9999px; pointer-events: none; animation: sparkFloat linear infinite; }

        #profileDropdown:not(.hidden),
        #liveSearchResults:not(.hidden) { animation: dropdownSlideIn 0.28s cubic-bezier(0.22, 1, 0.36, 1) both; }

        #popupStep1:not(.hidden) > div,
        #popupStep2:not(.hidden) > div,
        #popupStep3:not(.hidden) > div,
        #globalChatPanel:not(.hidden) { animation: modalPopIn 0.42s cubic-bezier(0.34, 1.56, 0.64, 1) both; }

        .chat-msg-anim { animation: chatBubbleIn 0.35s cubic-bezier(0.22, 1, 0.36, 1) both; }
        .chat-msg-mentioned {
            background: rgba(139, 92, 246, 0.16) !important;
            border-color: rgba(139, 92, 246, 0.65) !important;
            box-shadow: 0 0 18px rgba(139, 92, 246, 0.2);
        }

        .bg-orb-1 { animation: orbDrift1 15s ease-in-out infinite; }
        .bg-orb-2 { animation: orbDrift2 19s ease-in-out infinite; }
        .bg-orb-3 { animation: orbDrift3 17s ease-in-out infinite; }

        .theme-spin {
            transform: rotate(360deg) scale(1.2);
            transition: transform 0.5s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        /* ==================== ANDROID APP-LIKE MOBILE UI ==================== */
        :root { color-scheme: light; }
        html.dark { color-scheme: dark; }
        body { overscroll-behavior-y: contain; }
        button, a, input { -webkit-tap-highlight-color: transparent; }

        @media (max-width: 767px) {
            body {
                padding-top: env(safe-area-inset-top, 0px);
                padding-bottom: calc(5rem + env(safe-area-inset-bottom, 0px));
                background: #080d18;
                -webkit-font-smoothing: antialiased;
            }
            body.bg-slate-50 { background: #080d18 !important; }
            header {
                position: sticky;
                top: 0;
                z-index: 60;
                background: rgba(8, 13, 24, .94) !important;
                border-color: rgba(148, 163, 184, .13) !important;
                box-shadow: 0 8px 24px rgba(0,0,0,.16);
                backdrop-filter: blur(22px);
                -webkit-backdrop-filter: blur(22px);
            }
            header > div:first-child {
                height: 58px !important;
                padding-left: 14px !important;
                padding-right: 12px !important;
            }
            header img[alt="PicterAnime Logo"] {
                height: 43px !important;
                max-width: 112px;
            }
            header form { max-width: none !important; }
            header form input {
                min-height: 38px;
                border-radius: 14px !important;
                background: rgba(30, 41, 59, .72) !important;
                border-color: rgba(148,163,184,.18) !important;
                font-size: 12px !important;
            }
            #themeToggleBtn {
                width: 36px !important;
                height: 36px !important;
                background: rgba(30,41,59,.72) !important;
                border-color: rgba(148,163,184,.18) !important;
            }
            #profileBtn {
                padding: 3px 6px 3px 3px !important;
                border-radius: 13px !important;
                background: rgba(30,41,59,.72) !important;
                border-color: rgba(148,163,184,.18) !important;
            }
            header > div:nth-child(2) {
                padding: 9px 12px !important;
                background: rgba(15, 23, 42, .96) !important;
                border-color: rgba(148,163,184,.12) !important;
                gap: 7px !important;
            }
            header > div:nth-child(2) a {
                border-radius: 11px !important;
                padding: 8px 12px !important;
                font-size: 10px !important;
                border-color: rgba(148,163,184,.14) !important;
            }
            main {
                padding: 16px 13px 24px !important;
                gap: 24px !important;
            }
            main > section { scroll-margin-top: 135px; }
            main .grid.grid-cols-2 {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 11px !important;
            }
            .anime-card-3d {
                border-radius: 16px !important;
                background: #111a2b !important;
                border-color: rgba(148,163,184,.13) !important;
                box-shadow: 0 5px 16px rgba(0,0,0,.16) !important;
                transform: none !important;
            }
            .anime-card-3d:active {
                transform: scale(.965) !important;
                filter: brightness(1.08);
            }
            .anime-card-3d > div:last-child { padding: 10px !important; }
            .anime-card-3d h3 {
                font-size: 11px !important;
                line-height: 1.45 !important;
                min-height: 31px;
            }
            main h2 {
                font-size: 15px !important;
                letter-spacing: -.25px;
            }
            main h2 > span:first-child {
                width: 31px !important;
                height: 31px !important;
                border-radius: 10px !important;
            }
            #globalChatWidget {
                right: 12px !important;
                bottom: calc(76px + env(safe-area-inset-bottom, 0px)) !important;
            }
            #toggleChatBtn {
                height: 42px !important;
                padding: 0 14px !important;
                border-radius: 15px !important;
                box-shadow: 0 8px 24px rgba(139,92,246,.35) !important;
            }
            #globalChatPanel {
                width: min(88vw, 360px) !important;
                height: min(62vh, 470px) !important;
                border-radius: 22px !important;
            }
            #scrollProgressBar { height: 2px !important; }
            .anim-reveal { transform: translateY(12px) !important; }
            .anim-reveal.is-visible { transform: translateY(0) !important; }
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300 relative">

    <!-- ==================== TOAST NOTIFIKASI PENANDA (@MENTION / BALASAN) ==================== -->
    <div id="mentionToastContainer" class="fixed top-20 right-3 sm:right-6 z-[95] flex flex-col gap-2 max-w-[90vw] sm:max-w-sm pointer-events-none"></div>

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
            Memuat <span style="color:#8b5cf6;">Anime...</span>
        </span>
    </div>

    <!-- ==================== PURE CSS INSTANT PAGE LOADER ==================== -->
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
        <div class="bg-orb-2 absolute top-1/3 -right-32 w-[28rem] h-[28rem] rounded-full bg-[#8b5cf6]/10 dark:bg-[#8b5cf6]/15 blur-3xl"></div>
        <div class="bg-orb-3 absolute bottom-10 left-1/4 w-80 h-80 rounded-full bg-sky-400/10 dark:bg-sky-500/10 blur-3xl"></div>
    </div>

    <!-- ==================== NAVBAR ==================== -->
    <header class="sticky top-0 z-50 bg-white/90 dark:bg-darkBg/90 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 h-16 sm:h-20 flex items-center justify-between gap-2 sm:gap-6">
            
            <!-- Brand Logo -->
            <a href="index.php" class="flex items-center gap-2 flex-shrink-0 group active:scale-95 transition-transform">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-14 sm:h-24 w-auto object-contain transition-transform duration-300 group-hover:scale-105 group-hover:drop-shadow-[0_0_12px_rgba(139,92,246,0.5)]">
            </a>

            <!-- Menu Navigasi Desktop -->
            <nav class="hidden md:flex items-center gap-2 text-xs font-bold text-slate-600 dark:text-slate-300">
                <a href="index.php" class="<?= !$isSearching ? 'text-[#8b5cf6]' : 'hover:text-[#8b5cf6] transition-colors'; ?> flex items-center gap-1.5">
                    <i class="fa-solid fa-house"></i> Beranda
                </a>
                <a href="ongoing.php" class="hover:text-[#8b5cf6] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-bolt"></i> Ongoing
                </a>
                <a href="completed.php" class="hover:text-[#8b5cf6] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-check"></i> Completed
                </a>
                <a href="movie.php" class="hover:text-[#8b5cf6] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-film"></i> Movie
                </a>
                <a href="genre.php" class="hover:text-[#8b5cf6] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-layer-group"></i> Genre
                </a>
                <a href="jadwal.php" class="hover:text-[#8b5cf6] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-calendar-days"></i> Jadwal
                </a>
            </nav>

            <!-- Search Bar + Theme + Profil -->
            <div class="flex items-center gap-1.5 sm:gap-3 flex-1 md:flex-initial justify-end">
                <form action="index.php" method="GET" class="relative flex-1 max-w-[190px] sm:w-52 lg:w-64">
                    <input type="text" id="liveSearchInput" name="q" value="<?= htmlspecialchars($searchKeyword); ?>"
                        placeholder="Cari anime..." autocomplete="off"
                        class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-full py-2 pl-8 sm:pl-9 pr-7 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-[#8b5cf6] focus:ring-2 focus:ring-[#8b5cf6]/30 transition-all">
                    <button type="submit" aria-label="Cari" class="absolute left-2.5 sm:left-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-[#8b5cf6] text-xs transition-transform active:scale-90">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                    <?php if ($isSearching): ?>
                        <a href="index.php" title="Reset Pencarian" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-400 text-xs transition-transform active:scale-90">
                            <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                    <div id="liveSearchResults" class="hidden fixed sm:absolute left-3 right-3 sm:left-0 sm:right-0 mt-2 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl overflow-hidden z-50 max-h-80 overflow-y-auto"></div>
                </form>

                <a href="pengaturan.php" title="Pengaturan" class="flex items-center gap-2.5 px-2.5 sm:px-3 py-2 sm:py-2.5 rounded-xl text-slate-700 dark:text-slate-200 hover:bg-[#8b5cf6]/10 hover:text-[#8b5cf6] transition-all">
                    <i class="fa-solid fa-gear w-4 text-slate-400"></i>
                </a>

                <button id="themeToggleBtn" type="button" aria-label="Ganti Tema" class="w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-[#8b5cf6] active:scale-90 transition-all flex-shrink-0" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun text-xs sm:text-sm transition-transform duration-300"></i>
                </button>

                <?php if ($navUser && $navBorder): ?>
                    <div class="relative" id="profileMenuWrapper">
                        <button id="profileBtn" type="button" class="flex items-center gap-2 pl-1 pr-2.5 sm:pr-3 py-1 rounded-full bg-slate-100 dark:bg-slate-900 border <?= $isPremium ? 'border-amber-400/60 shadow-[0_0_12px_rgba(251,191,36,0.25)]' : 'border-slate-300 dark:border-slate-700'; ?> hover:border-[#8b5cf6] active:scale-95 transition-all">
                            <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'sm', $navRank['gradient']); ?>
                            <div class="hidden sm:flex flex-col text-left">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100 max-w-[95px] truncate leading-tight">
                                        <?= htmlspecialchars($navUser['username']); ?>
                                    </span>
                                    <?php if ($isPremium): ?>
                                        <span class="premium-badge" title="Akun Premium Aktif">PREMIUM</span>
                                    <?php endif; ?>
                                </div>
                                <span class="text-[9px] font-bold bg-gradient-to-r <?= $navRank['gradient']; ?> bg-clip-text text-transparent leading-tight">
                                    Rank <?= htmlspecialchars($navRank['rank']); ?>
                                </span>
                            </div>
                            <?php if ($isPremium): ?>
                                <span class="sm:hidden premium-badge">VIP</span>
                            <?php endif; ?>
                            <i class="fa-solid fa-chevron-down text-[10px] text-slate-400 transition-transform duration-200"></i>
                        </button>

                        <div id="profileDropdown" class="hidden fixed sm:absolute right-3 sm:right-0 mt-3 w-72 max-w-[calc(100vw-1.5rem)] bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl p-4 z-50">
                            <div class="flex items-center gap-3 pb-3.5 border-b border-slate-200 dark:border-slate-800">
                                <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'md', $navRank['gradient']); ?>
                                <div class="overflow-hidden flex-1">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <p class="text-sm font-extrabold text-slate-900 dark:text-white truncate">
                                            <?= htmlspecialchars($navUser['username']); ?>
                                        </p>
                                        <?php if ($isPremium): ?>
                                            <span class="premium-badge">PREMIUM</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black text-white bg-gradient-to-r <?= $navRank['gradient']; ?>">
                                            <i class="fa-solid <?= $navRank['icon']; ?> text-[9px]"></i> Rank <?= htmlspecialchars($navRank['rank']); ?>
                                        </span>
                                        <span class="text-[10px] font-semibold text-[#8b5cf6] truncate">
                                            <?= htmlspecialchars($navBorder['name']); ?>
                                        </span>
                                    </div>
                                    <?php if ($isPremium): ?>
                                        <p class="text-[10px] font-semibold text-amber-400 mt-1">
                                            <i class="fa-solid fa-crown text-[9px]"></i> Aktif s/d <?= date('d M Y', strtotime($navUser['premium_until'])); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="my-3 p-2.5 rounded-xl bg-slate-100 dark:bg-slate-900/80 border border-slate-200/70 dark:border-slate-800">
                                <div class="flex justify-between text-[10px] font-bold mb-1">
                                    <span class="text-slate-500 dark:text-slate-400"><?= htmlspecialchars($navRank['title']); ?></span>
                                    <span class="text-[#8b5cf6]"><?= number_format($navRank['current_xp']); ?> XP</span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-200 dark:bg-slate-950 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full bg-gradient-to-r <?= $navRank['gradient']; ?> transition-all duration-700" style="width: <?= $navRank['percent']; ?>%;"></div>
                                </div>
                            </div>

                            <div class="flex flex-col gap-1 text-xs font-semibold">
                                <a href="profile.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-700 dark:text-slate-200 hover:bg-[#8b5cf6]/10 hover:text-[#8b5cf6] active:scale-[0.98] transition-all">
                                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-circle-dot w-4 text-[#8b5cf6]"></i> Profil & Ganti Border</span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-[#8b5cf6]/15 text-[#8b5cf6]">Edit</span>
                                </a>
                                <a href="premium/paket.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-amber-500 hover:bg-amber-500/10 active:scale-[0.98] transition-all">
                                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-crown w-4"></i> <?= $isPremium ? 'Perpanjang Premium' : 'Upgrade Premium'; ?></span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-amber-500/15 text-amber-400">VIP</span>
                                </a>
                                <a href="favorites.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-pink-500 hover:bg-pink-500/10 active:scale-[0.98] transition-all">
                                    <i class="fa-solid fa-heart w-4"></i> Anime Favorit
                                </a>
                                <?php if (strtolower($navUser['role'] ?? '') === 'admin'): ?>
                                    <a href="admin/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-amber-500 hover:bg-amber-500/10 active:scale-[0.98] transition-all">
                                        <i class="fa-solid fa-shield-halved w-4"></i> Dashboard Admin
                                    </a>
                                <?php endif; ?>
                                <a href="logout.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-red-500 hover:bg-red-500/10 active:scale-[0.98] transition-all">
                                    <i class="fa-solid fa-right-from-bracket w-4"></i> Keluar Akun
                                </a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-95 text-white text-xs font-bold shadow-lg shadow-[#8b5cf6]/30 transition-all flex items-center gap-1.5 flex-shrink-0">
                        <i class="fa-solid fa-right-to-bracket"></i> <span>Masuk</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick Menu Bar Horizontal Khusus Android / Mobile -->
        <div class="md:hidden flex items-center gap-2 px-3 py-2 bg-slate-100/90 dark:bg-slate-900/90 border-t border-slate-200/80 dark:border-slate-800/80 overflow-x-auto no-scrollbar text-[11px] font-bold">
            <a href="index.php" class="px-3 py-1.5 rounded-full flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform <?= !$isSearching ? 'bg-[#8b5cf6] text-white shadow-sm' : 'bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800'; ?>">
                <i class="fa-solid fa-house"></i> Beranda
            </a>
            <a href="ongoing.php" class="px-3 py-1.5 rounded-full bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-bolt text-emerald-400"></i> Ongoing
            </a>
            <a href="completed.php" class="px-3 py-1.5 rounded-full bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-circle-check text-[#8b5cf6]"></i> Completed
            </a>
            <a href="movie.php" class="px-3 py-1.5 rounded-full bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-film text-purple-400"></i> Movie
            </a>
            <a href="genre.php" class="px-3 py-1.5 rounded-full bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-layer-group text-pink-400"></i> Genre
            </a>
            <a href="jadwal.php" class="px-3 py-1.5 rounded-full bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-calendar-days text-sky-400"></i> Jadwal
            </a>
        </div>
    </header>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="relative z-10 max-w-7xl mx-auto px-3.5 sm:px-6 lg:px-8 py-5 sm:py-8 flex-grow w-full space-y-8 sm:space-y-10">

        <?php if (!$isApiOnline || !empty($apiNotice)): ?>
            <div class="anim-reveal rounded-2xl p-4 border flex items-center justify-between gap-4 flex-wrap <?= !$isApiOnline ? 'bg-rose-500/10 border-rose-500/30 text-rose-600 dark:text-rose-300' : 'bg-[#8b5cf6]/10 border-[#8b5cf6]/30 text-slate-800 dark:text-slate-200'; ?>">
                <div class="flex items-center gap-3 text-xs font-semibold">
                    <span class="w-8 h-8 rounded-xl flex items-center justify-center flex-shrink-0 <?= !$isApiOnline ? 'bg-rose-500/20 text-rose-400 animate-pulse' : 'bg-[#8b5cf6]/20 text-[#8b5cf6] animate-bounce'; ?>">
                        <i class="fa-solid <?= !$isApiOnline ? 'fa-triangle-exclamation' : 'fa-bullhorn'; ?>"></i>
                    </span>
                    <div>
                        <p class="font-extrabold">
                            <?= !$isApiOnline ? 'Server Streaming Sedang Maintenance' : 'Pengumuman Server (' . htmlspecialchars($backendVersion) . ')'; ?>
                        </p>
                        <p class="text-[11px] opacity-85 mt-0.5">
                            <?= htmlspecialchars(!empty($apiNotice) ? $apiNotice : 'Beberapa episode mungkin mengalami gangguan sementara.'); ?>
                        </p>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider <?= !$isApiOnline ? 'bg-rose-500 text-white animate-pulse' : 'bg-emerald-500/20 text-emerald-500 dark:text-emerald-400'; ?>">
                    <?= !$isApiOnline ? 'Offline / Maintenance' : 'Backend ' . htmlspecialchars($backendVersion) . ' Online'; ?>
                </span>
            </div>
        <?php endif; ?>

        <?php if ($isSearching): ?>
            <!-- ==================== HASIL PENCARIAN ANIME ==================== -->
            <section id="hasil-pencarian">
                <div class="anim-reveal flex items-center justify-between gap-3 mb-5 sm:mb-6 flex-wrap">
                    <h1 class="text-base sm:text-2xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-[#8b5cf6]/15 text-[#8b5cf6] flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </span>
                        <span>Hasil Pencarian: "<?= htmlspecialchars($searchKeyword); ?>"</span>
                    </h1>
                    <a href="index.php" class="px-4 py-2 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] active:scale-95 text-xs font-bold text-slate-700 dark:text-slate-200 transition-all flex items-center gap-1.5">
                        <i class="fa-solid fa-arrow-left text-[10px]"></i> Kembali ke Beranda
                    </a>
                </div>

                <?php if (!empty($searchResultsList)): ?>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3.5 sm:gap-5">
                        <?php foreach ($searchResultsList as $idx => $item): 
                            $sBadge = getAnimeStatusBadge($item['status']);
                        ?>
                            <a href="<?= htmlspecialchars($item['detail_url']); ?>" style="transition-delay: <?= min($idx * 40, 400); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-[#8b5cf6]/20 transition-all duration-300 flex flex-col">
                                <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                    <div class="absolute top-2 left-2 right-2 z-20 flex items-center gap-1 flex-wrap">
                                        <span class="px-2 py-0.5 rounded-lg backdrop-blur-md border text-[9px] sm:text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                            <?= $sBadge['label']; ?>
                                        </span>
                                        <span class="px-2 py-0.5 rounded-lg bg-black/80 backdrop-blur-md border border-white/15 text-[9px] sm:text-[10px] font-black text-amber-400 shadow-lg">
                                            <?= htmlspecialchars($item['type']); ?>
                                        </span>
                                    </div>
                                    <img src="<?= htmlspecialchars($item['image_url']); ?>" alt="<?= htmlspecialchars($item['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                    <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                        <div class="play-btn-ring w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-[#8b5cf6] text-white flex items-center justify-center shadow-lg shadow-[#8b5cf6]/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                            <i class="fa-solid fa-play ml-0.5"></i>
                                        </div>
                                    </div>
                                </div>
                                <div class="p-3 sm:p-3.5 flex-grow flex flex-col justify-between">
                                    <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-[#8b5cf6] transition-colors">
                                        <?= htmlspecialchars($item['title']); ?>
                                    </h3>
                                    <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                        <span>Sub Indo</span>
                                        <span class="text-[#8b5cf6] font-bold">+25 EXP</span>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="anim-reveal p-12 sm:p-14 text-center bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl">
                        <i class="fa-solid fa-face-sad-tear text-4xl text-slate-400 mb-3 animate-bounce"></i>
                        <p class="text-sm font-bold text-slate-700 dark:text-slate-200">Anime dengan kata kunci "<?= htmlspecialchars($searchKeyword); ?>" tidak ditemukan.</p>
                        <p class="text-xs text-slate-500 mt-1 mb-5">Coba gunakan judul Jepang atau kata kunci yang lebih singkat.</p>
                        <a href="index.php" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-95 text-white text-xs font-bold shadow-lg shadow-[#8b5cf6]/30 transition-all">
                            Lihat Semua Anime
                        </a>
                    </div>
                <?php endif; ?>
            </section>

        <?php else: ?>
            <!-- ==================== MODE BERANDA NORMAL ==================== -->

            <!-- HERO BANNER -->
            <?php if ($featuredAnime): 
                $heroImg   = $featuredAnime['image_url'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime';
                $heroBadge = getAnimeStatusBadge($featuredAnime['status'] ?? '');
                $heroUrl   = $featuredAnime['detail_url'] ?? '#';
            ?>
            <section class="anim-reveal relative rounded-3xl overflow-hidden border border-slate-200 dark:border-slate-800 shadow-2xl bg-slate-900">
                <img src="<?= htmlspecialchars($heroImg); ?>" alt="" aria-hidden="true" class="hero-aura absolute inset-0 w-full h-full object-cover opacity-35 scale-110 blur-2xl pointer-events-none">
                <div class="absolute inset-0 bg-gradient-to-r from-darkBg/95 via-darkBg/80 to-darkBg/60"></div>
                <div class="absolute inset-0 bg-gradient-to-t from-darkBg via-transparent to-darkBg/40"></div>

                <div class="relative z-10 p-5 sm:p-10 flex flex-col-reverse md:flex-row items-center justify-between gap-5 md:gap-10">
                    <div class="flex-1 text-center md:text-left">
                        <div class="inline-flex items-center gap-2 mb-2.5 sm:mb-3 flex-wrap justify-center md:justify-start">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[10px] sm:text-[11px] font-extrabold uppercase tracking-wider bg-[#8b5cf6]/20 text-[#8b5cf6] border border-[#8b5cf6]/40 shadow-[0_0_20px_rgba(139,92,246,0.25)]">
                                <i class="fa-solid fa-sparkles animate-spin" style="animation-duration: 6s;"></i> Rekomendasi Utama
                            </span>
                        </div>

                        <h1 class="hero-title-flow text-xl sm:text-4xl font-black leading-tight drop-shadow">
                            <?= htmlspecialchars($featuredAnime['title'] ?? 'Judul Anime'); ?>
                        </h1>

                        <p class="text-xs sm:text-sm text-slate-300 mt-2.5 sm:mt-3 line-clamp-3 leading-relaxed max-w-2xl mx-auto md:mx-0">
                            <?= htmlspecialchars(limitText($featuredAnime['synopsis'] ?? 'Nikmati streaming anime subtitle Indonesia kualitas HD hanya di PicterAnime.', 200)); ?>
                        </p>

                        <div class="mt-5 sm:mt-6 flex flex-wrap items-center justify-center md:justify-start gap-3">
                            <a href="<?= htmlspecialchars($heroUrl); ?>" class="w-full sm:w-auto justify-center px-6 py-3 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-95 text-white text-xs font-extrabold shadow-lg shadow-[#8b5cf6]/40 flex items-center gap-2 transition-all">
                                <i class="fa-solid fa-play"></i> Tonton Sekarang
                            </a>
                        </div>
                    </div>

                    <a href="<?= htmlspecialchars($heroUrl); ?>" class="hero-float anime-card-3d group relative w-36 sm:w-52 md:w-56 aspect-[3/4] rounded-2xl overflow-hidden border-2 border-white/15 hover:border-[#8b5cf6]/80 shadow-2xl flex-shrink-0 bg-slate-950 transition-colors">
                        <div class="absolute top-2 left-2 right-2 z-20 flex items-center gap-1 flex-wrap pointer-events-none">
                            <span class="px-2 py-0.5 rounded-lg backdrop-blur-md border text-[9px] sm:text-[10px] font-extrabold shadow-lg <?= $heroBadge['class']; ?>">
                                <?= $heroBadge['label']; ?>
                            </span>
                            <span class="px-2 py-0.5 rounded-lg bg-black/80 backdrop-blur-md border border-white/15 text-[9px] sm:text-[10px] font-black text-amber-400 shadow-lg">
                                <?= htmlspecialchars($featuredAnime['type'] ?? 'TV'); ?>
                            </span>
                        </div>
                        <img src="<?= htmlspecialchars($heroImg); ?>" alt="<?= htmlspecialchars($featuredAnime['title'] ?? 'Featured'); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    </a>
                </div>
            </section>
            <?php endif; ?>

            <!-- LANJUTKAN MENONTON -->
            <?php if (!empty($watchHistory)): ?>
            <section>
                <div class="anim-reveal flex items-center justify-between mb-4">
                    <h2 class="text-base sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-[#8b5cf6]/15 text-[#8b5cf6] flex items-center justify-center">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </span>
                        Lanjutkan Menonton
                    </h2>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4">
                    <?php foreach ($watchHistory as $idx => $hist): 
                        $histUrl = $hist['detail_url'] ?? (!empty($hist['anime_slug'])
                            ? 'detail.php?slug=' . urlencode($hist['anime_slug'])
                            : 'detail.php?id=' . intval($hist['anime_id']));
                    ?>
                        <a href="<?= htmlspecialchars($histUrl); ?>" style="transition-delay: <?= $idx * 60; ?>ms;" class="anim-reveal anime-card-3d group flex items-center gap-3.5 p-3 rounded-2xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] active:scale-[0.98] transition-all duration-300 shadow-sm">
                            <div class="relative w-14 h-20 sm:w-16 rounded-xl overflow-hidden flex-shrink-0 bg-slate-800">
                                <img src="<?= htmlspecialchars($hist['image_url'] ?? ''); ?>" alt="" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-300">
                                <div class="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <span class="play-btn-ring w-8 h-8 rounded-full bg-[#8b5cf6] text-white flex items-center justify-center text-xs shadow-md">
                                        <i class="fa-solid fa-play ml-0.5"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="overflow-hidden">
                                <h3 class="text-xs font-extrabold text-slate-900 dark:text-white truncate group-hover:text-[#8b5cf6] transition-colors">
                                    <?= htmlspecialchars($hist['title']); ?>
                                </h3>
                                <p class="text-[11px] font-semibold text-[#8b5cf6] mt-1 transition-colors">
                                    Episode <?= htmlspecialchars($hist['episode'] ?? '1'); ?>
                                </p>
                                <p class="text-[10px] text-slate-400 mt-1">
                                    <?= !empty($hist['updated_at']) ? timeAgo($hist['updated_at']) : 'Baru saja'; ?>
                                </p>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- FILTER GENRE (API) -->
            <?php if (!empty($genres)): ?>
            <section class="anim-reveal bg-white dark:bg-cardBg/60 border border-slate-200 dark:border-slate-800 rounded-3xl p-4 sm:p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-xs sm:text-sm font-extrabold text-slate-800 dark:text-slate-200 flex items-center gap-2">
                        <i class="fa-solid fa-layer-group text-[#8b5cf6]"></i> Jelajahi Genre
                    </h2>
                    <button type="button" id="toggleGenreBtn" class="text-[11px] font-bold text-[#8b5cf6] hover:underline cursor-pointer active:scale-95 py-1 px-1">
                        Lihat Semua (<?= count($genres); ?>)
                    </button>
                </div>

                <div id="genreListWrap" class="flex flex-wrap items-center gap-2 max-h-[84px] overflow-hidden transition-all duration-500">
                    <a href="index.php" class="px-3.5 py-2 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] text-white text-xs font-bold shadow-md shadow-[#8b5cf6]/30 active:scale-95 transition-all">
                        Semua Anime
                    </a>
                    <?php foreach ($genres as $g): 
                        $gName = $g['title'] ?? $g['name'] ?? $g['nama_genre'] ?? '';
                        $gSlug = $g['genreId'] ?? $g['slug'] ?? strtolower(trim($gName));
                        if ($gName === '' || $gSlug === '') continue;
                    ?>
                        <a href="genre.php?slug=<?= urlencode($gSlug); ?>"
                           class="px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] hover:bg-[#8b5cf6]/10 active:scale-95 text-slate-700 dark:text-slate-300 hover:text-[#8b5cf6] text-xs font-semibold transition-all">
                            <?= htmlspecialchars($gName); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- ==================== DAFTAR ANIME ONGOING ==================== -->
            <?php if (!empty($apiAnimeList)): ?>
            <section id="anime-api">
                <div class="anim-reveal flex items-center justify-between gap-3 mb-5 sm:mb-6 flex-wrap">
                    <h2 class="text-base sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center">
                            <i class="fa-solid fa-bolt"></i>
                        </span>
                        Update Ongoing Terbaru
                    </h2>
                    <div class="flex items-center gap-2.5">
                        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                            Hal <strong class="text-slate-900 dark:text-white"><?= $apiPage; ?></strong><?= $totalApiPage > 1 ? '/' . $totalApiPage : ''; ?>
                        </span>
                        <span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center gap-2">
                            <span class="live-eq" aria-hidden="true"><span></span><span></span><span></span></span>
                            Live Stream
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3.5 sm:gap-5">
                    <?php foreach ($apiAnimeList as $idx => $apiItem): 
                        $sBadge = getAnimeStatusBadge($apiItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($apiItem['detail_url']); ?>" style="transition-delay: <?= min($idx * 40, 400); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-[#8b5cf6]/20 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2 left-2 right-2 z-20 flex items-center gap-1 flex-wrap">
                                    <span class="px-2 py-0.5 rounded-lg backdrop-blur-md border text-[9px] sm:text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <span class="px-2 py-0.5 rounded-lg bg-black/80 backdrop-blur-md border border-white/15 text-[9px] sm:text-[10px] font-black text-amber-400 shadow-lg">
                                        <?= htmlspecialchars($apiItem['type']); ?>
                                    </span>
                                </div>
                                <img src="<?= htmlspecialchars($apiItem['image_url']); ?>" alt="<?= htmlspecialchars($apiItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <div class="play-btn-ring w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-[#8b5cf6] text-white flex items-center justify-center shadow-lg shadow-[#8b5cf6]/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-play ml-0.5"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="p-3 sm:p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-[#8b5cf6] transition-colors">
                                    <?= htmlspecialchars($apiItem['title']); ?>
                                </h3>
                                <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span>Sub Indo</span>
                                    <span class="text-[#8b5cf6] font-bold">+25 EXP</span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if ($totalApiPage > 1): 
                    $startPage = max(1, $apiPage - 2);
                    $endPage   = min($totalApiPage, $apiPage + 2);
                ?>
                    <div class="anim-reveal mt-7 flex items-center justify-center gap-2 flex-wrap">
                        <?php if ($apiPage > 1): ?>
                            <a href="<?= htmlspecialchars(buildPageUrl(array_merge($baseQuery, ['api_page' => $apiPage - 1]), 'anime-api')); ?>" class="px-3.5 py-2.5 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] hover:text-[#8b5cf6] active:scale-95 text-xs font-bold transition-all duration-200 flex items-center gap-1.5">
                                <i class="fa-solid fa-chevron-left text-[10px]"></i> Prev
                            </a>
                        <?php else: ?>
                            <span class="px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800/60 text-slate-400 text-xs font-bold cursor-not-allowed flex items-center gap-1.5">
                                <i class="fa-solid fa-chevron-left text-[10px]"></i> Prev
                            </span>
                        <?php endif; ?>

                        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                            <?php if ($p === $apiPage): ?>
                                <span class="w-10 h-10 rounded-xl bg-[#8b5cf6] text-white text-xs font-black shadow-md shadow-[#8b5cf6]/35 flex items-center justify-center scale-105">
                                    <?= $p; ?>
                                </span>
                            <?php else: ?>
                                <a href="<?= htmlspecialchars(buildPageUrl(array_merge($baseQuery, ['api_page' => $p]), 'anime-api')); ?>" class="w-10 h-10 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] hover:text-[#8b5cf6] active:scale-95 text-xs font-bold transition-all duration-200 flex items-center justify-center">
                                    <?= $p; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($apiPage < $totalApiPage): ?>
                            <a href="<?= htmlspecialchars(buildPageUrl(array_merge($baseQuery, ['api_page' => $apiPage + 1]), 'anime-api')); ?>" class="px-3.5 py-2.5 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] hover:text-[#8b5cf6] active:scale-95 text-xs font-bold transition-all duration-200 flex items-center gap-1.5">
                                Next <i class="fa-solid fa-chevron-right text-[10px]"></i>
                            </a>
                        <?php else: ?>
                            <span class="px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800/60 text-slate-400 text-xs font-bold cursor-not-allowed flex items-center gap-1.5">
                                Next <i class="fa-solid fa-chevron-right text-[10px]"></i>
                            </span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <!-- ==================== ANIME TAMAT (COMPLETED API) ==================== -->
            <?php if (!empty($completedApiList)): ?>
            <section id="anime-completed">
                <div class="anim-reveal flex items-center justify-between gap-3 mb-5 sm:mb-6 flex-wrap">
                    <h2 class="text-base sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-[#8b5cf6]/15 text-[#8b5cf6] flex items-center justify-center">
                            <i class="fa-solid fa-circle-check"></i>
                        </span>
                        Anime Tamat Terbaru
                    </h2>
                    <a href="completed.php" class="group text-xs font-bold text-[#8b5cf6] hover:underline flex items-center gap-1 py-1">
                        Lihat Semua <i class="fa-solid fa-arrow-right text-[10px] transition-transform group-hover:translate-x-1"></i>
                    </a>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3.5 sm:gap-5">
                    <?php foreach ($completedApiList as $idx => $compItem): 
                        $sBadge = getAnimeStatusBadge($compItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($compItem['detail_url']); ?>" style="transition-delay: <?= min($idx * 40, 400); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-[#8b5cf6]/20 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2 left-2 right-2 z-20 flex items-center gap-1 flex-wrap">
                                    <span class="px-2 py-0.5 rounded-lg backdrop-blur-md border text-[9px] sm:text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <span class="px-2 py-0.5 rounded-lg bg-black/80 backdrop-blur-md border border-white/15 text-[9px] sm:text-[10px] font-black text-amber-400 shadow-lg">
                                        <?= htmlspecialchars($compItem['type']); ?>
                                    </span>
                                </div>
                                <img src="<?= htmlspecialchars($compItem['image_url']); ?>" alt="<?= htmlspecialchars($compItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <div class="play-btn-ring w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-[#8b5cf6] text-white flex items-center justify-center shadow-lg shadow-[#8b5cf6]/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-play ml-0.5"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="p-3 sm:p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-[#8b5cf6] transition-colors">
                                    <?= htmlspecialchars($compItem['title']); ?>
                                </h3>
                                <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span>Full Episode</span>
                                    <span class="text-[#8b5cf6] font-bold">+25 EXP</span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- ==================== ANIME MOVIE TERBARU (MOVIE API) ==================== -->
            <?php if (!empty($movieApiList)): ?>
            <section id="anime-movie">
                <div class="anim-reveal flex items-center justify-between gap-3 mb-5 sm:mb-6 flex-wrap">
                    <h2 class="text-base sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-purple-500/15 text-purple-400 flex items-center justify-center">
                            <i class="fa-solid fa-film"></i>
                        </span>
                        Anime Movie Terbaru
                    </h2>
                    <a href="movie.php" class="group text-xs font-bold text-[#8b5cf6] hover:underline flex items-center gap-1 py-1">
                        Lihat Semua <i class="fa-solid fa-arrow-right text-[10px] transition-transform group-hover:translate-x-1"></i>
                    </a>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3.5 sm:gap-5">
                    <?php foreach ($movieApiList as $idx => $movieItem): 
                        $sBadge = getAnimeStatusBadge($movieItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($movieItem['detail_url']); ?>" style="transition-delay: <?= min($idx * 40, 400); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#8b5cf6] rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-[#8b5cf6]/20 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2 left-2 right-2 z-20 flex items-center gap-1 flex-wrap">
                                    <span class="px-2 py-0.5 rounded-lg backdrop-blur-md border text-[9px] sm:text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <?php if ($movieItem['type'] !== 'Movie'): ?>
                                        <span class="px-2 py-0.5 rounded-lg bg-black/80 backdrop-blur-md border border-white/15 text-[9px] sm:text-[10px] font-black text-amber-400 shadow-lg">
                                            <?= htmlspecialchars($movieItem['type']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <img src="<?= htmlspecialchars($movieItem['image_url']); ?>" alt="<?= htmlspecialchars($movieItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <div class="play-btn-ring w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-[#8b5cf6] text-white flex items-center justify-center shadow-lg shadow-[#8b5cf6]/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-play ml-0.5"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="p-3 sm:p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-[#8b5cf6] transition-colors">
                                    <?= htmlspecialchars($movieItem['title']); ?>
                                </h3>
                                <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span>Anime Movie</span>
                                    <span class="text-[#8b5cf6] font-bold">+25 EXP</span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- ==================== UPCOMING ANIME ==================== -->
            <?php if (!empty($upcomingApiList)): ?>
            <section id="anime-upcoming">
                <div class="anim-reveal flex items-center justify-between gap-3 mb-5 sm:mb-6 flex-wrap">
                    <h2 class="text-base sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-sky-500/15 text-sky-400 flex items-center justify-center">
                            <i class="fa-solid fa-calendar-plus"></i>
                        </span>
                        Akan Segera Tayang (Upcoming)
                    </h2>
                    <span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-sky-500/10 text-sky-400 border border-sky-500/20">
                        Segera Rilis
                    </span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3.5 sm:gap-5">
                    <?php foreach ($upcomingApiList as $idx => $upItem): 
                        $sBadge = getAnimeStatusBadge($upItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($upItem['detail_url']); ?>" style="transition-delay: <?= min($idx * 40, 400); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-sky-400 rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-sky-400/20 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2 left-2 right-2 z-20 flex items-center gap-1 flex-wrap">
                                    <span class="px-2 py-0.5 rounded-lg backdrop-blur-md border text-[9px] sm:text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <span class="px-2 py-0.5 rounded-lg bg-black/80 backdrop-blur-md border border-white/15 text-[9px] sm:text-[10px] font-black text-amber-400 shadow-lg">
                                        <?= htmlspecialchars($upItem['type']); ?>
                                    </span>
                                </div>
                                <img src="<?= htmlspecialchars($upItem['image_url']); ?>" alt="<?= htmlspecialchars($upItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <div class="play-btn-ring w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-sky-500 text-white flex items-center justify-center shadow-lg shadow-sky-500/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-bell"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="p-3 sm:p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-sky-400 transition-colors">
                                    <?= htmlspecialchars($upItem['title']); ?>
                                </h3>
                                <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span>Jadwal Tayang</span>
                                    <span class="text-sky-400 font-bold">Soon</span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- ==================== BANNER KOMUNITAS & JALUR CEPAT BAWAH ==================== -->
            <section class="anim-reveal relative overflow-hidden rounded-[28px] bg-gradient-to-r from-[#8b5cf6]/15 via-slate-900/90 to-slate-900 border border-[#8b5cf6]/30 p-5 sm:p-7">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <span class="inline-flex items-center gap-1.5 text-[10px] font-black uppercase tracking-widest text-[#a78bfa]">
                            <i class="fa-solid fa-at"></i> Penanda & Komunitas Aktif
                        </span>
                        <h2 class="text-base sm:text-xl font-black text-white">
                            Ada yang <span class="text-[#a78bfa]">@menyebutmu</span> di Chat Global?
                        </h2>
                        <p class="text-xs text-slate-300 max-w-xl">
                            Tetap di beranda sambil nonton—kalau ada teman yang menyebut <span class="font-bold text-[#a78bfa]">@<?= htmlspecialchars($currentUsernameJs ?: 'kamu'); ?></span>, notifikasi langsung muncul dan badge chat menyala.
                        </p>
                    </div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <button type="button" id="openChatFromBannerBtn" class="px-4 py-2.5 rounded-2xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-95 text-white text-xs font-extrabold shadow-lg shadow-[#8b5cf6]/35 transition-all flex items-center gap-2 cursor-pointer">
                            <i class="fa-solid fa-comments"></i> Buka Chat Global
                        </button>
                        <a href="forum.php" class="px-4 py-2.5 rounded-2xl bg-white/10 hover:bg-white/15 active:scale-95 text-white text-xs font-bold border border-white/10 transition-all flex items-center gap-1.5">
                            <span>Forum Penuh</span> <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                        </a>
                    </div>
                </div>
            </section>

        <?php endif; ?>

    </main>

    <!-- ==================== WIDGET CHAT GLOBAL MENGAMBANG ==================== -->
    <div id="globalChatWidget" class="fixed bottom-20 md:bottom-5 right-3 sm:right-5 z-50 flex flex-col items-end">
        <div id="globalChatPanel" class="hidden mb-2 w-[82vw] max-w-[320px] sm:w-96 h-[340px] sm:h-[440px] bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl sm:rounded-3xl shadow-2xl overflow-hidden flex flex-col">
            <div class="px-3 sm:px-4 py-2.5 sm:py-3.5 bg-[#8b5cf6]/15 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-xl bg-[#8b5cf6] text-white flex items-center justify-center text-[11px] sm:text-xs shadow-md shadow-[#8b5cf6]/30">
                        <i class="fa-solid fa-comments"></i>
                    </span>
                    <div>
                        <p class="text-[11px] sm:text-xs font-extrabold text-slate-900 dark:text-white leading-tight">Chat Global</p>
                        <span class="text-[9px] sm:text-[10px] text-emerald-400 font-bold flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span> Komunitas Aktif
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-1">
                    <a href="forum.php" title="Buka Halaman Penuh" class="w-7 h-7 rounded-lg hover:bg-white/10 text-slate-500 dark:text-slate-300 flex items-center justify-center text-[11px] sm:text-xs transition-colors">
                        <i class="fa-solid fa-up-right-and-down-left-from-center"></i>
                    </a>
                    <button id="closeChatBtn" type="button" title="Tutup Chat" class="w-7 h-7 rounded-lg hover:bg-rose-500/15 hover:text-rose-400 text-slate-500 dark:text-slate-300 flex items-center justify-center text-xs transition-all active:scale-90">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <div id="widgetChatBox" class="flex-1 overflow-y-auto p-2.5 sm:p-3.5 space-y-2 sm:space-y-3">
                <p id="widgetChatEmpty" class="text-center text-[10px] sm:text-[11px] text-slate-400 py-6 animate-pulse">Memuat obrolan...</p>
            </div>

            <?php if ($navUser): ?>
                <form id="widgetChatForm" class="p-2 sm:p-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/70 flex items-center gap-1.5 sm:gap-2">
                    <input type="text" id="widgetChatInput" maxlength="500" placeholder="Ketik pesan atau @username..." autocomplete="off" required
                        class="flex-1 min-w-0 bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl px-2.5 sm:px-3 py-2 text-[11px] sm:text-xs text-slate-900 dark:text-white focus:outline-none focus:border-[#8b5cf6] transition-colors">
                    <button type="submit" class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-95 text-white flex items-center justify-center text-[11px] sm:text-xs shadow-md shadow-[#8b5cf6]/30 flex-shrink-0 transition-all">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </form>
            <?php else: ?>
                <div class="p-2 sm:p-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/70 text-center text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400">
                    <a href="login.php" class="text-[#8b5cf6] font-extrabold underline">Masuk</a> untuk mengirim pesan.
                </div>
            <?php endif; ?>
        </div>

        <button id="toggleChatBtn" type="button" class="play-btn-ring relative h-10 sm:h-12 px-3.5 sm:px-4 rounded-full bg-[#8b5cf6] hover:bg-[#7c3aed] text-white text-[11px] sm:text-xs font-extrabold shadow-xl shadow-[#8b5cf6]/40 flex items-center gap-1.5 sm:gap-2 transition-all active:scale-90">
            <i class="fa-solid fa-comments text-xs sm:text-sm"></i>
            <span>Chat Global</span>
            <span id="chatUnreadBadge" class="hidden -top-1.5 -left-1.5 min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center shadow-lg border-2 border-darkBg">0</span>
        </button>
    </div>

    <!-- ==================== ANDROID / MOBILE FLOATING PILL BOTTOM NAV ==================== -->
    <nav aria-label="Navigasi Bawah Mobile" class="md:hidden fixed bottom-2.5 inset-x-3 z-40 rounded-2xl bg-slate-900/95 dark:bg-slate-900/95 backdrop-blur-xl border border-white/10 shadow-2xl" style="margin-bottom: env(safe-area-inset-bottom, 0px);">
        <div class="grid grid-cols-4 h-14 text-[10px] font-bold">
            <a href="index.php" class="flex flex-col items-center justify-center gap-1 active:scale-95 transition-transform <?= !$isSearching ? 'text-[#a78bfa]' : 'text-slate-400'; ?>">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center <?= !$isSearching ? 'bg-[#8b5cf6]/20' : ''; ?>">
                    <i class="fa-solid fa-house text-sm"></i>
                </span>
                <span>Beranda</span>
            </a>
            <a href="ongoing.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-bolt text-sm"></i>
                </span>
                <span>Ongoing</span>
            </a>
            <a href="jadwal.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-calendar-days text-sm"></i>
                </span>
                <span>Jadwal</span>
            </a>
            <?php if ($navUser): ?>
                <a href="profile.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                    <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                        <i class="fa-solid fa-user text-sm"></i>
                    </span>
                    <span>Profil</span>
                </a>
            <?php else: ?>
                <a href="login.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                    <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                        <i class="fa-solid fa-right-to-bracket text-sm"></i>
                    </span>
                    <span>Masuk</span>
                </a>
            <?php endif; ?>
        </div>
    </nav>

    <!-- ==================== POP-UP 1: RILIS ANIME TERBARU ==================== -->
    <div id="popupStep1" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/75 backdrop-blur-md transition-opacity">
        <div class="relative w-full max-w-md bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl overflow-hidden">
            <div class="px-5 sm:px-6 py-4 bg-gradient-to-r from-amber-500 to-orange-500 text-slate-950 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-fire text-lg animate-bounce"></i>
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider opacity-80">Info 1 dari 3</p>
                        <h3 class="text-base font-black leading-tight">Rilis Anime Terbaru!</h3>
                    </div>
                </div>
                <button type="button" data-next-step="2" class="w-8 h-8 rounded-full bg-black/15 hover:bg-black/25 active:scale-90 flex items-center justify-center text-xs cursor-pointer transition-all">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-4 sm:p-5">
                <?php if (!empty($apiAnimeList)): ?>
                    <div class="grid grid-cols-3 gap-2.5">
                        <?php foreach (array_slice($apiAnimeList, 0, 3) as $latest): ?>
                            <a href="<?= htmlspecialchars($latest['detail_url']); ?>" class="anime-card-3d group block rounded-xl overflow-hidden bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 hover:border-amber-400 active:scale-95 transition-all">
                                <div class="relative aspect-[3/4] overflow-hidden">
                                    <img src="<?= htmlspecialchars($latest['image_url']); ?>" alt="" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                    <span class="absolute bottom-1.5 left-1.5 px-1.5 py-0.5 rounded bg-black/80 text-amber-400 text-[9px] font-black">
                                        <?= htmlspecialchars($latest['type']); ?>
                                    </span>
                                </div>
                                <p class="p-2 font-bold text-[11px] text-slate-800 dark:text-slate-200 line-clamp-1 group-hover:text-amber-400">
                                    <?= htmlspecialchars($latest['title']); ?>
                                </p>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-xs text-slate-500 text-center py-6">Episode terbaru hari ini sudah tersedia di katalog!</p>
                <?php endif; ?>
            </div>

            <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-900/70 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <button type="button" data-close-all="1" class="text-[11px] font-semibold text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer py-1">
                    Lewati Semua
                </button>
                <button type="button" data-next-step="2" class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 active:scale-95 text-slate-950 text-xs font-extrabold transition-all cursor-pointer">
                    Lanjut <i class="fa-solid fa-arrow-right ml-1"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- ==================== POP-UP 2: UPDATE WEBSITE ==================== -->
    <div id="popupStep2" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/75 backdrop-blur-md transition-opacity">
        <div class="relative w-full max-w-md bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl overflow-hidden">
            <div class="px-5 sm:px-6 py-4 bg-[#8b5cf6] text-white flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-sparkles text-lg animate-pulse"></i>
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider opacity-80">Info 2 dari 3</p>
                        <h3 class="text-base font-black leading-tight">Update Fitur Website</h3>
                    </div>
                </div>
                <button type="button" data-next-step="3" class="w-8 h-8 rounded-full bg-black/20 hover:bg-black/35 active:scale-90 flex items-center justify-center text-xs cursor-pointer transition-all">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-5 sm:p-6 space-y-3 text-xs text-slate-600 dark:text-slate-300">
                <div class="flex items-start gap-3 p-3 rounded-2xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800">
                    <span class="w-7 h-7 rounded-lg bg-[#8b5cf6]/15 text-[#8b5cf6] flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                    </span>
                    <div>
                        <p class="font-extrabold text-slate-900 dark:text-white">Mode Ambient Player</p>
                        <p class="mt-0.5">Latar belakang halaman nonton otomatis mengikuti warna poster/video anime.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3 p-3 rounded-2xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800">
                    <span class="w-7 h-7 rounded-lg bg-emerald-500/15 text-emerald-400 flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-bolt"></i>
                    </span>
                    <div>
                        <p class="font-extrabold text-slate-900 dark:text-white">Update Episode Otomatis</p>
                        <p class="mt-0.5">Daftar Ongoing, Completed, Movie, Upcoming, dan Genre kini sinkron otomatis secara real-time.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3 p-3 rounded-2xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800">
                    <span class="w-7 h-7 rounded-lg bg-[#8b5cf6]/15 text-[#8b5cf6] flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </span>
                    <div>
                        <p class="font-extrabold text-slate-900 dark:text-white">Lanjutkan Menonton</p>
                        <p class="mt-0.5">Riwayat episode terakhir otomatis tersimpan di akunmu.</p>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-900/70 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <button type="button" data-close-all="1" class="text-[11px] font-semibold text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer py-1">
                    Lewati Semua
                </button>
                <button type="button" data-next-step="3" class="px-5 py-2 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-95 text-white text-xs font-extrabold transition-all cursor-pointer">
                    Lanjut <i class="fa-solid fa-arrow-right ml-1"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- ==================== POP-UP 3: PROMO PREMIUM / VIP ==================== -->
    <div id="popupStep3" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/75 backdrop-blur-md transition-opacity">
        <div class="relative w-full max-w-md bg-white dark:bg-cardBg border border-amber-400/40 rounded-3xl shadow-2xl overflow-hidden">
            <div class="px-5 sm:px-6 py-5 bg-gradient-to-r from-amber-500 to-orange-500 text-slate-950 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-crown text-xl text-slate-900 animate-bounce"></i>
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider opacity-80">Info 3 dari 3</p>
                        <h3 class="text-base font-black leading-tight">Upgrade ke Member VIP!</h3>
                    </div>
                </div>
                <button type="button" data-close-all="1" class="w-8 h-8 rounded-full bg-black/15 hover:bg-black/25 active:scale-90 flex items-center justify-center text-xs cursor-pointer transition-all">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-5 sm:p-6 text-xs space-y-4">
                <p class="text-slate-600 dark:text-slate-300 leading-relaxed">
                    Nikmati pengalaman nonton lebih maksimal dan tampil beda di komunitas PicterAnime:
                </p>
                <ul class="space-y-2 font-semibold text-slate-800 dark:text-slate-200">
                    <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-amber-400"></i> 2x Lebih Cepat Naik Rank (+50 EXP per episode)</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-amber-400"></i> Border Avatar Eksklusif & Badge Mahkota VIP</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-amber-400"></i> Akses Server Streaming Prioritas</li>
                </ul>

                <a href="premium/paket.php" class="w-full py-3 rounded-xl bg-gradient-to-r from-amber-400 to-orange-500 hover:opacity-95 active:scale-95 text-slate-950 font-black text-xs shadow-lg shadow-amber-500/25 flex items-center justify-center gap-2 transition-all">
                    <i class="fa-solid fa-crown"></i> Gabung Premium Sekarang
                </a>
            </div>

            <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-900/70 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
                <label class="flex items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400 cursor-pointer select-none">
                    <input type="checkbox" id="dontShowTodayCheck" class="rounded border-slate-400 text-[#8b5cf6] focus:ring-[#8b5cf6]">
                    <span>Jangan tampilkan lagi hari ini</span>
                </label>
                <button type="button" data-close-all="1" class="px-4 py-2 rounded-xl bg-slate-200 dark:bg-slate-800 hover:bg-slate-300 dark:hover:bg-slate-700 active:scale-95 text-slate-800 dark:text-slate-200 text-xs font-bold transition-colors cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

    <script>
        const CURRENT_USERNAME = <?= json_encode($currentUsernameJs); ?>;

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
                setTimeout(hideLoader, 160);
            } else {
                document.addEventListener('DOMContentLoaded', () => setTimeout(hideLoader, 160));
            }
            setTimeout(hideLoader, 1200);
        })();

        // ==================== ANIMASI & INTERAKSI UTAMA ====================
        document.addEventListener('DOMContentLoaded', () => {
            const mainHeader = document.querySelector('header');
            const progressBar = document.getElementById('scrollProgressBar');
            window.addEventListener('scroll', () => {
                if (mainHeader) mainHeader.classList.toggle('header-scrolled', window.scrollY > 30);
                if (progressBar) {
                    const docHeight = document.documentElement.scrollHeight - window.innerHeight;
                    const scrolled = docHeight > 0 ? (window.scrollY / docHeight) * 100 : 0;
                    progressBar.style.width = scrolled + '%';
                }
            }, { passive: true });

            const curtain = document.getElementById('pageTransitionCurtain');
            if (curtain) {
                document.querySelectorAll('a[href]').forEach(link => {
                    const href = link.getAttribute('href');
                    if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank') return;

                    link.addEventListener('click', (e) => {
                        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
                        e.preventDefault();
                        curtain.classList.add('is-entering');
                        setTimeout(() => { window.location.href = href; }, 340);
                    });
                });

                window.addEventListener('pageshow', (e) => {
                    if (e.persisted) curtain.classList.remove('is-entering');
                });
            }

            const navBar = document.querySelector('header nav');
            if (navBar) {
                const pill = document.createElement('span');
                pill.id = 'navSlidingPill';
                navBar.appendChild(pill);

                navBar.querySelectorAll('a').forEach(link => {
                    link.addEventListener('mouseenter', () => {
                        pill.style.left    = `${link.offsetLeft}px`;
                        pill.style.width   = `${link.offsetWidth}px`;
                        pill.style.opacity = '1';
                    });
                });

                navBar.addEventListener('mouseleave', () => { pill.style.opacity = '0'; });
            }

            const particleContainer = document.getElementById('ambientParticles');
            if (particleContainer && window.innerWidth >= 768) {
                const colors = ['rgba(139,92,246,0.55)', 'rgba(167,139,250,0.5)', 'rgba(56,189,248,0.45)', 'rgba(251,191,36,0.45)'];
                for (let i = 0; i < 16; i++) {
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

            const revealEls = document.querySelectorAll('.anim-reveal');
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver((entries, obs) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            entry.target.classList.add('is-visible');
                            obs.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0.05, rootMargin: '0px 0px -20px 0px' });

                revealEls.forEach(el => observer.observe(el));
            } else {
                revealEls.forEach(el => el.classList.add('is-visible'));
            }

            if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
                document.querySelectorAll('.anime-card-3d').forEach(card => {
                    card.addEventListener('mousemove', (e) => {
                        const rect = card.getBoundingClientRect();
                        const x = e.clientX - rect.left;
                        const y = e.clientY - rect.top;
                        const centerX = rect.width / 2;
                        const centerY = rect.height / 2;
                        const rotateX = ((y - centerY) / centerY) * -7;
                        const rotateY = ((x - centerX) / centerX) * 7;
                        card.style.transform = `perspective(900px) rotateX(${rotateX.toFixed(2)}deg) rotateY(${rotateY.toFixed(2)}deg) translateY(-6px) scale(1.015)`;
                    });
                    card.addEventListener('mouseleave', () => { card.style.transform = ''; });
                });
            }
        });

        // ==================== PROFILE DROPDOWN ====================
        const profileBtn = document.getElementById('profileBtn');
        const profileDropdown = document.getElementById('profileDropdown');
        const profileMenuWrapper = document.getElementById('profileMenuWrapper');

        if (profileBtn && profileDropdown) {
            profileBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                profileDropdown.classList.toggle('hidden');
            });
            document.addEventListener('click', (e) => {
                if (profileMenuWrapper && !profileMenuWrapper.contains(e.target)) {
                    profileDropdown.classList.add('hidden');
                }
            });
        }

        // ==================== GENRE EXPAND ====================
        const toggleGenreBtn = document.getElementById('toggleGenreBtn');
        const genreListWrap  = document.getElementById('genreListWrap');
        if (toggleGenreBtn && genreListWrap) {
            let genreExpanded = false;
            const totalGenres = <?= count($genres); ?>;
            toggleGenreBtn.addEventListener('click', () => {
                genreExpanded = !genreExpanded;
                genreListWrap.classList.toggle('max-h-[84px]', !genreExpanded);
                toggleGenreBtn.textContent = genreExpanded ? 'Sembunyikan' : `Lihat Semua (${totalGenres})`;
            });
        }

        // ==================== LIVE SEARCH + TYPING SPARKLES ====================
        const searchInput = document.getElementById('liveSearchInput');
        const searchResults = document.getElementById('liveSearchResults');

        if (searchInput && searchResults) {
            let searchTimeout = null;
            searchInput.addEventListener('input', () => {
                const rect = searchInput.getBoundingClientRect();
                for (let i = 0; i < 4; i++) {
                    const spark = document.createElement('span');
                    spark.className = 'search-spark';
                    spark.style.left = `${rect.right - 28}px`;
                    spark.style.top  = `${rect.top + rect.height / 2}px`;
                    document.body.appendChild(spark);

                    const angle = (Math.random() - 0.5) * Math.PI;
                    const dist  = 18 + Math.random() * 24;
                    requestAnimationFrame(() => {
                        spark.style.transform = `translate(${Math.cos(angle) * dist}px, ${Math.sin(angle) * dist}px) scale(0)`;
                        spark.style.opacity   = '0';
                    });
                    setTimeout(() => spark.remove(), 600);
                }

                clearTimeout(searchTimeout);
                const keyword = searchInput.value.trim();

                if (keyword.length < 2) {
                    searchResults.classList.add('hidden');
                    searchResults.innerHTML = '';
                    return;
                }

                searchTimeout = setTimeout(() => {
                    fetch('search_ajax.php?q=' + encodeURIComponent(keyword))
                        .then(res => res.text())
                        .then(html => {
                            searchResults.innerHTML = html;
                            searchResults.classList.remove('hidden');
                        })
                        .catch(() => searchResults.classList.add('hidden'));
                }, 250);
            });

            document.addEventListener('click', (e) => {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                    searchResults.classList.add('hidden');
                }
            });
        }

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

        themeToggleBtn.addEventListener('click', () => {
            htmlEl.classList.toggle('dark');
            localStorage.setItem('theme', htmlEl.classList.contains('dark') ? 'dark' : 'light');
            updateThemeIcon();
            themeIcon.classList.remove('theme-spin');
            void themeIcon.offsetWidth;
            themeIcon.classList.add('theme-spin');
        });

        // ==================== GLOBAL CHAT + PENANDA (@MENTION) ====================
        const toggleChatBtn          = document.getElementById('toggleChatBtn');
        const openChatFromBannerBtn  = document.getElementById('openChatFromBannerBtn');
        const closeChatBtn           = document.getElementById('closeChatBtn');
        const globalChatPanel        = document.getElementById('globalChatPanel');
        const widgetChatBox          = document.getElementById('widgetChatBox');
        const widgetChatEmpty        = document.getElementById('widgetChatEmpty');
        const widgetChatForm         = document.getElementById('widgetChatForm');
        const widgetChatInput        = document.getElementById('widgetChatInput');
        const chatUnreadBadge        = document.getElementById('chatUnreadBadge');
        const mentionToastContainer  = document.getElementById('mentionToastContainer');

        let chatLastId       = 0;
        let unreadCount      = 0;
        let initialSyncDone  = false;

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function isMentioningMe(text) {
            if (!CURRENT_USERNAME || !text) return false;
            const cleanUser = CURRENT_USERNAME.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            const regex = new RegExp(`(^|\\s)@${cleanUser}(\\b|$)`, 'i');
            return regex.test(text);
        }

        function formatMessageWithMention(text) {
            const escaped = escapeHtml(text);
            if (!CURRENT_USERNAME) return escaped;
            const cleanUser = CURRENT_USERNAME.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            const regex = new RegExp(`@${cleanUser}(\\b|$)`, 'gi');
            return escaped.replace(regex, match => `<span class="px-1.5 py-0.5 rounded-md bg-[#8b5cf6]/25 text-[#c4b5fd] font-extrabold">${match}</span>`);
        }

        function showMentionToast(sender, message) {
            if (!mentionToastContainer) return;
            const toast = document.createElement('div');
            toast.className = 'mention-toast-anim pointer-events-auto bg-slate-900/95 border border-[#8b5cf6]/70 text-white rounded-2xl p-3.5 shadow-2xl flex items-start gap-3 cursor-pointer';
            toast.innerHTML = `
                <span class="w-8 h-8 rounded-xl bg-[#8b5cf6] text-white flex items-center justify-center flex-shrink-0 text-xs shadow-lg shadow-[#8b5cf6]/40">
                    <i class="fa-solid fa-at"></i>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-black text-[#c4b5fd]">${escapeHtml(sender)} menandaimu!</p>
                    <p class="text-xs text-slate-200 line-clamp-2 mt-0.5">${escapeHtml(message)}</p>
                </div>
            `;
            toast.addEventListener('click', () => {
                openChatPanel();
                toast.remove();
            });
            mentionToastContainer.appendChild(toast);
            setTimeout(() => {
                toast.style.opacity = '0';
                toast.style.transform = 'translateY(-10px)';
                toast.style.transition = 'all 0.25s ease';
                setTimeout(() => toast.remove(), 260);
            }, 5500);
        }

        function updateUnreadBadge() {
            if (!chatUnreadBadge) return;
            if (unreadCount > 0 && globalChatPanel?.classList.contains('hidden')) {
                chatUnreadBadge.textContent = unreadCount > 99 ? '99+' : String(unreadCount);
                chatUnreadBadge.classList.remove('hidden');
            } else {
                chatUnreadBadge.classList.add('hidden');
            }
        }

        function openChatPanel() {
            if (!globalChatPanel) return;
            globalChatPanel.classList.remove('hidden');
            unreadCount = 0;
            updateUnreadBadge();
            widgetChatBox.scrollTop = widgetChatBox.scrollHeight;
            if (widgetChatInput && window.innerWidth >= 768) widgetChatInput.focus();
        }

        function appendWidgetMessage(msg) {
            if (widgetChatEmpty) widgetChatEmpty.remove();
            if (msg.id <= chatLastId) return;
            chatLastId = msg.id;

            const mentioned = isMentioningMe(msg.message);
            const isClosed  = globalChatPanel?.classList.contains('hidden');

            if (initialSyncDone && isClosed && msg.username !== CURRENT_USERNAME) {
                unreadCount += 1;
                updateUnreadBadge();
                if (mentioned) {
                    showMentionToast(msg.username, msg.message);
                }
            }

            const row = document.createElement('div');
            row.className = 'chat-msg-anim flex items-start gap-2.5';
            row.innerHTML = `
                <div class="flex-shrink-0 scale-90 origin-top-left">${msg.avatar_html}</div>
                <div class="flex-1 min-w-0 bg-slate-100 dark:bg-slate-900/80 border border-slate-200/70 dark:border-slate-800 rounded-2xl px-3 py-2 ${mentioned ? 'chat-msg-mentioned' : ''}">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-[11px] font-extrabold text-slate-900 dark:text-white truncate">${escapeHtml(msg.username)}</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[8px] font-black text-white bg-gradient-to-r ${msg.rank_badge}">Rank ${escapeHtml(msg.rank)}</span>
                        ${mentioned ? '<span class="px-1.5 py-0.5 rounded-full text-[8px] font-black bg-[#8b5cf6] text-white">@Kamu</span>' : ''}
                        <span class="text-[9px] text-slate-400 ml-auto">${escapeHtml(msg.time)}</span>
                    </div>
                    <p class="text-xs text-slate-700 dark:text-slate-200 mt-0.5 break-words">${formatMessageWithMention(msg.message)}</p>
                </div>
            `;
            widgetChatBox.appendChild(row);
            widgetChatBox.scrollTop = widgetChatBox.scrollHeight;
        }

        function loadWidgetChat() {
            fetch(`forum_api.php?action=fetch&after_id=${chatLastId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success' && Array.isArray(data.messages)) {
                        if (data.messages.length === 0 && chatLastId === 0 && widgetChatEmpty) {
                            widgetChatEmpty.textContent = 'Belum ada pesan. Sapa komunitas dulu!';
                        }
                        data.messages.forEach(appendWidgetMessage);
                        initialSyncDone = true;
                    }
                })
                .catch(() => {});
        }

        // Mulai polling ringan di beranda agar notifikasi penanda aktif
        loadWidgetChat();
        setInterval(loadWidgetChat, 3500);

        if (toggleChatBtn && globalChatPanel) {
            toggleChatBtn.addEventListener('click', () => {
                if (globalChatPanel.classList.contains('hidden')) {
                    openChatPanel();
                } else {
                    globalChatPanel.classList.add('hidden');
                }
            });
        }

        openChatFromBannerBtn?.addEventListener('click', openChatPanel);

        if (closeChatBtn && globalChatPanel) {
            closeChatBtn.addEventListener('click', () => globalChatPanel.classList.add('hidden'));
        }

        if (widgetChatForm && widgetChatInput) {
            widgetChatForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const text = widgetChatInput.value.trim();
                if (!text) return;

                const params = new URLSearchParams();
                params.append('message', text);

                widgetChatInput.disabled = true;
                fetch('forum_api.php?action=send', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: params.toString()
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        widgetChatInput.value = '';
                        loadWidgetChat();
                    } else if (data.message) {
                        alert(data.message);
                    }
                })
                .finally(() => {
                    widgetChatInput.disabled = false;
                    widgetChatInput.focus();
                });
            });
        }

        // ==================== POPUP INFO 3 LANGKAH ====================
        document.addEventListener('DOMContentLoaded', () => {
            const steps = {
                1: document.getElementById('popupStep1'),
                2: document.getElementById('popupStep2'),
                3: document.getElementById('popupStep3'),
            };
            const dontShowCheckbox = document.getElementById('dontShowTodayCheck');

            if (!steps[1]) return;

            const todayKey   = 'picter_popup_hide_' + new Date().toISOString().slice(0, 10);
            const sessionKey = 'picter_popup_seen_session';

            function hideAllSteps() {
                Object.values(steps).forEach(el => el && el.classList.add('hidden'));
            }

            function showStep(stepNum) {
                hideAllSteps();
                if (steps[stepNum]) steps[stepNum].classList.remove('hidden');
            }

            function finishPopups() {
                hideAllSteps();
                sessionStorage.setItem(sessionKey, '1');
                if (dontShowCheckbox && dontShowCheckbox.checked) {
                    localStorage.setItem(todayKey, '1');
                }
            }

            if (localStorage.getItem(todayKey) !== '1' && sessionStorage.getItem(sessionKey) !== '1') {
                setTimeout(() => showStep(1), 600);
            }

            document.querySelectorAll('[data-next-step]').forEach(btn => {
                btn.addEventListener('click', () => showStep(parseInt(btn.dataset.nextStep, 10)));
            });

            document.querySelectorAll('[data-close-all]').forEach(btn => {
                btn.addEventListener('click', finishPopups);
            });

            [1, 2, 3].forEach(num => {
                steps[num]?.addEventListener('click', (e) => {
                    if (e.target === steps[num]) {
                        num < 3 ? showStep(num + 1) : finishPopups();
                    }
                });
            });
        });
    </script>
</body>
</html>