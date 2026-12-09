<?php
session_start();
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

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
            $success_msg = "Border avatar berhasil diganti ke <strong>" . htmlspecialchars($allBorders[$borderId]['name']) . "</strong>!";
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
                $success_msg = "Selamat! Misi selesai dan border <strong>" . htmlspecialchars($allBorders[$borderId]['name']) . "</strong> langsung terpasang!";
            } else {
                $error_msg = "Syarat misi belum terpenuhi!";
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
                $success_msg = "Mode Admin: Rank diubah ke Rank " . htmlspecialchars($r['rank']) . "!";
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
                $success_msg = "Berhasil membuka border <strong>" . htmlspecialchars($allBorders[$grantBorder]['name']) . "</strong> untuk user <strong>" . htmlspecialchars($uRow['username']) . "</strong>!";
            } else {
                $error_msg = "Username tujuan tidak ditemukan.";
            }
        }
    }

    // 5. Simpan Pengaturan Profil (Username & Upload Avatar ke assets/img/avatar/)
    if (isset($_POST['save_profile'])) {
        $rawUsername   = trim($_POST['username'] ?? '');
        $username_baru = mysqli_real_escape_string($conn, $rawUsername);

        // Cek apakah username baru sudah dipakai user lain
        if ($rawUsername !== '' && $rawUsername !== ($userData['username'] ?? '')) {
            $cekUser = mysqli_query($conn, "SELECT id FROM users WHERE username = '$username_baru' AND id != '$current_id' LIMIT 1");
            if ($cekUser && mysqli_num_rows($cekUser) > 0) {
                $error_msg = "Username <strong>" . htmlspecialchars($rawUsername) . "</strong> sudah digunakan akun lain.";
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
                        // Hapus file avatar lama jika ada di folder lokal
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
            $success_msg = "Profil berhasil diperbarui!";
        }
    }

    // Refresh data terbaru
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil & Koleksi Border - Picter Anime</title>
    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.documentElement.classList.remove('dark');
        } else {
            document.documentElement.classList.add('dark');
        }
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
        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(200%); }
        }
        .animate-shimmer { animation: shimmer 2.2s infinite linear; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300">

    <!-- Header -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <!-- Brand Logo -->
            <a href="index.php" class="flex items-center gap-3 flex-shrink-0">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-20 sm:h--24 w-37 object-contain">
            </a>

            <div class="flex items-center gap-3">
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all" title="Ganti Mode Gelap / Terang">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>
                <a href="index.php" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-xl transition-all border border-slate-300 dark:border-slate-700 flex items-center gap-2">
                    <i class="fa-solid fa-arrow-left"></i> Beranda
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex-grow w-full">
        
        <?php if (!empty($success_msg)): ?>
            <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/30 text-emerald-600 dark:text-emerald-400 rounded-2xl text-sm flex items-center gap-3">
                <i class="fa-solid fa-circle-check text-lg"></i> <span><?= $success_msg; ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="mb-6 p-4 bg-red-500/10 border border-red-500/30 text-red-600 dark:text-red-400 rounded-2xl text-sm flex items-center gap-3">
                <i class="fa-solid fa-triangle-exclamation text-lg"></i> <span><?= $error_msg; ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            
            <!-- Kolom Kiri (4 Kolom): Preview Avatar + Border Aktif + Info Rank -->
            <div class="lg:col-span-4 relative overflow-hidden bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 text-center shadow-xl dark:shadow-2xl">
                
                <div class="absolute -top-20 left-1/2 -translate-x-1/2 w-64 h-64 rounded-full bg-gradient-to-tr <?= $rankData['gradient']; ?> opacity-15 blur-3xl pointer-events-none"></div>

                <div class="relative z-10">
                    <!-- Avatar dengan Border yang Sedang Dipakai -->
                    <div class="relative w-36 mx-auto mb-3 pt-2">
                        <?= renderAvatarWithFrame($userData['avatar'] ?? '', $userData['username'] ?? 'U', $activeBorder, 'lg', $rankData['gradient']); ?>

                        <!-- Mini Floating Rank Emblem -->
                        <div class="relative z-20 -mt-3 inline-flex items-center gap-1.5 px-3.5 py-1 rounded-full bg-gradient-to-r <?= $rankData['gradient']; ?> text-white text-[11px] font-black tracking-widest shadow-lg border-2 border-white dark:border-cardBg whitespace-nowrap">
                            <i class="fa-solid <?= $rankData['icon']; ?> text-[10px]"></i>
                            <span>RANK <?= htmlspecialchars($rankData['rank']); ?></span>
                        </div>
                    </div>

                    <p class="text-[11px] text-primaryNeon font-bold mb-2">
                        <i class="fa-solid fa-wand-sparkles mr-1"></i> Border: <?= htmlspecialchars($activeBorder['name']); ?>
                    </p>

                    <h2 class="text-xl font-extrabold text-slate-900 dark:text-white truncate"><?= htmlspecialchars($userData['username'] ?? ''); ?></h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 capitalize"><?= htmlspecialchars($userData['role'] ?? 'Member'); ?> • PicterAnime</p>

                    <!-- Showcase Box Rank Saat Ini -->
                    <div class="mt-5 p-4 rounded-2xl bg-slate-100/80 dark:bg-slate-900/80 border border-slate-200 dark:border-slate-800/90">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3 text-left">
                                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br <?= $rankData['gradient']; ?> flex items-center justify-center text-white text-lg shadow-lg <?= $rankData['glow']; ?> flex-shrink-0">
                                    <i class="fa-solid <?= $rankData['icon']; ?>"></i>
                                </div>
                                <div>
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Gelar Rank</span>
                                    <h3 class="text-sm font-extrabold text-slate-900 dark:text-white leading-tight">
                                        <?= htmlspecialchars($rankData['title']); ?>
                                    </h3>
                                </div>
                            </div>
                            <span class="text-2xl font-black bg-gradient-to-br <?= $rankData['gradient']; ?> bg-clip-text text-transparent">
                                <?= htmlspecialchars($rankData['rank']); ?>
                            </span>
                        </div>

                        <!-- Progress Bar XP -->
                        <div class="mt-4 pt-3 border-t border-slate-200/80 dark:border-slate-800">
                            <div class="flex justify-between items-center text-[11px] mb-1.5">
                                <span class="font-semibold text-slate-500 dark:text-slate-400">Total EXP</span>
                                <span class="font-extrabold text-slate-800 dark:text-slate-200">
                                    <?= number_format($rankData['current_xp']); ?>
                                    <?= ($rankData['next_rank'] !== 'MAX') ? '/ ' . number_format($rankData['next_xp']) . ' XP' : 'XP (MAX)'; ?>
                                </span>
                            </div>

                            <div class="w-full h-3 bg-slate-200 dark:bg-slate-950 rounded-full overflow-hidden p-0.5 border border-slate-300/70 dark:border-slate-800">
                                <div class="relative h-full rounded-full bg-gradient-to-r <?= $rankData['gradient']; ?> transition-all duration-700 overflow-hidden" style="width: <?= $rankData['percent']; ?>%;">
                                    <div class="absolute inset-0 bg-gradient-to-r from-transparent via-white/40 to-transparent animate-shimmer"></div>
                                </div>
                            </div>

                            <div class="flex justify-between items-center mt-2 text-[10px]">
                                <?php if ($rankData['next_rank'] !== 'MAX'): ?>
                                    <span class="text-slate-500 dark:text-slate-400">
                                        Butuh <strong class="text-slate-800 dark:text-white"><?= number_format($rankData['xp_remaining']); ?> XP</strong> ke <strong class="text-primaryNeon">Rank <?= $rankData['next_rank']; ?></strong>
                                    </span>
                                    <span class="font-extrabold text-primaryNeon"><?= $rankData['percent']; ?>%</span>
                                <?php else: ?>
                                    <span class="text-amber-500 dark:text-amber-400 font-bold w-full text-center">Rank Tertinggi Tercapai!</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="mt-5">
                        <a href="logout.php" class="w-full py-2.5 bg-red-500/10 hover:bg-red-500/20 text-red-500 dark:text-red-400 border border-red-500/30 rounded-xl text-xs font-bold transition-all flex items-center justify-center gap-2">
                            <i class="fa-solid fa-right-from-bracket"></i> Keluar Akun
                        </a>
                    </div>
                </div>
            </div>

            <!-- Kolom Kanan (8 Kolom): Koleksi Border + Hierarki Rank + Pengaturan Profil -->
            <div class="lg:col-span-8 flex flex-col gap-8">
                
                <!-- ===== SECTION 1: KOLEKSI & GANTI BORDER AVATAR ===== -->
                <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 sm:p-8 shadow-xl dark:shadow-2xl">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
                        <div>
                            <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                                <span class="w-8 h-8 rounded-xl bg-primaryNeon/15 text-primaryNeon flex items-center justify-center">
                                    <i class="fa-solid fa-circle-dot"></i>
                                </span>
                                Koleksi Border Avatar
                            </h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                <?= $isAdmin ? 'Mode Admin: Semua border terbuka dan bisa diganti sesuka hati.' : 'Ganti border avatar milikmu dari hadiah Rank, Misi, atau Eksklusif Berbayar.'; ?>
                            </p>
                        </div>

                        <!-- Filter Tab Kategori Border -->
                        <div class="flex flex-wrap gap-1.5 bg-slate-100 dark:bg-slate-900 p-1 rounded-xl border border-slate-200 dark:border-slate-800 text-[11px] font-bold">
                            <button type="button" onclick="filterBorders('all', this)" class="border-tab px-3 py-1.5 rounded-lg bg-primaryNeon text-white transition-all">Semua</button>
                            <button type="button" onclick="filterBorders('rank', this)" class="border-tab px-3 py-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-primaryNeon transition-all">Rank</button>
                            <button type="button" onclick="filterBorders('mission', this)" class="border-tab px-3 py-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-primaryNeon transition-all">Misi</button>
                            <button type="button" onclick="filterBorders('paid', this)" class="border-tab px-3 py-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-primaryNeon transition-all">Berbayar</button>
                        </div>
                    </div>

                    <!-- Grid Kartu Border -->
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                        <?php foreach ($allBorders as $bId => $b): 
                            $isUnlocked = $isAdmin || in_array($bId, $unlockedIds);
                            $isEquipped = ($activeBorder['id'] === $bId);
                            $missionProg = ($b['category'] === 'mission') ? getUserMissionProgress($conn, $userData, $b) : null;
                        ?>
                            <div data-cat="<?= htmlspecialchars($b['category']); ?>" class="border-card relative rounded-2xl p-4 border flex flex-col justify-between text-center transition-all duration-300
                                <?= $isEquipped 
                                    ? 'bg-primaryNeon/10 border-2 border-primaryNeon shadow-lg shadow-primaryNeon/15' 
                                    : ($isUnlocked 
                                        ? 'bg-slate-50 dark:bg-slate-900/70 border-slate-200 dark:border-slate-800 hover:border-primaryNeon/50' 
                                        : 'bg-slate-100/50 dark:bg-slate-950/60 border-slate-200/70 dark:border-slate-800/60'); ?>">
                                
                                <!-- Label Sumber Kategori di Pojok Atas -->
                                <div class="flex items-center justify-between mb-3">
                                    <?php if ($b['category'] === 'rank'): ?>
                                        <span class="px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase bg-indigo-500/15 text-indigo-500 dark:text-indigo-400">
                                            Rank <?= htmlspecialchars($b['req_rank']); ?>
                                        </span>
                                    <?php elseif ($b['category'] === 'mission'): ?>
                                        <span class="px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
                                            Misi
                                        </span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase bg-amber-500/15 text-amber-600 dark:text-amber-400">
                                            <i class="fa-solid fa-crown text-[8px] mr-0.5"></i> <?= htmlspecialchars($b['price']); ?>
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($isEquipped): ?>
                                        <span class="text-[10px] font-extrabold text-primaryNeon"><i class="fa-solid fa-circle-check"></i> Dipakai</span>
                                    <?php elseif (!$isUnlocked): ?>
                                        <span class="text-[10px] text-slate-400"><i class="fa-solid fa-lock"></i></span>
                                    <?php endif; ?>
                                </div>

                                <!-- Mini Live Preview Avatar + Border -->
                                <div class="my-1 flex justify-center <?= !$isUnlocked ? 'opacity-70' : ''; ?>">
                                    <?= renderAvatarWithFrame($userData['avatar'] ?? '', $userData['username'] ?? 'U', $b, 'md', $rankData['gradient']); ?>
                                </div>

                                <!-- Nama & Deskripsi Singkat -->
                                <div class="mt-2.5">
                                    <h4 class="text-xs font-extrabold text-slate-900 dark:text-white truncate"><?= htmlspecialchars($b['name']); ?></h4>
                                    <p class="text-[10px] text-slate-500 dark:text-slate-400 line-clamp-2 mt-0.5 min-h-[28px]"><?= htmlspecialchars($b['desc']); ?></p>
                                </div>

                                <!-- Tombol Aksi di Bawah Kartu -->
                                <div class="mt-3 pt-2.5 border-t border-slate-200/70 dark:border-slate-800">
                                    <?php if ($isEquipped): ?>
                                        <button type="button" disabled class="w-full py-2 rounded-xl bg-primaryNeon/20 text-primaryNeon text-[11px] font-extrabold cursor-default">
                                            Sedang Dipakai
                                        </button>

                                    <?php elseif ($isUnlocked): ?>
                                        <form method="POST">
                                            <button type="submit" name="equip_border" value="<?= htmlspecialchars($bId); ?>" class="w-full py-2 rounded-xl bg-slate-200 hover:bg-primaryNeon dark:bg-slate-800 dark:hover:bg-primaryNeon text-slate-800 hover:text-white dark:text-slate-200 text-[11px] font-bold transition-all">
                                                Gunakan Border
                                            </button>
                                        </form>

                                    <?php elseif ($b['category'] === 'mission'): ?>
                                        <?php if ($missionProg['completed']): ?>
                                            <form method="POST">
                                                <button type="submit" name="claim_mission_border" value="<?= htmlspecialchars($bId); ?>" class="w-full py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 hover:opacity-90 text-white text-[11px] font-extrabold shadow-md shadow-emerald-500/25 animate-pulse">
                                                    <i class="fa-solid fa-gift mr-1"></i> Klaim Misi
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <div class="w-full py-1.5 rounded-xl bg-slate-200/70 dark:bg-slate-900 text-slate-500 text-[10px] font-bold">
                                                Progres: <?= $missionProg['current']; ?> / <?= $missionProg['target']; ?>
                                            </div>
                                        <?php endif; ?>

                                    <?php elseif ($b['category'] === 'paid'): ?>
                                        <button type="button" onclick="openPayModal('<?= htmlspecialchars($b['name']); ?>', '<?= htmlspecialchars($b['price']); ?>')" class="w-full py-2 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 hover:opacity-90 text-white text-[11px] font-extrabold shadow-md shadow-amber-500/20">
                                            <i class="fa-solid fa-bag-shopping mr-1"></i> Beli (<?= htmlspecialchars($b['price']); ?>)
                                        </button>

                                    <?php else: ?>
                                        <div class="w-full py-1.5 rounded-xl bg-slate-200/70 dark:bg-slate-900 text-slate-500 text-[10px] font-bold">
                                            Butuh Rank <?= htmlspecialchars($b['req_rank']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- ===== SECTION 2: HIERARKI RANK (F - SSS+) ===== -->
                <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 sm:p-8 shadow-xl dark:shadow-2xl">
                    <div class="mb-5">
                        <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-xl bg-amber-500/15 text-amber-400 flex items-center justify-center">
                                <i class="fa-solid fa-trophy"></i>
                            </span>
                            Hierarki Rank Nonton (F – SSS+)
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            <?= $isAdmin ? '<span class="text-primaryNeon font-bold">Mode Admin:</span> Klik kartu rank di bawah untuk langsung mengubah rank kamu.' : 'Naikkan rank dengan menonton anime (+25 EXP/episode) untuk membuka border baru.'; ?>
                        </p>
                    </div>

                    <form method="POST">
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                            <?php foreach ($allRanks as $r): 
                                $isUnlocked = $current_xp >= $r['min_xp'];
                                $isCurrent  = $rankData['rank'] === $r['rank'];
                            ?>
                                <?php if ($isAdmin): ?>
                                    <button type="submit" name="quick_rank" value="<?= htmlspecialchars($r['rank']); ?>" class="p-3 rounded-2xl border text-center transition-all cursor-pointer <?= $isCurrent ? 'bg-slate-100 dark:bg-slate-900 border-2 ' . $r['ring'] . ' shadow-md' : 'bg-slate-50 dark:bg-slate-900/60 border-slate-200 dark:border-slate-800 hover:border-primaryNeon'; ?>">
                                <?php else: ?>
                                    <div class="p-3 rounded-2xl border text-center transition-all <?= $isCurrent ? 'bg-slate-100 dark:bg-slate-900 border-2 ' . $r['ring'] . ' shadow-md' : ($isUnlocked ? 'bg-slate-50 dark:bg-slate-900/60 border-slate-200 dark:border-slate-800' : 'bg-slate-100/40 dark:bg-slate-950/50 border-slate-200/60 dark:border-slate-800/50 opacity-55'); ?>">
                                <?php endif; ?>
                                    <div class="w-8 h-8 mx-auto rounded-lg bg-gradient-to-br <?= $r['gradient']; ?> flex items-center justify-center text-white text-xs mb-1.5">
                                        <i class="fa-solid <?= $r['icon']; ?>"></i>
                                    </div>
                                    <div class="text-sm font-black bg-gradient-to-r <?= $r['gradient']; ?> bg-clip-text text-transparent"><?= $r['rank']; ?></div>
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400 truncate"><?= $r['title']; ?></div>
                                    <div class="text-[9px] font-bold text-amber-500 mt-1"><?= number_format($r['min_xp']); ?> XP</div>
                                <?= $isAdmin ? '</button>' : '</div>'; ?>
                            <?php endforeach; ?>
                        </div>
                    </form>
                </div>

                <!-- ===== SECTION 3: KHUSUS ADMIN - BERI BORDER BERBAYAR KE USER ===== -->
                <?php if ($isAdmin): ?>
                <div class="bg-white dark:bg-cardBg border border-amber-500/40 rounded-3xl p-6 sm:p-8 shadow-xl">
                    <h3 class="text-lg font-extrabold text-amber-500 dark:text-amber-400 mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-key"></i> Panel Admin: Aktifkan Border Berbayar Member
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mb-5">Gunakan form ini jika ada member yang sudah melakukan pembayaran border eksklusif.</p>

                    <form method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <input type="text" name="target_username" placeholder="Username member..." class="bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-amber-400" required>
                        <select name="grant_border_id" class="bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-amber-400">
                            <?php foreach ($allBorders as $bId => $b): if ($b['category'] === 'paid'): ?>
                                <option value="<?= htmlspecialchars($bId); ?>"><?= htmlspecialchars($b['name']); ?> (<?= htmlspecialchars($b['price']); ?>)</option>
                            <?php endif; endforeach; ?>
                        </select>
                        <button type="submit" name="admin_grant_border" class="py-2.5 px-4 bg-gradient-to-r from-amber-500 to-orange-500 hover:opacity-90 text-white font-bold text-xs rounded-xl shadow-md">
                            <i class="fa-solid fa-unlock mr-1"></i> Buka Akses Border
                        </button>
                    </form>
                </div>
                <?php endif; ?>

                <!-- ===== SECTION 4: PENGATURAN PROFIL ===== -->
                <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 sm:p-8 shadow-xl dark:shadow-2xl">
                    <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white mb-6 flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-primaryNeon/15 text-primaryNeon flex items-center justify-center">
                            <i class="fa-solid fa-user-gear"></i>
                        </span>
                        Pengaturan Profil
                    </h3>

                    <form action="" method="POST" enctype="multipart/form-data" class="flex flex-col gap-5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Username</label>
                                <input type="text" name="username" value="<?= htmlspecialchars($userData['username'] ?? ''); ?>" class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-slate-200 focus:outline-none focus:border-primaryNeon" required>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Role Akun</label>
                                <input type="text" value="<?= ucfirst(htmlspecialchars($userData['role'] ?? 'member')); ?>" class="w-full bg-slate-100/60 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800 rounded-xl py-3 px-4 text-sm text-slate-500 cursor-not-allowed" disabled>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Ganti Foto / GIF Profil (<code class="text-primaryNeon">assets/img/avatar/</code>)</label>
                            <input type="file" name="avatar" accept="image/png, image/jpeg, image/jpg, image/gif, image/webp" class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primaryNeon file:text-white hover:file:bg-primaryNeon/90 file:cursor-pointer">
                        </div>

                        <div class="pt-2">
                            <button type="submit" name="save_profile" class="px-8 py-3.5 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-bold text-xs rounded-xl transition-all shadow-lg shadow-primaryNeon/30 flex items-center gap-2">
                                <i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>

            </div>
        </div>
    </main>

    <!-- Modal Pembayaran Border Berbayar -->
    <div id="payModal" class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm hidden items-center justify-center p-4">
        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-700 rounded-3xl max-w-md w-full p-6 shadow-2xl text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-amber-500/20 text-amber-400 flex items-center justify-center text-2xl mb-4">
                <i class="fa-solid fa-crown"></i>
            </div>
            <h3 class="text-lg font-extrabold text-slate-900 dark:text-white">Beli Border Eksklusif</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                Kamu memilih border <strong id="modalBorderName" class="text-primaryNeon"></strong> seharga <strong id="modalBorderPrice" class="text-amber-500"></strong>.
            </p>
            <div class="my-5 p-4 rounded-2xl bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-left text-xs space-y-2 text-slate-600 dark:text-slate-300">
                <p><strong>Cara Pembelian:</strong></p>
                <p>1. Lakukan pembayaran sesuai nominal via Dana / GoPay / QRIS Admin.</p>
                <p>2. Kirim bukti transfer beserta username akun kamu (<strong><?= htmlspecialchars($userData['username']); ?></strong>) ke Admin.</p>
                <p>3. Admin akan langsung membuka akses border ini di akunmu secara permanen.</p>
            </div>
            <button type="button" onclick="closePayModal()" class="w-full py-2.5 bg-slate-200 hover:bg-slate-300 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-white font-bold text-xs rounded-xl transition-all">
                Tutup
            </button>
        </div>
    </div>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

    <script>
        // Filter Tab Kategori Border
        function filterBorders(cat, btn) {
            document.querySelectorAll('.border-tab').forEach(el => {
                el.classList.remove('bg-primaryNeon', 'text-white');
                el.classList.add('text-slate-600', 'dark:text-slate-300');
            });
            btn.classList.add('bg-primaryNeon', 'text-white');
            btn.classList.remove('text-slate-600', 'dark:text-slate-300');

            document.querySelectorAll('.border-card').forEach(card => {
                if (cat === 'all' || card.dataset.cat === cat) {
                    card.classList.remove('hidden');
                } else {
                    card.classList.add('hidden');
                }
            });
        }

        // Modal Pembayaran Border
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
        if (payModal) {
            payModal.addEventListener('click', (e) => {
                if (e.target === payModal) closePayModal();
            });
        }

        // Toggle Dark / Light Mode
        const themeToggleBtn = document.getElementById('themeToggleBtn');
        const themeIcon = document.getElementById('themeIcon');
        const htmlEl = document.documentElement;

        function updateThemeIcon() {
            if (htmlEl.classList.contains('dark')) {
                themeIcon.classList.remove('fa-moon');
                themeIcon.classList.add('fa-sun');
            } else {
                themeIcon.classList.remove('fa-sun');
                themeIcon.classList.add('fa-moon');
            }
        }
        updateThemeIcon();

        themeToggleBtn.addEventListener('click', () => {
            htmlEl.classList.toggle('dark');
            const isDark = htmlEl.classList.contains('dark');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
            updateThemeIcon();
        });
    </script>
</body>
</html>