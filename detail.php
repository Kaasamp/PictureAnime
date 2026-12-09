<?php
session_start();
require_once 'funtion.php';

if (!isset($conn) || !$conn) {
    $conn = mysqli_connect("localhost", "root", "", "db_picteranime");
    if (!$conn) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }
}

// Helper panggil API dengan header browser + fallback endpoint + cache 10 menit
function fetchDetailApi($slug) {
    $cacheDir = __DIR__ . '/cache_detail';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);

    $cacheFile = $cacheDir . '/' . md5($slug) . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 600) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached)) return $cached;
    }

    $endpoints = [
        "https://www.sankavollerei.web.id/anime/anime/" . rawurlencode($slug),
        "https://www.sankavollerei.web.id/anime/animekompi/anime/" . rawurlencode($slug),
    ];

    foreach ($endpoints as $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json, text/plain, */*',
                'Referer: https://www.sankavollerei.web.id/'
            ]
        ]);
        $res  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res !== false && $code === 200) {
            $decoded = json_decode($res, true);
            $data    = $decoded['data'] ?? $decoded ?? [];
            if (is_array($data) && (!empty($data['title']) || !empty($data['episodeList']))) {
                @file_put_contents($cacheFile, json_encode($data), LOCK_EX);
                return $data;
            }
        }
    }

    if (file_exists($cacheFile)) {
        return json_decode(file_get_contents($cacheFile), true) ?? [];
    }
    return [];
}

// ==================== 1. DETEKSI MODE (API SLUG VS DATABASE ID) ====================
$rawId   = trim((string)($_GET['id'] ?? ''));
$slug    = trim((string)($_GET['slug'] ?? $_GET['animeId'] ?? ''));

// Jika parameter ?id= berisi teks slug (bukan angka), otomatis alihkan sebagai slug API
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
    // --- AMBIL DATA DARI API ---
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
            'image_url' => $apiData['poster'] ?? $apiData['image'] ?? 'https://placehold.co/300x400/131b2e/ffffff?text=Not+Found',
            'score'     => !empty($apiData['score']) ? $apiData['score'] : 'N/A',
            'type'      => $apiData['type'] ?? 'TV Series',
            'status'    => $apiData['status'] ?? 'Sub Indo'
        ];

        $rawEpList    = $apiData['episodeList'] ?? $apiData['episodes'] ?? [];
        $api_episodes = array_reverse($rawEpList);
    }
} elseif ($id > 0) {
    // --- AMBIL DATA DARI DATABASE LOKAL ---
    $result = mysqli_query($conn, "SELECT * FROM anime_list WHERE id = $id LIMIT 1");
    if ($result && mysqli_num_rows($result) > 0) {
        $anime = mysqli_fetch_assoc($result);
        $anime['type']   = $anime['type'] ?? 'TV Series';
        $anime['status'] = $anime['status'] ?? 'Sub Indo';
    }

    $epQuery = mysqli_query($conn, "SELECT episode_number FROM episodes WHERE anime_id = $id ORDER BY episode_number ASC");
    while ($epQuery && $ep = mysqli_fetch_assoc($epQuery)) {
        $uploaded_episodes[] = intval($ep['episode_number']);
    }
    $max_episode = !empty($uploaded_episodes) ? max($uploaded_episodes) : 0;
}

// Fallback jika data tidak ditemukan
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

// Cek status favorit user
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
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #0b0f19; }
        ::-webkit-scrollbar-thumb { background: #1f293d; border-radius: 4px; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen selection:bg-primaryNeon selection:text-white transition-colors duration-300">

    <!-- Header Navbar -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/80 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-20 sm:h-24 w-37 object-contain">
            </div>
            <div class="flex items-center gap-3">
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>
                <a href="index.php" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800/80 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 text-sm font-semibold rounded-xl border border-slate-300 dark:border-slate-700 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-arrow-left"></i> Kembali
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content Detail -->
    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 sm:p-8 shadow-2xl flex flex-col md:flex-row gap-8">
            
            <!-- Poster & Tombol Aksi -->
            <div class="w-full md:w-72 flex-shrink-0 flex flex-col gap-4">
                <div class="rounded-2xl overflow-hidden border border-slate-200 dark:border-slate-700 shadow-xl aspect-[3/4]">
                    <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" class="w-full h-full object-cover">
                </div>

                <?php if ($favTargetId !== ''): ?>
                <div class="flex flex-col gap-2.5">
                    <?php if ($isApi && !empty($api_episodes)): 
                        $firstEpSlug = $api_episodes[0]['episodeId'] ?? $api_episodes[0]['slug'] ?? '';
                    ?>
                        <a href="watch.php?ep_slug=<?= urlencode($firstEpSlug); ?>" class="w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-extrabold text-xs rounded-xl shadow-lg shadow-primaryNeon/25 transition-all flex items-center justify-center gap-2">
                            <i class="fa-solid fa-play"></i> Mulai Nonton (Ep 1)
                        </a>
                    <?php elseif (!$isApi && !empty($uploaded_episodes)): ?>
                        <a href="watch.php?id=<?= intval($anime['id']); ?>&ep=<?= intval($uploaded_episodes[0]); ?>" class="w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-extrabold text-xs rounded-xl shadow-lg shadow-primaryNeon/25 transition-all flex items-center justify-center gap-2">
                            <i class="fa-solid fa-play"></i> Mulai Nonton (Ep <?= intval($uploaded_episodes[0]); ?>)
                        </a>
                    <?php endif; ?>

                    <button type="button" id="favBtn"
                        data-id="<?= htmlspecialchars($favTargetId); ?>"
                        data-title="<?= htmlspecialchars($anime['title']); ?>"
                        data-image="<?= htmlspecialchars($anime['image_url']); ?>"
                        data-score="<?= htmlspecialchars($anime['score'] ?? '8.5'); ?>"
                        class="w-full py-3 border font-bold text-xs rounded-xl shadow transition-all flex items-center justify-center gap-2 cursor-pointer <?= $isFavorited ? 'bg-accentNeon/15 border-accentNeon text-accentNeon' : 'bg-slate-100 dark:bg-slate-900 hover:bg-slate-200 dark:hover:bg-slate-800 border-slate-300 dark:border-slate-700 hover:border-accentNeon text-slate-800 dark:text-slate-200 hover:text-accentNeon'; ?>">
                        <i class="<?= $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart text-accentNeon" id="favIcon"></i>
                        <span id="favText"><?= $isFavorited ? 'Tersimpan di Favorit' : 'Tambah ke Favorit'; ?></span>
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Detail Info & Episode Selector -->
            <div class="flex-grow flex flex-col justify-between">
                <div>
                    <div class="flex items-center gap-3 mb-3 flex-wrap">
                        <span class="px-3 py-1 bg-amber-400/15 border border-amber-400/30 text-amber-500 dark:text-amber-400 rounded-full text-xs font-bold flex items-center gap-1.5">
                            <i class="fa-solid fa-star"></i> <?= htmlspecialchars($anime['score'] ?? '8.0'); ?>
                        </span>
                        <span class="px-3 py-1 bg-purple-500/15 border border-purple-500/30 text-purple-600 dark:text-purple-400 rounded-full text-xs font-bold">
                            <?= htmlspecialchars($anime['type']); ?>
                        </span>
                        <span class="px-3 py-1 bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-full text-xs font-medium">
                            <?= htmlspecialchars($anime['status']); ?>
                        </span>
                    </div>

                    <h1 class="text-2xl sm:text-4xl font-extrabold text-slate-900 dark:text-white mb-4"><?= htmlspecialchars($anime['title']); ?></h1>

                    <h3 class="text-sm font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Sinopsis:</h3>
                    <p class="text-slate-700 dark:text-slate-300 text-sm sm:text-base leading-relaxed mb-6 whitespace-pre-line">
                        <?= htmlspecialchars($anime['synopsis']); ?>
                    </p>
                </div>

                <!-- Pilihan Episode Dinamis (API vs Database) -->
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-list text-primaryNeon"></i> Daftar Episode
                        </h3>
                    </div>

                    <?php if ($isApi): ?>
                        <!-- Daftar Episode dari API -->
                        <?php if (!empty($api_episodes)): ?>
                            <div class="grid grid-cols-3 sm:grid-cols-5 gap-2.5 max-h-60 overflow-y-auto p-2 bg-slate-100 dark:bg-slate-950/40 rounded-2xl border border-slate-200 dark:border-slate-800/80">
                                <?php foreach ($api_episodes as $epItem): 
                                    $epSlug  = $epItem['episodeId'] ?? $epItem['slug'] ?? '';
                                    if ($epSlug === '') continue;
                                    $epLabel = $epItem['title'] ?? 'Episode';
                                    if (preg_match('/Episode\s+\d+/i', $epLabel, $matches)) {
                                        $epShort = $matches[0];
                                    } else {
                                        $epShort = $epLabel;
                                    }
                                ?>
                                    <a href="watch.php?ep_slug=<?= urlencode($epSlug); ?>"
                                       title="<?= htmlspecialchars($epLabel); ?>"
                                       class="py-2.5 px-2 bg-white dark:bg-slate-900 hover:bg-primaryNeon hover:text-white border border-slate-200 dark:border-slate-700/80 hover:border-primaryNeon rounded-xl text-xs font-bold text-slate-800 dark:text-slate-300 transition-all flex items-center justify-center text-center shadow-sm">
                                        <?= htmlspecialchars($epShort); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-xs text-slate-500 dark:text-slate-400 p-4 bg-slate-100 dark:bg-slate-950/40 rounded-2xl border border-slate-200 dark:border-slate-800/80">Belum ada episode tersedia untuk anime ini.</p>
                        <?php endif; ?>

                    <?php else: ?>
                        <!-- Daftar Episode dari Database Lokal -->
                        <?php if ($max_episode > 0): ?>
                            <div class="grid grid-cols-4 sm:grid-cols-6 gap-2.5 max-h-48 overflow-y-auto p-2 bg-slate-100 dark:bg-slate-950/40 rounded-2xl border border-slate-200 dark:border-slate-800/80">
                                <?php for ($i = 1; $i <= $max_episode; $i++): ?>
                                    <?php if (in_array($i, $uploaded_episodes)): ?>
                                        <a href="watch.php?id=<?= intval($anime['id']); ?>&ep=<?= $i; ?>" class="py-2.5 px-2 bg-white dark:bg-slate-900 hover:bg-primaryNeon hover:text-white border border-slate-200 dark:border-slate-700/80 hover:border-primaryNeon rounded-xl text-xs font-bold text-slate-800 dark:text-slate-300 transition-all flex flex-col items-center justify-center gap-1 group">
                                            <span class="text-[10px] text-slate-400 group-hover:text-white/80">Ep</span>
                                            <span><?= $i; ?></span>
                                        </a>
                                    <?php else: ?>
                                        <div class="py-2.5 px-2 bg-slate-200/50 dark:bg-slate-950 border border-slate-200 dark:border-slate-900 rounded-xl text-xs font-bold text-slate-400 dark:text-slate-600 flex flex-col items-center justify-center gap-1 cursor-not-allowed opacity-50 select-none" title="Episode belum di-upload">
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
    </main>

    <script>
        // Toggle Dark / Light Mode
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
        });

        // Simpan Favorit ke Database via AJAX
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
                    btn.className = 'w-full py-3 border font-bold text-xs rounded-xl shadow transition-all flex items-center justify-center gap-2 cursor-pointer bg-accentNeon/15 border-accentNeon text-accentNeon';
                    icon.className = 'fa-solid fa-heart text-accentNeon';
                    text.textContent = 'Tersimpan di Favorit';
                } else if (data.status === 'removed') {
                    btn.className = 'w-full py-3 border font-bold text-xs rounded-xl shadow transition-all flex items-center justify-center gap-2 cursor-pointer bg-slate-100 dark:bg-slate-900 hover:bg-slate-200 dark:hover:bg-slate-800 border-slate-300 dark:border-slate-700 hover:border-accentNeon text-slate-800 dark:text-slate-200 hover:text-accentNeon';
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