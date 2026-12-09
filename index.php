<?php
session_start();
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
        return ['label' => 'Completed', 'class' => 'bg-primaryNeon/90 text-white border-primaryNeon/40'];
    }
    if (strpos($s, 'movie') !== false) {
        return ['label' => 'Movie', 'class' => 'bg-purple-600/90 text-white border-purple-400/40'];
    }
    if (strpos($s, 'upcoming') !== false || strpos($s, 'soon') !== false) {
        return ['label' => 'Upcoming', 'class' => 'bg-sky-500/90 text-white border-sky-400/40'];
    }
    return ['label' => htmlspecialchars($rawStatus), 'class' => 'bg-amber-500/90 text-white border-amber-400/40'];
}

function fetchAnimeApiCached($url, $ttl = 600, $timeout = 6) {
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
        CURLOPT_CONNECTTIMEOUT => 4,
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

// Public Settings & Status Backend (GET /anime/animekompi/settings)
$resSettings    = fetchAnimeApiCached("{$baseApi}/anime/animekompi/settings", 300, 5);
$settingsData   = $resSettings['data'] ?? $resSettings ?? [];
$isApiOnline    = !empty($resSettings) && empty($settingsData['maintenance']);
$apiNotice      = $settingsData['announcement'] ?? $settingsData['notice'] ?? $settingsData['message'] ?? '';
$backendVersion = $settingsData['version'] ?? 'v10';

// Daftar Genre dari API (cache 1 jam)
$resGenres = fetchAnimeApiCached("{$baseApi}/anime/genre", 3600, 5);
$genres    = $resGenres['data']['genreList']
          ?? $resGenres['data']['genres']
          ?? (is_array($resGenres['data'] ?? null) ? $resGenres['data'] : []);

if ($isSearching) {
    // Endpoint Pencarian: GET /anime/search/:keyword
    $resSearch     = fetchAnimeApiCached("{$baseApi}/anime/search/" . rawurlencode($searchKeyword), 300, 6);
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
    // 1. Ongoing Anime per halaman dari API
    $resOngoing    = fetchAnimeApiCached("{$baseApi}/anime/ongoing-anime?page=" . $apiPage, 600, 6);
    $apiOngoingRaw = $resOngoing['data']['animeList'] ?? [];
    $pagination    = $resOngoing['pagination'] ?? $resOngoing['data']['pagination'] ?? [];
    $totalApiPage  = max(1, (int)($pagination['totalPages'] ?? $pagination['lastPage'] ?? ($apiPage + (!empty($apiOngoingRaw) ? 1 : 0))));

    // Fallback ke /anime/home jika /ongoing-anime kosong
    $homeData = fetchAnimeApiCached("{$baseApi}/anime/home", 600, 6);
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

    // 2. Completed Anime dari /anime/home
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

    // 3. Anime Movie dari /anime/stream/movie/ + fallback /anime/alqanime/movie
    $resMovie    = fetchAnimeApiCached("{$baseApi}/anime/stream/movie/", 600, 6);
    $apiMovieRaw = $resMovie['data']['animeList'] ?? (is_array($resMovie['data'] ?? null) ? $resMovie['data'] : []);
    if (empty($apiMovieRaw)) {
        $resAlqMovie = fetchAnimeApiCached("{$baseApi}/anime/alqanime/movie?page=1", 600, 6);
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

    // 4. Upcoming Anime dari /anime/animekompi/upcoming?page=1
    $resUpcoming = fetchAnimeApiCached("{$baseApi}/anime/animekompi/upcoming?page=1", 600, 6);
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

// Riwayat Tontonan User
$watchHistory = ($navUser && tableExists($conn, 'watch_history')) ? getWatchHistory($conn, $navUser['id'], 4) : [];

// Hero Banner dari API
$featuredAnime = $apiAnimeList[0] ?? $completedApiList[0] ?? $upcomingApiList[0] ?? null;
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
                        accentNeon: '#ec4899',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; overflow-x: hidden; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

        /* ==================== ULTRA SMOOTH WA-STYLE ANIMATION SUITE ==================== */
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
        @keyframes btnShimmer {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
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

        /* Navbar Entrance */
        header {
            animation: navDrop 0.65s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        /* Nav Link Animated Underline & Glow */
        header nav a {
            position: relative;
            transition: color 0.25s ease, transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1);
        }
        header nav a:hover {
            transform: translateY(-1px);
        }
        header nav a::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: -6px;
            width: 0%;
            height: 2px;
            border-radius: 9999px;
            background: linear-gradient(90deg, #8b5cf6, #ec4899);
            transition: width 0.32s cubic-bezier(0.22, 1, 0.36, 1);
        }
        header nav a:hover::after {
            width: 100%;
        }

        /* Scroll Reveal Cards & Sections */
        .anim-reveal {
            opacity: 0;
            transform: translateY(28px) scale(0.96);
            transition: opacity 0.65s cubic-bezier(0.22, 1, 0.36, 1),
                        transform 0.65s cubic-bezier(0.22, 1, 0.36, 1),
                        border-color 0.3s ease,
                        box-shadow 0.35s ease;
        }
        .anim-reveal.is-visible {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        /* 3D Interactive Tilt & Glow Card */
        .anime-card-3d {
            position: relative;
            overflow: hidden;
            transform-style: preserve-3d;
            will-change: transform;
        }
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
        .anime-card-3d:hover::before {
            animation: shineSweep 0.9s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .anime-card-3d::after {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: inherit;
            padding: 1.5px;
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.7), rgba(236, 72, 153, 0.7), rgba(56, 189, 248, 0.6));
            -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            -webkit-mask-composite: xor;
            mask-composite: exclude;
            opacity: 0;
            transition: opacity 0.35s ease;
            pointer-events: none;
            z-index: 30;
        }
        .anime-card-3d:hover::after {
            opacity: 1;
        }

        /* Play Button Pulse Ring */
        .play-btn-ring {
            position: relative;
        }
        .play-btn-ring::after {
            content: '';
            position: absolute;
            inset: -4px;
            border-radius: 9999px;
            border: 2px solid rgba(255, 255, 255, 0.65);
            opacity: 0;
            pointer-events: none;
        }
        .group:hover .play-btn-ring::after {
            animation: rippleRing 1.3s cubic-bezier(0.16, 1, 0.3, 1) infinite;
        }
        .group:hover .play-btn-ring i {
            transform: scale(1.22);
            transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        /* Hero Animations */
        .hero-float {
            animation: floatSlow 5.5s ease-in-out infinite;
        }
        .hero-aura {
            animation: auraPulse 8s ease-in-out infinite;
        }
        .hero-title-flow {
            background: linear-gradient(90deg, #ffffff, #e9d5ff, #fbcfe8, #ffffff);
            background-size: 250% auto;
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            animation: textGradientFlow 6s ease infinite;
        }
        .gradient-btn-anim {
            background-size: 220% 220%;
            animation: btnShimmer 3.8s ease infinite;
        }

        /* Floating Spark Dots */
        .spark-dot {
            position: absolute;
            border-radius: 9999px;
            pointer-events: none;
            animation: sparkFloat linear infinite;
        }

        /* Dropdown & Search Pop */
        #profileDropdown:not(.hidden),
        #liveSearchResults:not(.hidden) {
            animation: dropdownSlideIn 0.28s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        /* Modal & Chat Panel Pop */
        #popupStep1:not(.hidden) > div,
        #popupStep2:not(.hidden) > div,
        #popupStep3:not(.hidden) > div,
        #globalChatPanel:not(.hidden) {
            animation: modalPopIn 0.42s cubic-bezier(0.34, 1.56, 0.64, 1) both;
        }

        /* Chat Message Row */
        .chat-msg-anim {
            animation: chatBubbleIn 0.35s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        /* Ambient Orbs */
        .bg-orb-1 { animation: orbDrift1 15s ease-in-out infinite; }
        .bg-orb-2 { animation: orbDrift2 19s ease-in-out infinite; }
        .bg-orb-3 { animation: orbDrift3 17s ease-in-out infinite; }

        /* Theme Icon Spin */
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
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300 relative">

    <!-- ==================== TOP SCROLL PROGRESS BAR ==================== -->
    <div id="scrollProgressBar" aria-hidden="true"></div>

    <!-- ==================== AMBIENT BACKGROUND ORBS & SPARKS ==================== -->
    <div id="ambientParticles" class="fixed inset-0 pointer-events-none overflow-hidden z-0" aria-hidden="true">
        <div class="bg-orb-1 absolute -top-32 -left-32 w-96 h-96 rounded-full bg-primaryNeon/15 dark:bg-primaryNeon/20 blur-3xl"></div>
        <div class="bg-orb-2 absolute top-1/3 -right-32 w-[28rem] h-[28rem] rounded-full bg-accentNeon/15 dark:bg-accentNeon/15 blur-3xl"></div>
        <div class="bg-orb-3 absolute bottom-10 left-1/4 w-80 h-80 rounded-full bg-sky-400/10 dark:bg-sky-500/10 blur-3xl"></div>
    </div>

    <!-- ==================== NAVBAR ==================== -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-4 sm:gap-6">
            
            <!-- Brand Logo -->
            <a href="index.php" class="flex items-center gap-3 flex-shrink-0 group">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-20 sm:h-24 w-auto object-contain transition-transform duration-300 group-hover:scale-105 group-hover:drop-shadow-[0_0_12px_rgba(139,92,246,0.5)]">
            </a>

            <!-- Menu Navigasi Desktop -->
            <nav class="hidden md:flex items-center gap-6 text-xs font-bold text-slate-600 dark:text-slate-300">
                <a href="index.php" class="<?= !$isSearching ? 'text-primaryNeon' : 'hover:text-primaryNeon transition-colors'; ?> flex items-center gap-1.5">
                    <i class="fa-solid fa-house"></i> Beranda
                </a>
                <a href="ongoing.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-bolt"></i> Ongoing
                </a>
                <a href="completed.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-check"></i> Completed
                </a>
                <a href="movie.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-film"></i> Movie
                </a>
                <a href="genre.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-layer-group"></i> Genre
                </a>
                <a href="jadwal.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-calendar-days"></i> Jadwal
                </a>
            </nav>

            <!-- Search Bar + Theme + Profil -->
            <div class="flex items-center gap-2.5 sm:gap-3">
                <form action="index.php" method="GET" class="relative w-40 sm:w-52 lg:w-64">
                    <input type="text" id="liveSearchInput" name="q" value="<?= htmlspecialchars($searchKeyword); ?>"
                        placeholder="Cari judul anime..." autocomplete="off"
                        class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-full py-2 pl-9 pr-8 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-primaryNeon focus:ring-2 focus:ring-primaryNeon/30 transition-all">
                    <button type="submit" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primaryNeon text-xs transition-transform hover:scale-115">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                    <?php if ($isSearching): ?>
                        <a href="index.php" title="Reset Pencarian" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-400 text-xs transition-transform hover:rotate-90">
                            <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                    <div id="liveSearchResults" class="hidden absolute left-0 right-0 mt-2 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl overflow-hidden z-50 max-h-80 overflow-y-auto"></div>
                </form>

                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon hover:scale-105 active:scale-95 transition-all flex-shrink-0" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun transition-transform duration-300"></i>
                </button>

                <?php if ($navUser && $navBorder): ?>
                    <div class="relative" id="profileMenuWrapper">
                        <button id="profileBtn" type="button" class="flex items-center gap-2.5 pl-1.5 pr-3 py-1 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 hover:border-primaryNeon hover:scale-[1.02] active:scale-95 transition-all">
                            <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'sm', $navRank['gradient']); ?>
                            <div class="hidden sm:flex flex-col text-left">
                                <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100 max-w-[95px] truncate leading-tight">
                                    <?= htmlspecialchars($navUser['username']); ?>
                                </span>
                                <span class="text-[9px] font-bold bg-gradient-to-r <?= $navRank['gradient']; ?> bg-clip-text text-transparent leading-tight">
                                    Rank <?= htmlspecialchars($navRank['rank']); ?>
                                </span>
                            </div>
                            <i class="fa-solid fa-chevron-down text-[10px] text-slate-400 transition-transform duration-200"></i>
                        </button>

                        <div id="profileDropdown" class="hidden absolute right-0 mt-3 w-72 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl p-4 z-50">
                            <div class="flex items-center gap-3 pb-3.5 border-b border-slate-200 dark:border-slate-800">
                                <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'md', $navRank['gradient']); ?>
                                <div class="overflow-hidden flex-1">
                                    <p class="text-sm font-extrabold text-slate-900 dark:text-white truncate">
                                        <?= htmlspecialchars($navUser['username']); ?>
                                    </p>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black text-white bg-gradient-to-r <?= $navRank['gradient']; ?>">
                                            <i class="fa-solid <?= $navRank['icon']; ?> text-[9px]"></i> Rank <?= htmlspecialchars($navRank['rank']); ?>
                                        </span>
                                        <span class="text-[10px] font-semibold text-primaryNeon truncate">
                                            <?= htmlspecialchars($navBorder['name']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="my-3 p-2.5 rounded-xl bg-slate-100 dark:bg-slate-900/80 border border-slate-200/70 dark:border-slate-800">
                                <div class="flex justify-between text-[10px] font-bold mb-1">
                                    <span class="text-slate-500 dark:text-slate-400"><?= htmlspecialchars($navRank['title']); ?></span>
                                    <span class="text-primaryNeon"><?= number_format($navRank['current_xp']); ?> XP</span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-200 dark:bg-slate-950 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full bg-gradient-to-r <?= $navRank['gradient']; ?> transition-all duration-700" style="width: <?= $navRank['percent']; ?>%;"></div>
                                </div>
                            </div>

                            <div class="flex flex-col gap-1 text-xs font-semibold">
                                <a href="profile.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-700 dark:text-slate-200 hover:bg-primaryNeon/10 hover:text-primaryNeon hover:translate-x-1.5 transition-all">
                                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-circle-dot w-4 text-primaryNeon"></i> Profil & Ganti Border</span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-primaryNeon/15 text-primaryNeon">Edit</span>
                                </a>
                                <a href="favorites.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-pink-500 hover:bg-pink-500/10 hover:translate-x-1.5 transition-all">
                                    <i class="fa-solid fa-heart w-4"></i> Anime Favorit
                                </a>
                                <?php if (strtolower($navUser['role'] ?? '') === 'admin'): ?>
                                    <a href="admin/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-amber-500 hover:bg-amber-500/10 hover:translate-x-1.5 transition-all">
                                        <i class="fa-solid fa-shield-halved w-4"></i> Dashboard Admin
                                    </a>
                                <?php endif; ?>
                                <a href="logout.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-red-500 hover:bg-red-500/10 hover:translate-x-1.5 transition-all">
                                    <i class="fa-solid fa-right-from-bracket w-4"></i> Keluar Akun
                                </a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim hover:opacity-95 hover:scale-105 active:scale-95 text-white text-xs font-bold shadow-lg shadow-primaryNeon/25 transition-all flex items-center gap-2">
                        <i class="fa-solid fa-right-to-bracket"></i> Masuk
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex-grow w-full space-y-10">

        <!-- ==================== STATUS SERVER & PUBLIC SETTINGS ==================== -->
        <?php if (!$isApiOnline || !empty($apiNotice)): ?>
            <div class="anim-reveal rounded-2xl p-4 border flex items-center justify-between gap-4 flex-wrap <?= !$isApiOnline ? 'bg-rose-500/10 border-rose-500/30 text-rose-600 dark:text-rose-300' : 'bg-primaryNeon/10 border-primaryNeon/30 text-slate-800 dark:text-slate-200'; ?>">
                <div class="flex items-center gap-3 text-xs font-semibold">
                    <span class="w-8 h-8 rounded-xl flex items-center justify-center flex-shrink-0 <?= !$isApiOnline ? 'bg-rose-500/20 text-rose-400 animate-pulse' : 'bg-primaryNeon/20 text-primaryNeon animate-bounce'; ?>">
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
                <div class="anim-reveal flex items-center justify-between gap-3 mb-6 flex-wrap">
                    <h1 class="text-lg sm:text-2xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-accentNeon/15 text-accentNeon flex items-center justify-center">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </span>
                        Hasil Pencarian: "<?= htmlspecialchars($searchKeyword); ?>"
                    </h1>
                    <a href="index.php" class="px-4 py-2 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon hover:-translate-x-1 text-xs font-bold text-slate-700 dark:text-slate-200 transition-all flex items-center gap-1.5">
                        <i class="fa-solid fa-arrow-left text-[10px]"></i> Kembali ke Beranda
                    </a>
                </div>

                <?php if (!empty($searchResultsList)): ?>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                        <?php foreach ($searchResultsList as $idx => $item): 
                            $sBadge = getAnimeStatusBadge($item['status']);
                        ?>
                            <a href="<?= htmlspecialchars($item['detail_url']); ?>" style="transition-delay: <?= min($idx * 50, 500); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-primaryNeon/20 transition-all duration-300 flex flex-col">
                                <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                    <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap">
                                        <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                            <?= $sBadge['label']; ?>
                                        </span>
                                        <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
                                            <?= htmlspecialchars($item['type']); ?>
                                        </span>
                                    </div>

                                    <img src="<?= htmlspecialchars($item['image_url']); ?>" alt="<?= htmlspecialchars($item['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">

                                    <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                        <div class="play-btn-ring w-12 h-12 rounded-full bg-primaryNeon text-white flex items-center justify-center shadow-lg shadow-primaryNeon/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                            <i class="fa-solid fa-play ml-0.5"></i>
                                        </div>
                                    </div>
                                </div>

                                <div class="p-3.5 flex-grow flex flex-col justify-between">
                                    <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-primaryNeon transition-colors">
                                        <?= htmlspecialchars($item['title']); ?>
                                    </h3>
                                    <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                        <span>Sub Indo</span>
                                        <span class="text-primaryNeon font-bold">+25 EXP</span>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="anim-reveal p-14 text-center bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl">
                        <i class="fa-solid fa-face-sad-tear text-4xl text-slate-400 mb-3 animate-bounce"></i>
                        <p class="text-sm font-bold text-slate-700 dark:text-slate-200">Anime dengan kata kunci "<?= htmlspecialchars($searchKeyword); ?>" tidak ditemukan.</p>
                        <p class="text-xs text-slate-500 mt-1 mb-5">Coba gunakan judul Jepang atau kata kunci yang lebih singkat.</p>
                        <a href="index.php" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim hover:scale-105 text-white text-xs font-bold transition-transform">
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

                <div class="relative z-10 p-6 sm:p-10 flex flex-col-reverse md:flex-row items-center justify-between gap-6 md:gap-10">
                    <div class="flex-1 text-center md:text-left">
                        <div class="inline-flex items-center gap-2 mb-3 flex-wrap justify-center md:justify-start">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider bg-primaryNeon/20 text-primaryNeon border border-primaryNeon/40 shadow-[0_0_20px_rgba(139,92,246,0.25)]">
                                <i class="fa-solid fa-sparkles animate-spin" style="animation-duration: 6s;"></i> Rekomendasi Utama
                            </span>
                        </div>

                        <h1 class="hero-title-flow text-2xl sm:text-4xl font-black leading-tight drop-shadow">
                            <?= htmlspecialchars($featuredAnime['title'] ?? 'Judul Anime'); ?>
                        </h1>

                        <p class="text-xs sm:text-sm text-slate-300 mt-3 line-clamp-3 leading-relaxed max-w-2xl mx-auto md:mx-0">
                            <?= htmlspecialchars(limitText($featuredAnime['synopsis'] ?? 'Nikmati streaming anime subtitle Indonesia kualitas HD hanya di PicterAnime.', 200)); ?>
                        </p>

                        <div class="mt-6 flex flex-wrap items-center justify-center md:justify-start gap-3">
                            <a href="<?= htmlspecialchars($heroUrl); ?>" class="px-6 py-3 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim hover:opacity-95 hover:scale-105 active:scale-95 text-white text-xs font-extrabold shadow-lg shadow-primaryNeon/40 flex items-center gap-2 transition-all">
                                <i class="fa-solid fa-play"></i> Tonton Sekarang
                            </a>
                        </div>
                    </div>

                    <a href="<?= htmlspecialchars($heroUrl); ?>" class="hero-float anime-card-3d group relative w-44 sm:w-52 md:w-56 aspect-[3/4] rounded-2xl overflow-hidden border-2 border-white/15 hover:border-primaryNeon/80 shadow-2xl flex-shrink-0 bg-slate-950 transition-colors">
                        <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap pointer-events-none">
                            <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $heroBadge['class']; ?>">
                                <?= $heroBadge['label']; ?>
                            </span>
                            <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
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
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-accentNeon/15 text-accentNeon flex items-center justify-center">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </span>
                        Lanjutkan Menonton
                    </h2>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <?php foreach ($watchHistory as $idx => $hist): 
                        $histUrl = $hist['detail_url'] ?? (!empty($hist['anime_slug'])
                            ? 'detail.php?slug=' . urlencode($hist['anime_slug'])
                            : 'detail.php?id=' . intval($hist['anime_id']));
                    ?>
                        <a href="<?= htmlspecialchars($histUrl); ?>" style="transition-delay: <?= $idx * 65; ?>ms;" class="anim-reveal anime-card-3d group flex items-center gap-3.5 p-3 rounded-2xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon hover:shadow-xl hover:shadow-primaryNeon/15 hover:-translate-y-1 transition-all duration-300 shadow-sm">
                            <div class="relative w-16 h-20 rounded-xl overflow-hidden flex-shrink-0 bg-slate-800">
                                <img src="<?= htmlspecialchars($hist['image_url'] ?? ''); ?>" alt="" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-300">
                                <div class="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <span class="play-btn-ring w-8 h-8 rounded-full bg-primaryNeon text-white flex items-center justify-center text-xs shadow-md transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-play ml-0.5"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="overflow-hidden">
                                <h3 class="text-xs font-extrabold text-slate-900 dark:text-white truncate group-hover:text-primaryNeon transition-colors">
                                    <?= htmlspecialchars($hist['title']); ?>
                                </h3>
                                <p class="text-[11px] font-semibold text-primaryNeon group-hover:text-accentNeon mt-1 transition-colors">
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
                        <i class="fa-solid fa-layer-group text-primaryNeon"></i> Jelajahi Genre
                    </h2>
                    <button type="button" id="toggleGenreBtn" class="text-[11px] font-bold text-primaryNeon hover:underline cursor-pointer transition-transform active:scale-95">
                        Lihat Semua (<?= count($genres); ?>)
                    </button>
                </div>

                <div id="genreListWrap" class="flex flex-wrap items-center gap-2 max-h-[84px] overflow-hidden transition-all duration-500">
                    <a href="index.php" class="px-3.5 py-1.5 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim text-white text-xs font-bold shadow-md shadow-primaryNeon/25 hover:scale-105 transition-transform">
                        Semua Anime
                    </a>
                    <?php foreach ($genres as $g): 
                        $gName = $g['title'] ?? $g['name'] ?? $g['nama_genre'] ?? '';
                        $gSlug = $g['genreId'] ?? $g['slug'] ?? strtolower(trim($gName));
                        if ($gName === '' || $gSlug === '') continue;
                    ?>
                        <a href="genre.php?slug=<?= urlencode($gSlug); ?>"
                           class="px-3.5 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 hover:border-primaryNeon hover:bg-primaryNeon/10 hover:-translate-y-0.5 hover:shadow-md hover:shadow-primaryNeon/10 text-slate-700 dark:text-slate-300 hover:text-primaryNeon text-xs font-semibold transition-all">
                            <?= htmlspecialchars($gName); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- ==================== DAFTAR ANIME ONGOING ==================== -->
            <?php if (!empty($apiAnimeList)): ?>
            <section id="anime-api">
                <div class="anim-reveal flex items-center justify-between gap-3 mb-6 flex-wrap">
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center">
                            <i class="fa-solid fa-bolt"></i>
                        </span>
                        Update Ongoing Terbaru
                    </h2>
                    <div class="flex items-center gap-2.5">
                        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                            Hal <strong class="text-slate-900 dark:text-white"><?= $apiPage; ?></strong><?= $totalApiPage > 1 ? '/' . $totalApiPage : ''; ?>
                        </span>
                        <span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span> Live Stream
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                    <?php foreach ($apiAnimeList as $idx => $apiItem): 
                        $sBadge = getAnimeStatusBadge($apiItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($apiItem['detail_url']); ?>" style="transition-delay: <?= min($idx * 50, 500); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-primaryNeon/20 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
                                        <?= htmlspecialchars($apiItem['type']); ?>
                                    </span>
                                </div>

                                <img src="<?= htmlspecialchars($apiItem['image_url']); ?>" alt="<?= htmlspecialchars($apiItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">

                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <div class="play-btn-ring w-12 h-12 rounded-full bg-primaryNeon text-white flex items-center justify-center shadow-lg shadow-primaryNeon/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-play ml-0.5"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-primaryNeon transition-colors">
                                    <?= htmlspecialchars($apiItem['title']); ?>
                                </h3>
                                <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span>Sub Indo</span>
                                    <span class="text-primaryNeon font-bold">+25 EXP</span>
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
                            <a href="<?= htmlspecialchars(buildPageUrl(array_merge($baseQuery, ['api_page' => $apiPage - 1]), 'anime-api')); ?>" class="px-3.5 py-2 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon hover:text-primaryNeon hover:-translate-y-0.5 text-xs font-bold transition-all duration-200 flex items-center gap-1.5">
                                <i class="fa-solid fa-chevron-left text-[10px]"></i> Prev
                            </a>
                        <?php else: ?>
                            <span class="px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800/60 text-slate-400 text-xs font-bold cursor-not-allowed flex items-center gap-1.5">
                                <i class="fa-solid fa-chevron-left text-[10px]"></i> Prev
                            </span>
                        <?php endif; ?>

                        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                            <?php if ($p === $apiPage): ?>
                                <span class="w-9 h-9 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim text-white text-xs font-black shadow-md shadow-primaryNeon/30 flex items-center justify-center scale-105">
                                    <?= $p; ?>
                                </span>
                            <?php else: ?>
                                <a href="<?= htmlspecialchars(buildPageUrl(array_merge($baseQuery, ['api_page' => $p]), 'anime-api')); ?>" class="w-9 h-9 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon hover:text-primaryNeon hover:-translate-y-0.5 text-xs font-bold transition-all duration-200 flex items-center justify-center">
                                    <?= $p; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($apiPage < $totalApiPage): ?>
                            <a href="<?= htmlspecialchars(buildPageUrl(array_merge($baseQuery, ['api_page' => $apiPage + 1]), 'anime-api')); ?>" class="px-3.5 py-2 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon hover:text-primaryNeon hover:-translate-y-0.5 text-xs font-bold transition-all duration-200 flex items-center gap-1.5">
                                Next <i class="fa-solid fa-chevron-right text-[10px]"></i>
                            </a>
                        <?php else: ?>
                            <span class="px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800/60 text-slate-400 text-xs font-bold cursor-not-allowed flex items-center gap-1.5">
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
                <div class="anim-reveal flex items-center justify-between gap-3 mb-6 flex-wrap">
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-accentNeon/15 text-accentNeon flex items-center justify-center">
                            <i class="fa-solid fa-circle-check"></i>
                        </span>
                        Anime Tamat Terbaru
                    </h2>
                    <a href="completed.php" class="group text-xs font-bold text-primaryNeon hover:underline flex items-center gap-1">
                        Lihat Semua <i class="fa-solid fa-arrow-right text-[10px] transition-transform group-hover:translate-x-1"></i>
                    </a>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                    <?php foreach ($completedApiList as $idx => $compItem): 
                        $sBadge = getAnimeStatusBadge($compItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($compItem['detail_url']); ?>" style="transition-delay: <?= min($idx * 50, 500); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-accentNeon rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-accentNeon/20 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
                                        <?= htmlspecialchars($compItem['type']); ?>
                                    </span>
                                </div>

                                <img src="<?= htmlspecialchars($compItem['image_url']); ?>" alt="<?= htmlspecialchars($compItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">

                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <div class="play-btn-ring w-12 h-12 rounded-full bg-accentNeon text-white flex items-center justify-center shadow-lg shadow-accentNeon/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-play ml-0.5"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-accentNeon transition-colors">
                                    <?= htmlspecialchars($compItem['title']); ?>
                                </h3>
                                <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span>Full Episode</span>
                                    <span class="text-accentNeon font-bold">+25 EXP</span>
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
                <div class="anim-reveal flex items-center justify-between gap-3 mb-6 flex-wrap">
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-purple-500/15 text-purple-400 flex items-center justify-center">
                            <i class="fa-solid fa-film"></i>
                        </span>
                        Anime Movie Terbaru
                    </h2>
                    <a href="movie.php" class="group text-xs font-bold text-primaryNeon hover:underline flex items-center gap-1">
                        Lihat Semua <i class="fa-solid fa-arrow-right text-[10px] transition-transform group-hover:translate-x-1"></i>
                    </a>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                    <?php foreach ($movieApiList as $idx => $movieItem): 
                        $sBadge = getAnimeStatusBadge($movieItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($movieItem['detail_url']); ?>" style="transition-delay: <?= min($idx * 50, 500); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-purple-500 rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-purple-500/20 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <?php if ($movieItem['type'] !== 'Movie'): ?>
                                        <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
                                            <?= htmlspecialchars($movieItem['type']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <img src="<?= htmlspecialchars($movieItem['image_url']); ?>" alt="<?= htmlspecialchars($movieItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">

                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <div class="play-btn-ring w-12 h-12 rounded-full bg-purple-600 text-white flex items-center justify-center shadow-lg shadow-purple-600/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-play ml-0.5"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-purple-400 transition-colors">
                                    <?= htmlspecialchars($movieItem['title']); ?>
                                </h3>
                                <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span>Anime Movie</span>
                                    <span class="text-purple-400 font-bold">+25 EXP</span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- ==================== UPCOMING ANIME (/anime/animekompi/upcoming) ==================== -->
            <?php if (!empty($upcomingApiList)): ?>
            <section id="anime-upcoming">
                <div class="anim-reveal flex items-center justify-between gap-3 mb-6 flex-wrap">
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-sky-500/15 text-sky-400 flex items-center justify-center">
                            <i class="fa-solid fa-calendar-plus"></i>
                        </span>
                        Akan Segera Tayang (Upcoming)
                    </h2>
                    <span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-sky-500/10 text-sky-400 border border-sky-500/20">
                        Segera Rilis
                    </span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                    <?php foreach ($upcomingApiList as $idx => $upItem): 
                        $sBadge = getAnimeStatusBadge($upItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($upItem['detail_url']); ?>" style="transition-delay: <?= min($idx * 50, 500); ?>ms;" class="anim-reveal anime-card-3d group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-sky-400 rounded-2xl overflow-hidden shadow-md hover:shadow-2xl hover:shadow-sky-400/20 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
                                        <?= htmlspecialchars($upItem['type']); ?>
                                    </span>
                                </div>

                                <img src="<?= htmlspecialchars($upItem['image_url']); ?>" alt="<?= htmlspecialchars($upItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">

                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <div class="play-btn-ring w-12 h-12 rounded-full bg-sky-500 text-white flex items-center justify-center shadow-lg shadow-sky-500/50 transform scale-75 group-hover:scale-100 transition-transform duration-300">
                                        <i class="fa-solid fa-bell"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-sky-400 transition-colors">
                                    <?= htmlspecialchars($upItem['title']); ?>
                                </h3>
                                <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span>Jadwal Tayang</span>
                                    <span class="text-sky-400 font-bold">Soon</span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

        <?php endif; ?>

    </main>

    <!-- ==================== WIDGET CHAT GLOBAL MENGAMBANG ==================== -->
    <div id="globalChatWidget" class="fixed bottom-5 right-5 z-50 flex flex-col items-end">
        <div id="globalChatPanel" class="hidden mb-3 w-[calc(100vw-2.5rem)] sm:w-96 h-[440px] bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl overflow-hidden flex flex-col">
            <div class="px-4 py-3.5 bg-gradient-to-r from-primaryNeon/15 to-accentNeon/15 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-primaryNeon text-white flex items-center justify-center text-xs shadow-md shadow-primaryNeon/30">
                        <i class="fa-solid fa-comments"></i>
                    </span>
                    <div>
                        <p class="text-xs font-extrabold text-slate-900 dark:text-white leading-tight">Chat Global</p>
                        <span class="text-[10px] text-emerald-400 font-bold flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span> Komunitas Aktif
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-1.5">
                    <a href="chat.php" title="Buka Halaman Penuh" class="w-7 h-7 rounded-lg hover:bg-white/10 text-slate-500 dark:text-slate-300 flex items-center justify-center text-xs transition-colors">
                        <i class="fa-solid fa-up-right-and-down-left-from-center"></i>
                    </a>
                    <button id="closeChatBtn" type="button" title="Tutup Chat" class="w-7 h-7 rounded-lg hover:bg-rose-500/15 hover:text-rose-400 text-slate-500 dark:text-slate-300 flex items-center justify-center text-xs transition-all hover:rotate-90">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <div id="widgetChatBox" class="flex-1 overflow-y-auto p-3.5 space-y-3">
                <p id="widgetChatEmpty" class="text-center text-[11px] text-slate-400 py-8 animate-pulse">Memuat obrolan...</p>
            </div>

            <?php if ($navUser): ?>
                <form id="widgetChatForm" class="p-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/70 flex items-center gap-2">
                    <input type="text" id="widgetChatInput" maxlength="500" placeholder="Ketik pesan..." autocomplete="off" required
                        class="flex-1 bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:border-primaryNeon transition-colors">
                    <button type="submit" class="w-9 h-9 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim hover:opacity-95 hover:scale-105 active:scale-95 text-white flex items-center justify-center text-xs shadow-md shadow-primaryNeon/25 flex-shrink-0 transition-all">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </form>
            <?php else: ?>
                <div class="p-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/70 text-center text-[11px] text-slate-500 dark:text-slate-400">
                    <a href="login.php" class="text-primaryNeon font-extrabold underline">Masuk</a> untuk mengirim pesan.
                </div>
            <?php endif; ?>
        </div>

        <button id="toggleChatBtn" type="button" class="play-btn-ring h-12 px-4 rounded-full bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim hover:opacity-95 text-white text-xs font-extrabold shadow-xl shadow-primaryNeon/40 flex items-center gap-2 transition-all hover:scale-105 active:scale-95">
            <i class="fa-solid fa-comments text-sm"></i>
            <span>Chat Global</span>
        </button>
    </div>

    <!-- ==================== POP-UP 1: RILIS ANIME TERBARU ==================== -->
    <div id="popupStep1" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/75 backdrop-blur-md transition-opacity">
        <div class="relative w-full max-w-md bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl overflow-hidden">
            <div class="px-6 py-4 bg-gradient-to-r from-amber-500 to-orange-500 text-slate-950 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-fire text-lg animate-bounce"></i>
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider opacity-80">Info 1 dari 3</p>
                        <h3 class="text-base font-black leading-tight">Rilis Anime Terbaru!</h3>
                    </div>
                </div>
                <button type="button" data-next-step="2" class="w-8 h-8 rounded-full bg-black/15 hover:bg-black/25 hover:rotate-90 flex items-center justify-center text-xs cursor-pointer transition-all">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-5">
                <?php if (!empty($apiAnimeList)): ?>
                    <div class="grid grid-cols-3 gap-2.5">
                        <?php foreach (array_slice($apiAnimeList, 0, 3) as $latest): ?>
                            <a href="<?= htmlspecialchars($latest['detail_url']); ?>" class="anime-card-3d group block rounded-xl overflow-hidden bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 hover:border-amber-400 hover:-translate-y-1 transition-all">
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
                <button type="button" data-close-all="1" class="text-[11px] font-semibold text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">
                    Lewati Semua
                </button>
                <button type="button" data-next-step="2" class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 hover:scale-105 active:scale-95 text-slate-950 text-xs font-extrabold transition-all cursor-pointer">
                    Lanjut <i class="fa-solid fa-arrow-right ml-1"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- ==================== POP-UP 2: UPDATE WEBSITE ==================== -->
    <div id="popupStep2" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/75 backdrop-blur-md transition-opacity">
        <div class="relative w-full max-w-md bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl overflow-hidden">
            <div class="px-6 py-4 bg-gradient-to-r from-primaryNeon to-indigo-600 text-white flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-sparkles text-lg animate-pulse"></i>
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider opacity-80">Info 2 dari 3</p>
                        <h3 class="text-base font-black leading-tight">Update Fitur Website</h3>
                    </div>
                </div>
                <button type="button" data-next-step="3" class="w-8 h-8 rounded-full bg-black/20 hover:bg-black/35 hover:rotate-90 flex items-center justify-center text-xs cursor-pointer transition-all">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-6 space-y-3 text-xs text-slate-600 dark:text-slate-300">
                <div class="flex items-start gap-3 p-3 rounded-2xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 hover:border-primaryNeon/50 hover:translate-x-1 transition-all">
                    <span class="w-7 h-7 rounded-lg bg-primaryNeon/15 text-primaryNeon flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                    </span>
                    <div>
                        <p class="font-extrabold text-slate-900 dark:text-white">Mode Ambient Player</p>
                        <p class="mt-0.5">Latar belakang halaman nonton otomatis mengikuti warna poster/video anime.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3 p-3 rounded-2xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 hover:border-emerald-500/50 hover:translate-x-1 transition-all">
                    <span class="w-7 h-7 rounded-lg bg-emerald-500/15 text-emerald-400 flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-bolt"></i>
                    </span>
                    <div>
                        <p class="font-extrabold text-slate-900 dark:text-white">Update Episode Otomatis</p>
                        <p class="mt-0.5">Daftar Ongoing, Completed, Movie, Upcoming, dan Genre kini sinkron otomatis secara real-time.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3 p-3 rounded-2xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 hover:border-accentNeon/50 hover:translate-x-1 transition-all">
                    <span class="w-7 h-7 rounded-lg bg-accentNeon/15 text-accentNeon flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </span>
                    <div>
                        <p class="font-extrabold text-slate-900 dark:text-white">Lanjutkan Menonton</p>
                        <p class="mt-0.5">Riwayat episode terakhir otomatis tersimpan di akunmu.</p>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-900/70 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <button type="button" data-close-all="1" class="text-[11px] font-semibold text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">
                    Lewati Semua
                </button>
                <button type="button" data-next-step="3" class="px-5 py-2 rounded-xl bg-primaryNeon hover:bg-primaryNeon/85 hover:scale-105 active:scale-95 text-white text-xs font-extrabold transition-all cursor-pointer">
                    Lanjut <i class="fa-solid fa-arrow-right ml-1"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- ==================== POP-UP 3: PROMO PREMIUM / VIP ==================== -->
    <div id="popupStep3" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/75 backdrop-blur-md transition-opacity">
        <div class="relative w-full max-w-md bg-white dark:bg-cardBg border border-amber-400/40 rounded-3xl shadow-2xl overflow-hidden">
            <div class="px-6 py-5 bg-gradient-to-r from-amber-500 via-pink-500 to-purple-600 gradient-btn-anim text-white flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-crown text-xl text-amber-200 animate-bounce"></i>
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider opacity-90">Info 3 dari 3</p>
                        <h3 class="text-base font-black leading-tight">Upgrade ke Member VIP!</h3>
                    </div>
                </div>
                <button type="button" data-close-all="1" class="w-8 h-8 rounded-full bg-black/25 hover:bg-black/40 hover:rotate-90 flex items-center justify-center text-xs cursor-pointer transition-all">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-6 text-xs space-y-4">
                <p class="text-slate-600 dark:text-slate-300 leading-relaxed">
                    Nikmati pengalaman nonton lebih maksimal dan tampil beda di komunitas PicterAnime:
                </p>
                <ul class="space-y-2 font-semibold text-slate-800 dark:text-slate-200">
                    <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-amber-400"></i> 2x Lebih Cepat Naik Rank (+50 EXP per episode)</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-amber-400"></i> Border Avatar Eksklusif & Badge Mahkota VIP</li>
                    <li class="flex items-center gap-2"><i class="fa-solid fa-circle-check text-amber-400"></i> Akses Server Streaming Prioritas</li>
                </ul>

                <a href="premium.php" class="w-full py-3 rounded-xl bg-gradient-to-r from-amber-400 to-orange-500 gradient-btn-anim hover:opacity-95 hover:scale-[1.02] active:scale-95 text-slate-950 font-black text-xs shadow-lg shadow-amber-500/25 flex items-center justify-center gap-2 transition-all">
                    <i class="fa-solid fa-crown"></i> Gabung Premium Sekarang
                </a>
            </div>

            <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-900/70 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
                <label class="flex items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400 cursor-pointer select-none">
                    <input type="checkbox" id="dontShowTodayCheck" class="rounded border-slate-400 text-primaryNeon focus:ring-primaryNeon">
                    <span>Jangan tampilkan lagi hari ini</span>
                </label>
                <button type="button" data-close-all="1" class="px-4 py-2 rounded-xl bg-slate-200 dark:bg-slate-800 hover:bg-slate-300 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 text-xs font-bold transition-colors cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

    <script>
        // ==================== SCROLL PROGRESS BAR & SPARK PARTICLES ====================
        document.addEventListener('DOMContentLoaded', () => {
            const progressBar = document.getElementById('scrollProgressBar');
            window.addEventListener('scroll', () => {
                if (!progressBar) return;
                const docHeight = document.documentElement.scrollHeight - window.innerHeight;
                const scrolled = docHeight > 0 ? (window.scrollY / docHeight) * 100 : 0;
                progressBar.style.width = scrolled + '%';
            }, { passive: true });

            // Floating Sparks Generator
            const particleContainer = document.getElementById('ambientParticles');
            if (particleContainer && window.innerWidth >= 640) {
                const colors = ['rgba(139,92,246,0.55)', 'rgba(236,72,153,0.55)', 'rgba(56,189,248,0.45)', 'rgba(251,191,36,0.45)'];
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

            // Scroll Reveal Observer
            const revealEls = document.querySelectorAll('.anim-reveal');
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver((entries, obs) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            entry.target.classList.add('is-visible');
                            obs.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0.08, rootMargin: '0px 0px -30px 0px' });

                revealEls.forEach(el => observer.observe(el));
            } else {
                revealEls.forEach(el => el.classList.add('is-visible'));
            }

            // 3D Tilt Effect on Anime Cards
            if (window.matchMedia('(hover: hover)').matches) {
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
                    card.addEventListener('mouseleave', () => {
                        card.style.transform = '';
                    });
                });
            }
        });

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

        const searchInput = document.getElementById('liveSearchInput');
        const searchResults = document.getElementById('liveSearchResults');

        if (searchInput && searchResults) {
            let searchTimeout = null;
            searchInput.addEventListener('input', () => {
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

        const toggleChatBtn   = document.getElementById('toggleChatBtn');
        const closeChatBtn    = document.getElementById('closeChatBtn');
        const globalChatPanel = document.getElementById('globalChatPanel');
        const widgetChatBox   = document.getElementById('widgetChatBox');
        const widgetChatEmpty = document.getElementById('widgetChatEmpty');
        const widgetChatForm  = document.getElementById('widgetChatForm');
        const widgetChatInput = document.getElementById('widgetChatInput');
        let chatLastId        = 0;
        let chatStarted       = false;

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function appendWidgetMessage(msg) {
            if (widgetChatEmpty) widgetChatEmpty.remove();
            if (msg.id <= chatLastId) return;
            chatLastId = msg.id;

            const row = document.createElement('div');
            row.className = 'chat-msg-anim flex items-start gap-2.5';
            row.innerHTML = `
                <div class="flex-shrink-0 scale-90 origin-top-left">${msg.avatar_html}</div>
                <div class="flex-1 min-w-0 bg-slate-100 dark:bg-slate-900/80 border border-slate-200/70 dark:border-slate-800 rounded-2xl px-3 py-2">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-[11px] font-extrabold text-slate-900 dark:text-white truncate">${escapeHtml(msg.username)}</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[8px] font-black text-white bg-gradient-to-r ${msg.rank_badge}">Rank ${escapeHtml(msg.rank)}</span>
                        <span class="text-[9px] text-slate-400 ml-auto">${escapeHtml(msg.time)}</span>
                    </div>
                    <p class="text-xs text-slate-700 dark:text-slate-200 mt-0.5 break-words">${escapeHtml(msg.message)}</p>
                </div>
            `;
            widgetChatBox.appendChild(row);
            widgetChatBox.scrollTop = widgetChatBox.scrollHeight;
        }

        function loadWidgetChat() {
            fetch(`chat_api.php?action=fetch&after_id=${chatLastId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success' && Array.isArray(data.messages)) {
                        if (data.messages.length === 0 && chatLastId === 0 && widgetChatEmpty) {
                            widgetChatEmpty.textContent = 'Belum ada pesan. Sapa komunitas dulu!';
                        }
                        data.messages.forEach(appendWidgetMessage);
                    }
                })
                .catch(() => {});
        }

        if (toggleChatBtn && globalChatPanel) {
            toggleChatBtn.addEventListener('click', () => {
                const isHidden = globalChatPanel.classList.toggle('hidden');
                if (!isHidden) {
                    if (!chatStarted) {
                        chatStarted = true;
                        loadWidgetChat();
                        setInterval(loadWidgetChat, 2500);
                    } else {
                        widgetChatBox.scrollTop = widgetChatBox.scrollHeight;
                    }
                    if (widgetChatInput) widgetChatInput.focus();
                }
            });
        }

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
                fetch('chat_api.php?action=send', {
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
                if (steps[stepNum]) {
                    steps[stepNum].classList.remove('hidden');
                }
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
                btn.addEventListener('click', () => {
                    const next = parseInt(btn.dataset.nextStep, 10);
                    showStep(next);
                });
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