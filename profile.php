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
$error_msg = "";

// Jika tombol simpan ditekan
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username_baru = mysqli_real_escape_string($conn, $_POST['username'] ?? '');
    $current_id = $userData['id'];
    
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
            $target_file = $target_dir . $new_filename;
            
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
    
    if (empty($error_msg)) {
        $success_msg = "Profil berhasil diperbarui!";
        $queryUser = mysqli_query($conn, "SELECT * FROM users WHERE id = '$current_id'");
        $userData = mysqli_fetch_assoc($queryUser);
    }
}

// Hitung Rank User berdasarkan XP dari database
$current_xp = (int)($userData['xp'] ?? 0);
$rankData   = getUserRankData($current_xp);
$allRanks   = getRankList();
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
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
    <main class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-12 flex-grow w-full">
        
        <?php if (!empty($success_msg)): ?>
            <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/30 text-emerald-500 dark:text-emerald-400 rounded-2xl text-sm flex items-center gap-3">
                <i class="fa-solid fa-circle-check text-lg"></i> <?= $success_msg; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="mb-6 p-4 bg-red-500/10 border border-red-500/30 text-red-500 dark:text-red-400 rounded-2xl text-sm flex items-center gap-3">
                <i class="fa-solid fa-triangle-exclamation text-lg"></i> <?= $error_msg; ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            
            <!-- Card Info & Rank (Kolom 1) -->
            <div class="md:col-span-1 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-6 text-center shadow-xl dark:shadow-2xl flex flex-col justify-between">
                <div>
                    <!-- Avatar / GIF -->
                    <div class="relative w-32 h-32 mx-auto mb-4 rounded-full overflow-hidden border-4 border-primaryNeon/50 shadow-xl shadow-primaryNeon/20 bg-slate-200 dark:bg-slate-900">
                        <?php if (!empty($userData['avatar']) && file_exists($userData['avatar'])): ?>
                            <img src="<?= htmlspecialchars($userData['avatar']); ?>" alt="Avatar" class="w-full h-full object-cover">
                        <?php else: ?>
                            <div class="w-full h-full flex items-center justify-center bg-gradient-to-tr from-primaryNeon to-accentNeon text-white text-4xl font-bold">
                                <?= strtoupper(substr($userData['username'] ?? 'U', 0, 1)); ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <h2 class="text-lg font-bold text-slate-900 dark:text-white truncate max-w-full"><?= htmlspecialchars($userData['username'] ?? ''); ?></h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Member PicterAnime</p>

                    <!-- Badge Rank Utama -->
                    <div class="mt-4 flex flex-col items-center gap-1.5">
                        <div class="inline-flex items-center gap-2 px-4 py-1.5 border rounded-full text-xs font-extrabold tracking-wide shadow <?= $rankData['color']; ?>">
                            <i class="fa-solid fa-crown"></i>
                            <span>RANK <?= htmlspecialchars($rankData['rank']); ?></span>
                        </div>
                        <span class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                            <?= htmlspecialchars($rankData['title']); ?>
                        </span>
                    </div>

                    <!-- Progress XP Menuju Rank Berikutnya -->
                    <div class="mt-6 w-full text-left bg-slate-100 dark:bg-slate-900/70 p-3.5 rounded-2xl border border-slate-200 dark:border-slate-800">
                        <div class="flex justify-between text-[11px] text-slate-500 dark:text-slate-400 mb-1.5">
                            <span>EXP Nonton</span>
                            <span class="font-bold text-primaryNeon">
                                <?= number_format($rankData['current_xp']); ?> 
                                <?= ($rankData['next_rank'] !== 'MAX') ? '/ ' . number_format($rankData['next_xp']) . ' XP' : 'XP (MAX)'; ?>
                            </span>
                        </div>
                        <div class="w-full h-2.5 bg-slate-200 dark:bg-slate-950 rounded-full overflow-hidden border border-slate-300 dark:border-slate-800">
                            <div class="h-full bg-gradient-to-r from-primaryNeon to-accentNeon rounded-full transition-all duration-500" style="width: <?= $rankData['percent']; ?>%;"></div>
                        </div>
                        <div class="flex justify-between items-center mt-2 text-[10px] text-slate-500">
                            <?php if ($rankData['next_rank'] !== 'MAX'): ?>
                                <span>Menuju <strong class="text-slate-700 dark:text-slate-300">Rank <?= $rankData['next_rank']; ?></strong></span>
                                <span class="font-bold text-accentNeon"><?= $rankData['percent']; ?>%</span>
                            <?php else: ?>
                                <span class="text-amber-400 font-bold w-full text-center">Rank Tertinggi Tercapai!</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="mt-8 w-full">
                    <a href="logout.php" class="w-full py-2.5 bg-red-500/10 hover:bg-red-500/20 text-red-500 dark:text-red-400 border border-red-500/30 rounded-xl text-xs font-bold transition-all flex items-center justify-center gap-2">
                        <i class="fa-solid fa-right-from-bracket"></i> Keluar Akun
                    </a>
                </div>
            </div>

            <!-- Kolom 2 & 3: Form Edit + Daftar Tingkatan Rank -->
            <div class="md:col-span-2 flex flex-col gap-6">
                
                <!-- Form Pengaturan Profil -->
                <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-8 shadow-xl dark:shadow-2xl">
                    <h3 class="text-xl font-bold text-slate-900 dark:text-white mb-6 flex items-center gap-2">
                        <i class="fa-solid fa-user-gear text-primaryNeon"></i> Pengaturan Profil
                    </h3>

                    <form action="" method="POST" enctype="multipart/form-data" class="flex flex-col gap-5">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Username</label>
                            <input type="text" name="username" value="<?= htmlspecialchars($userData['username'] ?? ''); ?>" class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-slate-200 focus:outline-none focus:border-primaryNeon" required>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Ganti Foto / GIF Profil</label>
                            <input type="file" name="avatar" accept="image/png, image/jpeg, image/jpg, image/gif, image/webp" class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primaryNeon file:text-white hover:file:bg-primaryNeon/90 file:cursor-pointer">
                            <p class="text-[11px] text-slate-500 mt-1.5">*Mendukung format gambar biasa (JPG, PNG) maupun animasi <strong>GIF</strong>.</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Role Akun</label>
                            <input type="text" value="<?= ucfirst(htmlspecialchars($userData['role'] ?? 'member')); ?>" class="w-full bg-slate-100/60 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800 rounded-xl py-3 px-4 text-sm text-slate-500 cursor-not-allowed" disabled>
                        </div>

                        <div class="pt-2">
                            <button type="submit" class="px-8 py-3.5 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-bold text-xs rounded-xl transition-all shadow-lg shadow-primaryNeon/30 flex items-center gap-2">
                                <i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Tabel Tingkatan Rank (F sampai SSS+) -->
                <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl p-8 shadow-xl dark:shadow-2xl">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-ranking-star text-amber-400"></i> Tingkatan Rank Nonton
                        </h3>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-900 px-3 py-1 rounded-full border border-slate-200 dark:border-slate-800">
                            Dapatkan EXP dari menonton anime!
                        </span>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                        <?php foreach ($allRanks as $r): 
                            $isUnlocked = $current_xp >= $r['min_xp'];
                            $isCurrent  = $rankData['rank'] === $r['rank'];
                        ?>
                            <div class="p-3 rounded-2xl border text-center transition-all <?= $isCurrent ? 'ring-2 ring-primaryNeon bg-primaryNeon/10 border-primaryNeon' : ($isUnlocked ? 'bg-slate-50 dark:bg-slate-900/80 border-slate-200 dark:border-slate-700' : 'bg-slate-100/50 dark:bg-slate-950/50 border-slate-200/60 dark:border-slate-800/60 opacity-50'); ?>">
                                <div class="text-sm font-black <?= $isCurrent ? 'text-primaryNeon' : 'text-slate-800 dark:text-white'; ?>">
                                    <?= $r['rank']; ?>
                                </div>
                                <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400 truncate mt-0.5">
                                    <?= $r['title']; ?>
                                </div>
                                <div class="text-[10px] font-bold text-amber-500 dark:text-amber-400 mt-1">
                                    <?= number_format($r['min_xp']); ?> XP
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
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