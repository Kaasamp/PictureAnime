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
    return ['label' => htmlspecialchars($rawStatus), 'class' => 'bg-amber-500/90 text-white border-amber-400/40'];
}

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
    $qNav = mysqli_query($conn, "SELECT * FROM users WHERE id = '" . intval($sessId) . "' LIMIT 1");
    if ($qNav && mysqli_num_rows($qNav) > 0) $navUser = mysqli_fetch_assoc($qNav);
} elseif (!empty($sessUser)) {
    $safeUser = mysqli_real_escape_string($conn, $sessUser);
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

// ==================== 3. DETEKSI PENCARIAN & AMBIL DATA API ====================
$baseApi           = 'https://www.sankavollerei.web.id';
$searchKeyword     = trim($_GET['q'] ?? '');
$isSearching       = ($searchKeyword !== '');
$searchResultsList = [];
$apiAnimeList      = [];
$completedApiList  = [];
$apiPage           = isset($_GET['api_page']) ? max(1, (int)$_GET['api_page']) : 1;
$totalApiPage      = 1;

if ($isSearching) {
    // Endpoint: GET /anime/search/:keyword
    $resSearch     = fetchAnimeApiCached("{$baseApi}/anime/search/" . rawurlencode($searchKeyword), 300);
    $rawSearchList = $resSearch['data']['animeList'] ?? (is_array($resSearch['data'] ?? null) ? $resSearch['data'] : []);

    foreach ($rawSearchList as $item) {
        $slug = $item['animeId'] ?? '';
        if ($slug === '') continue;

        $searchResultsList[] = [
            'id'         => $slug,
            'title'      => $item['title'] ?? 'Tanpa Judul',
            'image_url'  => $item['poster'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime',
            'status'     => $item['status'] ?? 'Sub Indo',
            'type'       => !empty($item['score']) ? '★ ' . $item['score'] : (!empty($item['episodes']) ? 'Ep ' . $item['episodes'] : 'TV'),
            'detail_url' => 'detail.php?slug=' . urlencode($slug),
        ];
    }
} else {
    // 1. Ongoing Anime langsung per halaman dari API
    $resOngoing    = fetchAnimeApiCached("{$baseApi}/anime/ongoing-anime?page=" . $apiPage, 600);
    $apiOngoingRaw = $resOngoing['data']['animeList'] ?? [];
    $pagination    = $resOngoing['pagination'] ?? $resOngoing['data']['pagination'] ?? [];
    $totalApiPage  = max(1, (int)($pagination['totalPages'] ?? $pagination['lastPage'] ?? ($apiPage + (!empty($apiOngoingRaw) ? 1 : 0))));

    // Fallback ke /anime/home jika /ongoing-anime kosong
    $homeData = fetchAnimeApiCached("{$baseApi}/anime/home", 600);
    if (empty($apiOngoingRaw)) {
        $apiOngoingRaw = $homeData['data']['ongoing']['animeList'] ?? [];
        $totalApiPage  = 1;
    }

    foreach ($apiOngoingRaw as $item) {
        $slug = $item['animeId'] ?? '';
        if ($slug === '') continue;

        $apiAnimeList[] = [
            'id'           => $slug,
            'title'        => $item['title'] ?? 'Tanpa Judul',
            'image_url'    => $item['poster'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime',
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
        $slug = $item['animeId'] ?? '';
        if ($slug === '') continue;

        $completedApiList[] = [
            'id'         => $slug,
            'title'      => $item['title'] ?? 'Tanpa Judul',
            'image_url'  => $item['poster'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime',
            'status'     => 'Completed',
            'type'       => !empty($item['score']) ? '★ ' . $item['score'] : (!empty($item['episodes']) ? $item['episodes'] . ' Ep' : 'Tamat'),
            'detail_url' => 'detail.php?slug=' . urlencode($slug),
        ];
    }
}

$baseQuery = [
    'api_page' => $apiPage > 1 ? $apiPage : null,
];

// Genre & Riwayat Tontonan User
$genres       = tableExists($conn, 'genres') ? getAllGenres() : [];
$watchHistory = ($navUser && tableExists($conn, 'watch_history')) ? getWatchHistory($conn, $navUser['id'], 4) : [];

// Hero Banner dari API
$featuredAnime = $apiAnimeList[0] ?? $completedApiList[0] ?? null;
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
        body { font-family: 'Inter', sans-serif; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300">

    <!-- ==================== NAVBAR ==================== -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-4 sm:gap-6">
            
            <!-- Brand Logo -->
            <a href="index.php" class="flex items-center gap-3 flex-shrink-0">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-9 sm:h-8">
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
                <a href="genre.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-layer-group"></i> Genre
                </a>
            </nav>

            <!-- Search Bar + Theme + Profil -->
            <div class="flex items-center gap-2.5 sm:gap-3">
                <form action="index.php" method="GET" class="relative w-40 sm:w-52 lg:w-64">
                    <input type="text" id="liveSearchInput" name="q" value="<?= htmlspecialchars($searchKeyword); ?>"
                        placeholder="Cari judul anime..." autocomplete="off"
                        class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-full py-2 pl-9 pr-8 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-primaryNeon transition-all">
                    <button type="submit" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primaryNeon text-xs">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                    <?php if ($isSearching): ?>
                        <a href="index.php" title="Reset Pencarian" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-400 text-xs">
                            <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                    <div id="liveSearchResults" class="hidden absolute left-0 right-0 mt-2 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl overflow-hidden z-50 max-h-80 overflow-y-auto"></div>
                </form>

                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all flex-shrink-0" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>

                <?php if ($navUser && $navBorder): ?>
                    <div class="relative" id="profileMenuWrapper">
                        <button id="profileBtn" type="button" class="flex items-center gap-2.5 pl-1.5 pr-3 py-1 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 hover:border-primaryNeon transition-all">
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
                                    <div class="h-full rounded-full bg-gradient-to-r <?= $navRank['gradient']; ?>" style="width: <?= $navRank['percent']; ?>%;"></div>
                                </div>
                            </div>

                            <div class="flex flex-col gap-1 text-xs font-semibold">
                                <a href="profile.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-700 dark:text-slate-200 hover:bg-primaryNeon/10 hover:text-primaryNeon transition-all">
                                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-circle-dot w-4 text-primaryNeon"></i> Profil & Ganti Border</span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-primaryNeon/15 text-primaryNeon">Edit</span>
                                </a>
                                <a href="favorites.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-pink-500 hover:bg-pink-500/10 transition-all">
                                    <i class="fa-solid fa-heart w-4"></i> Anime Favorit
                                </a>
                                <?php if (strtolower($navUser['role'] ?? '') === 'admin'): ?>
                                    <a href="admin/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-amber-500 hover:bg-amber-500/10 transition-all">
                                        <i class="fa-solid fa-shield-halved w-4"></i> Dashboard Admin
                                    </a>
                                <?php endif; ?>
                                <a href="logout.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-red-500 hover:bg-red-500/10 transition-all">
                                    <i class="fa-solid fa-right-from-bracket w-4"></i> Keluar Akun
                                </a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white text-xs font-bold shadow-lg shadow-primaryNeon/25 transition-all flex items-center gap-2">
                        <i class="fa-solid fa-right-to-bracket"></i> Masuk
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex-grow w-full space-y-10">

        <?php if ($isSearching): ?>
            <!-- ==================== HASIL PENCARIAN ANIME (API /anime/search/:keyword) ==================== -->
            <section id="hasil-pencarian">
                <div class="flex items-center justify-between gap-3 mb-6 flex-wrap">
                    <h1 class="text-lg sm:text-2xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-accentNeon/15 text-accentNeon flex items-center justify-center">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </span>
                        Hasil Pencarian: "<?= htmlspecialchars($searchKeyword); ?>"
                    </h1>
                    <a href="index.php" class="px-4 py-2 rounded-xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon text-xs font-bold text-slate-700 dark:text-slate-200 transition-all flex items-center gap-1.5">
                        <i class="fa-solid fa-arrow-left text-[10px]"></i> Kembali ke Beranda
                    </a>
                </div>

                <?php if (!empty($searchResultsList)): ?>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                        <?php foreach ($searchResultsList as $item): 
                            $sBadge = getAnimeStatusBadge($item['status']);
                        ?>
                            <a href="<?= htmlspecialchars($item['detail_url']); ?>" class="group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon rounded-2xl overflow-hidden shadow-md hover:shadow-xl hover:shadow-primaryNeon/15 hover:-translate-y-1 transition-all duration-300 flex flex-col">
                                <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                    <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap">
                                        <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                            <?= $sBadge['label']; ?>
                                        </span>
                                        <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
                                            <?= htmlspecialchars($item['type']); ?>
                                        </span>
                                    </div>

                                    <img src="<?= htmlspecialchars($item['image_url']); ?>" alt="<?= htmlspecialchars($item['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">

                                    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                        <div class="w-12 h-12 rounded-full bg-primaryNeon text-white flex items-center justify-center shadow-lg shadow-primaryNeon/50">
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
                    <div class="p-14 text-center bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl">
                        <i class="fa-solid fa-face-sad-tear text-4xl text-slate-400 mb-3"></i>
                        <p class="text-sm font-bold text-slate-700 dark:text-slate-200">Anime dengan kata kunci "<?= htmlspecialchars($searchKeyword); ?>" tidak ditemukan.</p>
                        <p class="text-xs text-slate-500 mt-1 mb-5">Coba gunakan judul Jepang atau kata kunci yang lebih singkat (contoh: <i>boruto</i>, <i>naruto</i>, <i>one piece</i>).</p>
                        <a href="index.php" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon text-white text-xs font-bold">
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
            <section class="relative rounded-3xl overflow-hidden border border-slate-200 dark:border-slate-800 shadow-2xl bg-slate-900">
                <img src="<?= htmlspecialchars($heroImg); ?>" alt="" aria-hidden="true" class="absolute inset-0 w-full h-full object-cover opacity-35 scale-110 blur-2xl pointer-events-none">
                <div class="absolute inset-0 bg-gradient-to-r from-darkBg/95 via-darkBg/80 to-darkBg/60"></div>
                <div class="absolute inset-0 bg-gradient-to-t from-darkBg via-transparent to-darkBg/40"></div>

                <div class="relative z-10 p-6 sm:p-10 flex flex-col-reverse md:flex-row items-center justify-between gap-6 md:gap-10">
                    <div class="flex-1 text-center md:text-left">
                        <div class="inline-flex items-center gap-2 mb-3 flex-wrap justify-center md:justify-start">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider bg-primaryNeon/20 text-primaryNeon border border-primaryNeon/40">
                                <i class="fa-solid fa-sparkles"></i> Rekomendasi Utama
                            </span>
                        </div>

                        <h1 class="text-2xl sm:text-4xl font-black text-white leading-tight">
                            <?= htmlspecialchars($featuredAnime['title'] ?? 'Judul Anime'); ?>
                        </h1>

                        <p class="text-xs sm:text-sm text-slate-300 mt-3 line-clamp-3 leading-relaxed max-w-2xl mx-auto md:mx-0">
                            <?= htmlspecialchars(limitText($featuredAnime['synopsis'] ?? 'Nikmati streaming anime subtitle Indonesia kualitas HD hanya di PicterAnime.', 200)); ?>
                        </p>

                        <div class="mt-6 flex flex-wrap items-center justify-center md:justify-start gap-3">
                            <a href="<?= htmlspecialchars($heroUrl); ?>" class="px-6 py-3 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white text-xs font-extrabold shadow-lg shadow-primaryNeon/30 flex items-center gap-2 transition-all">
                                <i class="fa-solid fa-play"></i> Tonton Sekarang
                            </a>
                        </div>
                    </div>

                    <a href="<?= htmlspecialchars($heroUrl); ?>" class="group relative w-44 sm:w-52 md:w-56 aspect-[3/4] rounded-2xl overflow-hidden border-2 border-white/15 shadow-2xl flex-shrink-0 bg-slate-950">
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
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-accentNeon/15 text-accentNeon flex items-center justify-center">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </span>
                        Lanjutkan Menonton
                    </h2>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <?php foreach ($watchHistory as $hist): ?>
                        <a href="detail.php?id=<?= intval($hist['anime_id']); ?>" class="group flex items-center gap-3.5 p-3 rounded-2xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon hover:shadow-xl hover:shadow-primaryNeon/15 hover:-translate-y-1 transition-all duration-300 shadow-sm">
                            <div class="relative w-16 h-20 rounded-xl overflow-hidden flex-shrink-0 bg-slate-800">
                                <img src="<?= htmlspecialchars($hist['image_url'] ?? ''); ?>" alt="" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-300">
                                <div class="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                    <span class="w-8 h-8 rounded-full bg-primaryNeon text-white flex items-center justify-center text-xs shadow-md">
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

            <!-- FILTER GENRE -->
            <?php if (!empty($genres)): ?>
            <section>
                <div class="flex items-center gap-2.5 overflow-x-auto no-scrollbar py-1">
                    <a href="index.php" class="px-4 py-2 rounded-full bg-primaryNeon text-white text-xs font-bold flex-shrink-0 shadow-md shadow-primaryNeon/25 hover:bg-accentNeon hover:shadow-lg hover:shadow-accentNeon/30 hover:-translate-y-0.5 transition-all duration-200">
                        Semua Anime
                    </a>
                    <?php foreach ($genres as $g): ?>
                        <a href="genre.php?id=<?= intval($g['id']); ?>" class="px-4 py-2 rounded-full bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon hover:bg-primaryNeon/10 dark:hover:bg-primaryNeon/15 text-slate-700 dark:text-slate-300 hover:text-primaryNeon hover:shadow-md hover:shadow-primaryNeon/15 hover:-translate-y-0.5 text-xs font-bold flex-shrink-0 transition-all duration-200">
                            <?= htmlspecialchars($g['nama_genre']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- ==================== DAFTAR ANIME ONGOING (API LIVE + PAGINATION) ==================== -->
            <?php if (!empty($apiAnimeList)): ?>
            <section id="anime-api">
                <div class="flex items-center justify-between gap-3 mb-6 flex-wrap">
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
                        <span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            Live Stream
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                    <?php foreach ($apiAnimeList as $apiItem): 
                        $sBadge = getAnimeStatusBadge($apiItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($apiItem['detail_url']); ?>" class="group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon rounded-2xl overflow-hidden shadow-md hover:shadow-xl hover:shadow-primaryNeon/15 hover:-translate-y-1 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
                                        <?= htmlspecialchars($apiItem['type']); ?>
                                    </span>
                                </div>

                                <img src="<?= htmlspecialchars($apiItem['image_url']); ?>" alt="<?= htmlspecialchars($apiItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">

                                <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                    <div class="w-12 h-12 rounded-full bg-primaryNeon text-white flex items-center justify-center shadow-lg shadow-primaryNeon/50">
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
                    <div class="mt-7 flex items-center justify-center gap-2 flex-wrap">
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
                                <span class="w-9 h-9 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon text-white text-xs font-black shadow-md shadow-primaryNeon/30 flex items-center justify-center">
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
                <div class="flex items-center justify-between gap-3 mb-6 flex-wrap">
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-accentNeon/15 text-accentNeon flex items-center justify-center">
                            <i class="fa-solid fa-circle-check"></i>
                        </span>
                        Anime Tamat Terbaru
                    </h2>
                    <a href="completed.php" class="text-xs font-bold text-primaryNeon hover:underline flex items-center gap-1">
                        Lihat Semua <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    </a>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                    <?php foreach ($completedApiList as $compItem): 
                        $sBadge = getAnimeStatusBadge($compItem['status']);
                    ?>
                        <a href="<?= htmlspecialchars($compItem['detail_url']); ?>" class="group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-accentNeon rounded-2xl overflow-hidden shadow-md hover:shadow-xl hover:shadow-accentNeon/15 hover:-translate-y-1 transition-all duration-300 flex flex-col">
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                <div class="absolute top-2.5 left-2.5 right-2.5 z-20 flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2 py-1 rounded-xl backdrop-blur-md border text-[10px] font-extrabold shadow-lg <?= $sBadge['class']; ?>">
                                        <?= $sBadge['label']; ?>
                                    </span>
                                    <span class="px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 text-[10px] font-black text-amber-400 shadow-lg">
                                        <?= htmlspecialchars($compItem['type']); ?>
                                    </span>
                                </div>

                                <img src="<?= htmlspecialchars($compItem['image_url']); ?>" alt="<?= htmlspecialchars($compItem['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">

                                <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                    <div class="w-12 h-12 rounded-full bg-accentNeon text-white flex items-center justify-center shadow-lg shadow-accentNeon/50">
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
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span> Komunitas Aktif
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-1.5">
                    <a href="chat.php" title="Buka Halaman Penuh" class="w-7 h-7 rounded-lg hover:bg-white/10 text-slate-500 dark:text-slate-300 flex items-center justify-center text-xs transition-colors">
                        <i class="fa-solid fa-up-right-and-down-left-from-center"></i>
                    </a>
                    <button id="closeChatBtn" type="button" title="Tutup Chat" class="w-7 h-7 rounded-lg hover:bg-rose-500/15 hover:text-rose-400 text-slate-500 dark:text-slate-300 flex items-center justify-center text-xs transition-colors">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <div id="widgetChatBox" class="flex-1 overflow-y-auto p-3.5 space-y-3">
                <p id="widgetChatEmpty" class="text-center text-[11px] text-slate-400 py-8">Memuat obrolan...</p>
            </div>

            <?php if ($navUser): ?>
                <form id="widgetChatForm" class="p-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/70 flex items-center gap-2">
                    <input type="text" id="widgetChatInput" maxlength="500" placeholder="Ketik pesan..." autocomplete="off" required
                        class="flex-1 bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:border-primaryNeon">
                    <button type="submit" class="w-9 h-9 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white flex items-center justify-center text-xs shadow-md shadow-primaryNeon/25 flex-shrink-0 transition-all">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </form>
            <?php else: ?>
                <div class="p-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/70 text-center text-[11px] text-slate-500 dark:text-slate-400">
                    <a href="login.php" class="text-primaryNeon font-extrabold underline">Masuk</a> untuk mengirim pesan.
                </div>
            <?php endif; ?>
        </div>

        <button id="toggleChatBtn" type="button" class="h-12 px-4 rounded-full bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white text-xs font-extrabold shadow-xl shadow-primaryNeon/35 flex items-center gap-2 transition-all hover:scale-105">
            <i class="fa-solid fa-comments text-sm"></i>
            <span>Chat Global</span>
        </button>
    </div>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

    <script>
        // 1. Toggle Dropdown Profil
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

        // 2. Live Search AJAX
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

        // 3. Toggle Dark / Light Mode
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
        });

        // 4. Widget Chat Global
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
            row.className = 'flex items-start gap-2.5';
            row.innerHTML = `
                <div class="flex-shrink-0 scale-90 origin-top-left">${msg.avatar_html}</div>
                <div class="flex-1 min-w-0 bg-slate-100 dark:bg-slate-900/80 border border-slate-200/70 dark:border-slate-800 rounded-2xl px-3 py-2">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-[11px] font-extrabold text-slate-900 dark:text-white truncate">${escapeHtml(msg.username)}</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[8px] font-black text-white bg-gradient-to-r ${msg.rank_badge}">Rank ${escapeHtml(msg.rank)}</span>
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
    </script>
</body>
</html>