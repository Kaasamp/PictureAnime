<?php
session_start();
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";
$conn = mysqli_connect($host, $user, $pass, $db);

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

    if (file_exists($cacheFile)) {
        return json_decode(file_get_contents($cacheFile), true) ?? [];
    }
    return [];
}

// Fetch banyak URL sekaligus secara paralel (cepat + auto-cache)
function fetchGenreApiMulti(array $urls, $ttl = 600) {
    $cacheDir = __DIR__ . '/cache_api';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }

    $results = [];
    $mh      = curl_multi_init();
    $handles = [];

    foreach ($urls as $key => $url) {
        $cacheFile = $cacheDir . '/genre_' . md5($url) . '.json';
        if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
            $cached = json_decode(file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                $results[$key] = $cached;
                continue;
            }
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
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = ['ch' => $ch, 'cache' => $cacheFile];
    }

    if (!empty($handles)) {
        do {
            $status = curl_multi_exec($mh, $active);
            if ($active) {
                curl_multi_select($mh, 0.5);
            }
        } while ($active && $status === CURLM_OK);

        foreach ($handles as $key => $info) {
            $res  = curl_multi_getcontent($info['ch']);
            $code = curl_getinfo($info['ch'], CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $info['ch']);
            curl_close($info['ch']);

            if ($res !== false && $code === 200) {
                $decoded = json_decode($res, true);
                if (is_array($decoded)) {
                    @file_put_contents($info['cache'], json_encode($decoded));
                    $results[$key] = $decoded;
                    continue;
                }
            }
            $results[$key] = file_exists($info['cache']) ? (json_decode(file_get_contents($info['cache']), true) ?? []) : [];
        }
    }

    curl_multi_close($mh);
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
    $activeSlug = isset($genreList['action']) ? 'action' : (!empty($genreList) ? array_key_first($genreList) : 'action');
}

$activeTitle = $genreList[$activeSlug]['name'] ?? ($current_genre['nama_genre'] ?? ucwords(str_replace('-', ' ', $activeSlug)));
$activeDbId  = $genreList[$activeSlug]['db_id'] ?? $genre_id;

// ==================== 4. AMBIL PULUHAN ANIME (PARALEL 4 HALAMAN API SEKALIGUS) ====================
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

// B. Dari API: Ambil 4 halaman sekaligus (misal page=1 mengambil hal 1, 2, 3, 4 dari API -> hingga 60 anime)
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
    if ($idx === $pagesPerBatch - 1) {
        $lastBatchCount = count($items);
    }

    foreach ($items as $item) {
        $slug = $item['animeId'] ?? '';
        if ($slug === '' || isset($seenSlugs[$slug])) continue;
        $seenSlugs[$slug] = true;

        $anime_list[] = [
            'url'       => 'detail.php?slug=' . urlencode($slug),
            'title'     => $item['title'] ?? 'Tanpa Judul',
            'image_url' => $item['poster'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime',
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Genre: <?= htmlspecialchars($activeTitle); ?> - Picter Anime</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-[#0b0f19] text-slate-100 min-h-screen flex flex-col justify-between">

    <!-- Header Navbar -->
    <header class="sticky top-0 z-50 bg-[#0b0f19]/80 backdrop-blur-md border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-4 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-9 sm:h-8" onerror="this.style.display='none'">
                <span class="text-2xl font-extrabold tracking-wider text-white">Picter<span class="text-pink-500">Anime</span></span>
            </div>
            <a href="index.php" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold rounded-xl border border-slate-700 flex items-center gap-2 transition-colors">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </div>
    </header>

    <!-- Konten Daftar Anime Berdasarkan Genre -->
    <main class="max-w-7xl mx-auto px-4 py-10 w-full flex-grow space-y-8">

        <!-- Pilihan Genre -->
        <?php if (!empty($genreList)): ?>
        <div class="bg-[#131b2e] border border-slate-800 rounded-2xl p-5">
            <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3">
                <i class="fa-solid fa-tags text-purple-400 mr-1.5"></i> Pilih Genre
            </p>
            <div class="flex flex-wrap gap-2 max-h-36 overflow-y-auto pr-1">
                <?php foreach ($genreList as $gItem): 
                    $isCurrent = ($gItem['slug'] === $activeSlug);
                ?>
                    <a href="genre.php?slug=<?= urlencode($gItem['slug']); ?>&page=1"
                       class="px-3.5 py-1.5 rounded-full text-xs font-bold border transition-all <?= $isCurrent ? 'bg-gradient-to-r from-purple-600 to-pink-600 text-white border-transparent shadow-lg shadow-purple-500/25' : 'bg-[#0b0f19] text-slate-300 border-slate-800 hover:border-purple-500 hover:text-purple-400'; ?>">
                        <?= htmlspecialchars($gItem['name']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Judul Kategori -->
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <span class="px-3 py-1 bg-purple-500/10 border border-purple-500/20 text-purple-400 rounded-full text-xs font-bold uppercase tracking-wider">Kategori Genre</span>
                <h1 class="text-3xl font-extrabold text-white mt-2"><?= htmlspecialchars($activeTitle); ?></h1>
            </div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-400">
                <span class="px-3 py-1.5 rounded-xl bg-[#131b2e] border border-slate-800">
                    Menampilkan <strong class="text-white"><?= count($anime_list); ?></strong> anime • Halaman <strong class="text-purple-400"><?= $page; ?></strong>
                </span>
            </div>
        </div>

        <!-- Grid Daftar Anime -->
        <?php if (empty($anime_list)): ?>
            <div class="bg-[#131b2e] border border-slate-800 rounded-2xl p-12 text-center text-slate-400">
                <i class="fa-solid fa-film text-4xl mb-3 text-slate-600"></i>
                <p class="text-sm font-semibold">Belum ada anime dengan genre <span class="text-white"><?= htmlspecialchars($activeTitle); ?></span>.</p>
                <a href="genre.php?slug=action&page=1" class="inline-block mt-4 px-5 py-2.5 bg-purple-600 hover:bg-purple-500 text-white text-xs font-bold rounded-xl transition-colors">
                    Lihat Genre Action
                </a>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-6">
                <?php foreach ($anime_list as $anime): ?>
                    <a href="<?= htmlspecialchars($anime['url']); ?>" class="bg-[#131b2e] border border-slate-800 rounded-2xl overflow-hidden hover:border-purple-500 hover:-translate-y-1 transition-all duration-300 group flex flex-col shadow-lg">
                        <div class="aspect-[3/4] overflow-hidden relative bg-slate-900">
                            <span class="absolute top-2.5 left-2.5 z-10 px-2 py-1 rounded-lg bg-black/80 backdrop-blur-md border border-white/10 text-[10px] font-extrabold text-amber-400">
                                <?= htmlspecialchars($anime['badge']); ?>
                            </span>
                            <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                        </div>
                        <div class="p-4 flex flex-col flex-grow justify-between">
                            <h3 class="font-bold text-white text-sm line-clamp-2 group-hover:text-purple-400 transition-colors"><?= htmlspecialchars($anime['title']); ?></h3>
                            <div class="flex items-center justify-between text-[11px] text-slate-400 mt-3 pt-2.5 border-t border-slate-800/80">
                                <span><?= htmlspecialchars($anime['sub']); ?></span>
                                <span class="text-purple-400 font-semibold">Tonton &rarr;</span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($hasPrevPage || $hasNextPage): ?>
                <div class="pt-4 flex items-center justify-center gap-3 flex-wrap">
                    <?php if ($hasPrevPage): ?>
                        <a href="genre.php?slug=<?= urlencode($activeSlug); ?>&page=<?= $page - 1; ?>" class="px-5 py-2.5 rounded-xl bg-[#131b2e] border border-slate-800 hover:border-purple-500 text-xs font-bold text-slate-200 transition-colors">
                            &larr; Halaman Sebelumnya
                        </a>
                    <?php endif; ?>

                    <span class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-pink-600 text-white text-xs font-extrabold shadow-lg">
                        Halaman <?= $page; ?>
                    </span>

                    <?php if ($hasNextPage): ?>
                        <a href="genre.php?slug=<?= urlencode($activeSlug); ?>&page=<?= $page + 1; ?>" class="px-5 py-2.5 rounded-xl bg-[#131b2e] border border-slate-800 hover:border-purple-500 text-xs font-bold text-slate-200 transition-colors">
                            Halaman Berikutnya &rarr;
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

</body>
</html>