<?php
require_once __DIR__ . '/session_config.php';
if (file_exists('funtion.php')) {
    require_once 'funtion.php';
}

// Definisi fungsi untuk mengambil daftar Movie dari API
if (!function_exists('fetchMovieListApi')) {
    function fetchMovieListApi($page = 1) {
        $page = max(1, intval($page));
        $cacheDir = __DIR__ . '/cache_movie';
        if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);

        $cacheFile = $cacheDir . '/page_' . $page . '.json';
        if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 600) {
            $cached = json_decode(file_get_contents($cacheFile), true);
            if (is_array($cached)) return $cached;
        }

        $url = "https://www.sankavollerei.web.id/anime/stream/movie/" . ($page > 1 ? $page : '');

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_USERAGENT      => 'PicterAnime/1.0'
        ]);
        $res  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res !== false && $code === 200) {
            $decoded = json_decode($res, true);
            $data = $decoded['data']['animeList'] ?? $decoded['data'] ?? [];
            if (is_array($data) && !empty($data)) {
                @file_put_contents($cacheFile, json_encode($data));
                return $data;
            }
        }
        return [];
    }
}

$page      = isset($_GET['movie_page']) ? max(1, intval($_GET['movie_page'])) : 1;
$movieList = fetchMovieListApi($page);
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Anime Movie - Picter Anime</title>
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
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-darkBg text-slate-100 min-h-screen selection:bg-primaryNeon selection:text-white">

    <!-- Header Navbar -->
    <header class="sticky top-0 z-50 bg-darkBg/80 backdrop-blur-md border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-20 sm:h-24 w-37 object-contain">
            </div>
            <a href="index.php" class="px-5 py-2.5 bg-slate-800/80 hover:bg-slate-700 text-slate-200 text-sm font-semibold rounded-xl border border-slate-700 flex items-center gap-2 transition-all">
                <i class="fa-solid fa-arrow-left"></i> Beranda
            </a>
        </div>
    </header>

    <!-- Konten Daftar Movie -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="flex items-center justify-between mb-6">
            <h1 class="text-2xl sm:text-3xl font-extrabold text-white flex items-center gap-3">
                <i class="fa-solid fa-film text-primaryNeon"></i> Anime Movie
            </h1>
            
            <!-- Navigasi Halaman -->
            <div class="flex items-center gap-2">
                <?php if ($page > 1): ?>
                    <a href="?movie_page=<?= $page - 1; ?>" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-xs font-bold rounded-xl text-white border border-slate-700 transition-all">
                        <i class="fa-solid fa-chevron-left mr-1"></i> Prev
                    </a>
                <?php endif; ?>
                <span class="px-3 py-2 bg-cardBg border border-slate-800 text-xs font-semibold rounded-xl text-slate-400">
                    Hal <?= $page; ?>
                </span>
                <a href="?movie_page=<?= $page + 1; ?>" class="px-4 py-2 bg-primaryNeon hover:bg-purple-500 text-xs font-bold rounded-xl text-white transition-all">
                    Next <i class="fa-solid fa-chevron-right ml-1"></i>
                </a>
            </div>
        </div>

        <?php if (!empty($movieList)): ?>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                <?php foreach ($movieList as $movie): 
                    $movieSlug   = $movie['animeId'] ?? $movie['slug'] ?? '';
                    $movieTitle  = $movie['title'] ?? 'Tanpa Judul';
                    $moviePoster = $movie['poster'] ?? 'https://placehold.co/300x400/131b2e/ffffff?text=Movie';
                    $movieScore  = $movie['score'] ?? '';
                ?>
                    <a href="detail.php?slug=<?= urlencode($movieSlug); ?>" class="group bg-cardBg border border-slate-800 hover:border-primaryNeon rounded-2xl overflow-hidden transition-all shadow-lg flex flex-col">
                        <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                            <img src="<?= htmlspecialchars($moviePoster); ?>" alt="<?= htmlspecialchars($movieTitle); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                            <span class="absolute top-2.5 left-2.5 px-2.5 py-1 bg-purple-600/90 backdrop-blur-sm text-white text-[10px] font-bold rounded-lg shadow">
                                MOVIE
                            </span>
                            <?php if (!empty($movieScore)): ?>
                                <span class="absolute top-2.5 right-2.5 px-2 py-1 bg-darkBg/85 backdrop-blur-sm text-amber-400 text-[10px] font-bold rounded-lg flex items-center gap-1">
                                    <i class="fa-solid fa-star"></i> <?= htmlspecialchars($movieScore); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="p-3.5 flex-grow flex items-center">
                            <h2 class="text-sm font-bold text-slate-100 group-hover:text-primaryNeon line-clamp-2 transition-colors">
                                <?= htmlspecialchars($movieTitle); ?>
                            </h2>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="bg-cardBg border border-slate-800 rounded-2xl p-10 text-center">
                <i class="fa-solid fa-circle-exclamation text-3xl text-slate-500 mb-3"></i>
                <p class="text-slate-300 font-semibold">Gagal memuat daftar movie atau halaman sudah habis.</p>
                <p class="text-xs text-slate-500 mt-1">Pastikan koneksi internet aktif untuk mengakses API.</p>
            </div>
        <?php endif; ?>
    </main>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

</body>
</html>