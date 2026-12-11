<?php
require_once __DIR__ . '/session_config.php';

// Nonaktifkan exception mysqli agar tidak fatal error saat koneksi gagal
mysqli_report(MYSQLI_REPORT_OFF);

$isLocal = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1', '::1'], true)
        || strpos(__DIR__, 'C:\\') === 0;

if ($isLocal) {
    $host = "localhost";
    $user = "root";
    $pass = "";
    $db   = "db_picteranime";
} else {
    $host = "sql105.infinityfree.com";
    $user = "if0_43616137";
    $pass = "vOsfN926ojgiKJF";
    $db   = "if0_43616137_anime";
}

$conn = @mysqli_connect($host, $user, $pass, $db);
if ($conn) {
    @mysqli_set_charset($conn, "utf8mb4");
}

// ==================== 1. HELPER FUNCTIONS ====================
function slugifyGenre($text) {
    $text = strtolower(trim((string)$text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

function fetchGenreApi($url, $ttl = 600) {
    $cacheDir = __DIR__ . '/cache_api';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/genre_' . md5($url) . '.json';

    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached)) return $cached;
    }

    if (function_exists('curl_init')) {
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
                @file_put_contents($cacheFile, json_encode($decoded));
                return $decoded;
            }
        }
    }

    if (file_exists($cacheFile)) {
        return json_decode(file_get_contents($cacheFile), true) ?? [];
    }
    return [];
}

// Fetch banyak URL berurutan (kompatibel hosting tanpa curl_multi + auto-cache)
function fetchGenreApiMulti(array $urls, $ttl = 600) {
    $results = [];
    foreach ($urls as $key => $url) {
        $results[$key] = fetchGenreApi($url, $ttl);
    }
    ksort($results);
    return $results;
}

// ==================== 2. AMBIL DAFTAR SEMUA GENRE (API + DB LOKAL) ====================
$baseApi   = "https://www.sankavollerei.web.id";
$genreList = [];

$apiGenreRes = fetchGenreApi("{$baseApi}/anime/genre", 3600);
$apiGenres   = $apiGenreRes['data']['genreList'] ?? (is_array($apiGenreRes['data'] ?? null) ? $apiGenreRes['data'] : []);

foreach ($apiGenres as $g) {
    $gSlug = $g['genreId'] ?? $g['slug'] ?? slugifyGenre($g['title'] ?? '');
    $gName = $g['title'] ?? $g['name'] ?? ucfirst($gSlug);
    if ($gSlug !== '') {
        $genreList[$gSlug] = [
            'slug'  => $gSlug,
            'name'  => $gName,
            'db_id' => 0
        ];
    }
}

if ($conn) {
    $allGenresQ = @mysqli_query($conn, "SELECT * FROM genres ORDER BY nama_genre ASC");
    while ($allGenresQ && $rowG = mysqli_fetch_assoc($allGenresQ)) {
        $gSlug = slugifyGenre($rowG['nama_genre']);
        if ($gSlug !== '') {
            if (!isset($genreList[$gSlug])) {
                $genreList[$gSlug] = [
                    'slug'  => $gSlug,
                    'name'  => $rowG['nama_genre'],
                    'db_id' => intval($rowG['id'])
                ];
            } else {
                $genreList[$gSlug]['db_id'] = intval($rowG['id']);
            }
        }
    }
}

// ==================== 3. TENTUKAN GENRE AKTIF & HALAMAN ====================
$genre_id   = isset($_GET['id']) ? intval($_GET['id']) : 0;
$activeSlug = slugifyGenre($_GET['slug'] ?? '');
$page       = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;

$current_genre = null;
if ($conn && $genre_id > 0) {
    $genre_q = @mysqli_query($conn, "SELECT * FROM genres WHERE id = $genre_id LIMIT 1");
    if ($genre_q && mysqli_num_rows($genre_q) > 0) {
        $current_genre = mysqli_fetch_assoc($genre_q);
        if ($activeSlug === '') {
            $activeSlug = slugifyGenre($current_genre['nama_genre']);
        }
    }
}

if ($activeSlug === '') {
    $firstKey = !empty($genreList) ? (string)key($genreList) : 'action';
    $activeSlug = isset($genreList['action']) ? 'action' : ($firstKey !== '' ? $firstKey : 'action');
}

$activeTitle = $genreList[$activeSlug]['name'] ?? ($current_genre['nama_genre'] ?? ucwords(str_replace('-', ' ', $activeSlug)));
$activeDbId  = $genreList[$activeSlug]['db_id'] ?? $genre_id;

// ==================== 4. AMBIL PULUHAN ANIME (4 HALAMAN API + CACHE) ====================
$anime_list = [];
$seenSlugs  = [];

// A. Dari Database Lokal (khusus halaman 1)
if ($conn && $activeDbId > 0 && $page === 1) {
    $query = @mysqli_query($conn, "SELECT a.* FROM anime_list a 
                                   JOIN anime_genres ag ON a.id = ag.anime_id 
                                   WHERE ag.genre_id = $activeDbId");
    if ($query) {
        while ($row = mysqli_fetch_assoc($query)) {
            $anime_list[] = [
                'url'       => 'detail.php?id=' . intval($row['id']),
                'title'     => $row['title'] ?? 'Tanpa Judul',
                'image_url' => $row['image_url'] ?? '',
                'badge'     => !empty($row['score']) ? '★ ' . $row['score'] : 'Lokal',
                'sub'       => $row['type'] ?? 'TV'
            ];
        }
    }
}

// B. Dari API: Ambil 4 halaman (misal page=1 mengambil hal 1, 2, 3, 4 dari API -> hingga 60 anime)
$pagesPerBatch = 4;
$apiStartPage  = ($page - 1) * $pagesPerBatch + 1;
$batchUrls     = [];

for ($i = 0; $i < $pagesPerBatch; $i++) {
    $targetApiPage = $apiStartPage + $i;
    $batchUrls[$i] = "{$baseApi}/anime/genre/" . rawurlencode($activeSlug) . "?page=" . $targetApiPage;
}

$batchResponses  = fetchGenreApiMulti($batchUrls, 600);
$lastBatchCount  = 0;

foreach ($batchResponses as $idx => $resBatch) {
    $items = $resBatch['data']['animeList'] ?? (is_array($resBatch['data'] ?? null) ? $resBatch['data'] : []);
    if (!is_array($items)) $items = [];
    if ($idx === $pagesPerBatch - 1) {
        $lastBatchCount = count($items);
    }

    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $slug = $item['animeId'] ?? '';
        if ($slug === '' || isset($seenSlugs[$slug])) continue;
        $seenSlugs[$slug] = true;

        $anime_list[] = [
            'url'       => 'detail.php?slug=' . urlencode($slug),
            'title'     => $item['title'] ?? 'Tanpa Judul',
            'image_url' => $item['poster'] ?? 'https://placehold.co/300x420/131b2e/7c3aed?text=PicterAnime',
            'badge'     => !empty($item['score']) ? '★ ' . $item['score'] : 'Sub Indo',
            'sub'       => !empty($item['episodes']) ? $item['episodes'] . ' Ep' : ($item['season'] ?? 'Stream')
        ];
    }
}

$hasPrevPage = ($page > 1);
$hasNextPage = ($lastBatchCount > 0);
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <title>Genre: <?= htmlspecialchars($activeTitle); ?> - Picter Anime</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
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
        @keyframes chipPop {
            0% { opacity: 0; transform: scale(0.9); }
            100% { opacity: 1; transform: scale(1); }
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
        .section-slide-anim { animation: headerSlideIn 0.65s cubic-bezier(0.22, 1, 0.36, 1) both; }
        .genre-chip-item:not(.hidden) { animation: chipPop 0.25s cubic-bezier(0.22, 1, 0.36, 1) both; }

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

        .bg-orb-1 { animation: orbDrift1 15s ease-in-out infinite; }
        .bg-orb-2 { animation: orbDrift2 19s ease-in-out infinite; }
        .spark-dot { position: absolute; border-radius: 9999px; pointer-events: none; animation: sparkFloat linear infinite; }

        @media (max-width: 767px) {
            header {
                padding-top: env(safe-area-inset-top, 0px);
                background: rgba(11, 15, 25, 0.94) !important;
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
            }
            header > div:first-child { height: 58px !important; }
            main { padding-top: 16px !important; gap: 20px !important; }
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
<body class="bg-[#0b0f19] text-slate-100 min-h-screen flex flex-col justify-between relative">

    <!-- ==================== TOP SCROLL PROGRESS BAR ==================== -->
    <div id="scrollProgressBar" aria-hidden="true"></div>

    <!-- ==================== AMBIENT BACKGROUND ORBS & SPARKS ==================== -->
    <div id="ambientParticles" class="fixed inset-0 pointer-events-none overflow-hidden z-0" aria-hidden="true">
        <div class="bg-orb-1 absolute -top-32 -left-32 w-96 h-96 rounded-full bg-[#7c3aed]/15 blur-3xl"></div>
        <div class="bg-orb-2 absolute bottom-0 -right-32 w-[28rem] h-[28rem] rounded-full bg-[#8b5cf6]/15 blur-3xl"></div>
    </div>

    <!-- Header Navbar -->
    <header class="sticky top-0 z-50 bg-[#0b0f19]/90 backdrop-blur-md border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-3.5 sm:px-4 h-16 sm:h-20 flex items-center justify-between gap-2">
            <a href="index.php" class="flex items-center gap-2.5 flex-shrink-0 group active:scale-95 transition-transform">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-12 sm:h-24 w-auto object-contain transition-transform duration-300 group-hover:scale-105 group-hover:drop-shadow-[0_0_12px_rgba(124,58,237,0.55)]" onerror="this.style.display='none'">
            </a>
            <a href="index.php" class="px-3.5 sm:px-4 py-2 bg-slate-800 hover:bg-slate-700 active:scale-95 text-slate-200 text-xs font-semibold rounded-xl border border-slate-700 hover:border-[#7c3aed] flex items-center gap-2 transition-all flex-shrink-0">
                <i class="fa-solid fa-arrow-left"></i> <span>Kembali</span>
            </a>
        </div>

        <!-- Bar Genre Cepat Horizontal untuk Android / Mobile -->
        <?php if (!empty($genreList)): ?>
        <div class="md:hidden flex items-center gap-2 px-3 py-2 bg-slate-900/95 border-t border-slate-800/80 overflow-x-auto no-scrollbar">
            <?php foreach ($genreList as $gItem): 
                $isCurrent = ($gItem['slug'] === $activeSlug);
            ?>
                <a href="genre.php?slug=<?= urlencode($gItem['slug']); ?>&page=1"
                   class="px-3.5 py-1.5 rounded-2xl text-[11px] font-bold flex-shrink-0 <?= $isCurrent ? 'btn-ref-purple font-extrabold' : 'bg-[#131b2e] text-slate-300 border border-slate-800 active:scale-95 transition-transform'; ?>">
                    <?= htmlspecialchars($gItem['name']); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </header>

    <!-- Konten Daftar Anime Berdasarkan Genre -->
    <main class="relative z-10 max-w-7xl mx-auto px-3.5 sm:px-4 py-5 sm:py-10 w-full flex-grow space-y-6 sm:space-y-8">

        <!-- Pilihan Genre (Panel Lengkap + Filter Cepat) -->
        <?php if (!empty($genreList)): ?>
        <div class="section-slide-anim bg-[#131b2e] border border-slate-800 rounded-2xl p-4 sm:p-5 space-y-3">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">
                    <i class="fa-solid fa-tags text-[#8b5cf6] mr-1.5"></i> Pilih Genre
                </p>
                <div class="relative w-full sm:w-56">
                    <input type="text" id="genreFilterInput" placeholder="Saring nama genre..." autocomplete="off"
                        class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl py-2 pl-8 pr-3 text-xs text-slate-200 focus:outline-none focus:border-[#7c3aed] focus:ring-2 focus:ring-[#7c3aed]/25 transition-all">
                    <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-500 text-[11px]"></i>
                </div>
            </div>
            <div id="genreChipContainer" class="flex flex-wrap gap-2 max-h-36 overflow-y-auto pr-1">
                <?php foreach ($genreList as $gItem): 
                    $isCurrent = ($gItem['slug'] === $activeSlug);
                ?>
                    <a href="genre.php?slug=<?= urlencode($gItem['slug']); ?>&page=1"
                       data-genre-label="<?= htmlspecialchars(strtolower($gItem['name'])); ?>"
                       class="genre-chip-item px-3.5 py-2 rounded-2xl text-xs font-bold <?= $isCurrent ? 'btn-ref-purple font-extrabold' : 'bg-[#0b0f19] text-slate-300 border border-slate-800 hover:border-[#7c3aed] hover:text-[#a78bfa] active:scale-95 transition-all'; ?>">
                        <?= htmlspecialchars($gItem['name']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Judul Kategori -->
        <div class="section-slide-anim flex items-center justify-between flex-wrap gap-3">
            <div>
                <span class="px-3 py-1 bg-[#7c3aed]/15 border border-[#7c3aed]/30 text-[#a78bfa] rounded-full text-[11px] font-bold uppercase tracking-wider">Kategori Genre</span>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-white mt-2"><?= htmlspecialchars($activeTitle); ?></h1>
            </div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-400">
                <span class="px-3 py-1.5 rounded-xl bg-[#131b2e] border border-slate-800">
                    Menampilkan <strong class="text-white"><?= count($anime_list); ?></strong> anime • Halaman <strong class="text-[#a78bfa]"><?= $page; ?></strong>
                </span>
            </div>
        </div>

        <!-- Grid Daftar Anime -->
        <?php if (empty($anime_list)): ?>
            <div class="section-slide-anim bg-[#131b2e] border border-slate-800 rounded-2xl p-10 sm:p-12 text-center text-slate-400">
                <i class="fa-solid fa-film text-4xl mb-3 text-slate-600 animate-bounce"></i>
                <p class="text-sm font-semibold">Belum ada anime dengan genre <span class="text-white"><?= htmlspecialchars($activeTitle); ?></span>.</p>
                <a href="genre.php?slug=action&page=1" class="btn-ref-purple inline-block mt-4 px-5 py-2.5 text-xs font-extrabold rounded-xl">
                    Lihat Genre Action
                </a>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3.5 sm:gap-6">
                <?php foreach ($anime_list as $idx => $anime): ?>
                    <a href="<?= htmlspecialchars($anime['url']); ?>" style="transition-delay: <?= min($idx * 35, 350); ?>ms;" class="anime-card-anim bg-[#131b2e] border border-slate-800 rounded-2xl overflow-hidden hover:border-[#7c3aed] transition-all duration-300 group flex flex-col shadow-lg hover:shadow-xl hover:shadow-[#7c3aed]/20">
                        <div class="aspect-[3/4] overflow-hidden relative bg-slate-900">
                            <span class="absolute top-2 left-2 z-10 px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/10 text-[9px] sm:text-[10px] font-extrabold text-amber-400">
                                <?= htmlspecialchars($anime['badge']); ?>
                            </span>
                            <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                        </div>
                        <div class="p-3 sm:p-4 flex flex-col flex-grow justify-between">
                            <h3 class="font-bold text-white text-xs sm:text-sm line-clamp-2 group-hover:text-[#a78bfa] transition-colors"><?= htmlspecialchars($anime['title']); ?></h3>
                            <div class="flex items-center justify-between text-[10px] sm:text-[11px] text-slate-400 mt-2.5 pt-2 border-t border-slate-800/80">
                                <span><?= htmlspecialchars($anime['sub']); ?></span>
                                <span class="text-[#a78bfa] font-semibold">Tonton &rarr;</span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($hasPrevPage || $hasNextPage): ?>
                <div class="pt-3 flex items-center justify-center gap-2.5 sm:gap-3 flex-wrap">
                    <?php if ($hasPrevPage): ?>
                        <a href="genre.php?slug=<?= urlencode($activeSlug); ?>&page=<?= $page - 1; ?>" class="px-4 sm:px-5 py-2.5 rounded-xl bg-[#131b2e] border border-slate-800 hover:border-[#7c3aed] active:scale-95 text-xs font-bold text-slate-200 transition-all">
                            &larr; Sebelumnya
                        </a>
                    <?php endif; ?>

                    <span class="btn-ref-purple px-4 py-2.5 rounded-xl text-xs font-extrabold">
                        Halaman <?= $page; ?>
                    </span>

                    <?php if ($hasNextPage): ?>
                        <a href="genre.php?slug=<?= urlencode($activeSlug); ?>&page=<?= $page + 1; ?>" class="px-4 sm:px-5 py-2.5 rounded-xl bg-[#131b2e] border border-slate-800 hover:border-[#7c3aed] active:scale-95 text-xs font-bold text-slate-200 transition-all">
                            Berikutnya &rarr;
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <!-- ==================== ANDROID / MOBILE FLOATING PILL BOTTOM NAV ==================== -->
    <nav aria-label="Navigasi Bawah Mobile" class="md:hidden fixed bottom-2.5 inset-x-3 z-40 rounded-2xl bg-[#0b0f19]/95 backdrop-blur-xl border border-white/10 shadow-2xl" style="margin-bottom: env(safe-area-inset-bottom, 0px);">
        <div class="grid grid-cols-4 h-14 text-[10px] font-bold">
            <a href="index.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center">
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
            <a href="completed.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-circle-check text-sm"></i>
                </span>
                <span>Completed</span>
            </a>
            <a href="profile.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-user text-sm"></i>
                </span>
                <span>Profil</span>
            </a>
        </div>
    </nav>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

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

        const genreFilterInput = document.getElementById('genreFilterInput');
        const genreChips       = document.querySelectorAll('.genre-chip-item');

        if (genreFilterInput && genreChips.length > 0) {
            genreFilterInput.addEventListener('input', () => {
                const q = genreFilterInput.value.trim().toLowerCase();
                genreChips.forEach(chip => {
                    const label = chip.getAttribute('data-genre-label') || '';
                    chip.classList.toggle('hidden', q !== '' && !label.includes(q));
                });
            });
        }
    </script>
</body>
</html>