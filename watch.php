<?php
session_start();
require_once 'funtion.php';

if (!isset($conn) || !$conn) {
    $conn = mysqli_connect("localhost", "root", "", "db_picteranime");
    if (!$conn) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }
}

$baseApi = "https://www.sankavollerei.web.id";

// Helper panggil API dengan header menyerupai browser agar tidak diblokir
function fetchWatchApi($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 15,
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
        return json_decode($res, true) ?? [];
    }
    return [];
}

// Helper ekstrak URL embed dari endpoint /anime/server/:serverId
function resolveServerStreamUrl($baseApi, $serverId) {
    if ($serverId === '') return '';
    $resServer = fetchWatchApi("{$baseApi}/anime/server/" . urlencode($serverId));
    $data      = $resServer['data'] ?? $resServer;

    if (is_string($data) && filter_var($data, FILTER_VALIDATE_URL)) {
        return $data;
    }

    return $data['url']
        ?? $data['embedUrl']
        ?? $data['embed']
        ?? $data['streamUrl']
        ?? $data['link']
        ?? '';
}

// ==================== ENDPOINT AJAX GANTI SERVER (TANPA RELOAD) ====================
if (isset($_GET['ajax_server']) && $_GET['ajax_server'] === '1') {
    header('Content-Type: application/json');
    $reqServerId = trim($_GET['server'] ?? '');
    $streamUrl   = resolveServerStreamUrl($baseApi, $reqServerId);

    if ($streamUrl !== '') {
        echo json_encode(['status' => 'ok', 'url' => $streamUrl]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Server tidak merespons atau URL tidak ditemukan.']);
    }
    exit;
}

// ==================== 1. DETEKSI MODE, USER & PARAMETER ====================
$epSlug   = trim($_GET['ep_slug'] ?? '');
$serverId = trim($_GET['server'] ?? '');
$id       = isset($_GET['id']) ? intval($_GET['id']) : 0;
$ep       = isset($_GET['ep']) ? intval($_GET['ep']) : 1;
$isApi    = ($epSlug !== '');

// Resolusi User ID yang akurat (mencegah user_id = 0)
$uid      = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
$sessUser = $_SESSION['username'] ?? $_SESSION['user'] ?? '';
if ($uid <= 0 && $sessUser !== '') {
    $safeU = mysqli_real_escape_string($conn, $sessUser);
    $qU    = mysqli_query($conn, "SELECT id FROM users WHERE username = '$safeU' LIMIT 1");
    if ($qU && $rowU = mysqli_fetch_assoc($qU)) {
        $uid = (int)$rowU['id'];
        $_SESSION['user_id'] = $uid;
    }
}

// ==================== 2. TAMBAH +25 EXP OTOMATIS ====================
$xpAddedInfo = null;
if ($uid > 0 && ($isApi || $id > 0)) {
    if ($serverId === '' && function_exists('addWatchExp')) {
        $xpAddedInfo = addWatchExp($conn, $uid, 25);
    }
}

// Variabel standar tampilan
$pageTitle      = 'Nonton Anime';
$animeTitleOnly = 'Anime';
$animePoster    = '';
$favTargetId    = '';
$backUrl        = 'index.php';
$embedUrl       = '';
$prevUrl        = '';
$nextUrl        = '';
$qualities      = [];
$downloads      = [];
$apiEpisodes    = [];
$dbUploaded     = [];
$max_episode    = 0;

// ==================== 3. LOGIKA PENGAMBILAN DATA VIDEO ====================
if ($isApi) {
    // --- A. MODE API SANKA VOLLEREI ---
    $resEp   = fetchWatchApi("{$baseApi}/anime/episode/" . urlencode($epSlug));
    $epData  = $resEp['data'] ?? [];

    $pageTitle   = $epData['title'] ?? $epSlug;
    $animeSlug   = $epData['animeId'] ?? '';
    $favTargetId = $animeSlug !== '' ? $animeSlug : $epSlug;
    $embedUrl    = $epData['defaultStreamingUrl'] ?? '';
    $qualities   = $epData['server']['qualities'] ?? [];
    $downloads   = $epData['downloadUrl']['qualities'] ?? [];

    if (!empty($epData['prevEpisode']['episodeId'])) {
        $prevUrl = "watch.php?ep_slug=" . urlencode($epData['prevEpisode']['episodeId']);
    }
    if (!empty($epData['nextEpisode']['episodeId'])) {
        $nextUrl = "watch.php?ep_slug=" . urlencode($epData['nextEpisode']['episodeId']);
    }

    if ($serverId !== '') {
        $customUrl = resolveServerStreamUrl($baseApi, $serverId);
        if ($customUrl !== '') {
            $embedUrl = $customUrl;
        }
    } elseif ($embedUrl === '' && !empty($qualities)) {
        foreach ($qualities as $q) {
            $firstSrv = $q['serverList'][0]['serverId'] ?? '';
            if ($firstSrv !== '') {
                $fallbackUrl = resolveServerStreamUrl($baseApi, $firstSrv);
                if ($fallbackUrl !== '') {
                    $embedUrl = $fallbackUrl;
                    $serverId = $firstSrv;
                    break;
                }
            }
        }
    }

    // Ambil detail anime untuk daftar episode, poster, dan judul utama
    if ($animeSlug !== '') {
        $backUrl        = "detail.php?slug=" . urlencode($animeSlug);
        $resDetail      = fetchWatchApi("{$baseApi}/anime/anime/" . urlencode($animeSlug));
        $detailData     = $resDetail['data'] ?? [];
        $animeTitleOnly = $detailData['title'] ?? $pageTitle;
        $animePoster    = $detailData['poster'] ?? '';
        $apiEpisodes    = array_reverse($detailData['episodeList'] ?? []);
    }

    // Ekstrak nomor episode dari judul/slug untuk disimpan ke watch_history
    $epNumStr = '1';
    if (preg_match('/(?:episode|ep)[\s\-_]*(\d+)/i', $pageTitle . ' ' . $epSlug, $mEp)) {
        $epNumStr = $mEp[1];
    }

    // Simpan otomatis ke watch_history (Mode API)
    if ($uid > 0 && $favTargetId !== '' && function_exists('saveWatchHistory')) {
        saveWatchHistory($conn, $uid, [
            'anime_slug' => $favTargetId,
            'title'      => $animeTitleOnly,
            'image_url'  => $animePoster,
            'episode'    => $epNumStr,
            'watch_time' => 0,
        ]);
    }

} else {
    // --- B. MODE DATABASE LOKAL ---
    $backUrl     = ($id > 0) ? "detail.php?id={$id}" : "index.php";
    $favTargetId = $id > 0 ? (string)$id : '';

    $dbAnime = null;
    if ($id > 0 && ($stmt = $conn->prepare("SELECT title, image_url, embed_url FROM anime_list WHERE id = ? LIMIT 1"))) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $dbAnime = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    $animeTitleOnly = $dbAnime['title'] ?? 'Anime Tidak Ditemukan';
    $animePoster    = $dbAnime['image_url'] ?? '';
    $pageTitle      = $dbAnime ? "{$animeTitleOnly} - Episode {$ep}" : 'Anime Tidak Ditemukan';

    $epMap = [];
    if ($id > 0 && ($epListStmt = $conn->prepare("SELECT episode_number, embed_url FROM episodes WHERE anime_id = ? ORDER BY episode_number ASC"))) {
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

    if (isset($epMap[$ep]) && !empty($epMap[$ep])) {
        $embedUrl = $epMap[$ep];
    } elseif ($ep > 1 && isset($epMap[1])) {
        header("Location: watch.php?id={$id}&ep=1");
        exit;
    } else {
        // Tanpa link Rick Astley: kosongkan jika memang belum ada URL stream
        $embedUrl = $epMap[1] ?? ($dbAnime['embed_url'] ?? '');
    }

    if ($ep > 1 && $max_episode > 0) {
        $prevUrl = "watch.php?id={$id}&ep=" . ($ep - 1);
    }
    if ($ep < $max_episode) {
        $nextUrl = "watch.php?id={$id}&ep=" . ($ep + 1);
    }

    // Simpan otomatis ke watch_history (Mode DB)
    if ($uid > 0 && $id > 0 && $dbAnime && function_exists('saveWatchHistory')) {
        saveWatchHistory($conn, $uid, [
            'anime_id'   => $id,
            'title'      => $animeTitleOnly,
            'image_url'  => $animePoster,
            'episode'    => (string)$ep,
            'watch_time' => 0,
        ]);
    }
}

// ==================== 4. CEK STATUS FAVORIT USER ====================
$isFavorited = false;
if ($uid > 0 && $favTargetId !== '') {
    $cekFav = @$conn->prepare("SELECT id FROM favorites WHERE user_id = ? AND anime_id = ? LIMIT 1");
    if ($cekFav) {
        $cekFav->bind_param("is", $uid, $favTargetId);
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
    <style>
        body { font-family: 'Inter', sans-serif; }
        @keyframes ambientPulse {
            0%, 100% { transform: scale(1.22) translate3d(0, 0, 0); opacity: 0.45; }
            50%      { transform: scale(1.30) translate3d(0, -1%, 0); opacity: 0.62; }
        }
        .ambient-glow-anim {
            animation: ambientPulse 10s ease-in-out infinite;
        }
    </style>
</head>
<body class="relative bg-slate-100 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen transition-colors duration-300 overflow-x-hidden">

    <!-- ==================== AMBIENT GLOW BACKGROUND ==================== -->
    <div class="fixed inset-0 -z-10 overflow-hidden pointer-events-none select-none">
        <?php if (!empty($animePoster)): ?>
            <img id="ambientPosterGlow"
                 src="<?= htmlspecialchars($animePoster); ?>"
                 alt=""
                 aria-hidden="true"
                 class="w-full h-full object-cover blur-[95px] saturate-150 ambient-glow-anim transition-opacity duration-700">
        <?php else: ?>
            <div class="absolute -top-24 left-1/4 w-[520px] h-[520px] rounded-full bg-primaryNeon/30 blur-[130px] ambient-glow-anim"></div>
            <div class="absolute top-1/3 right-1/4 w-[460px] h-[460px] rounded-full bg-accentNeon/25 blur-[130px] ambient-glow-anim"></div>
        <?php endif; ?>

        <canvas id="ambientVideoCanvas"
                class="hidden fixed inset-0 w-full h-full scale-125 blur-[100px] opacity-60 saturate-150 transition-opacity duration-700"></canvas>

        <div class="absolute inset-0 bg-gradient-to-b from-white/55 via-white/75 to-white/90 dark:from-darkBg/40 dark:via-darkBg/65 dark:to-darkBg/90"></div>
    </div>

    <!-- Navbar Transparan -->
    <header class="sticky top-0 z-50 bg-white/45 dark:bg-darkBg/35 backdrop-blur-xl border-b border-slate-900/10 dark:border-white/10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-20 sm:h-24 w-37 object-contain">
            </div>
            <div class="flex items-center gap-3">
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-white/60 dark:bg-white/10 backdrop-blur-md border border-slate-900/10 dark:border-white/15 flex items-center justify-center text-slate-700 dark:text-amber-400 hover:border-primaryNeon transition-all" title="Ganti Mode Gelap / Terang">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>
                <a href="<?= htmlspecialchars($backUrl); ?>" class="px-5 py-2.5 bg-white/60 hover:bg-white/80 dark:bg-white/10 dark:hover:bg-white/20 backdrop-blur-md text-slate-800 dark:text-slate-100 text-sm font-semibold rounded-xl border border-slate-900/10 dark:border-white/15 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-arrow-left"></i> Kembali ke Detail
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Peringatan Server untuk Mode API -->
        <?php if ($isApi): ?>
        <div class="px-4 py-3 rounded-2xl bg-amber-500/15 backdrop-blur-xl border border-amber-500/30 text-amber-800 dark:text-amber-200 text-xs flex flex-wrap items-center justify-between gap-2">
            <span><i class="fa-solid fa-circle-info mr-1.5"></i> Jika layar video menolak koneksi (<i>refused to connect</i>), pilih <b>Server lain</b> di bawah atau buka di tab baru.</span>
            <a id="openNewTabBtn" href="<?= htmlspecialchars($embedUrl ?: '#'); ?>" target="_blank" rel="noopener"
               class="px-3 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-extrabold hover:bg-amber-400 transition-colors <?= empty($embedUrl) ? 'hidden' : ''; ?>">
                Buka Tab Baru <i class="fa-solid fa-arrow-up-right-from-square ml-1"></i>
            </a>
        </div>
        <?php endif; ?>

        <!-- Pemutar Video Stream Online -->
        <div class="relative w-full aspect-video bg-black/75 backdrop-blur-md rounded-3xl overflow-hidden border border-white/20 shadow-[0_20px_90px_-15px_rgba(139,92,246,0.45)]">
            <div id="playerLoader" class="hidden absolute inset-0 z-20 bg-black/80 backdrop-blur-sm flex flex-col items-center justify-center text-white gap-3">
                <i class="fa-solid fa-circle-notch fa-spin text-3xl text-primaryNeon"></i>
                <p class="text-xs font-semibold text-slate-300">Menghubungkan ke server stream...</p>
            </div>

            <?php if (!empty($embedUrl)): ?>
                <iframe id="streamIframe"
                        src="<?= htmlspecialchars($embedUrl); ?>" 
                        class="w-full h-full border-0 absolute inset-0" 
                        allowfullscreen 
                        allow="autoplay; encrypted-media; picture-in-picture"
                        scrolling="no">
                </iframe>
            <?php else: ?>
                <iframe id="streamIframe" src="" class="hidden w-full h-full border-0 absolute inset-0" allowfullscreen scrolling="no"></iframe>
                <div id="emptyStreamNotice" class="w-full h-full flex flex-col items-center justify-center text-slate-300 text-sm gap-2 p-6 text-center">
                    <i class="fa-solid fa-video-slash text-3xl text-slate-500"></i>
                    <p class="font-bold text-slate-200">Stream video tidak tersedia.</p>
                    <p class="text-xs text-slate-400">
                        <?= $isApi ? 'Silakan pilih server cadangan di bawah.' : 'Episode ini belum memiliki link video atau anime tidak ditemukan.'; ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Pilihan Server & Resolusi -->
        <?php if ($isApi && !empty($qualities)): ?>
        <div class="bg-white/60 dark:bg-cardBg/45 backdrop-blur-xl border border-slate-900/10 dark:border-white/10 rounded-3xl p-6 shadow-xl">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <i class="fa-solid fa-server text-primaryNeon"></i> Pilih Server / Resolusi Streaming
                </h3>
                <span id="serverStatusText" class="text-[11px] font-semibold text-slate-500 dark:text-slate-300"></span>
            </div>
            <div class="space-y-3">
                <?php foreach ($qualities as $q): ?>
                    <div class="flex items-center flex-wrap gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-900/10 dark:bg-white/10 text-xs font-extrabold min-w-[65px] text-center">
                            <?= htmlspecialchars($q['title'] ?? 'Server'); ?>
                        </span>
                        <?php foreach ($q['serverList'] ?? [] as $srv): 
                            $sId      = $srv['serverId'] ?? '';
                            $isActive = ($serverId === $sId);
                        ?>
                            <button type="button"
                               data-server-id="<?= htmlspecialchars($sId); ?>"
                               class="server-btn px-3.5 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer <?= $isActive ? 'bg-emerald-500 text-white border-emerald-400 shadow-md shadow-emerald-500/30' : 'bg-white/50 dark:bg-white/5 text-slate-800 dark:text-slate-200 border-slate-900/10 dark:border-white/10 hover:border-primaryNeon'; ?>">
                                <?= htmlspecialchars($srv['title'] ?? 'Mirror'); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Info & Navigasi Episode -->
        <div class="bg-white/60 dark:bg-cardBg/45 backdrop-blur-xl border border-slate-900/10 dark:border-white/10 rounded-3xl p-6 sm:p-8 shadow-xl">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-6 border-b border-slate-900/10 dark:border-white/10">
                <div>
                    <span class="px-3 py-1 bg-primaryNeon/25 text-primaryNeon border border-primaryNeon/30 rounded-full text-xs font-bold">Sub Indo</span>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white mt-2"><?= htmlspecialchars($pageTitle); ?></h1>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <?php if ($favTargetId !== ''): ?>
                        <button type="button" id="favBtn"
                            data-id="<?= htmlspecialchars($favTargetId); ?>"
                            data-title="<?= htmlspecialchars($animeTitleOnly); ?>"
                            data-image="<?= htmlspecialchars($animePoster); ?>"
                            data-score="8.5"
                            class="px-4 py-2 rounded-xl text-xs font-bold border transition-all flex items-center gap-1.5 cursor-pointer <?= $isFavorited ? 'bg-accentNeon/20 border-accentNeon text-accentNeon' : 'bg-white/50 dark:bg-white/10 border-slate-900/10 dark:border-white/15 text-slate-800 dark:text-slate-100 hover:border-accentNeon hover:text-accentNeon'; ?>">
                            <i id="favIcon" class="<?= $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart"></i>
                            <span id="favText"><?= $isFavorited ? 'Difavoritkan' : 'Favorit'; ?></span>
                        </button>
                    <?php endif; ?>

                    <?php if ($prevUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($prevUrl); ?>" class="px-4 py-2 bg-white/50 hover:bg-white/80 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-slate-100 border border-slate-900/10 dark:border-white/10 rounded-xl text-xs font-bold transition-colors">
                            <i class="fa-solid fa-chevron-left mr-1"></i> Prev Ep
                        </a>
                    <?php endif; ?>
                    <?php if ($nextUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($nextUrl); ?>" class="px-4 py-2 bg-primaryNeon hover:bg-primaryNeon/85 text-white rounded-xl text-xs font-bold transition-colors shadow-lg shadow-primaryNeon/30">
                            Next Ep <i class="fa-solid fa-chevron-right ml-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Grid Pemilihan Episode -->
            <?php if ($isApi): ?>
                <?php if (!empty($apiEpisodes)): ?>
                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200 mb-3">Pilih Episode Lain:</h3>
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
                               class="py-2.5 px-2 text-center rounded-xl text-xs font-bold border transition-all truncate <?= $isCurrent ? 'bg-primaryNeon text-white border-primaryNeon shadow-md shadow-primaryNeon/40' : 'bg-white/50 dark:bg-white/5 text-slate-800 dark:text-slate-200 border-slate-900/10 dark:border-white/10 hover:border-primaryNeon/60'; ?>">
                                <?= htmlspecialchars($shortLabel); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php elseif ($max_episode > 0): ?>
                <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200 mb-3">Pilih Episode Lain (1 - <?= $max_episode; ?>):</h3>
                <div class="grid grid-cols-6 sm:grid-cols-12 gap-2">
                    <?php for ($i = 1; $i <= $max_episode; $i++): 
                        $is_uploaded = in_array($i, $dbUploaded);
                        $is_active   = ($i === $ep);
                    ?>
                        <?php if ($is_uploaded): ?>
                            <a href="watch.php?id=<?= $id; ?>&ep=<?= $i; ?>" class="py-2.5 text-center rounded-xl text-xs font-bold border transition-all <?= $is_active ? 'bg-primaryNeon text-white border-primaryNeon shadow-md shadow-primaryNeon/40' : 'bg-white/50 dark:bg-white/5 text-slate-800 dark:text-slate-200 border-slate-900/10 dark:border-white/10 hover:border-primaryNeon/60'; ?>">
                                <?= $i; ?>
                            </a>
                        <?php else: ?>
                            <span class="py-2.5 text-center rounded-xl text-xs font-bold bg-slate-900/5 dark:bg-white/[0.02] text-slate-400 dark:text-slate-600 border border-slate-900/5 dark:border-white/5 cursor-not-allowed select-none" title="Episode belum dirilis">
                                <?= $i; ?>
                            </span>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Link Download -->
        <?php if ($isApi && !empty($downloads)): ?>
        <div class="bg-white/60 dark:bg-cardBg/45 backdrop-blur-xl border border-slate-900/10 dark:border-white/10 rounded-3xl p-6 shadow-xl">
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100 mb-4 flex items-center gap-2">
                <i class="fa-solid fa-download text-accentNeon"></i> Link Download Episode
            </h3>
            <div class="space-y-2.5">
                <?php foreach ($downloads as $dl): ?>
                    <div class="flex items-center flex-wrap gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-900/10 dark:bg-white/10 text-xs font-extrabold min-w-[65px] text-center">
                            <?= htmlspecialchars($dl['title'] ?? ''); ?>
                        </span>
                        <?php foreach ($dl['urls'] ?? [] as $u): ?>
                            <a href="<?= htmlspecialchars($u['url'] ?? '#'); ?>" target="_blank" rel="noopener"
                               class="px-3 py-1.5 rounded-xl bg-white/50 dark:bg-white/5 hover:border-accentNeon border border-slate-900/10 dark:border-white/10 text-xs font-semibold transition-colors">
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
    <div id="xpToast" class="fixed bottom-6 right-6 z-50 bg-white/80 dark:bg-slate-900/80 backdrop-blur-xl border border-primaryNeon text-slate-900 dark:text-white px-5 py-3.5 rounded-2xl shadow-2xl flex items-center gap-3 transition-all duration-500">
        <div class="w-8 h-8 rounded-full bg-amber-500/20 text-amber-400 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-bolt"></i>
        </div>
        <div class="text-xs">
            <p class="font-bold text-primaryNeon">+25 EXP Nonton!</p>
            <p class="text-slate-600 dark:text-slate-300">Rank <?= htmlspecialchars($xpAddedInfo['rank']); ?> (<?= number_format($xpAddedInfo['current_xp']); ?> XP)</p>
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

        // 3. Ganti Server Streaming via AJAX tanpa reload halaman
        const serverBtns       = document.querySelectorAll('.server-btn');
        const streamIframe     = document.getElementById('streamIframe');
        const playerLoader     = document.getElementById('playerLoader');
        const emptyNotice      = document.getElementById('emptyStreamNotice');
        const openNewTabBtn    = document.getElementById('openNewTabBtn');
        const serverStatusText = document.getElementById('serverStatusText');

        const activeBtnClass   = 'server-btn px-3.5 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer bg-emerald-500 text-white border-emerald-400 shadow-md shadow-emerald-500/30';
        const inactiveBtnClass = 'server-btn px-3.5 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer bg-white/50 dark:bg-white/5 text-slate-800 dark:text-slate-200 border-slate-900/10 dark:border-white/10 hover:border-primaryNeon';

        serverBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const sId = btn.dataset.serverId;
                if (!sId) return;

                serverBtns.forEach(b => b.className = inactiveBtnClass);
                btn.className = activeBtnClass;

                if (playerLoader) playerLoader.classList.remove('hidden');
                if (serverStatusText) serverStatusText.textContent = 'Memuat server...';

                const nextUrl = new URL(window.location.href);
                nextUrl.searchParams.set('server', sId);
                window.history.replaceState({}, '', nextUrl);

                fetch(`watch.php?ajax_server=1&server=${encodeURIComponent(sId)}`)
                    .then(res => res.json())
                    .then(data => {
                        if (data.status === 'ok' && data.url) {
                            if (emptyNotice) emptyNotice.classList.add('hidden');
                            streamIframe.classList.remove('hidden');
                            streamIframe.src = data.url;
                            if (openNewTabBtn) {
                                openNewTabBtn.href = data.url;
                                openNewTabBtn.classList.remove('hidden');
                            }
                            if (serverStatusText) serverStatusText.textContent = 'Server aktif: ' + btn.textContent.trim();
                        } else {
                            if (serverStatusText) serverStatusText.textContent = 'Server gagal dimuat, coba mirror lain.';
                        }
                    })
                    .catch(() => {
                        if (serverStatusText) serverStatusText.textContent = 'Koneksi ke server gagal.';
                    })
                    .finally(() => {
                        if (playerLoader) playerLoader.classList.add('hidden');
                    });
            });
        });

        // 4. Tombol Favorit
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
                    btn.className = 'px-4 py-2 rounded-xl text-xs font-bold border transition-all flex items-center gap-1.5 cursor-pointer bg-accentNeon/20 border-accentNeon text-accentNeon';
                    icon.className = 'fa-solid fa-heart';
                    text.textContent = 'Difavoritkan';
                } else if (data.status === 'removed') {
                    btn.className = 'px-4 py-2 rounded-xl text-xs font-bold border transition-all flex items-center gap-1.5 cursor-pointer bg-white/50 dark:bg-white/10 border-slate-900/10 dark:border-white/15 text-slate-800 dark:text-slate-100 hover:border-accentNeon hover:text-accentNeon';
                    icon.className = 'fa-regular fa-heart';
                    text.textContent = 'Favorit';
                }
            })
            .catch(() => {});
        });

        // 5. Real-Time Ambient Glow (otomatis aktif jika player memakai tag <video>)
        document.addEventListener('DOMContentLoaded', () => {
            const video  = document.querySelector('video');
            const canvas = document.getElementById('ambientVideoCanvas');
            const poster = document.getElementById('ambientPosterGlow');

            if (!video || !canvas) return;

            const ctx = canvas.getContext('2d');
            canvas.width  = 32;
            canvas.height = 18;
            let ambientTimer = null;

            function syncAmbientFrame() {
                if (video.paused || video.ended) return;
                try {
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                    canvas.classList.remove('hidden');
                    if (poster) poster.classList.add('opacity-0');
                } catch (e) {
                    clearInterval(ambientTimer);
                }
            }

            video.addEventListener('play', () => {
                clearInterval(ambientTimer);
                ambientTimer = setInterval(syncAmbientFrame, 200);
            });
            video.addEventListener('pause', () => clearInterval(ambientTimer));
            video.addEventListener('ended', () => clearInterval(ambientTimer));
        });
    </script>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>
</body>
</html>