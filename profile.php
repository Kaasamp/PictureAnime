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

// Cek session login
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$username_session = $_SESSION['username'] ?? $_SESSION['user'] ?? null;

$userData = null;
if (!empty($user_id)) {
    $queryUser = mysqli_query($conn, "SELECT * FROM users WHERE id = '$user_id'");
    if ($queryUser && mysqli_num_rows($queryUser) > 0) {
        $userData = mysqli_fetch_assoc($queryUser);
    }
} elseif (!empty($username_session)) {
    $queryUser = mysqli_query($conn, "SELECT * FROM users WHERE username = '$username_session'");
    if ($queryUser && mysqli_num_rows($queryUser) > 0) {
        $userData = mysqli_fetch_assoc($queryUser);
        $_SESSION['user_id'] = $userData['id'];
    }
}

if (!$userData) {
    header("Location: login.php");
    exit;
}

$success_msg = "";
$error_msg   = "";
$current_id  = $userData['id'];
$isAdmin     = (strtolower($userData['role'] ?? '') === 'admin');
$allRanks    = getRankList();
$current_xp  = (int)($userData['xp'] ?? 0);
$rankData    = getUserRankData($current_xp);

// Handle Form Submit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // 1. Fitur Khusus Admin: Klik langsung kartu rank untuk ganti instan
    if (isset($_POST['quick_rank']) && $isAdmin) {
        $targetRank = $_POST['quick_rank'];
        foreach ($allRanks as $r) {
            if ($r['rank'] === $targetRank) {
                $newXp    = (int)$r['min_xp'];
                $newLevel = mysqli_real_escape_string($conn, "Rank " . $r['rank'] . " - " . $r['title']);
                mysqli_query($conn, "UPDATE users SET xp = '$newXp', level = '$newLevel' WHERE id = '$current_id'");
                $success_msg = "Mode Admin: Rank berhasil diubah ke Rank " . htmlspecialchars($r['rank']) . " (" . htmlspecialchars($r['title']) . ")!";
                break;
            }
        }
    }

    // 2. Simpan Pengaturan Profil (Username, Avatar, & Rank Admin)
    if (isset($_POST['save_profile'])) {
        $username_baru = mysqli_real_escape_string($conn, $_POST['username'] ?? '');
        
        // Handle Upload Avatar / GIF
        if (!empty($_FILES['avatar']['name'])) {
            $target_dir = "assets/img/avatar/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            
            $file_extension = strtolower(pathinfo($_FILES["avatar"]["name"], PATHINFO_EXTENSION));
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            if (in_array($file_extension, $allowed_extensions)) {
                $new_filename = "avatar_" . $current_id . "_" . time() . "." . $file_extension;
                $target_file  = $target_dir . $new_filename;
                
                if (move_uploaded_file($_FILES["avatar"]["tmp_name"], $target_file)) {
                    $avatar_path = $target_file;
                    mysqli_query($conn, "UPDATE users SET avatar = '$avatar_path' WHERE id = '$current_id'");
                } else {
                    $error_msg = "Gagal mengunggah foto profil.";
                }
            } else {
                $error_msg = "Format file tidak didukung! Gunakan JPG, PNG, atau GIF.";
            }
        }
        
        // Update username
        if (!empty($username_baru)) {
            mysqli_query($conn, "UPDATE users SET username = '$username_baru' WHERE id = '$current_id'");
            $_SESSION['username'] = $username_baru;
        }

        // Update rank jika Admin mengubah pilihan di dropdown
        if ($isAdmin && !empty($_POST['admin_rank']) && $_POST['admin_rank'] !== $rankData['rank']) {
            $selectedRank = $_POST['admin_rank'];
            foreach ($allRanks as $r) {
                if ($r['rank'] === $selectedRank) {
                    $newXp    = (int)$r['min_xp'];
                    $newLevel = mysqli_real_escape_string($conn, "Rank " . $r['rank'] . " - " . $r['title']);
                    mysqli_query($conn, "UPDATE users SET xp = '$newXp', level = '$newLevel' WHERE id = '$current_id'");
                    break;
                }
            }
        }
        
        if (empty($error_msg)) {
            $success_msg = "Profil berhasil diperbarui!";
        }
    }

    // Refresh data terbaru dari database
    $queryUser  = mysqli_query($conn, "SELECT * FROM users WHERE id = '$current_id'");
    $userData   = mysqli_fetch_assoc($queryUser);
    $current_xp = (int)($userData['xp'] ?? 0);
    $rankData   = getUserRankData($current_xp);
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - Picter Anime</title>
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
        .animate-shimmer {
            animation: shimmer 2.2s infinite linear;
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300">

    <!-- Header -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <a href="index.php" class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-primaryNeon to-accentNeon flex items-center justify-center shadow-lg shadow-primaryNeon/30">
                    <i class="fa-solid fa-play text-white text-lg"></i>
                </div>
                <span class="text-2xl font-extrabold tracking-wider bg-gradient-to-r from-slate-900 via-slate-700 to-primaryNeon dark:from-white dark:via-slate-200 dark:to-primaryNeon bg-clip-text text-transparent">Picter<span class="text-accentNeon">Anime</span></span>
            </a>
            <div class="flex items-center gap-3">
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all" title="Ganti Mode Gelap / Terang">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>
                <a href="index.php" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-xl transition-all border border-slate-300 dark:border-slate-700 flex items-center gap-2">
                    <i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex-grow w-full">
        
        <?php if (!empty($success_msg)): ?>
            <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/30 text-emerald-600 dark:text-emerald-400 rounded-2xl text-sm flex items-center gap-3">
                <i class="fa-solid fa-circle-check text-lg"></i> <?= $success_msg; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="mb-6 p-4 bg-red-500/10 border border-red-500/30 text-red-600 dark:text-red-400 rounded-2xl text-sm flex items-center gap-3">
                <i class="fa-solid fa-triangle-exclamation text-lg"></i> <?= $error_msg; ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            
            <!-- Kolom Kiri (4 Kolom): Kartu Profil & Emblem Rank Utama -->
            <div class="lg:col-span-4 relative overflow-hidden bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 text-center shadow-xl dark:shadow-2xl">
                
                <!-- Efek Cahaya Latar Belakang Sesuai Warna Rank -->
                <div class="absolute -top-20 left-1/2 -translate-x-1/2 w-64 h-64 rounded-full bg-gradient-to-tr <?= $rankData['gradient']; ?> opacity-15 blur-3xl pointer-events-none"></div>

                <div class="relative z-10">
                    <!-- Avatar dengan Ring Warna Sesuai Rank -->
                    <div class="relative w-32 h-32 mx-auto mb-4">
                        <div class="w-full h-full rounded-full overflow-hidden border-4 <?= $rankData['ring']; ?> shadow-2xl <?= $rankData['glow']; ?> bg-slate-200 dark:bg-slate-900">
                            <?php if (!empty($userData['avatar']) && file_exists($userData['avatar'])): ?>
                                <img src="<?= htmlspecialchars($userData['avatar']); ?>" alt="Avatar" class="w-full h-full object-cover">
                            <?php else: ?>
                                <div class="w-full h-full flex items-center justify-center bg-gradient-to-tr <?= $rankData['gradient']; ?> text-white text-4xl font-black">
                                    <?= strtoupper(substr($userData['username'] ?? 'U', 0, 1)); ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Mini Floating Rank Emblem -->
                        <div class="absolute -bottom-2 left-1/2 -translate-x-1/2 px-3.5 py-1 rounded-full bg-gradient-to-r <?= $rankData['gradient']; ?> text-white text-[11px] font-black tracking-widest shadow-lg border-2 border-white dark:border-cardBg flex items-center gap-1.5 whitespace-nowrap">
                            <i class="fa-solid <?= $rankData['icon']; ?> text-[10px]"></i>
                            <span>RANK <?= htmlspecialchars($rankData['rank']); ?></span>
                        </div>
                    </div>

                    <h2 class="text-xl font-extrabold text-slate-900 dark:text-white truncate mt-4"><?= htmlspecialchars($userData['username'] ?? ''); ?></h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 capitalize"><?= htmlspecialchars($userData['role'] ?? 'Member'); ?> • PicterAnime</p>

                    <!-- Showcase Box Rank Saat Ini -->
                    <div class="mt-6 p-4 rounded-2xl bg-slate-100/80 dark:bg-slate-900/80 border border-slate-200 dark:border-slate-800/90 backdrop-blur-md relative overflow-hidden">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3 text-left">
                                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br <?= $rankData['gradient']; ?> flex items-center justify-center text-white text-xl shadow-lg <?= $rankData['glow']; ?> flex-shrink-0">
                                    <i class="fa-solid <?= $rankData['icon']; ?>"></i>
                                </div>
                                <div>
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Gelar Saat Ini</span>
                                    <h3 class="text-sm font-extrabold text-slate-900 dark:text-white leading-tight">
                                        <?= htmlspecialchars($rankData['title']); ?>
                                    </h3>
                                    <span class="text-[11px] font-bold bg-gradient-to-r <?= $rankData['gradient']; ?> bg-clip-text text-transparent">
                                        Tier <?= htmlspecialchars($rankData['rank']); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="text-right">
                                <span class="text-2xl font-black bg-gradient-to-br <?= $rankData['gradient']; ?> bg-clip-text text-transparent">
                                    <?= htmlspecialchars($rankData['rank']); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Progress Bar XP -->
                        <div class="mt-4 pt-3 border-t border-slate-200/80 dark:border-slate-800">
                            <div class="flex justify-between items-center text-[11px] mb-1.5">
                                <span class="font-semibold text-slate-500 dark:text-slate-400">Total EXP</span>
                                <span class="font-extrabold text-slate-800 dark:text-slate-200">
                                    <?= number_format($rankData['current_xp']); ?>
                                    <?php if ($rankData['next_rank'] !== 'MAX'): ?>
                                        <span class="text-slate-400 font-normal">/ <?= number_format($rankData['next_xp']); ?> XP</span>
                                    <?php else: ?>
                                        <span class="text-amber-400 font-bold">XP (MAX)</span>
                                    <?php endif; ?>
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
                                    <span class="text-amber-500 dark:text-amber-400 font-bold w-full text-center">
                                        <i class="fa-solid fa-sparkles mr-1"></i> Kamu telah mencapai Rank Tertinggi!
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Logout -->
                    <div class="mt-6">
                        <a href="logout.php" class="w-full py-2.5 bg-red-500/10 hover:bg-red-500/20 text-red-500 dark:text-red-400 border border-red-500/30 rounded-xl text-xs font-bold transition-all flex items-center justify-center gap-2">
                            <i class="fa-solid fa-right-from-bracket"></i> Keluar Akun
                        </a>
                    </div>
                </div>
            </div>

            <!-- Kolom Kanan (8 Kolom): Roadmap Rank & Form Edit Profil -->
            <div class="lg:col-span-8 flex flex-col gap-8">
                
                <!-- Roadmap Tingkatan Rank (F sampai SSS+) -->
                <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 sm:p-8 shadow-xl dark:shadow-2xl">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-6">
                        <div>
                            <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                                <span class="w-8 h-8 rounded-xl bg-amber-500/15 text-amber-400 flex items-center justify-center">
                                    <i class="fa-solid fa-trophy"></i>
                                </span>
                                Hierarki Rank Nonton (F – SSS+)
                            </h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                <?php if ($isAdmin): ?>
                                    <span class="text-primaryNeon font-bold"><i class="fa-solid fa-wand-magic-sparkles mr-1"></i>Mode Admin Aktif:</span> Klik kartu rank mana saja di bawah untuk mengganti rank kamu secara instan.
                                <?php else: ?>
                                    Setiap menonton episode anime, kamu mendapatkan <strong class="text-primaryNeon">+25 EXP</strong> untuk naik peringkat.
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>

                    <form method="POST" action="">
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
                            <?php foreach ($allRanks as $r): 
                                $isUnlocked = $current_xp >= $r['min_xp'];
                                $isCurrent  = $rankData['rank'] === $r['rank'];
                            ?>
                                <?php if ($isAdmin): ?>
                                    <!-- Admin: Kartu bisa diklik langsung sebagai tombol submit -->
                                    <button type="submit" name="quick_rank" value="<?= htmlspecialchars($r['rank']); ?>" title="Klik untuk ganti ke Rank <?= htmlspecialchars($r['rank']); ?>"
                                        class="relative group rounded-2xl p-3.5 border transition-all duration-300 flex flex-col justify-between text-center overflow-hidden cursor-pointer
                                        <?= $isCurrent 
                                            ? 'bg-slate-100/90 dark:bg-slate-900 border-2 ' . $r['ring'] . ' shadow-lg ' . $r['glow'] . ' -translate-y-1' 
                                            : 'bg-slate-50 dark:bg-slate-900/70 border-slate-200 dark:border-slate-800 hover:-translate-y-1 hover:border-primaryNeon hover:shadow-md'; ?>">
                                <?php else: ?>
                                    <!-- Member Biasa: Tampilan Statis -->
                                    <div class="relative group rounded-2xl p-3.5 border transition-all duration-300 flex flex-col justify-between text-center overflow-hidden
                                        <?= $isCurrent 
                                            ? 'bg-slate-100/90 dark:bg-slate-900 border-2 ' . $r['ring'] . ' shadow-lg ' . $r['glow'] . ' -translate-y-1' 
                                            : ($isUnlocked 
                                                ? 'bg-slate-50 dark:bg-slate-900/60 border-slate-200 dark:border-slate-800 hover:-translate-y-1 hover:border-slate-400 dark:hover:border-slate-600' 
                                                : 'bg-slate-100/40 dark:bg-slate-950/50 border-slate-200/60 dark:border-slate-800/50 opacity-55'); ?>">
                                <?php endif; ?>
                                    
                                    <!-- Status Pill di Atas Kartu -->
                                    <div class="flex justify-center w-full mb-2">
                                        <?php if ($isCurrent): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-extrabold uppercase tracking-wider bg-primaryNeon text-white shadow-sm">
                                                <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span> Aktif
                                            </span>
                                        <?php elseif ($isAdmin): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold text-primaryNeon bg-primaryNeon/10 group-hover:bg-primaryNeon group-hover:text-white transition-colors">
                                                <i class="fa-solid fa-bolt text-[8px]"></i> Pilih
                                            </span>
                                        <?php elseif ($isUnlocked): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-500/10">
                                                <i class="fa-solid fa-check text-[8px]"></i> Terbuka
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold text-slate-400 bg-slate-500/10">
                                                <i class="fa-solid fa-lock text-[8px]"></i> Terkunci
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Ikon Emblem Mini -->
                                    <div class="w-10 h-10 mx-auto my-1 rounded-xl bg-gradient-to-br <?= $r['gradient']; ?> flex items-center justify-center text-white text-sm shadow-md <?= ($isUnlocked || $isAdmin) ? $r['glow'] : 'grayscale'; ?>">
                                        <i class="fa-solid <?= $r['icon']; ?>"></i>
                                    </div>

                                    <!-- Huruf Rank & Gelar -->
                                    <div class="mt-1.5 w-full">
                                        <div class="text-base font-black tracking-tight <?= ($isUnlocked || $isAdmin) ? 'bg-gradient-to-r ' . $r['gradient'] . ' bg-clip-text text-transparent' : 'text-slate-400'; ?>">
                                            <?= $r['rank']; ?>
                                        </div>
                                        <div class="text-[10px] font-semibold text-slate-600 dark:text-slate-300 truncate mt-0.5" title="<?= $r['title']; ?>">
                                            <?= $r['title']; ?>
                                        </div>
                                    </div>

                                    <!-- Syarat XP -->
                                    <div class="mt-2.5 pt-2 w-full border-t border-slate-200/70 dark:border-slate-800/80 text-[10px] font-extrabold <?= ($isUnlocked || $isAdmin) ? 'text-amber-500 dark:text-amber-400' : 'text-slate-400'; ?>">
                                        <?= number_format($r['min_xp']); ?> XP
                                    </div>

                                <?= $isAdmin ? '</button>' : '</div>'; ?>
                            <?php endforeach; ?>
                        </div>
                    </form>
                </div>

                <!-- Form Pengaturan Profil -->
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

                        </div>

                        <?php if ($isAdmin): ?>
                        <!-- Dropdown Pilih Rank Khusus Admin -->
                        <div>
                            <label class="block text-xs font-semibold text-primaryNeon mb-2 flex items-center gap-1.5">
                                <i class="fa-solid fa-crown"></i> Ubah Rank Bebas (Khusus Admin)
                            </label>
                            <select name="admin_rank" class="w-full bg-slate-100 dark:bg-slate-900 border border-primaryNeon/50 rounded-xl py-3 px-4 text-sm font-semibold text-slate-900 dark:text-slate-100 focus:outline-none focus:border-primaryNeon">
                                <?php foreach ($allRanks as $r): ?>
                                    <option value="<?= htmlspecialchars($r['rank']); ?>" <?= ($rankData['rank'] === $r['rank']) ? 'selected' : ''; ?>>
                                        Rank <?= htmlspecialchars($r['rank']); ?> — <?= htmlspecialchars($r['title']); ?> (<?= number_format($r['min_xp']); ?> XP)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Ganti Foto / GIF Profil</label>
                            <input type="file" name="avatar" accept="image/png, image/jpeg, image/jpg, image/gif, image/webp" class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primaryNeon file:text-white hover:file:bg-primaryNeon/90 file:cursor-pointer">
                            <p class="text-[11px] text-slate-500 mt-1.5">*Mendukung format gambar biasa (JPG, PNG) maupun animasi <strong>GIF</strong>.</p>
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

    <script>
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