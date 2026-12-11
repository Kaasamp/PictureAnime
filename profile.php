<?php
require_once __DIR__ . '/session_config.php';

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
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8mb4");

require_once 'funtion.php';
ensureBorderSchema($conn);

// Cek session login
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$username_session = $_SESSION['username'] ?? $_SESSION['user'] ?? null;

$userData = null;
if (!empty($user_id)) {
    $safeId = intval($user_id);
    $queryUser = mysqli_query($conn, "SELECT * FROM users WHERE id = '$safeId'");
    if ($queryUser && mysqli_num_rows($queryUser) > 0) {
        $userData = mysqli_fetch_assoc($queryUser);
    }
} elseif (!empty($username_session)) {
    $safeSessUser = mysqli_real_escape_string($conn, $username_session);
    $queryUser = mysqli_query($conn, "SELECT * FROM users WHERE username = '$safeSessUser'");
    if ($queryUser && mysqli_num_rows($queryUser) > 0) {
        $userData = mysqli_fetch_assoc($queryUser);
        $_SESSION['user_id'] = $userData['id'];
    }
}

if (!$userData) {
    header("Location: login.php");
    exit;
}

$success_msg  = "";
$error_msg    = "";
$current_id   = (int)$userData['id'];
$isAdmin      = (strtolower($userData['role'] ?? '') === 'admin');
$allRanks     = getRankList();
$allBorders   = getAllAvatarBorders();

// Handle Semua Aksi POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $unlockedIds = getUserUnlockedBorderIds($conn, $userData);

    // 1. User / Admin Memakai Border Pilihan Sendiri
    if (isset($_POST['equip_border'])) {
        $borderId = $_POST['equip_border'];
        if (isset($allBorders[$borderId]) && ($isAdmin || in_array($borderId, $unlockedIds))) {
            $safeBorder = mysqli_real_escape_string($conn, $borderId);
            mysqli_query($conn, "UPDATE users SET active_border = '$safeBorder' WHERE id = '$current_id'");
            $success_msg = "Border avatar diganti ke <strong>" . htmlspecialchars($allBorders[$borderId]['name']) . "</strong>.";
        } else {
            $error_msg = "Kamu belum membuka border tersebut.";
        }
    }

    // 2. Klaim Border Hadiah Misi
    if (isset($_POST['claim_mission_border'])) {
        $borderId = $_POST['claim_mission_border'];
        if (isset($allBorders[$borderId]) && $allBorders[$borderId]['category'] === 'mission') {
            $progress = getUserMissionProgress($conn, $userData, $allBorders[$borderId]);
            if ($progress['completed'] || $isAdmin) {
                $safeBorder = mysqli_real_escape_string($conn, $borderId);
                mysqli_query($conn, "INSERT IGNORE INTO user_borders (user_id, border_id, source) VALUES ('$current_id', '$safeBorder', 'mission')");
                mysqli_query($conn, "UPDATE users SET active_border = '$safeBorder' WHERE id = '$current_id'");
                $success_msg = "Misi selesai! Border <strong>" . htmlspecialchars($allBorders[$borderId]['name']) . "</strong> terpasang.";
            } else {
                $error_msg = "Syarat misi belum terpenuhi.";
            }
        }
    }

    // 3. Khusus Admin: Ganti Rank Sendiri Sesuka Hati
    if (isset($_POST['quick_rank']) && $isAdmin) {
        $targetRank = $_POST['quick_rank'];
        foreach ($allRanks as $r) {
            if ($r['rank'] === $targetRank) {
                $newXp    = (int)$r['min_xp'];
                $newLevel = mysqli_real_escape_string($conn, "Rank " . $r['rank'] . " - " . $r['title']);
                mysqli_query($conn, "UPDATE users SET xp = '$newXp', level = '$newLevel' WHERE id = '$current_id'");
                $success_msg = "Mode Admin: Rank diubah ke Rank " . htmlspecialchars($r['rank']) . ".";
                break;
            }
        }
    }

    // 4. Khusus Admin: Berikan Border Berbayar / Eksklusif ke Member
    if (isset($_POST['admin_grant_border']) && $isAdmin) {
        $targetUser  = mysqli_real_escape_string($conn, trim($_POST['target_username'] ?? ''));
        $grantBorder = $_POST['grant_border_id'] ?? '';
        if (!empty($targetUser) && isset($allBorders[$grantBorder])) {
            $uRes = mysqli_query($conn, "SELECT id, username FROM users WHERE username = '$targetUser' LIMIT 1");
            if ($uRes && $uRow = mysqli_fetch_assoc($uRes)) {
                $targetUid  = (int)$uRow['id'];
                $safeBorder = mysqli_real_escape_string($conn, $grantBorder);
                mysqli_query($conn, "INSERT IGNORE INTO user_borders (user_id, border_id, source) VALUES ('$targetUid', '$safeBorder', 'paid')");
                $success_msg = "Border <strong>" . htmlspecialchars($allBorders[$grantBorder]['name']) . "</strong> dibuka untuk <strong>" . htmlspecialchars($uRow['username']) . "</strong>.";
            } else {
                $error_msg = "Username tujuan tidak ditemukan.";
            }
        }
    }

    // 5. Simpan Pengaturan Profil
    if (isset($_POST['save_profile'])) {
        $rawUsername   = trim($_POST['username'] ?? '');
        $username_baru = mysqli_real_escape_string($conn, $rawUsername);

        if ($rawUsername !== '' && $rawUsername !== ($userData['username'] ?? '')) {
            $cekUser = mysqli_query($conn, "SELECT id FROM users WHERE username = '$username_baru' AND id != '$current_id' LIMIT 1");
            if ($cekUser && mysqli_num_rows($cekUser) > 0) {
                $error_msg = "Username <strong>" . htmlspecialchars($rawUsername) . "</strong> sudah digunakan.";
            }
        }

        if (empty($error_msg) && !empty($_FILES['avatar']['name'])) {
            if ($_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $target_dir = "assets/img/avatar/";
                if (!is_dir($target_dir)) {
                    mkdir($target_dir, 0755, true);
                }

                $file_extension     = strtolower(pathinfo($_FILES["avatar"]["name"], PATHINFO_EXTENSION));
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                if (in_array($file_extension, $allowed_extensions)) {
                    $new_filename = "avatar_" . $current_id . "_" . time() . "." . $file_extension;
                    $target_file  = $target_dir . $new_filename;

                    if (move_uploaded_file($_FILES["avatar"]["tmp_name"], $target_file)) {
                        $oldAvatar = trim((string)($userData['avatar'] ?? ''));
                        if ($oldAvatar !== '' && !preg_match('/^https?:\/\//i', $oldAvatar)) {
                            $candidates = [
                                $oldAvatar,
                                $target_dir . basename($oldAvatar),
                                "img/avatar/" . basename($oldAvatar)
                            ];
                            foreach ($candidates as $cand) {
                                if (file_exists($cand) && is_file($cand)) {
                                    @unlink($cand);
                                    break;
                                }
                            }
                        }

                        $safeAvatarPath = mysqli_real_escape_string($conn, $target_file);
                        mysqli_query($conn, "UPDATE users SET avatar = '$safeAvatarPath' WHERE id = '$current_id'");
                    } else {
                        $error_msg = "Gagal mengunggah foto profil ke folder assets/img/avatar/.";
                    }
                } else {
                    $error_msg = "Format file tidak didukung! Gunakan JPG, JPEG, PNG, WEBP, atau GIF.";
                }
            } else {
                $error_msg = "Terjadi kesalahan saat mengunggah file (Kode: " . intval($_FILES['avatar']['error']) . ").";
            }
        }

        if (empty($error_msg) && !empty($username_baru)) {
            mysqli_query($conn, "UPDATE users SET username = '$username_baru' WHERE id = '$current_id'");
            $_SESSION['username'] = $rawUsername;
        }

        if (empty($error_msg)) {
            $success_msg = "Profil berhasil diperbarui.";
        }
    }

    $queryUser = mysqli_query($conn, "SELECT * FROM users WHERE id = '$current_id'");
    $userData  = mysqli_fetch_assoc($queryUser);
}

$current_xp   = (int)($userData['xp'] ?? 0);
$rankData     = getUserRankData($current_xp);
$unlockedIds  = getUserUnlockedBorderIds($conn, $userData);
$activeBorder = getActiveBorderData($conn, $userData);
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <title>Profil & Koleksi Border - PicterAnime</title>
    <link rel="icon" type="image/png" href="assets/img/PicterAnimeLogo.png">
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
            overscroll-behavior-y: contain;
            touch-action: manipulation;
            padding-bottom: calc(5rem + env(safe-area-inset-bottom, 0px));
        }
        @media (min-width: 768px) {
            body { padding-bottom: 0; overscroll-behavior-y: auto; }
        }
        button, a { -webkit-tap-highlight-color: transparent; user-select: none; }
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

        /* ==================== ANIMASI MINIMALIS & ANDROID ==================== */
        @keyframes navDrop {
            0% { opacity: 0; transform: translateY(-100%); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes cardRise {
            0% { opacity: 0; transform: translateY(16px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes shineSweep {
            0% { transform: translateX(-160%) skewX(-22deg); opacity: 0; }
            25% { opacity: 1; }
            100% { transform: translateX(280%) skewX(-22deg); opacity: 0; }
        }
        @keyframes themeSpin {
            0% { transform: rotate(0deg) scale(1); }
            50% { transform: rotate(180deg) scale(1.18); }
            100% { transform: rotate(360deg) scale(1); }
        }
        @keyframes modalPop {
            0% { opacity: 0; transform: scale(0.94) translateY(10px); }
            100% { opacity: 1; transform: scale(1) translateY(0); }
        }

        #scrollProgressBar {
            position: fixed;
            top: 0;
            left: 0;
            height: 2.5px;
            width: 0%;
            z-index: 999;
            background: #7c3aed;
            pointer-events: none;
            transition: width 0.08s linear;
        }

        header { animation: navDrop 0.45s cubic-bezier(0.22, 1, 0.36, 1) both; }
        .minimal-card { animation: cardRise 0.5s cubic-bezier(0.22, 1, 0.36, 1) both; }

        .border-card {
            position: relative;
            overflow: hidden;
            transition: transform 0.25s cubic-bezier(0.22, 1, 0.36, 1),
                        border-color 0.25s ease,
                        box-shadow 0.25s ease;
        }
        .border-card:active { transform: scale(0.97); }
        @media (hover: hover) and (pointer: fine) {
            .border-card:hover { transform: translateY(-4px); }
            .border-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                width: 48%;
                height: 100%;
                background: linear-gradient(
                    to right,
                    rgba(255, 255, 255, 0) 0%,
                    rgba(255, 255, 255, 0.16) 50%,
                    rgba(255, 255, 255, 0) 100%
                );
                transform: translateX(-160%) skewX(-22deg);
                z-index: 20;
                pointer-events: none;
            }
            .border-card:hover::before { animation: shineSweep 0.8s cubic-bezier(0.22, 1, 0.36, 1); }
        }

        #payModal.flex > div { animation: modalPop 0.24s cubic-bezier(0.22, 1, 0.36, 1) both; }
        .theme-spin { animation: themeSpin 0.45s cubic-bezier(0.34, 1.56, 0.64, 1); }

        @media (max-width: 767px) {
            header {
                padding-top: env(safe-area-inset-top, 0px);
                background: rgba(11, 15, 25, 0.94) !important;
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
            }
            header > div { height: 58px !important; }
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
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-[100dvh] flex flex-col justify-between transition-colors duration-300">

    <!-- Top Scroll Progress Bar -->
    <div id="scrollProgressBar" aria-hidden="true"></div>

    <!-- Header Navbar -->
    <header class="sticky top-0 z-50 bg-white/90 dark:bg-darkBg/90 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-6xl mx-auto px-3.5 sm:px-6 h-16 md:h-20 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <a href="index.php" aria-label="Kembali ke Beranda" class="md:hidden w-9 h-9 rounded-xl bg-slate-800/80 border border-slate-700/80 text-slate-100 flex items-center justify-center active:scale-90 transition-transform flex-shrink-0">
                    <i class="fa-solid fa-arrow-left text-xs"></i>
                </a>
                <span class="md:hidden text-sm font-extrabold text-white truncate">Profil</span>

                <a href="index.php" class="hidden md:flex items-center gap-3 flex-shrink-0 group">
                    <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-16 w-auto object-contain transition-transform duration-300 group-hover:scale-105" onerror="this.style.display='none'">
                </a>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0">
                <a href="pengaturan.php" aria-label="Pengaturan" class="w-9 h-9 md:w-10 md:h-10 rounded-xl md:rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:border-[#7c3aed] hover:text-[#8b5cf6] active:scale-90 transition-all" title="Pengaturan">
                    <i class="fa-solid fa-gear text-xs md:text-sm"></i>
                </a>
                <button id="themeToggleBtn" type="button" aria-label="Ganti Tema" class="w-9 h-9 md:w-10 md:h-10 rounded-xl md:rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 flex items-center justify-center text-amber-400 hover:border-[#7c3aed] active:scale-90 transition-all" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun text-xs md:text-sm"></i>
                </button>
                <a href="index.php" class="hidden md:flex px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-xl border border-slate-200 dark:border-slate-700 hover:border-[#7c3aed] active:scale-95 transition-all items-center gap-2">
                    <i class="fa-solid fa-arrow-left"></i> Beranda
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-6xl mx-auto px-3.5 sm:px-6 py-5 md:py-8 flex-grow w-full">

        <?php if (!empty($success_msg)): ?>
            <div class="minimal-card mb-4 sm:mb-6 p-3.5 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-500 dark:text-emerald-400 text-xs sm:text-sm flex items-center gap-2.5">
                <i class="fa-solid fa-circle-check flex-shrink-0"></i>
                <span><?= $success_msg; ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="minimal-card mb-4 sm:mb-6 p-3.5 rounded-2xl bg-red-500/10 border border-red-500/30 text-red-500 dark:text-red-400 text-xs sm:text-sm flex items-center gap-2.5">
                <i class="fa-solid fa-triangle-exclamation flex-shrink-0"></i>
                <span><?= $error_msg; ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 sm:gap-7 items-start">

            <!-- Kolom Kiri: Kartu Profil & Rank -->
            <div class="minimal-card lg:col-span-4 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl p-5 sm:p-6 text-center shadow-lg">
                <div class="relative w-32 mx-auto mb-3 pt-1 transition-transform duration-300 hover:scale-105">
                    <?= renderAvatarWithFrame($userData['avatar'] ?? '', $userData['username'] ?? 'U', $activeBorder, 'lg', $rankData['gradient']); ?>
                    <div class="relative z-20 -mt-3 inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-gradient-to-r <?= $rankData['gradient']; ?> text-white text-[10px] font-black tracking-wider shadow border-2 border-white dark:border-cardBg whitespace-nowrap">
                        <i class="fa-solid <?= $rankData['icon']; ?> text-[9px]"></i>
                        <span>RANK <?= htmlspecialchars($rankData['rank']); ?></span>
                    </div>
                </div>

                <p class="text-[11px] text-[#8b5cf6] font-bold mb-1">
                    Border: <?= htmlspecialchars($activeBorder['name']); ?>
                </p>
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white truncate"><?= htmlspecialchars($userData['username'] ?? ''); ?></h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 capitalize mt-0.5"><?= htmlspecialchars($userData['role'] ?? 'Member'); ?></p>

                <!-- Rank & Progress EXP -->
                <div class="mt-4 p-3.5 rounded-2xl bg-slate-100/80 dark:bg-slate-900/80 border border-slate-200 dark:border-slate-800 text-left">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Gelar Rank</span>
                            <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white">
                                <?= htmlspecialchars($rankData['title']); ?>
                            </h3>
                        </div>
                        <span class="text-xl font-black bg-gradient-to-br <?= $rankData['gradient']; ?> bg-clip-text text-transparent">
                            <?= htmlspecialchars($rankData['rank']); ?>
                        </span>
                    </div>

                    <div class="mt-3 pt-2.5 border-t border-slate-200 dark:border-slate-800">
                        <div class="flex justify-between text-[11px] mb-1.5">
                            <span class="text-slate-500 dark:text-slate-400 font-medium">EXP</span>
                            <span class="font-extrabold text-slate-800 dark:text-slate-200">
                                <?= number_format($rankData['current_xp']); ?>
                                <?= ($rankData['next_rank'] !== 'MAX') ? '/ ' . number_format($rankData['next_xp']) : ' (MAX)'; ?>
                            </span>
                        </div>
                        <div class="w-full h-2.5 bg-slate-200 dark:bg-slate-950 rounded-full overflow-hidden">
                            <div class="h-full rounded-full bg-gradient-to-r <?= $rankData['gradient']; ?> transition-all duration-700" style="width: <?= $rankData['percent']; ?>%;"></div>
                        </div>
                        <div class="flex justify-between items-center mt-1.5 text-[10px] text-slate-500 dark:text-slate-400">
                            <?php if ($rankData['next_rank'] !== 'MAX'): ?>
                                <span><?= number_format($rankData['xp_remaining']); ?> XP ke Rank <strong class="text-[#8b5cf6]"><?= $rankData['next_rank']; ?></strong></span>
                                <span class="font-extrabold text-[#8b5cf6]"><?= $rankData['percent']; ?>%</span>
                            <?php else: ?>
                                <span class="text-amber-500 font-bold w-full text-center">Rank Maksimal</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <a href="logout.php" class="mt-4 w-full min-h-[42px] py-2.5 rounded-xl bg-red-500/10 hover:bg-red-500/20 text-red-500 dark:text-red-400 border border-red-500/30 text-xs font-bold active:scale-95 transition-all flex items-center justify-center gap-2">
                    <i class="fa-solid fa-right-from-bracket"></i> Keluar Akun
                </a>
            </div>

            <!-- Kolom Kanan: Border + Hierarki Rank + Pengaturan Profil -->
            <div class="lg:col-span-8 flex flex-col gap-5 sm:gap-6">

                <!-- Koleksi Border Avatar -->
                <div class="minimal-card bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl p-4 sm:p-6 shadow-lg" style="animation-delay: 60ms;">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                        <div>
                            <h3 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                <i class="fa-solid fa-circle-dot text-[#8b5cf6] text-sm"></i>
                                Koleksi Border Avatar
                            </h3>
                            <p class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                <?= $isAdmin ? 'Mode Admin: Semua border terbuka.' : 'Pilih border yang sudah terbuka atau selesaikan misi.'; ?>
                            </p>
                        </div>

                        <div class="flex items-center gap-1 overflow-x-auto no-scrollbar bg-slate-100 dark:bg-slate-900 p-1 rounded-xl border border-slate-200 dark:border-slate-800 text-[11px] font-bold">
                            <button type="button" onclick="filterBorders('all', this)" class="border-tab btn-ref-purple px-3 py-1.5 rounded-lg whitespace-nowrap">Semua</button>
                            <button type="button" onclick="filterBorders('rank', this)" class="border-tab px-3 py-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-[#8b5cf6] active:scale-95 transition-all whitespace-nowrap">Rank</button>
                            <button type="button" onclick="filterBorders('mission', this)" class="border-tab px-3 py-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-[#8b5cf6] active:scale-95 transition-all whitespace-nowrap">Misi</button>
                            <button type="button" onclick="filterBorders('paid', this)" class="border-tab px-3 py-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-[#8b5cf6] active:scale-95 transition-all whitespace-nowrap">Berbayar</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 sm:gap-3.5">
                        <?php foreach ($allBorders as $bId => $b): 
                            $isUnlocked = $isAdmin || in_array($bId, $unlockedIds);
                            $isEquipped = ($activeBorder['id'] === $bId);
                            $missionProg = ($b['category'] === 'mission') ? getUserMissionProgress($conn, $userData, $b) : null;
                        ?>
                            <div data-cat="<?= htmlspecialchars($b['category']); ?>" class="border-card rounded-2xl p-3 sm:p-3.5 border flex flex-col justify-between text-center
                                <?= $isEquipped 
                                    ? 'bg-[#7c3aed]/10 border-2 border-[#7c3aed]' 
                                    : ($isUnlocked 
                                        ? 'bg-slate-50 dark:bg-slate-900/70 border-slate-200 dark:border-slate-800 hover:border-[#7c3aed]/50' 
                                        : 'bg-slate-100/50 dark:bg-slate-950/60 border-slate-200/70 dark:border-slate-800/60'); ?>">

                                <div class="flex items-center justify-between mb-2">
                                    <?php if ($b['category'] === 'rank'): ?>
                                        <span class="px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase bg-indigo-500/15 text-indigo-400">
                                            Rank <?= htmlspecialchars($b['req_rank']); ?>
                                        </span>
                                    <?php elseif ($b['category'] === 'mission'): ?>
                                        <span class="px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase bg-emerald-500/15 text-emerald-400">
                                            Misi
                                        </span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase bg-amber-500/15 text-amber-400">
                                            <?= htmlspecialchars($b['price']); ?>
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($isEquipped): ?>
                                        <span class="text-[10px] font-extrabold text-[#8b5cf6]"><i class="fa-solid fa-circle-check"></i></span>
                                    <?php elseif (!$isUnlocked): ?>
                                        <span class="text-[10px] text-slate-400"><i class="fa-solid fa-lock"></i></span>
                                    <?php endif; ?>
                                </div>

                                <div class="my-1 flex justify-center <?= !$isUnlocked ? 'opacity-70' : ''; ?>">
                                    <?= renderAvatarWithFrame($userData['avatar'] ?? '', $userData['username'] ?? 'U', $b, 'md', $rankData['gradient']); ?>
                                </div>

                                <div class="mt-2">
                                    <h4 class="text-xs font-extrabold text-slate-900 dark:text-white truncate"><?= htmlspecialchars($b['name']); ?></h4>
                                    <p class="text-[10px] text-slate-500 dark:text-slate-400 line-clamp-2 mt-0.5 min-h-[26px]"><?= htmlspecialchars($b['desc']); ?></p>
                                </div>

                                <div class="mt-2.5 pt-2 border-t border-slate-200/70 dark:border-slate-800">
                                    <?php if ($isEquipped): ?>
                                        <button type="button" disabled class="w-full py-1.5 rounded-xl bg-[#7c3aed]/20 text-[#a78bfa] text-[11px] font-extrabold cursor-default">
                                            Dipakai
                                        </button>
                                    <?php elseif ($isUnlocked): ?>
                                        <form method="POST">
                                            <button type="submit" name="equip_border" value="<?= htmlspecialchars($bId); ?>" class="w-full py-1.5 rounded-xl bg-slate-200 hover:bg-[#7c3aed] dark:bg-slate-800 dark:hover:bg-[#7c3aed] text-slate-800 hover:text-white dark:text-slate-200 text-[11px] font-bold active:scale-95 transition-all cursor-pointer">
                                                Gunakan
                                            </button>
                                        </form>
                                    <?php elseif ($b['category'] === 'mission'): ?>
                                        <?php if ($missionProg['completed']): ?>
                                            <form method="POST">
                                                <button type="submit" name="claim_mission_border" value="<?= htmlspecialchars($bId); ?>" class="w-full py-1.5 rounded-xl bg-emerald-500 hover:bg-emerald-600 active:scale-95 text-white text-[11px] font-extrabold transition-all cursor-pointer">
                                                    Klaim
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <div class="w-full py-1.5 rounded-xl bg-slate-200/70 dark:bg-slate-900 text-slate-500 text-[10px] font-bold">
                                                <?= $missionProg['current']; ?> / <?= $missionProg['target']; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php elseif ($b['category'] === 'paid'): ?>
                                        <button type="button" onclick="openPayModal('<?= htmlspecialchars($b['name']); ?>', '<?= htmlspecialchars($b['price']); ?>')" class="w-full py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 active:scale-95 text-slate-950 text-[11px] font-extrabold transition-all cursor-pointer">
                                            <?= htmlspecialchars($b['price']); ?>
                                        </button>
                                    <?php else: ?>
                                        <div class="w-full py-1.5 rounded-xl bg-slate-200/70 dark:bg-slate-900 text-slate-500 text-[10px] font-bold">
                                            Rank <?= htmlspecialchars($b['req_rank']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Hierarki Rank -->
                <div class="minimal-card bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl p-4 sm:p-6 shadow-lg" style="animation-delay: 120ms;">
                    <div class="mb-3.5">
                        <h3 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-trophy text-amber-400 text-sm"></i>
                            Hierarki Rank (F – SSS+)
                        </h3>
                        <p class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            <?= $isAdmin ? 'Mode Admin: Ketuk rank untuk mengganti rank secara instan.' : 'Tonton anime untuk menambah EXP dan menaikkan rank.'; ?>
                        </p>
                    </div>

                    <form method="POST">
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                            <?php foreach ($allRanks as $r): 
                                $isUnlocked = $current_xp >= $r['min_xp'];
                                $isCurrent  = $rankData['rank'] === $r['rank'];
                            ?>
                                <?php if ($isAdmin): ?>
                                    <button type="submit" name="quick_rank" value="<?= htmlspecialchars($r['rank']); ?>" class="p-2.5 rounded-xl border text-center active:scale-95 transition-all cursor-pointer <?= $isCurrent ? 'bg-slate-100 dark:bg-slate-900 border-2 ' . $r['ring'] : 'bg-slate-50 dark:bg-slate-900/60 border-slate-200 dark:border-slate-800 hover:border-[#7c3aed]'; ?>">
                                <?php else: ?>
                                    <div class="p-2.5 rounded-xl border text-center <?= $isCurrent ? 'bg-slate-100 dark:bg-slate-900 border-2 ' . $r['ring'] : ($isUnlocked ? 'bg-slate-50 dark:bg-slate-900/60 border-slate-200 dark:border-slate-800' : 'bg-slate-100/40 dark:bg-slate-950/50 border-slate-200/60 dark:border-slate-800/50 opacity-55'); ?>">
                                <?php endif; ?>
                                    <div class="text-xs sm:text-sm font-black bg-gradient-to-r <?= $r['gradient']; ?> bg-clip-text text-transparent"><?= $r['rank']; ?></div>
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400 truncate"><?= $r['title']; ?></div>
                                    <div class="text-[9px] font-bold text-amber-500 mt-0.5"><?= number_format($r['min_xp']); ?> XP</div>
                                <?= $isAdmin ? '</button>' : '</div>'; ?>
                            <?php endforeach; ?>
                        </div>
                    </form>
                </div>

                <!-- Panel Admin Beri Border -->
                <?php if ($isAdmin): ?>
                <div class="minimal-card bg-white dark:bg-cardBg border border-amber-500/40 rounded-2xl p-4 sm:p-6 shadow-lg">
                    <h3 class="text-sm sm:text-base font-extrabold text-amber-400 mb-3 flex items-center gap-2">
                        <i class="fa-solid fa-key"></i> Admin: Buka Border Member
                    </h3>
                    <form method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <input type="text" name="target_username" placeholder="Username member..." class="bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-3.5 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-amber-400" required>
                        <select name="grant_border_id" class="bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-3.5 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-amber-400">
                            <?php foreach ($allBorders as $bId => $b): if ($b['category'] === 'paid'): ?>
                                <option value="<?= htmlspecialchars($bId); ?>"><?= htmlspecialchars($b['name']); ?> (<?= htmlspecialchars($b['price']); ?>)</option>
                            <?php endif; endforeach; ?>
                        </select>
                        <button type="submit" name="admin_grant_border" class="py-2.5 px-4 bg-amber-500 hover:bg-amber-600 active:scale-95 text-slate-950 font-extrabold text-xs rounded-xl transition-all cursor-pointer">
                            Aktifkan Border
                        </button>
                    </form>
                </div>
                <?php endif; ?>

                <!-- Pengaturan Profil -->
                <div class="minimal-card bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl p-4 sm:p-6 shadow-lg" style="animation-delay: 180ms;">
                    <h3 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-user-gear text-[#8b5cf6] text-sm"></i>
                        Pengaturan Profil
                    </h3>

                    <form action="" method="POST" enctype="multipart/form-data" class="flex flex-col gap-3.5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Username</label>
                                <input type="text" name="username" value="<?= htmlspecialchars($userData['username'] ?? ''); ?>" class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-3.5 text-xs sm:text-sm text-slate-900 dark:text-slate-200 focus:outline-none focus:border-[#7c3aed] transition-all" required>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Role</label>
                                <input type="text" value="<?= ucfirst(htmlspecialchars($userData['role'] ?? 'member')); ?>" class="w-full bg-slate-100/60 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800 rounded-xl py-2.5 px-3.5 text-xs sm:text-sm text-slate-500 cursor-not-allowed" disabled>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Foto / GIF Profil</label>
                            <input type="file" name="avatar" accept="image/*" class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2 px-3 text-xs text-slate-500 dark:text-slate-400 file:mr-3 file:py-1.5 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#7c3aed] file:text-white hover:file:bg-[#8b5cf6] file:cursor-pointer">
                        </div>

                        <div class="pt-1">
                            <button type="submit" name="save_profile" class="btn-ref-purple w-full sm:w-auto px-6 py-2.5 font-extrabold text-xs rounded-xl flex items-center justify-center gap-2 cursor-pointer">
                                <i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>

            </div>
        </div>
    </main>

    <!-- Android / Mobile Floating Pill Bottom Nav -->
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
            <a href="profile.php" class="flex flex-col items-center justify-center gap-1 text-[#a78bfa] active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center bg-[#7c3aed]/25">
                    <i class="fa-solid fa-user text-sm"></i>
                </span>
                <span>Profil</span>
            </a>
        </div>
    </nav>

    <!-- Modal Pembayaran Border Berbayar -->
    <div id="payModal" class="fixed inset-0 z-[100] bg-black/75 backdrop-blur-md hidden items-center justify-center p-4">
        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-700 rounded-2xl max-w-md w-full p-5 sm:p-6 shadow-2xl text-center">
            <div class="w-12 h-12 mx-auto rounded-2xl bg-amber-500/20 text-amber-400 flex items-center justify-center text-xl mb-3">
                <i class="fa-solid fa-crown"></i>
            </div>
            <h3 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white">Beli Border Eksklusif</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                Border <strong id="modalBorderName" class="text-[#8b5cf6]"></strong> seharga <strong id="modalBorderPrice" class="text-amber-500"></strong>.
            </p>
            <div class="my-4 p-3.5 rounded-xl bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-left text-xs space-y-1.5 text-slate-600 dark:text-slate-300">
                <p>1. Transfer sesuai nominal ke Dana / GoPay / QRIS Admin.</p>
                <p>2. Kirim bukti bayar + username <strong><?= htmlspecialchars($userData['username']); ?></strong> ke Admin.</p>
                <p>3. Akses border akan dibuka permanen oleh Admin.</p>
            </div>
            <button type="button" onclick="closePayModal()" class="w-full py-2.5 bg-slate-200 hover:bg-slate-300 dark:bg-slate-800 dark:hover:bg-slate-700 active:scale-95 text-slate-800 dark:text-white font-bold text-xs rounded-xl transition-all cursor-pointer">
                Tutup
            </button>
        </div>
    </div>

    <script>
        const progressBar = document.getElementById('scrollProgressBar');
        window.addEventListener('scroll', () => {
            if (!progressBar) return;
            const docHeight = document.documentElement.scrollHeight - window.innerHeight;
            const scrolled = docHeight > 0 ? (window.scrollY / docHeight) * 100 : 0;
            progressBar.style.width = scrolled + '%';
        }, { passive: true });

        function filterBorders(cat, btn) {
            document.querySelectorAll('.border-tab').forEach(el => {
                el.className = 'border-tab px-3 py-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-[#8b5cf6] active:scale-95 transition-all whitespace-nowrap';
            });
            btn.className = 'border-tab btn-ref-purple px-3 py-1.5 rounded-lg whitespace-nowrap';

            document.querySelectorAll('.border-card').forEach(card => {
                if (cat === 'all' || card.dataset.cat === cat) {
                    card.classList.remove('hidden');
                    card.style.animation = 'none';
                    void card.offsetWidth;
                    card.style.animation = 'cardRise 0.3s cubic-bezier(0.22, 1, 0.36, 1) both';
                } else {
                    card.classList.add('hidden');
                }
            });
        }

        const payModal = document.getElementById('payModal');
        function openPayModal(name, price) {
            document.getElementById('modalBorderName').textContent = name;
            document.getElementById('modalBorderPrice').textContent = price;
            payModal.classList.remove('hidden');
            payModal.classList.add('flex');
        }
        function closePayModal() {
            payModal.classList.add('hidden');
            payModal.classList.remove('flex');
        }
        payModal?.addEventListener('click', (e) => {
            if (e.target === payModal) closePayModal();
        });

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
            themeIcon.classList.remove('theme-spin');
            void themeIcon.offsetWidth;
            themeIcon.classList.add('theme-spin');
        });
    </script>
</body>
</html>