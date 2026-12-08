<?php
session_start();
require_once 'funtion.php';

// Gunakan koneksi dari funtion.php jika sudah ada, jika belum buat koneksi baru
if (!isset($conn) || !$conn) {
    $conn = mysqli_connect("localhost", "root", "", "db_picteranime");
    if (!$conn) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }
}

// Helper panggil API
function fetchWatchApi($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => 'PicterAnime/1.0'
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res !== false && $code === 200) {
        return json_decode($res, true) ?? [];
    }
    return [];
}

// ==================== 1. DETEKSI MODE & PARAMETER ====================
$epSlug   = trim($_GET['ep_slug'] ?? '');
$serverId = trim($_GET['server'] ?? '');
$id       = isset($_GET['id']) ? intval($_GET['id']) : 0;
$ep       = isset($_GET['ep']) ? intval($_GET['ep']) : 1;
$isApi    = ($epSlug !== '');

// ==================== 2. TAMBAH +25 EXP OTOMATIS ====================
$xpAddedInfo = null;
$uid = $_SESSION['user_id'] ?? $_SESSION['id'] ?? 0;
if ($uid > 0 && ($isApi || $id > 0)) {
    // Hindari spam EXP jika user hanya mengganti server di episode yang sama
    if ($serverId === '' && function_exists('addWatchExp')) {
        $xpAddedInfo = addWatchExp($conn, $uid, 25);
    }
}

// Variabel standar tampilan
$pageTitle    = 'Nonton Anime';
$backUrl      = 'index.php';
$embedUrl     = '';
$prevUrl      = '';
$nextUrl      = '';
$qualities    = [];
$downloads    = [];
$apiEpisodes  = [];
$dbUploaded   = [];
$max_episode  = 12;

// ==================== 3. LOGIKA PENGAMBILAN DATA VIDEO ====================
if ($isApi) {
    // --- A. MODE API SANKA VOLLEREI ---
    $baseApi = "https://www.sankavollerei.web.id";
    $resEp   = fetchWatchApi("{$baseApi}/anime/episode/" . urlencode($epSlug));
    $epData  = $resEp['data'] ?? [];

    $pageTitle = $epData['title'] ?? $epSlug;
    $animeSlug = $epData['animeId'] ?? '';
    $embedUrl  = $epData['defaultStreamingUrl'] ?? '';
    $qualities = $epData['server']['qualities'] ?? [];
    $downloads = $epData['downloadUrl']['qualities'] ?? [];

    if (!empty($epData['prevEpisode']['episodeId'])) {
        $prevUrl = "watch.php?ep_slug=" . urlencode($epData['prevEpisode']['episodeId']);
    }
    if (!empty($epData['nextEpisode']['episodeId'])) {
        $nextUrl = "watch.php?ep_slug=" . urlencode($epData['nextEpisode']['episodeId']);
    }

    // Jika user memilih server/resolusi lain
    if ($serverId !== '') {
        $resServer = fetchWatchApi("{$baseApi}/anime/server/" . urlencode($serverId));
        if (!empty($resServer['data']['url'])) {
            $embedUrl = $resServer['data']['url'];
        }
    }

    // Ambil daftar semua episode dari detail anime untuk tombol navigasi bawah
    if ($animeSlug !== '') {
        $backUrl     = "detail.php?slug=" . urlencode($animeSlug);
        $resDetail   = fetchWatchApi("{$baseApi}/anime/anime/" . urlencode($animeSlug));
        $apiEpisodes = array_reverse($resDetail['data']['episodeList'] ?? []);
    }

} else {
    // --- B. MODE DATABASE LOKAL ---
    $backUrl = ($id > 0) ? "detail.php?id={$id}" : "index.php";

    // 1. Ambil judul anime dari database
    $dbAnime = null;
    if ($stmt = $conn->prepare("SELECT title, embed_url FROM anime_list WHERE id = ? LIMIT 1")) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $dbAnime = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    $animeTitle = $dbAnime['title'] ?? 'Anime Tidak Ditemukan';
    $pageTitle  = "{$animeTitle} - Episode {$ep}";

    // 2. Ambil semua episode yang tersedia sekaligus (lebih cepat daripada query di dalam loop)
    $epMap = [];
    if ($epListStmt = $conn->prepare("SELECT episode_number, embed_url FROM episodes WHERE anime_id = ? ORDER BY episode_number ASC")) {
        $epListStmt->bind_param("i", $id);
        $epListStmt->execute();
        $epRes = $epListStmt->get_result();
        while ($row = $epRes->fetch_assoc()) {
            $num = intval($row['episode_number']);
            $epMap[$num]  = $row['embed_url'];
            $dbUploaded[] = $num;
        }
        $epListStmt->close();
    }

    if (!empty($dbUploaded)) {
        $max_episode = max($dbUploaded);
    }

    // 3. Validasi URL embed episode yang diminta
    if (isset($epMap[$ep]) && !empty($epMap[$ep])) {
        $embedUrl = $epMap[$ep];
    } elseif ($ep > 1 && isset($epMap[1])) {
        header("Location: watch.php?id={$id}&ep=1");
        exit;
    } else {
        $embedUrl = $epMap[1] ?? ($dbAnime['embed_url'] ?? "https://www.youtube.com/embed/dQw4w9WgXcQ");
    }

    if ($ep > 1) {
        $prevUrl = "watch.php?id={$id}&ep=" . ($ep - 1);
    }
    if ($ep < $max_episode) {
        $nextUrl = "watch.php?id={$id}&ep=" . ($ep + 1);
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nonton <?= htmlspecialchars($pageTitle); ?> - Picter Anime</title>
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
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen transition-colors duration-300">

    <!-- Navbar -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/80 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-20 sm:h-24 w-37 object-contain">
            </div>
            <div class="flex items-center gap-3">
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all" title="Ganti Mode Gelap / Terang">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>
                <a href="<?= htmlspecialchars($backUrl); ?>" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800/80 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm font-semibold rounded-xl border border-slate-300 dark:border-slate-700 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-arrow-left"></i> Kembali ke Detail
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Peringatan Server untuk Mode API -->
        <?php if ($isApi): ?>
        <div class="px-4 py-3 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs flex flex-wrap items-center justify-between gap-2">
            <span><i class="fa-solid fa-circle-info mr-1.5"></i> Jika layar video menolak koneksi (<i>refused to connect</i>), pilih <b>Server lain</b> di bawah atau buka di tab baru.</span>
            <?php if (!empty($embedUrl)): ?>
                <a href="<?= htmlspecialchars($embedUrl); ?>" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-extrabold hover:bg-amber-400 transition-colors">
                    Buka Tab Baru <i class="fa-solid fa-arrow-up-right-from-square ml-1"></i>
                </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Pemutar Video Stream Online (Iframe) -->
        <div class="relative w-full aspect-video bg-black rounded-3xl overflow-hidden border border-slate-200 dark:border-slate-800 shadow-2xl">
            <?php if (!empty($embedUrl)): ?>
                <iframe src="<?= htmlspecialchars($embedUrl); ?>" 
                        class="w-full h-full border-0 absolute inset-0" 
                        allowfullscreen 
                        scrolling="no">
                </iframe>
            <?php else: ?>
                <div class="w-full h-full flex flex-col items-center justify-center text-slate-400 text-sm gap-2">
                    <i class="fa-solid fa-video-slash text-3xl text-slate-600"></i>
                    <p>Stream utama tidak tersedia. Silakan pilih server cadangan di bawah.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Pilihan Server & Resolusi (Khusus Mode API) -->
        <?php if ($isApi && !empty($qualities)): ?>
        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-xl">
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-server text-primaryNeon"></i> Pilih Server / Resolusi Streaming
            </h3>
            <div class="space-y-3">
                <?php foreach ($qualities as $q): ?>
                    <div class="flex items-center flex-wrap gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-200 dark:bg-slate-800 text-xs font-extrabold min-w-[65px] text-center">
                            <?= htmlspecialchars($q['title'] ?? 'Server'); ?>
                        </span>
                        <?php foreach ($q['serverList'] ?? [] as $srv): 
                            $sId      = $srv['serverId'] ?? '';
                            $isActive = ($serverId === $sId);
                        ?>
                            <a href="watch.php?ep_slug=<?= urlencode($epSlug); ?>&server=<?= urlencode($sId); ?>"
                               class="px-3.5 py-1.5 rounded-xl text-xs font-bold border transition-all <?= $isActive ? 'bg-emerald-500 text-white border-emerald-500 shadow-md shadow-emerald-500/30' : 'bg-slate-100 dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-300 dark:border-slate-700 hover:border-primaryNeon'; ?>">
                                <?= htmlspecialchars($srv['title'] ?? 'Mirror'); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Info & Navigasi Episode -->
        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 sm:p-8 shadow-xl">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-6 border-b border-slate-200 dark:border-slate-800">
                <div>
                    <span class="px-3 py-1 bg-primaryNeon/20 text-primaryNeon rounded-full text-xs font-bold">Sub Indo</span>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white mt-2"><?= htmlspecialchars($pageTitle); ?></h1>
                </div>
                <div class="flex items-center gap-3">
                    <?php if ($prevUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($prevUrl); ?>" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-bold transition-colors">
                            <i class="fa-solid fa-chevron-left mr-1"></i> Prev Ep
                        </a>
                    <?php endif; ?>
                    <?php if ($nextUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($nextUrl); ?>" class="px-4 py-2 bg-primaryNeon hover:bg-primaryNeon/80 text-white rounded-xl text-xs font-bold transition-colors shadow-lg shadow-primaryNeon/30">
                            Next Ep <i class="fa-solid fa-chevron-right ml-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Grid Pemilihan Episode -->
            <?php if ($isApi): ?>
                <?php if (!empty($apiEpisodes)): ?>
                    <h3 class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-3">Pilih Episode Lain:</h3>
                    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 max-h-56 overflow-y-auto pr-1">
                        <?php foreach ($apiEpisodes as $epItem): 
                            $itemSlug  = $epItem['episodeId'] ?? '';
                            $itemTitle = $epItem['title'] ?? 'Episode';
                            if (preg_match('/Episode\s+\d+/i', $itemTitle, $m)) {
                                $shortLabel = $m[0];
                            } else {
                                $shortLabel = $itemTitle;
                            }
                            $isCurrent = ($itemSlug === $epSlug);
                        ?>
                            <a href="watch.php?ep_slug=<?= urlencode($itemSlug); ?>"
                               title="<?= htmlspecialchars($itemTitle); ?>"
                               class="py-2.5 px-2 text-center rounded-xl text-xs font-bold border transition-all truncate <?= $isCurrent ? 'bg-primaryNeon text-white border-primaryNeon shadow-md shadow-primaryNeon/40' : 'bg-slate-100 dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-800 hover:border-primaryNeon/50'; ?>">
                                <?= htmlspecialchars($shortLabel); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <h3 class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-3">Pilih Episode Lain (1 - <?= $max_episode; ?>):</h3>
                <div class="grid grid-cols-6 sm:grid-cols-12 gap-2">
                    <?php for ($i = 1; $i <= $max_episode; $i++): 
                        $is_uploaded = in_array($i, $dbUploaded);
                        $is_active   = ($i === $ep);
                    ?>
                        <?php if ($is_uploaded): ?>
                            <a href="watch.php?id=<?= $id; ?>&ep=<?= $i; ?>" class="py-2.5 text-center rounded-xl text-xs font-bold border transition-all <?= $is_active ? 'bg-primaryNeon text-white border-primaryNeon shadow-md shadow-primaryNeon/40' : 'bg-slate-100 dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-800 hover:border-primaryNeon/50'; ?>">
                                <?= $i; ?>
                            </a>
                        <?php else: ?>
                            <span class="py-2.5 text-center rounded-xl text-xs font-bold bg-slate-100/50 dark:bg-slate-900/50 text-slate-400 dark:text-slate-600 border border-slate-200/80 dark:border-slate-800/80 cursor-not-allowed select-none" title="Episode belum dirilis">
                                <?= $i; ?>
                            </span>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Link Download (Khusus Mode API jika tersedia) -->
        <?php if ($isApi && !empty($downloads)): ?>
        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-xl">
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-download text-accentNeon"></i> Link Download Episode
            </h3>
            <div class="space-y-2.5">
                <?php foreach ($downloads as $dl): ?>
                    <div class="flex items-center flex-wrap gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-200 dark:bg-slate-800 text-xs font-extrabold min-w-[65px] text-center">
                            <?= htmlspecialchars($dl['title'] ?? ''); ?>
                        </span>
                        <?php foreach ($dl['urls'] ?? [] as $u): ?>
                            <a href="<?= htmlspecialchars($u['url'] ?? '#'); ?>" target="_blank" rel="noopener"
                               class="px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-900 hover:border-accentNeon border border-slate-300 dark:border-slate-700 text-xs font-semibold transition-colors">
                                <?= htmlspecialchars($u['title'] ?? 'Download'); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

    </main>

    <!-- Notifikasi +25 EXP saat halaman dibuka -->
    <?php if ($xpAddedInfo): ?>
    <div id="xpToast" class="fixed bottom-6 right-6 z-50 bg-white dark:bg-slate-900 border border-primaryNeon text-slate-900 dark:text-white px-5 py-3.5 rounded-2xl shadow-2xl flex items-center gap-3 transition-all duration-500">
        <div class="w-8 h-8 rounded-full bg-amber-500/20 text-amber-400 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-bolt"></i>
        </div>
        <div class="text-xs">
            <p class="font-bold text-primaryNeon">+25 EXP Nonton!</p>
            <p class="text-slate-500 dark:text-slate-400">Rank <?= htmlspecialchars($xpAddedInfo['rank']); ?> (<?= number_format($xpAddedInfo['current_xp']); ?> XP)</p>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // 1. Toggle Dark / Light Mode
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

        // 2. Hilangkan notifikasi +25 EXP otomatis setelah 4 detik
        const xpToast = document.getElementById('xpToast');
        if (xpToast) {
            setTimeout(() => {
                xpToast.classList.add('opacity-0', 'translate-y-4');
                setTimeout(() => xpToast.remove(), 500);
            }, 4000);
        }

        // 3. Catat riwayat tontonan otomatis ke save_history.php (Mode Database)
        document.addEventListener("DOMContentLoaded", function() {
            const urlParams = new URLSearchParams(window.location.search);
            const animeId = urlParams.get('id');
            const episodeNum = urlParams.get('ep') || 1;

            if (animeId) {
                const formData = new FormData();
                formData.append('anime_id', animeId);
                formData.append('episode_number', episodeNum);
                formData.append('watch_time', 0);

                fetch('save_history.php', {
                    method: 'POST',
                    body: formData
                }).catch(() => {});
            }
        });
    </script>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>
</body>
</html>