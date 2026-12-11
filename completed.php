<?php
require_once __DIR__ . '/session_config.php';
require_once 'funtion.php';
ensureBorderSchema($conn);

// ==================== 1. HELPER API & CACHE ====================
function fetchAnimeApiCached($url, $ttl = 600) {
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
        CURLOPT_TIMEOUT        => 10,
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

// ==================== 2. CEK USER LOGIN & RANK ====================
$navUser   = null;
$navRank   = null;
$navBorder = null;

$sess_id   = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$sess_user = $_SESSION['username'] ?? $_SESSION['user'] ?? null;

if (!empty($sess_id)) {
    $qNav = mysqli_query($conn, "SELECT * FROM users WHERE id = '" . intval($sess_id) . "' LIMIT 1");
    if ($qNav && mysqli_num_rows($qNav) > 0) {
        $navUser = mysqli_fetch_assoc($qNav);
    }
} elseif (!empty($sess_user)) {
    $safeUser = mysqli_real_escape_string($conn, $sess_user);
    $qNav = mysqli_query($conn, "SELECT * FROM users WHERE username = '$safeUser' LIMIT 1");
    if ($qNav && mysqli_num_rows($qNav) > 0) {
        $navUser = mysqli_fetch_assoc($qNav);
        $_SESSION['user_id'] = $navUser['id'];
    }
}

if ($navUser) {
    $navRank   = getUserRankData((int)($navUser['xp'] ?? 0));
    $navBorder = getActiveBorderData($conn, $navUser);
}

// ==================== 3. AMBIL ANIME COMPLETED DARI API ====================
$baseApi       = 'https://www.sankavollerei.web.id';
$page          = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$completedList = [];

// Coba endpoint /anime/complete-anime?page=X
$resCompleted = fetchAnimeApiCached("{$baseApi}/anime/complete-anime?page=" . $page, 600);
$rawList      = $resCompleted['data']['animeList'] ?? [];
$pagination   = $resCompleted['pagination'] ?? $resCompleted['data']['pagination'] ?? [];

// Cadangan jika endpoint memakai /anime/completed
if (empty($rawList)) {
    $resCompleted = fetchAnimeApiCached("{$baseApi}/anime/completed?page=" . $page, 600);
    $rawList      = $resCompleted['data']['animeList'] ?? [];
    $pagination   = $resCompleted['pagination'] ?? $resCompleted['data']['pagination'] ?? [];
}

$totalPages = max(1, (int)($pagination['totalPages'] ?? $pagination['lastPage'] ?? ($page + (!empty($rawList) ? 1 : 0))));

// Fallback terakhir ke /anime/home jika endpoint pagination kosong
if (empty($rawList)) {
    $homeData   = fetchAnimeApiCached("{$baseApi}/anime/home", 600);
    $rawList    = $homeData['data']['completed']['animeList'] ?? [];
    $totalPages = 1;
}

foreach ($rawList as $item) {
    $slug = $item['animeId'] ?? '';
    if ($slug === '') continue;

    $scoreRaw = $item['score'] ?? $item['rating'] ?? '';
    $hasScore = is_numeric($scoreRaw) && (float)$scoreRaw > 0;
    $epRaw    = $item['episodes'] ?? '';

    $completedList[] = [
        'id'         => $slug,
        'title'      => $item['title'] ?? 'Tanpa Judul',
        'image_url'  => $item['poster'] ?? 'https://placehold.co/300x420/131b2e/7c3aed?text=PicterAnime',
        'status'     => 'Completed',
        'rating'     => $hasScore ? number_format((float)$scoreRaw, 1, '.', '') : 'Tamat',
        'type'       => !empty($epRaw) ? $epRaw . ' Ep' : ($item['lastReleaseDate'] ?? 'Full Ep'),
        'detail_url' => 'detail.php?slug=' . urlencode($slug),
    ];
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <title>Anime Completed - PicterAnime</title>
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
                        primaryNeon: '#7c3aed',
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
            overscroll-behavior-y: contain;
            padding-bottom: calc(5rem + env(safe-area-inset-bottom, 0px));
        }
        @media (min-width: 768px) {
            body { padding-bottom: 0; overscroll-behavior-y: auto; }
        }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

        .btn-ref-purple {
            background-color: #7c3aed;
            color: #ffffff;
            box-shadow: 0 8px 20px -6px rgba(124, 58, 237, 0.55);
            transition: background-color 0.2s ease, transform 0.15s ease, box-shadow 0.2s ease;
        }
        .btn-ref-purple:hover {
            background-color: #8b5cf6;
            box-shadow: 0 10px 24px -6px rgba(124, 58, 237, 0.7);
        }
        .btn-ref-purple:active {
            transform: scale(0.96);
        }

        @keyframes navDrop {
            0% { opacity: 0; transform: translateY(-100%); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes headerSlideIn {
            0% { opacity: 0; transform: translateY(20px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes shineSweep {
            0% { transform: translateX(-160%) skewX(-22deg); opacity: 0; }
            25% { opacity: 1; }
            100% { transform: translateX(280%) skewX(-22deg); opacity: 0; }
        }
        @keyframes orbDrift1 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(45px, 28px) scale(1.14); }
        }
        @keyframes orbDrift2 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(-40px, -25px) scale(1.14); }
        }
        @keyframes sparkFloat {
            0% { transform: translateY(100vh) scale(0) rotate(0deg); opacity: 0; }
            15% { opacity: 0.65; }
            85% { opacity: 0.45; }
            100% { transform: translateY(-12vh) scale(1.2) rotate(360deg); opacity: 0; }
        }
        @keyframes themeSpin {
            0% { transform: rotate(0deg) scale(1); }
            50% { transform: rotate(180deg) scale(1.22); }
            100% { transform: rotate(360deg) scale(1); }
        }
        @keyframes dropdownPop {
            0% { opacity: 0; transform: translateY(-8px) scale(0.96); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }

        #scrollProgressBar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            width: 0%;
            z-index: 999;
            background: #7c3aed;
            box-shadow: 0 0 12px rgba(124, 58, 237, 0.75);
            pointer-events: none;
            transition: width 0.08s linear;
        }

        header { animation: navDrop 0.6s cubic-bezier(0.22, 1, 0.36, 1) both; }
        .page-header-anim { animation: headerSlideIn 0.65s cubic-bezier(0.22, 1, 0.36, 1) both; }

        .anime-card-anim {
            position: relative;
            overflow: hidden;
            opacity: 0;
            transform: translateY(24px) scale(0.97);
            transition: opacity 0.6s cubic-bezier(0.22, 1, 0.36, 1),
                        transform 0.6s cubic-bezier(0.22, 1, 0.36, 1),
                        border-color 0.3s ease,
                        box-shadow 0.35s ease;
        }
        .anime-card-anim.is-visible {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
        .anime-card-anim:active { transform: scale(0.965); filter: brightness(1.06); }
        @media (hover: hover) and (pointer: fine) {
            .anime-card-anim.is-visible:hover { transform: translateY(-6px) scale(1.015); }
            .anime-card-anim::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                width: 50%;
                height: 100%;
                background: linear-gradient(
                    to right,
                    rgba(255, 255, 255, 0) 0%,
                    rgba(255, 255, 255, 0.22) 50%,
                    rgba(255, 255, 255, 0) 100%
                );
                transform: translateX(-160%) skewX(-22deg);
                z-index: 25;
                pointer-events: none;
            }
            .anime-card-anim:hover::before { animation: shineSweep 0.85s cubic-bezier(0.22, 1, 0.36, 1); }
        }

        #profileDropdown:not(.hidden),
        #liveSearchResults:not(.hidden) { animation: dropdownPop 0.22s cubic-bezier(0.22, 1, 0.36, 1) both; }

        .bg-orb-1 { animation: orbDrift1 15s ease-in-out infinite; }
        .bg-orb-2 { animation: orbDrift2 19s ease-in-out infinite; }
        .spark-dot { position: absolute; border-radius: 9999px; pointer-events: none; animation: sparkFloat linear infinite; }
        .theme-spin { animation: themeSpin 0.5s cubic-bezier(0.34, 1.56, 0.64, 1); }

        @media (max-width: 767px) {
            header {
                padding-top: env(safe-area-inset-top, 0px);
                background: rgba(11, 15, 25, 0.94) !important;
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
            }
            header > div:first-child { height: 58px !important; }
            main { padding-top: 14px !important; gap: 18px !important; }
            .anime-card-anim {
                border-radius: 18px !important;
                transform: none !important;
            }
            .anime-card-anim.is-visible { transform: none !important; }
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
        <div class="bg-orb-1 absolute -top-32 -left-32 w-96 h-96 rounded-full bg-[#7c3aed]/15 dark:bg-[#7c3aed]/20 blur-3xl"></div>
        <div class="bg-orb-2 absolute bottom-0 -right-32 w-[28rem] h-[28rem] rounded-full bg-[#8b5cf6]/10 dark:bg-[#8b5cf6]/15 blur-3xl"></div>
    </div>

    <!-- ==================== NAVBAR ==================== -->
    <header class="sticky top-0 z-50 bg-white/90 dark:bg-darkBg/90 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 h-16 sm:h-20 flex items-center justify-between gap-2 sm:gap-4">
            
            <!-- Brand Logo -->
            <a href="index.php" class="flex items-center gap-2 flex-shrink-0 group active:scale-95 transition-transform">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-12 sm:h-20 w-auto object-contain transition-transform duration-300 group-hover:scale-105 group-hover:drop-shadow-[0_0_12px_rgba(124,58,237,0.55)]">
            </a>

            <!-- Menu Navigasi Desktop -->
            <nav class="hidden md:flex items-center gap-6 text-xs font-bold text-slate-600 dark:text-slate-300">
                <a href="index.php" class="hover:text-[#7c3aed] hover:-translate-y-0.5 transition-all flex items-center gap-1.5">
                    <i class="fa-solid fa-house"></i> Beranda
                </a>
                <a href="ongoing.php" class="hover:text-[#7c3aed] hover:-translate-y-0.5 transition-all flex items-center gap-1.5">
                    <i class="fa-solid fa-bolt"></i> Ongoing
                </a>
                <a href="completed.php" class="text-[#7c3aed] hover:-translate-y-0.5 transition-all flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-check"></i> Completed
                </a>
                <a href="genre.php" class="hover:text-[#7c3aed] hover:-translate-y-0.5 transition-all flex items-center gap-1.5">
                    <i class="fa-solid fa-layer-group"></i> Genre
                </a>
            </nav>

            <!-- Search Bar + Theme Toggle + Profil -->
            <div class="flex items-center gap-1.5 sm:gap-3 flex-1 md:flex-initial justify-end">
                <form action="index.php" method="GET" class="relative flex-1 max-w-[190px] sm:w-48 lg:w-64">
                    <input type="text" id="liveSearchInput" name="q" placeholder="Cari judul anime..." autocomplete="off"
                        class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-2xl sm:rounded-full py-2 pl-8 sm:pl-9 pr-3 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-[#7c3aed] focus:ring-2 focus:ring-[#7c3aed]/25 transition-all">
                    <button type="submit" aria-label="Cari" class="absolute left-2.5 sm:left-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-[#8b5cf6] text-xs active:scale-90">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                    <div id="liveSearchResults" class="hidden fixed sm:absolute left-3 right-3 sm:left-0 sm:right-0 mt-2 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl overflow-hidden z-50 max-h-80 overflow-y-auto"></div>
                </form>

                <button id="themeToggleBtn" type="button" aria-label="Ganti Tema" class="w-9 h-9 sm:w-10 sm:h-10 rounded-2xl sm:rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-[#7c3aed] active:scale-90 transition-all flex-shrink-0" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun text-xs sm:text-sm"></i>
                </button>

                <?php if ($navUser && $navBorder): ?>
                    <div class="relative" id="profileMenuWrapper">
                        <button id="profileBtn" type="button" class="flex items-center gap-2 pl-1 pr-2.5 sm:pr-3 py-1 rounded-2xl sm:rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 hover:border-[#7c3aed] active:scale-95 transition-all">
                            <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'sm', $navRank['gradient']); ?>
                            <div class="hidden sm:flex flex-col text-left">
                                <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100 max-w-[95px] truncate leading-tight">
                                    <?= htmlspecialchars($navUser['username']); ?>
                                </span>
                                <span class="text-[9px] font-bold bg-gradient-to-r <?= $navRank['gradient']; ?> bg-clip-text text-transparent leading-tight">
                                    Rank <?= htmlspecialchars($navRank['rank']); ?>
                                </span>
                            </div>
                            <i class="fa-solid fa-chevron-down text-[10px] text-slate-400"></i>
                        </button>

                        <div id="profileDropdown" class="hidden fixed sm:absolute right-3 sm:right-0 mt-3 w-72 max-w-[calc(100vw-1.5rem)] bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl p-4 z-50">
                            <div class="flex items-center gap-3 pb-3.5 border-b border-slate-200 dark:border-slate-800">
                                <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'md', $navRank['gradient']); ?>
                                <div class="overflow-hidden flex-1">
                                    <p class="text-sm font-extrabold text-slate-900 dark:text-white truncate"><?= htmlspecialchars($navUser['username']); ?></p>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 mt-1 rounded-full text-[10px] font-black text-white bg-gradient-to-r <?= $navRank['gradient']; ?>">
                                        <i class="fa-solid <?= $navRank['icon']; ?> text-[9px]"></i> Rank <?= htmlspecialchars($navRank['rank']); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="flex flex-col gap-1 text-xs font-semibold mt-3">
                                <a href="profile.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-slate-700 dark:text-slate-200 hover:bg-[#7c3aed]/10 hover:text-[#8b5cf6] active:scale-[0.98] transition-all">
                                    <i class="fa-solid fa-circle-dot w-4 text-[#8b5cf6]"></i> Profil & Ganti Border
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
                    <a href="login.php" class="btn-ref-purple px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl text-xs font-bold flex items-center gap-1.5 flex-shrink-0">
                        <i class="fa-solid fa-right-to-bracket"></i> <span>Masuk</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick Menu Bar Horizontal Khusus Android / Mobile -->
        <div class="md:hidden flex items-center gap-2 px-3 py-2 bg-slate-100/90 dark:bg-slate-900/95 border-t border-slate-200/80 dark:border-slate-800/80 overflow-x-auto no-scrollbar text-[11px] font-bold">
            <a href="index.php" class="px-3.5 py-1.5 rounded-2xl bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-house text-[#7c3aed]"></i> Beranda
            </a>
            <a href="ongoing.php" class="px-3.5 py-1.5 rounded-2xl bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-bolt text-[#8b5cf6]"></i> Ongoing
            </a>
            <a href="completed.php" class="btn-ref-purple px-3.5 py-1.5 rounded-2xl font-extrabold flex items-center gap-1.5 flex-shrink-0">
                <i class="fa-solid fa-circle-check"></i> Completed
            </a>
            <a href="genre.php" class="px-3.5 py-1.5 rounded-2xl bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-layer-group text-sky-400"></i> Genre
            </a>
        </div>
    </header>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="relative z-10 max-w-7xl mx-auto px-3.5 sm:px-6 lg:px-8 py-5 sm:py-8 flex-grow w-full space-y-6 sm:space-y-8">
        
        <!-- Header Halaman Completed -->
        <div class="page-header-anim flex flex-col sm:flex-row sm:items-center justify-between gap-3.5 pb-4 border-b border-slate-200 dark:border-slate-800">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-2xl bg-[#7c3aed]/15 text-[#8b5cf6] flex items-center justify-center text-base sm:text-lg flex-shrink-0">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div>
                    <h1 class="text-lg sm:text-2xl font-black text-slate-900 dark:text-white">Anime Completed</h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Koleksi anime yang sudah tamat dan siap ditonton maraton.</p>
                </div>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                    Hal <strong class="text-slate-900 dark:text-white"><?= $page; ?></strong><?= $totalPages > 1 ? '/' . $totalPages : ''; ?>
                </span>
                <span class="px-3.5 py-1.5 rounded-2xl bg-[#7c3aed]/15 text-[#a78bfa] border border-[#7c3aed]/35 text-xs font-extrabold">
                    <?= count($completedList); ?> Anime Tamat
                </span>
            </div>
        </div>

        <!-- Grid Anime Completed -->
        <?php if (!empty($completedList)): ?>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3.5 sm:gap-5">
                <?php foreach ($completedList as $idx => $anime): ?>
                    <a href="<?= htmlspecialchars($anime['detail_url']); ?>" style="transition-delay: <?= min($idx * 35, 350); ?>ms;" class="anime-card-anim group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#7c3aed] rounded-2xl overflow-hidden shadow-md hover:shadow-xl hover:shadow-[#7c3aed]/20 transition-all duration-300 flex flex-col">
                        <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                            <!-- Rating Pojok Kiri Atas -->
                            <div class="absolute top-2 left-2 z-20 flex items-center gap-1 px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 shadow-lg">
                                <i class="fa-solid fa-star text-amber-400 text-[10px]"></i>
                                <span class="text-[10px] sm:text-[11px] font-black text-white tracking-tight"><?= htmlspecialchars($anime['rating']); ?></span>
                            </div>

                            <!-- Badge Status Completed -->
                            <span class="absolute top-2 right-2 z-10 px-2 py-0.5 rounded-xl bg-[#7c3aed] text-white text-[9px] sm:text-[10px] font-extrabold shadow">
                                Completed
                            </span>

                            <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">

                            <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                <div class="btn-ref-purple w-11 h-11 sm:w-12 sm:h-12 rounded-full flex items-center justify-center transform scale-90 group-hover:scale-100 transition-transform duration-300">
                                    <i class="fa-solid fa-play ml-0.5"></i>
                                </div>
                            </div>
                        </div>

                        <div class="p-3 sm:p-3.5 flex-grow flex flex-col justify-between">
                            <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-[#8b5cf6] transition-colors">
                                <?= htmlspecialchars($anime['title']); ?>
                            </h3>
                            <div class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                <span><?= htmlspecialchars($anime['type']); ?></span>
                                <span class="text-[#8b5cf6] font-bold">+25 EXP</span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): 
                $startPage = max(1, $page - 2);
                $endPage   = min($totalPages, $page + 2);
            ?>
                <div class="pt-4 flex items-center justify-center gap-2 flex-wrap">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1; ?>" class="px-3.5 py-2.5 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#7c3aed] hover:text-[#8b5cf6] active:scale-95 text-xs font-bold transition-all duration-200 flex items-center gap-1.5">
                            <i class="fa-solid fa-chevron-left text-[10px]"></i> Prev
                        </a>
                    <?php else: ?>
                        <span class="px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800/60 text-slate-400 text-xs font-bold cursor-not-allowed flex items-center gap-1.5">
                            <i class="fa-solid fa-chevron-left text-[10px]"></i> Prev
                        </span>
                    <?php endif; ?>

                    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                        <?php if ($p === $page): ?>
                            <span class="btn-ref-purple w-10 h-10 rounded-xl text-xs font-black flex items-center justify-center">
                                <?= $p; ?>
                            </span>
                        <?php else: ?>
                            <a href="?page=<?= $p; ?>" class="w-10 h-10 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#7c3aed] hover:text-[#8b5cf6] active:scale-95 text-xs font-bold transition-all duration-200 flex items-center justify-center">
                                <?= $p; ?>
                            </a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page + 1; ?>" class="px-3.5 py-2.5 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#7c3aed] hover:text-[#8b5cf6] active:scale-95 text-xs font-bold transition-all duration-200 flex items-center gap-1.5">
                            Next <i class="fa-solid fa-chevron-right text-[10px]"></i>
                        </a>
                    <?php else: ?>
                        <span class="px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800/60 text-slate-400 text-xs font-bold cursor-not-allowed flex items-center gap-1.5">
                            Next <i class="fa-solid fa-chevron-right text-[10px]"></i>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="page-header-anim p-12 text-center bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl">
                <i class="fa-solid fa-box-open text-4xl text-slate-400 mb-3 animate-bounce"></i>
                <p class="text-sm font-bold text-slate-700 dark:text-slate-300">Belum ada data anime Completed yang dimuat dari API.</p>
            </div>
        <?php endif; ?>

    </main>

    <!-- ==================== ANDROID / MOBILE FLOATING PILL BOTTOM NAV ==================== -->
    <nav aria-label="Navigasi Bawah Mobile" class="md:hidden fixed bottom-2.5 inset-x-3 z-40 rounded-2xl bg-white/95 dark:bg-darkBg/95 backdrop-blur-xl border border-slate-200 dark:border-white/10 shadow-2xl" style="margin-bottom: env(safe-area-inset-bottom, 0px);">
        <div class="grid grid-cols-4 h-14 text-[10px] font-bold">
            <a href="index.php" class="flex flex-col items-center justify-center gap-1 text-slate-500 dark:text-slate-400 active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-house text-sm"></i>
                </span>
                <span>Beranda</span>
            </a>
            <a href="ongoing.php" class="flex flex-col items-center justify-center gap-1 text-slate-500 dark:text-slate-400 active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-bolt text-sm"></i>
                </span>
                <span>Ongoing</span>
            </a>
            <a href="completed.php" class="flex flex-col items-center justify-center gap-1 text-[#a78bfa] active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center bg-[#7c3aed]/25">
                    <i class="fa-solid fa-circle-check text-sm"></i>
                </span>
                <span>Completed</span>
            </a>
            <?php if ($navUser): ?>
                <a href="profile.php" class="flex flex-col items-center justify-center gap-1 text-slate-500 dark:text-slate-400 active:scale-95 transition-transform">
                    <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                        <i class="fa-solid fa-user text-sm"></i>
                    </span>
                    <span>Profil</span>
                </a>
            <?php else: ?>
                <a href="login.php" class="flex flex-col items-center justify-center gap-1 text-slate-500 dark:text-slate-400 active:scale-95 transition-transform">
                    <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                        <i class="fa-solid fa-right-to-bracket text-sm"></i>
                    </span>
                    <span>Masuk</span>
                </a>
            <?php endif; ?>
        </div>
    </nav>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const progressBar = document.getElementById('scrollProgressBar');
            window.addEventListener('scroll', () => {
                if (!progressBar) return;
                const docHeight = document.documentElement.scrollHeight - window.innerHeight;
                const scrolled = docHeight > 0 ? (window.scrollY / docHeight) * 100 : 0;
                progressBar.style.width = scrolled + '%';
            }, { passive: true });

            const particleContainer = document.getElementById('ambientParticles');
            if (particleContainer && window.innerWidth >= 768) {
                const colors = ['rgba(124,58,237,0.6)', 'rgba(139,92,246,0.55)', 'rgba(167,139,250,0.5)', 'rgba(251,191,36,0.45)'];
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

            const cards = document.querySelectorAll('.anime-card-anim');
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver((entries, obs) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            entry.target.classList.add('is-visible');
                            obs.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0.05, rootMargin: '0px 0px -20px 0px' });
                cards.forEach(card => observer.observe(card));
            } else {
                cards.forEach(card => card.classList.add('is-visible'));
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

        const searchInput = document.getElementById('liveSearchInput');
        const searchResults = document.getElementById('liveSearchResults');
        if (searchInput && searchResults) {
            let searchTimeout = null;
            searchInput.addEventListener('input', () => {
                clearTimeout(searchTimeout);
                const keyword = searchInput.value.trim();
                if (keyword.length < 2) {
                    searchResults.classList.add('hidden');
                    return;
                }
                searchTimeout = setTimeout(() => {
                    fetch('search_ajax.php?q=' + encodeURIComponent(keyword))
                        .then(res => res.text())
                        .then(html => {
                            searchResults.innerHTML = html;
                            searchResults.classList.remove('hidden');
                        });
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
            themeIcon.className = (htmlEl.classList.contains('dark') ? 'fa-solid fa-sun' : 'fa-solid fa-moon') + ' text-xs sm:text-sm';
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
    </script>
</body>
</html>