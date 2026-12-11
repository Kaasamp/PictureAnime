<?php
require_once __DIR__ . '/session_config.php';
require_once 'funtion.php';
ensureBorderSchema($conn);

// Cek session login
$user_id          = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$username_session = $_SESSION['username'] ?? $_SESSION['user'] ?? null;

$userData = null;
if (!empty($user_id)) {
    $safeId    = intval($user_id);
    $queryUser = mysqli_query($conn, "SELECT * FROM users WHERE id = '$safeId' LIMIT 1");
    if ($queryUser && mysqli_num_rows($queryUser) > 0) {
        $userData = mysqli_fetch_assoc($queryUser);
    }
} elseif (!empty($username_session)) {
    $safeSessUser = mysqli_real_escape_string($conn, $username_session);
    $queryUser    = mysqli_query($conn, "SELECT * FROM users WHERE username = '$safeSessUser' LIMIT 1");
    if ($queryUser && mysqli_num_rows($queryUser) > 0) {
        $userData = mysqli_fetch_assoc($queryUser);
        $_SESSION['user_id'] = $userData['id'];
    }
}

if (!$userData) {
    header("Location: login.php");
    exit;
}

$current_id  = (int)$userData['id'];
$success_msg = "";
$error_msg   = "";
$activeTab   = $_GET['tab'] ?? 'akun';
$hasPost     = false;

// Handle Semua Aksi Pengaturan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hasPost = true;

    // 1. Update Profil (Username & Avatar)
    if (isset($_POST['update_account'])) {
        $activeTab     = 'akun';
        $rawUsername   = trim($_POST['username'] ?? '');
        $username_baru = mysqli_real_escape_string($conn, $rawUsername);

        if ($rawUsername === '') {
            $error_msg = "Username tidak boleh kosong.";
        } elseif ($rawUsername !== ($userData['username'] ?? '')) {
            $cekUser = mysqli_query($conn, "SELECT id FROM users WHERE username = '$username_baru' AND id != '$current_id' LIMIT 1");
            if ($cekUser && mysqli_num_rows($cekUser) > 0) {
                $error_msg = "Username <strong>" . htmlspecialchars($rawUsername) . "</strong> sudah digunakan akun lain.";
            }
        }

        // Upload avatar jika ada
        if (empty($error_msg) && !empty($_FILES['avatar']['name'])) {
            if ($_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $target_dir = "assets/img/avatar/";
                if (!is_dir($target_dir)) {
                    mkdir($target_dir, 0755, true);
                }

                $ext     = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                if (in_array($ext, $allowed)) {
                    $new_filename = "avatar_" . $current_id . "_" . time() . "." . $ext;
                    $target_file  = $target_dir . $new_filename;

                    if (move_uploaded_file($_FILES['avatar']['tmp_name'], $target_file)) {
                        $oldAvatar = trim((string)($userData['avatar'] ?? ''));
                        if ($oldAvatar !== '' && !preg_match('/^https?:\/\//i', $oldAvatar) && file_exists($oldAvatar)) {
                            @unlink($oldAvatar);
                        }
                        $safePath = mysqli_real_escape_string($conn, $target_file);
                        mysqli_query($conn, "UPDATE users SET avatar = '$safePath' WHERE id = '$current_id'");
                    } else {
                        $error_msg = "Gagal mengunggah foto profil.";
                    }
                } else {
                    $error_msg = "Format gambar harus JPG, PNG, WEBP, atau GIF.";
                }
            }
        }

        if (empty($error_msg)) {
            mysqli_query($conn, "UPDATE users SET username = '$username_baru' WHERE id = '$current_id'");
            $_SESSION['username'] = $rawUsername;
            $success_msg = "Profil & akun berhasil diperbarui.";
        }
    }

    // 2. Ganti Password
    if (isset($_POST['update_password'])) {
        $activeTab   = 'keamanan';
        $oldPassword = $_POST['old_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        $dbPass = $userData['password'] ?? '';
        $isOldValid = password_verify($oldPassword, $dbPass) || ($oldPassword === $dbPass);

        if (!$isOldValid) {
            $error_msg = "Password lama tidak sesuai.";
        } elseif (strlen($newPassword) < 6) {
            $error_msg = "Password baru minimal 6 karakter.";
        } elseif ($newPassword !== $confirmPass) {
            $error_msg = "Konfirmasi password baru tidak cocok.";
        } else {
            $hashed = mysqli_real_escape_string($conn, password_hash($newPassword, PASSWORD_DEFAULT));
            mysqli_query($conn, "UPDATE users SET password = '$hashed' WHERE id = '$current_id'");
            $success_msg = "Kata sandi berhasil diperbarui.";
        }
    }

    // 3. Hapus Riwayat Tontonan
    if (isset($_POST['clear_history'])) {
        $activeTab = 'penyimpanan';
        $cekTable  = mysqli_query($conn, "SHOW TABLES LIKE 'watch_history'");
        if ($cekTable && mysqli_num_rows($cekTable) > 0) {
            mysqli_query($conn, "DELETE FROM watch_history WHERE user_id = '$current_id'");
            $success_msg = "Semua riwayat tontonan berhasil dihapus.";
        } else {
            $success_msg = "Riwayat tontonan sudah kosong.";
        }
    }

    // Refresh data user terbaru
    $queryUser = mysqli_query($conn, "SELECT * FROM users WHERE id = '$current_id' LIMIT 1");
    $userData  = mysqli_fetch_assoc($queryUser);
}

$rankData           = getUserRankData((int)($userData['xp'] ?? 0));
$activeBorder       = getActiveBorderData($conn, $userData);
$openDetailOnMobile = isset($_GET['tab']) || $hasPost;
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Setelan - PicterAnime</title>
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            -webkit-tap-highlight-color: transparent;
        }
        @keyframes slideInRight {
            from { opacity: 0; transform: translateX(18px); }
            to   { opacity: 1; transform: translateX(0); }
        }
        .android-slide-in {
            animation: slideInRight 0.24s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        @keyframes modalPopIn {
            from { opacity: 0; transform: scale(0.92) translateY(12px); }
            to   { opacity: 1; transform: scale(1) translateY(0); }
        }
        .android-modal-pop {
            animation: modalPopIn 0.24s cubic-bezier(0.34, 1.56, 0.64, 1) both;
        }
        /* Material Switch Android */
        .android-switch {
            position: relative;
            width: 48px;
            height: 28px;
            flex-shrink: 0;
        }
        .android-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        .android-slider {
            position: absolute;
            inset: 0;
            border-radius: 9999px;
            background-color: #64748b;
            transition: background-color 0.25s ease;
            cursor: pointer;
        }
        .android-slider::before {
            content: "";
            position: absolute;
            height: 20px;
            width: 20px;
            left: 4px;
            top: 4px;
            border-radius: 9999px;
            background-color: #ffffff;
            transition: transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1);
            box-shadow: 0 2px 6px rgba(0,0,0,0.35);
        }
        .android-switch input:checked + .android-slider {
            background: linear-gradient(135deg, #8b5cf6, #ec4899);
        }
        .android-switch input:checked + .android-slider::before {
            transform: translateX(20px);
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300">

    <!-- Top App Bar (Android Style) -->
    <header class="sticky top-0 z-40 bg-slate-100/90 dark:bg-darkBg/90 backdrop-blur-xl border-b border-slate-200/80 dark:border-slate-800/80">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" id="mobileBackBtn"
                        class="w-10 h-10 rounded-full hover:bg-slate-200/80 dark:hover:bg-slate-800 flex items-center justify-center text-slate-700 dark:text-slate-200 active:scale-90 transition-all">
                    <i class="fa-solid fa-arrow-left text-base"></i>
                </button>
                <div class="truncate">
                    <h1 id="topBarTitle" class="text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Setelan
                    </h1>
                </div>
            </div>

            <a href="index.php" class="px-3.5 py-2 rounded-full bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 hover:border-primaryNeon active:scale-95 transition-all flex items-center gap-2 flex-shrink-0">
                <i class="fa-solid fa-house text-primaryNeon"></i>
                <span class="hidden sm:inline">Beranda</span>
            </a>
        </div>
    </header>

    <!-- Main Container -->
    <main class="max-w-5xl mx-auto px-4 sm:px-6 py-5 sm:py-8 flex-grow w-full">

        <!-- Notifikasi Sukses / Error -->
        <?php if (!empty($success_msg)): ?>
            <div class="mb-5 p-4 bg-emerald-500/15 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 rounded-2xl text-xs font-semibold flex items-center gap-3">
                <i class="fa-solid fa-circle-check text-base text-emerald-500"></i>
                <span><?= $success_msg; ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="mb-5 p-4 bg-rose-500/15 border border-rose-500/30 text-rose-700 dark:text-rose-300 rounded-2xl text-xs font-semibold flex items-center gap-3">
                <i class="fa-solid fa-triangle-exclamation text-base text-rose-500"></i>
                <span><?= $error_msg; ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">

            <!-- ==================== KOLOM KIRI: DAFTAR MENU SETELAN (ANDROID HUB) ==================== -->
            <section id="settingsMenuView" class="md:col-span-5 space-y-4">

                <!-- Search Bar ala Android Settings -->
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                    <input type="text" id="settingsSearchInput" placeholder="Cari setelan..."
                           class="w-full pl-11 pr-4 py-3 rounded-full bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 text-xs sm:text-sm text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-primaryNeon shadow-sm transition-all">
                </div>

                <!-- Kartu Profil Utama -->
                <button type="button" data-open-tab="akun" data-title="Akun & Profil"
                        class="setting-nav-item w-full text-left p-4 rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 hover:border-primaryNeon/50 active:scale-[0.99] transition-all shadow-sm flex items-center gap-3.5">
                    <?= renderAvatarWithFrame($userData['avatar'] ?? '', $userData['username'], $activeBorder, 'sm', $rankData['gradient']); ?>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white truncate">
                            <?= htmlspecialchars($userData['username']); ?>
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400 truncate">
                            Rank <?= htmlspecialchars($rankData['rank']); ?> • Kelola foto, username & border
                        </p>
                    </div>
                    <i class="fa-solid fa-chevron-right text-slate-400 text-xs"></i>
                </button>

                <!-- Grup 1: Akun & Keamanan -->
                <div class="rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 overflow-hidden shadow-sm divide-y divide-slate-100 dark:divide-slate-800/80">
                    <button type="button" data-open-tab="akun" data-title="Akun & Profil" data-keywords="username foto avatar profil"
                            class="setting-nav-item w-full px-4 py-3.5 flex items-center gap-3.5 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 active:bg-slate-100 dark:active:bg-slate-800 transition-colors">
                        <span class="w-10 h-10 rounded-full bg-violet-500/15 text-violet-500 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid fa-user-gear"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-slate-900 dark:text-white">Akun & Profil</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Nama pengguna, foto profil, bingkai rank</p>
                        </div>
                        <i class="fa-solid fa-chevron-right text-slate-400 text-xs"></i>
                    </button>

                    <button type="button" data-open-tab="keamanan" data-title="Kata Sandi & Keamanan" data-keywords="password sandi keamanan login"
                            class="setting-nav-item w-full px-4 py-3.5 flex items-center gap-3.5 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 active:bg-slate-100 dark:active:bg-slate-800 transition-colors">
                        <span class="w-10 h-10 rounded-full bg-emerald-500/15 text-emerald-500 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid fa-shield-halved"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-slate-900 dark:text-white">Kata Sandi & Keamanan</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Ubah password akun PicterAnime</p>
                        </div>
                        <i class="fa-solid fa-chevron-right text-slate-400 text-xs"></i>
                    </button>
                </div>

                <!-- Grup 2: Tampilan, Pemutar & Notifikasi -->
                <div class="rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 overflow-hidden shadow-sm divide-y divide-slate-100 dark:divide-slate-800/80">
                    <button type="button" data-open-tab="tampilan" data-title="Tampilan & Tema" data-keywords="tema gelap terang dark mode light"
                            class="setting-nav-item w-full px-4 py-3.5 flex items-center gap-3.5 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 active:bg-slate-100 dark:active:bg-slate-800 transition-colors">
                        <span class="w-10 h-10 rounded-full bg-amber-500/15 text-amber-500 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid fa-palette"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-slate-900 dark:text-white">Tampilan & Tema</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Mode gelap, pop-up beranda</p>
                        </div>
                        <i class="fa-solid fa-chevron-right text-slate-400 text-xs"></i>
                    </button>

                    <button type="button" data-open-tab="pemutar" data-title="Pemutar Video & Streaming" data-keywords="ambient player video nonton streaming"
                            class="setting-nav-item w-full px-4 py-3.5 flex items-center gap-3.5 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 active:bg-slate-100 dark:active:bg-slate-800 transition-colors">
                        <span class="w-10 h-10 rounded-full bg-pink-500/15 text-pink-500 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid fa-circle-play"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-slate-900 dark:text-white">Pemutar Video & Streaming</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Mode ambient cahaya latar, hemat data</p>
                        </div>
                        <i class="fa-solid fa-chevron-right text-slate-400 text-xs"></i>
                    </button>
                </div>

                <!-- Grup 3: Penyimpanan, Data & Tentang -->
                <div class="rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 overflow-hidden shadow-sm divide-y divide-slate-100 dark:divide-slate-800/80">
                    <button type="button" data-open-tab="penyimpanan" data-title="Penyimpanan & Riwayat" data-keywords="riwayat history cache hapus data"
                            class="setting-nav-item w-full px-4 py-3.5 flex items-center gap-3.5 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 active:bg-slate-100 dark:active:bg-slate-800 transition-colors">
                        <span class="w-10 h-10 rounded-full bg-sky-500/15 text-sky-500 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid fa-database"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-slate-900 dark:text-white">Penyimpanan & Riwayat</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Hapus riwayat tontonan & reset preferensi</p>
                        </div>
                        <i class="fa-solid fa-chevron-right text-slate-400 text-xs"></i>
                    </button>

                    <button type="button" data-open-tab="tentang" data-title="Tentang PicterAnime" data-keywords="versi aplikasi info tentang logout"
                            class="setting-nav-item w-full px-4 py-3.5 flex items-center gap-3.5 text-left hover:bg-slate-50 dark:hover:bg-slate-800/40 active:bg-slate-100 dark:active:bg-slate-800 transition-colors">
                        <span class="w-10 h-10 rounded-full bg-indigo-500/15 text-indigo-500 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid fa-circle-info"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-slate-900 dark:text-white">Tentang Aplikasi</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Versi platform, info akun & keluar</p>
                        </div>
                        <i class="fa-solid fa-chevron-right text-slate-400 text-xs"></i>
                    </button>
                </div>

                <!-- Tombol Logout dengan Pop-Up Kustom -->
                <button type="button" id="logoutTriggerBtn"
                        class="w-full py-3.5 px-4 rounded-3xl bg-rose-500/10 hover:bg-rose-500/15 border border-rose-500/25 text-rose-500 text-xs font-extrabold flex items-center justify-center gap-2 transition-all active:scale-95">
                    <i class="fa-solid fa-right-from-bracket"></i> Keluar dari Akun
                </button>
            </section>

            <!-- ==================== KOLOM KANAN: DETAIL SETELAN (SUB-HALAMAN) ==================== -->
            <section id="settingsDetailView" class="hidden md:block md:col-span-7 space-y-5 android-slide-in">

                <!-- PANEL 1: AKUN & PROFIL -->
                <div data-tab-panel="akun" class="tab-panel space-y-4">
                    <div class="p-5 sm:p-6 rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 shadow-sm">
                        <div class="flex items-center gap-4 pb-5 border-b border-slate-100 dark:border-slate-800">
                            <?= renderAvatarWithFrame($userData['avatar'] ?? '', $userData['username'], $activeBorder, 'md', $rankData['gradient']); ?>
                            <div class="min-w-0 flex-1">
                                <h2 class="text-base font-extrabold text-slate-900 dark:text-white truncate"><?= htmlspecialchars($userData['username']); ?></h2>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Rank <?= htmlspecialchars($rankData['rank']); ?> • <?= number_format($rankData['current_xp']); ?> EXP</p>
                                <a href="profile.php" class="inline-flex items-center gap-1 mt-1.5 text-xs font-bold text-primaryNeon hover:underline">
                                    Atur Bingkai Avatar <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                                </a>
                            </div>
                        </div>

                        <form method="POST" enctype="multipart/form-data" class="space-y-4 pt-5">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Username</label>
                                <input type="text" name="username" value="<?= htmlspecialchars($userData['username']); ?>" required
                                       class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-2xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:outline-none focus:border-primaryNeon">
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Ganti Foto / GIF Profil</label>
                                <input type="file" name="avatar" accept="image/png, image/jpeg, image/jpg, image/gif, image/webp"
                                       class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-2xl py-2.5 px-3 text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-primaryNeon file:text-white cursor-pointer">
                            </div>

                            <button type="submit" name="update_account"
                                    class="w-full sm:w-auto px-6 py-3 rounded-2xl bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-95 active:scale-95 text-white text-xs font-extrabold shadow-lg shadow-primaryNeon/25 transition-all">
                                Simpan Perubahan
                            </button>
                        </form>
                    </div>
                </div>

                <!-- PANEL 2: KATA SANDI & KEAMANAN -->
                <div data-tab-panel="keamanan" class="tab-panel hidden space-y-4">
                    <div class="p-5 sm:p-6 rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 shadow-sm">
                        <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Ubah Kata Sandi</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 mb-5">Gunakan minimal 6 karakter kombinasi huruf dan angka.</p>

                        <form method="POST" class="space-y-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Password Lama</label>
                                <input type="password" name="old_password" required
                                       class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-2xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:outline-none focus:border-primaryNeon">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Password Baru</label>
                                <input type="password" name="new_password" minlength="6" required
                                       class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-2xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:outline-none focus:border-primaryNeon">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Konfirmasi Password Baru</label>
                                <input type="password" name="confirm_password" minlength="6" required
                                       class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-2xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:outline-none focus:border-primaryNeon">
                            </div>
                            <button type="submit" name="update_password"
                                    class="w-full sm:w-auto px-6 py-3 rounded-2xl bg-primaryNeon hover:bg-primaryNeon/90 active:scale-95 text-white text-xs font-extrabold shadow-lg shadow-primaryNeon/25 transition-all">
                                Perbarui Kata Sandi
                            </button>
                        </form>
                    </div>
                </div>

                <!-- PANEL 3: TAMPILAN & TEMA -->
                <div data-tab-panel="tampilan" class="tab-panel hidden space-y-4">
                    <div class="rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 overflow-hidden shadow-sm divide-y divide-slate-100 dark:divide-slate-800">
                        <div class="p-4 sm:p-5 flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-bold text-slate-900 dark:text-white">Tema Gelap (Dark Mode)</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Mengurangi silau layar saat menonton di malam hari</p>
                            </div>
                            <label class="android-switch">
                                <input type="checkbox" id="prefDarkMode">
                                <span class="android-slider"></span>
                            </label>
                        </div>

                        <div class="p-4 sm:p-5 flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-bold text-slate-900 dark:text-white">Pop-Up Pengumuman Beranda</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Tampilkan info update episode baru saat membuka beranda</p>
                            </div>
                            <label class="android-switch">
                                <input type="checkbox" id="prefWelcomePopup">
                                <span class="android-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- PANEL 4: PEMUTAR VIDEO & STREAMING -->
                <div data-tab-panel="pemutar" class="tab-panel hidden space-y-4">
                    <div class="rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 overflow-hidden shadow-sm divide-y divide-slate-100 dark:divide-slate-800">
                        <div class="p-4 sm:p-5 flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-bold text-slate-900 dark:text-white">Mode Ambient Player</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Efek pendaran cahaya poster & partikel di halaman nonton</p>
                            </div>
                            <label class="android-switch">
                                <input type="checkbox" id="prefAmbient">
                                <span class="android-slider"></span>
                            </label>
                        </div>

                        <div class="p-4 sm:p-5 flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-bold text-slate-900 dark:text-white">Animasi Antarmuka Halus</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Matikan jika HP terasa berat saat scrolling daftar anime</p>
                            </div>
                            <label class="android-switch">
                                <input type="checkbox" id="prefSmoothAnim">
                                <span class="android-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- PANEL 5: PENYIMPANAN & RIWAYAT -->
                <div data-tab-panel="penyimpanan" class="tab-panel hidden space-y-4">
                    <div class="rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 overflow-hidden shadow-sm divide-y divide-slate-100 dark:divide-slate-800">
                        <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <p class="text-sm font-bold text-slate-900 dark:text-white">Hapus Riwayat Tontonan</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Kosongkan seluruh daftar "Lanjutkan Menonton" di akunmu</p>
                            </div>
                            <form id="clearHistoryForm" method="POST">
                                <input type="hidden" name="clear_history" value="1">
                                <button type="button" id="clearHistoryBtn"
                                        class="w-full sm:w-auto px-4 py-2.5 rounded-2xl bg-rose-500 hover:bg-rose-600 active:scale-95 text-white text-xs font-extrabold transition-all">
                                    Hapus Riwayat
                                </button>
                            </form>
                        </div>

                        <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <p class="text-sm font-bold text-slate-900 dark:text-white">Reset Setelan Perangkat</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Kembalikan tema, ambient player, dan pop-up ke setelan bawaan</p>
                            </div>
                            <button type="button" id="resetDevicePrefsBtn"
                                    class="w-full sm:w-auto px-4 py-2.5 rounded-2xl bg-slate-200 dark:bg-slate-800 hover:bg-slate-300 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 text-xs font-extrabold transition-all">
                                Reset Bawaan
                            </button>
                        </div>
                    </div>
                </div>

                <!-- PANEL 6: TENTANG APLIKASI -->
                <div data-tab-panel="tentang" class="tab-panel hidden space-y-4">
                    <div class="rounded-3xl bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 overflow-hidden shadow-sm divide-y divide-slate-100 dark:divide-slate-800">
                        <div class="p-4 sm:p-5 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 dark:text-slate-400">Nama Platform</span>
                            <span class="text-xs font-extrabold text-slate-900 dark:text-white">PicterAnime APP</span>
                        </div>
                        <div class="p-4 sm:p-5 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 dark:text-slate-400">ID Pengguna</span>
                            <span class="text-xs font-extrabold text-primaryNeon">#<?= $current_id; ?></span>
                        </div>
                        <div class="p-4 sm:p-5 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 dark:text-slate-400">Status Rank</span>
                            <span class="text-xs font-extrabold text-slate-900 dark:text-white"><?= htmlspecialchars($rankData['rank']); ?> (<?= number_format($rankData['current_xp']); ?> EXP)</span>
                        </div>
                        <div class="p-4 sm:p-5 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 dark:text-slate-400">Versi Antarmuka</span>
                            <span class="text-xs font-extrabold text-emerald-500">v1.0.0</span>
                        </div>
                    </div>
                </div>

            </section>
        </div>
    </main>

    <!-- ==================== MODAL POP-UP KONFIRMASI KUSTOM (TENGAH & COMPACT) ==================== -->
    <div id="customConfirmModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
        <div id="customConfirmBox" class="w-full max-w-[300px] rounded-3xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 p-5 shadow-2xl android-modal-pop text-center">
            <div id="confirmModalIconWrap" class="w-10 h-10 mx-auto rounded-2xl bg-rose-500/15 text-rose-500 flex items-center justify-center text-base mb-3">
                <i id="confirmModalIcon" class="fa-solid fa-trash-can"></i>
            </div>
            <h3 id="confirmModalTitle" class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white leading-snug">
                Hapus Riwayat Tontonan?
            </h3>
            <p id="confirmModalDesc" class="text-[11px] text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">
                Seluruh daftar "Lanjutkan Menonton" akan dikosongkan secara permanen.
            </p>
            <div class="mt-5 grid grid-cols-2 gap-2">
                <button type="button" id="confirmModalCancel"
                        class="w-full py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-all active:scale-95">
                    Batal
                </button>
                <button type="button" id="confirmModalOk"
                        class="w-full py-2 rounded-xl bg-rose-500 hover:bg-rose-600 text-white text-xs font-extrabold shadow-lg shadow-rose-500/25 transition-all active:scale-95">
                    Ya, Hapus
                </button>
            </div>
        </div>
    </div>

    <!-- Snackbar / Toast ala Android di Bawah Layar -->
    <div id="androidSnackbar" class="fixed bottom-5 left-1/2 -translate-x-1/2 z-50 px-5 py-3 rounded-2xl bg-slate-900 dark:bg-slate-800 text-white text-xs font-semibold shadow-2xl border border-white/10 opacity-0 pointer-events-none transition-all duration-300 translate-y-3 whitespace-nowrap">
        Setelan disimpan
    </div>

    <script>
        const menuView       = document.getElementById('settingsMenuView');
        const detailView     = document.getElementById('settingsDetailView');
        const mobileBackBtn  = document.getElementById('mobileBackBtn');
        const topBarTitle    = document.getElementById('topBarTitle');
        const navItems       = document.querySelectorAll('.setting-nav-item');
        const tabPanels      = document.querySelectorAll('.tab-panel');
        const snackbar       = document.getElementById('androidSnackbar');

        const tabTitles = {
            akun: 'Akun & Profil',
            keamanan: 'Kata Sandi & Keamanan',
            tampilan: 'Tampilan & Tema',
            pemutar: 'Pemutar Video & Streaming',
            penyimpanan: 'Penyimpanan & Riwayat',
            tentang: 'Tentang Aplikasi'
        };

        let isMobileDetailOpen = <?= json_encode($openDetailOnMobile); ?>;
        let currentTab = <?= json_encode($activeTab); ?>;

        function isMobileViewport() {
            return window.innerWidth < 768;
        }

        function showSnackbar(text) {
            snackbar.textContent = text;
            snackbar.classList.remove('opacity-0', 'translate-y-3');
            clearTimeout(window._snackTimer);
            window._snackTimer = setTimeout(() => {
                snackbar.classList.add('opacity-0', 'translate-y-3');
            }, 2200);
        }

        function renderViewState(tabName, openDetailMobile) {
            currentTab = tabName;
            isMobileDetailOpen = openDetailMobile;

            tabPanels.forEach(panel => {
                panel.classList.toggle('hidden', panel.dataset.tabPanel !== tabName);
            });

            navItems.forEach(item => {
                const isSelected = item.dataset.openTab === tabName;
                item.classList.toggle('ring-2', isSelected && !isMobileViewport());
                item.classList.toggle('ring-primaryNeon/60', isSelected && !isMobileViewport());
            });

            if (isMobileViewport()) {
                if (openDetailMobile) {
                    menuView.classList.add('hidden');
                    detailView.classList.remove('hidden');
                    detailView.classList.remove('android-slide-in');
                    void detailView.offsetWidth;
                    detailView.classList.add('android-slide-in');
                    topBarTitle.textContent = tabTitles[tabName] || 'Setelan';
                } else {
                    menuView.classList.remove('hidden');
                    detailView.classList.add('hidden');
                    topBarTitle.textContent = 'Setelan';
                }
            } else {
                menuView.classList.remove('hidden');
                detailView.classList.remove('hidden');
                topBarTitle.textContent = 'Setelan';
            }
        }

        navItems.forEach(item => {
            item.addEventListener('click', () => {
                const targetTab = item.dataset.openTab;
                const url = new URL(window.location.href);
                url.searchParams.set('tab', targetTab);
                window.history.replaceState({}, '', url);
                renderViewState(targetTab, true);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });

        mobileBackBtn.addEventListener('click', () => {
            if (isMobileViewport() && isMobileDetailOpen) {
                const url = new URL(window.location.href);
                url.searchParams.delete('tab');
                window.history.replaceState({}, '', url);
                renderViewState(currentTab, false);
            } else {
                window.location.href = 'index.php';
            }
        });

        window.addEventListener('resize', () => {
            renderViewState(currentTab, isMobileDetailOpen);
        });

        renderViewState(currentTab, isMobileDetailOpen);

        // Live Filter Setelan
        const searchInput = document.getElementById('settingsSearchInput');
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                const q = searchInput.value.toLowerCase().trim();
                navItems.forEach(item => {
                    const text = (item.textContent + ' ' + (item.dataset.keywords || '')).toLowerCase();
                    item.classList.toggle('hidden', q !== '' && !text.includes(q));
                });
            });
        }

        // ==================== POP-UP KONFIRMASI KUSTOM ====================
        const confirmModal     = document.getElementById('customConfirmModal');
        const confirmBox       = document.getElementById('customConfirmBox');
        const confirmTitle     = document.getElementById('confirmModalTitle');
        const confirmDesc      = document.getElementById('confirmModalDesc');
        const confirmIcon      = document.getElementById('confirmModalIcon');
        const confirmOkBtn     = document.getElementById('confirmModalOk');
        const confirmCancelBtn = document.getElementById('confirmModalCancel');
        let onConfirmCallback  = null;

        function openConfirmPopup({ title, description, iconClass, okText, onConfirm }) {
            confirmTitle.textContent = title;
            confirmDesc.textContent  = description;
            confirmIcon.className    = iconClass || 'fa-solid fa-triangle-exclamation';
            confirmOkBtn.textContent = okText || 'Ya, Lanjutkan';
            onConfirmCallback        = onConfirm;

            confirmModal.classList.remove('hidden');
            confirmBox.classList.remove('android-modal-pop');
            void confirmBox.offsetWidth;
            confirmBox.classList.add('android-modal-pop');
        }

        function closeConfirmPopup() {
            confirmModal.classList.add('hidden');
            onConfirmCallback = null;
        }

        confirmCancelBtn.addEventListener('click', closeConfirmPopup);
        confirmModal.addEventListener('click', (e) => {
            if (e.target === confirmModal) closeConfirmPopup();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !confirmModal.classList.contains('hidden')) {
                closeConfirmPopup();
            }
        });
        confirmOkBtn.addEventListener('click', () => {
            if (typeof onConfirmCallback === 'function') {
                onConfirmCallback();
            }
            closeConfirmPopup();
        });

        // Trigger Pop-Up Hapus Riwayat
        document.getElementById('clearHistoryBtn')?.addEventListener('click', () => {
            openConfirmPopup({
                title: 'Hapus Semua Riwayat Tontonan?',
                description: 'Seluruh daftar "Lanjutkan Menonton" di akunmu akan dikosongkan secara permanen.',
                iconClass: 'fa-solid fa-trash-can',
                okText: 'Ya, Hapus Semua',
                onConfirm: () => {
                    document.getElementById('clearHistoryForm').submit();
                }
            });
        });

        // Trigger Pop-Up Logout
        document.getElementById('logoutTriggerBtn')?.addEventListener('click', () => {
            openConfirmPopup({
                title: 'Keluar dari Akun?',
                description: 'Kamu harus login kembali untuk menyimpan riwayat tontonan dan mengumpulkan EXP.',
                iconClass: 'fa-solid fa-right-from-bracket',
                okText: 'Ya, Keluar',
                onConfirm: () => {
                    window.location.href = 'logout.php';
                }
            });
        });

        // Sinkronisasi Switch Toggle Android dengan LocalStorage
        const prefDarkMode     = document.getElementById('prefDarkMode');
        const prefAmbient      = document.getElementById('prefAmbient');
        const prefWelcomePopup = document.getElementById('prefWelcomePopup');
        const prefSmoothAnim   = document.getElementById('prefSmoothAnim');
        const todayKey         = 'picter_popup_hide_' + new Date().toISOString().slice(0, 10);

        if (prefDarkMode) {
            prefDarkMode.checked = localStorage.getItem('theme') !== 'light';
            prefDarkMode.addEventListener('change', () => {
                const isDark = prefDarkMode.checked;
                document.documentElement.classList.toggle('dark', isDark);
                localStorage.setItem('theme', isDark ? 'dark' : 'light');
                showSnackbar(isDark ? 'Tema gelap diaktifkan' : 'Tema terang diaktifkan');
            });
        }

        if (prefAmbient) {
            prefAmbient.checked = localStorage.getItem('picter_ambient') !== '0';
            prefAmbient.addEventListener('change', () => {
                localStorage.setItem('picter_ambient', prefAmbient.checked ? '1' : '0');
                showSnackbar(prefAmbient.checked ? 'Mode Ambient aktif' : 'Mode Ambient dimatikan');
            });
        }

        if (prefWelcomePopup) {
            prefWelcomePopup.checked = localStorage.getItem(todayKey) !== '1';
            prefWelcomePopup.addEventListener('change', () => {
                if (prefWelcomePopup.checked) {
                    localStorage.removeItem(todayKey);
                    sessionStorage.removeItem('picter_popup_seen_session');
                    showSnackbar('Pop-up beranda diaktifkan');
                } else {
                    localStorage.setItem(todayKey, '1');
                    showSnackbar('Pop-up beranda disembunyikan hari ini');
                }
            });
        }

        if (prefSmoothAnim) {
            prefSmoothAnim.checked = localStorage.getItem('picter_anim') !== '0';
            prefSmoothAnim.addEventListener('change', () => {
                localStorage.setItem('picter_anim', prefSmoothAnim.checked ? '1' : '0');
                showSnackbar(prefSmoothAnim.checked ? 'Animasi diaktifkan' : 'Animasi dikurangi');
            });
        }

        document.getElementById('resetDevicePrefsBtn')?.addEventListener('click', () => {
            localStorage.setItem('theme', 'dark');
            localStorage.setItem('picter_ambient', '1');
            localStorage.setItem('picter_anim', '1');
            localStorage.removeItem(todayKey);
            document.documentElement.classList.add('dark');
            if (prefDarkMode) prefDarkMode.checked = true;
            if (prefAmbient) prefAmbient.checked = true;
            if (prefWelcomePopup) prefWelcomePopup.checked = true;
            if (prefSmoothAnim) prefSmoothAnim.checked = true;
            showSnackbar('Setelan perangkat dikembalikan ke bawaan');
        });
    </script>
</body>
</html>