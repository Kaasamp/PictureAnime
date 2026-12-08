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

// Sertakan file funtion.php untuk mengambil fungsi genre & helper lainnya
require_once 'funtion.php';

// Ambil semua data anime dari tabel 'anime_list' (termasuk score)
$query = "SELECT * FROM anime_list ORDER BY id DESC";
$result = mysqli_query($conn,$query);

$animeList = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $animeList[] = [
            'mal_id'    => $row['id'],
            'title'     => $row['title'],
            'image_url' => $row['image_url'],
            'score'     => !empty($row['score']) ? $row['score'] : '8.5'
        ];
    }
}

// Ambil data genre dari database
$genres_list = getAllGenres();
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Picter Anime - Nonton Anime Sub Indo & English</title>
    <!-- pavicon -->
    <link rel="icon" type="image/png" href="assets/img/PicterAnimeLogo.png">
    
    <!-- Script Anti-Kedip: Cek Tema Sebelum Halaman Dimuat -->
    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.documentElement.classList.remove('dark');
        } else {
            document.documentElement.classList.add('dark');
        }
    </script>

    <!-- Tailwind CSS CDN -->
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
    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #94a3b8; border-radius: 4px; }
        .dark ::-webkit-scrollbar-track { background: #0b0f19; }
        .dark ::-webkit-scrollbar-thumb { background: #1f293d; }
        .dark ::-webkit-scrollbar-thumb:hover { background: #374151; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen transition-colors duration-300 selection:bg-primaryNeon selection:text-white">

    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800 transition-colors duration-300">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <!-- Logo -->
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.scrollTo({top: 0, behavior: 'smooth'})">
                <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-20 sm:h-24 w-37 object-contain">
            </div>

            <!-- Nav Links (Desktop) -->
            <nav class="hidden md:flex items-center gap-8 font-medium text-sm">
                <a href="#home" class="text-primaryNeon transition-colors hover:text-primaryNeon font-semibold">Home</a>
                <a href="#popular" class="text-slate-600 dark:text-slate-300 hover:text-primaryNeon dark:hover:text-primaryNeon transition-colors">Popular</a>
                <a href="#genres" class="text-slate-600 dark:text-slate-300 hover:text-primaryNeon dark:hover:text-primaryNeon transition-colors">Genres</a>
            </nav>

            <!-- Expandable Search, Theme Switch & Actions -->
            <div class="flex items-center gap-2.5 sm:gap-3">
                <!-- Expandable Search Box Wrapper -->
                <div id="searchContainer" class="relative flex items-center group">
                    <div id="searchBar" class="overflow-hidden w-0 opacity-0 group-hover:w-48 sm:group-hover:w-60 group-hover:opacity-100 focus-within:w-48 sm:focus-within:w-60 focus-within:opacity-100 transition-all duration-300 ease-in-out mr-2">
                        <input type="text" id="searchInput" placeholder="Cari anime..." class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-full py-2 pl-4 pr-10 text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:border-primaryNeon shadow-inner" autocomplete="off">
                    </div>
                    <button id="searchToggleBtn" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:text-primaryNeon dark:hover:text-primaryNeon hover:border-primaryNeon transition-all shadow-sm flex-shrink-0" title="Cari Anime">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                    <!-- Live Search Dropdown Results -->
                    <div id="searchResultsDropdown" class="absolute right-0 top-12 w-80 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-700 rounded-2xl shadow-2xl p-3 hidden max-h-96 overflow-y-auto z-50">
                        <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-2 px-2">Hasil Pencarian</div>
                        <div id="searchDropdownList" class="flex flex-col gap-2"></div>
                    </div>
                </div>

                <!-- Tombol Switch Dark / Light Mode -->
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:text-primaryNeon dark:hover:text-amber-300 hover:border-primaryNeon transition-all shadow-sm flex-shrink-0" title="Ganti Mode Gelap / Terang">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>

                <!-- Profil Dropdown Menu Wrapper -->
                <div class="relative">
                    <button id="profileBtn" class="group flex items-center gap-2 p-1.5 pl-3 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700/80 hover:border-primaryNeon shadow-sm transition-all">
                        <span class="hidden sm:inline text-xs font-semibold text-slate-700 dark:text-slate-300 group-hover:text-primaryNeon dark:group-hover:text-white max-w-[100px] truncate">
                            <?= (isset($_SESSION['login']) && $_SESSION['login'] === true) ? htmlspecialchars($_SESSION['username']) : 'Akun'; ?>
                        </span>
                        
                        <!-- Avatar / Foto Profil di Navbar -->
                        <div class="w-8 h-8 rounded-full overflow-hidden bg-gradient-to-tr from-primaryNeon to-accentNeon flex items-center justify-center text-white shadow-inner flex-shrink-0">
                            <?php 
                            $current_nav_avatar = '';
                            if (isset($_SESSION['login']) && $_SESSION['login'] === true) {
                                $nav_uid = $_SESSION['user_id'] ?? $_SESSION['id'] ?? 0;
                                $nav_query = mysqli_query($conn, "SELECT avatar FROM users WHERE id = '$nav_uid' LIMIT 1");
                                if ($nav_query && mysqli_num_rows($nav_query) > 0) {
                                    $nav_data = mysqli_fetch_assoc($nav_query);
                                    $current_nav_avatar = $nav_data['avatar'] ?? '';
                                }
                            }
                            ?>

                            <?php if (!empty($current_nav_avatar) && file_exists($current_nav_avatar)): ?>
                                <img src="<?= htmlspecialchars($current_nav_avatar); ?>" alt="Avatar" class="w-full h-full object-cover">
                            <?php elseif (isset($_SESSION['login']) && $_SESSION['login'] === true): ?>
                                <span class="text-xs font-bold"><?= strtoupper(substr($_SESSION['username'], 0, 1)); ?></span>
                            <?php else: ?>
                                <i class="fa-solid fa-user text-xs"></i>
                            <?php endif; ?>
                        </div>
                    </button>

                    <!-- Popup Menu Profil -->
                    <div id="profileDropdown" class="absolute right-0 top-14 w-72 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-700/80 rounded-2xl shadow-2xl p-4 hidden z-50 backdrop-blur-xl">
                        <?php if (isset($_SESSION['login']) && $_SESSION['login'] === true): ?>
                            <!-- Jika SUDAH LOGIN -->
                            <div class="flex items-center gap-3 border-b border-slate-200 dark:border-slate-700/60 pb-3 mb-3">
                                <div class="w-11 h-11 rounded-full overflow-hidden bg-gradient-to-tr from-primaryNeon to-accentNeon flex items-center justify-center text-white font-bold text-base shadow-lg shadow-primaryNeon/20 flex-shrink-0">
                                    <?php if (!empty($current_nav_avatar) && file_exists($current_nav_avatar)): ?>
                                        <img src="<?= htmlspecialchars($current_nav_avatar); ?>" alt="Avatar" class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <?= strtoupper(substr($_SESSION['username'], 0, 1)); ?>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 uppercase tracking-wider font-medium">Masuk Sebagai</p>
                                    <p class="font-bold text-slate-900 dark:text-white text-sm truncate"><?= htmlspecialchars($_SESSION['username']); ?></p>
                                    <span class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 bg-primaryNeon/15 text-primaryNeon border border-primaryNeon/30 rounded-full text-[10px] font-bold uppercase">
                                        <i class="fa-solid fa-shield-halved text-[9px]"></i> <?= htmlspecialchars($_SESSION['role']); ?>
                                    </span>
                                </div>
                            </div>

                            <div class="flex flex-col gap-1 text-xs">
                                <a href="profile.php" class="flex items-center gap-2.5 p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl text-slate-700 dark:text-slate-200 hover:text-primaryNeon dark:hover:text-primaryNeon transition-colors font-medium">
                                    <i class="fa-solid fa-user-pen text-primaryNeon"></i> Profil Saya & Level
                                </a>
                                <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                                    <a href="admin/index.php" class="flex items-center gap-2.5 p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl text-slate-700 dark:text-slate-200 hover:text-primaryNeon dark:hover:text-primaryNeon transition-colors font-medium">
                                        <i class="fa-solid fa-gauge text-primaryNeon"></i> Panel Admin
                                    </a>
                                <?php endif; ?>
                                <a href="logout.php" class="flex items-center gap-2.5 p-2 hover:bg-red-500/10 hover:text-red-500 dark:hover:text-red-400 rounded-xl text-slate-600 dark:text-slate-300 transition-colors font-medium mt-1">
                                    <i class="fa-solid fa-right-from-bracket text-red-500 dark:text-red-400"></i> Keluar (Logout)
                                </a>
                            </div>
                        <?php else: ?>
                            <!-- Jika BELUM LOGIN -->
                            <div class="text-center pb-3 mb-3 border-b border-slate-200 dark:border-slate-700/60">
                                <div class="w-10 h-10 mx-auto rounded-full bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center text-slate-500 dark:text-slate-400 mb-2">
                                    <i class="fa-solid fa-user-lock"></i>
                                </div>
                                <p class="font-bold text-slate-900 dark:text-white text-sm">Belum Masuk</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Login untuk menikmati fitur lengkap PicterAnime</p>
                            </div>
                            <div class="flex flex-col gap-2">
                                <a href="login.php" class="w-full py-2.5 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-bold text-xs rounded-xl text-center transition-all shadow-md shadow-primaryNeon/20 flex items-center justify-center gap-2">
                                    <i class="fa-solid fa-right-to-bracket"></i> Login Sekarang
                                </a>
                                <a href="register.php" class="w-full py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800/80 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-bold text-xs rounded-xl text-center transition-all border border-slate-200 dark:border-slate-700/80 flex items-center justify-center gap-2">
                                    <i class="fa-solid fa-user-plus"></i> Register Akun Baru
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
    </header>

    <!-- Hero Section / Slider Bergerak yang Dikontrol Admin -->
    <section id="home" class="relative pt-6 pb-12 overflow-hidden">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div id="hero-slider" class="relative w-full rounded-3xl overflow-hidden border border-slate-200 dark:border-slate-800 shadow-2xl bg-slate-900 dark:bg-cardBg min-h-[480px] flex items-center">
                
                <?php
                $bannerQuery = mysqli_query($conn, "SELECT * FROM banners");
                $banners = [];
                while($row = mysqli_fetch_assoc($bannerQuery)) {
                    $banners[] = $row;
                }
                ?>

                <?php if (!empty($banners)): ?>
                    <?php foreach ($banners as $index => $b): ?>
                        <div class="slide-item absolute inset-0 transition-opacity duration-1000 ease-in-out <?= $index === 0 ? 'opacity-100 z-10' : 'opacity-0 z-0'; ?>" style="background-image: linear-gradient(to right, rgba(11, 15, 25, 0.95), rgba(11, 15, 25, 0.4)), url('<?= htmlspecialchars($b['image_url']); ?>'); background-size: cover; background-position: center;">
                            
                            <div class="max-w-2xl p-8 sm:p-12 relative z-20 flex flex-col justify-center h-full">
                                <div class="flex items-center gap-3 mb-4">
                                    <span class="px-3 py-1 bg-accentNeon/20 border border-accentNeon/40 text-accentNeon rounded-full text-xs font-semibold tracking-wide uppercase">FEATURED</span>
                                </div>
                                <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight text-white mb-4 leading-tight drop-shadow-md">
                                    <?= htmlspecialchars($b['title']); ?>
                                </h1>
                                <p class="text-slate-300 text-sm sm:text-base mb-8 line-clamp-3 leading-relaxed drop-shadow">
                                    <?= htmlspecialchars($b['synopsis']); ?>
                                </p>
                                <div class="flex flex-wrap items-center gap-4">
                                    <a href="detail.php?id=<?= $b['anime_id']; ?>" class="px-8 py-3.5 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-semibold rounded-xl shadow-lg shadow-primaryNeon/40 flex items-center gap-3 transition-all transform hover:-translate-y-0.5">
                                        <i class="fa-solid fa-play text-sm"></i> Watch Now
                                    </a>
                                </div>
                            </div>

                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="p-12 text-center text-slate-400 w-full relative z-10">
                        <i class="fa-solid fa-image text-3xl mb-2 text-slate-500"></i>
                        <p class="text-sm">Belum ada banner aktif. Silakan tambah melalui panel admin.</p>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </section>

    <!-- ===== SECTION RIWAYAT TONTONAN ===== -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mb-10">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <i class="fa-solid fa-clock-rotate-left text-primaryNeon"></i> Riwayat Tontonan Terakhir
            </h2>
            <span class="text-xs text-slate-500 dark:text-slate-400">Lanjutkan tontonanmu</span>
        </div>

        <!-- Grid / List Riwayat -->
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
            <?php 
            $histories = [];
            if (isset($_SESSION['login']) && $_SESSION['login'] === true) {
                $current_user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? 0;
                $histories = getWatchHistory($conn, $current_user_id, 4); 
            }

            if (!empty($histories)):
                foreach ($histories as $h): 
                    $minutes = floor($h['watch_time'] / 60);
                    $seconds = $h['watch_time'] % 60;
                    $formatted_time = sprintf("%02d:%02d", $minutes, $seconds);
            ?>
                <a href="watch.php?id=<?= $h['anime_id']; ?>&ep=<?= $h['episode_number']; ?>" class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon/50 p-3 rounded-2xl flex items-center gap-3 transition-all shadow-sm hover:shadow-md group">
                    <!-- Poster Anime Kecil -->
                    <div class="relative w-16 h-20 flex-shrink-0 rounded-xl overflow-hidden bg-slate-200 dark:bg-slate-900">
                        <img src="<?= htmlspecialchars($h['image_url']); ?>" alt="<?= htmlspecialchars($h['title']); ?>" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-300">
                        <div class="absolute inset-0 bg-black/30 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                            <i class="fa-solid fa-play text-white text-sm"></i>
                        </div>
                    </div>
                    
                    <!-- Detail Riwayat -->
                    <div class="flex-grow min-w-0">
                        <span class="inline-block px-2 py-0.5 bg-primaryNeon/10 text-primaryNeon text-[10px] font-bold rounded-md mb-1">
                            Episode <?= $h['episode_number']; ?>
                        </span>
                        <h3 class="font-bold text-slate-900 dark:text-slate-100 text-sm truncate group-hover:text-primaryNeon transition-colors">
                            <?= htmlspecialchars($h['title']); ?>
                        </h3>
                        
                        <!-- Detail Menit & Waktu Lalu -->
                        <div class="flex items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                            <span><i class="fa-regular fa-clock text-accentNeon"></i> Menit ke-<?= $formatted_time; ?></span>
                        </div>
                        <div class="text-[10px] text-slate-400 dark:text-slate-500 mt-0.5">
                            <?= timeAgo($h['updated_at']); ?>
                        </div>
                    </div>
                </a>
            <?php 
                endforeach;
            else:
            ?>
                <div class="col-span-full bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 p-6 rounded-2xl text-center text-slate-500 text-xs italic shadow-sm">
                    <?php if (isset($_SESSION['login']) && $_SESSION['login'] === true): ?>
                        Belum ada riwayat tontonan. Yuk mulai nonton anime favoritmu!
                    <?php else: ?>
                        Silakan <a href="login.php" class="text-primaryNeon font-bold underline">Login</a> terlebih dahulu untuk melihat riwayat tontonanmu.
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <!-- ===== AKHIR SECTION RIWAYAT TONTONAN ===== -->


    <!-- Popular Anime Section -->
    <section id="popular" class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-8">
            <div>
                <h2 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-3">
                    <span class="w-3 h-8 bg-primaryNeon rounded-full"></span> Popular Anime
                </h2>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Daftar anime populer dari database</p>
            </div>
            <a href="index.php" class="text-sm font-semibold text-primaryNeon hover:underline flex items-center gap-1">Refresh <i class="fa-solid fa-rotate text-xs"></i></a>
        </div>

        <div id="animeGrid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-6">
            <?php if (!empty($animeList)): ?>
                <?php foreach ($animeList as $anime): ?>
                    <a href="detail.php?id=<?= $anime['mal_id']; ?>" class="anime-card group bg-white dark:bg-cardBg rounded-2xl overflow-hidden border border-slate-200 dark:border-slate-800/80 shadow-md dark:shadow-lg hover:shadow-primaryNeon/20 hover:border-primaryNeon/50 transition-all duration-300 flex flex-col cursor-pointer">
                        <div class="relative aspect-[3/4] overflow-hidden">
                            <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500" onerror="this.src='https://images.unsplash.com/photo-1578632767115-351597cf2477?q=80&w=300&auto=format&fit=crop'">
                            <div class="absolute top-3 left-3 bg-slate-900/85 dark:bg-darkBg/80 backdrop-blur-md px-2.5 py-1 rounded-lg text-xs font-bold text-amber-400 border border-slate-700 flex items-center gap-1">
                                <i class="fa-solid fa-star"></i> <?= htmlspecialchars($anime['score']); ?>
                            </div>
                        </div>
                        <div class="p-4 flex flex-col flex-grow justify-between">
                            <div>
                                <div class="text-xs text-primaryNeon font-semibold mb-1 truncate">Database Collection</div>
                                <h3 class="font-bold text-slate-900 dark:text-slate-100 group-hover:text-primaryNeon transition-colors line-clamp-1"><?= htmlspecialchars($anime['title']); ?></h3>
                            </div>
                            <span class="text-xs text-slate-500 dark:text-slate-400 mt-2">Sub Indo</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-span-full text-center py-12 text-slate-500 dark:text-slate-400">
                    <i class="fa-solid fa-triangle-exclamation text-3xl text-amber-400 mb-3"></i>
                    <p class="text-sm">Belum ada data anime di dalam database.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Genre Section -->
    <section id="genres" class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mb-16">
        <div class="mb-8">
            <h2 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-3">
                <span class="w-3 h-8 bg-accentNeon rounded-full"></span> Anime Genres
            </h2>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Jelajahi anime berdasarkan kategori genre pilihan</p>
        </div>

        <div class="flex flex-wrap gap-3">
            <?php if (!empty($genres_list)): ?>
                <?php foreach ($genres_list as $g): ?>
                    <a href="genre.php?id=<?= $g['id']; ?>" class="px-5 py-3 bg-white dark:bg-cardBg hover:bg-primaryNeon/10 dark:hover:bg-primaryNeon/20 border border-slate-200 dark:border-slate-800 hover:border-primaryNeon text-slate-700 dark:text-slate-200 hover:text-primaryNeon rounded-2xl text-xs font-bold transition-all shadow-sm hover:shadow-md flex items-center gap-2 group">
                        <i class="fa-solid fa-tag text-slate-400 dark:text-slate-500 group-hover:text-primaryNeon transition-colors"></i> 
                        <?= htmlspecialchars($g['nama_genre']); ?>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-slate-500 dark:text-slate-400 text-xs py-4">Belum ada genre yang tersedia.</div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Toast Notification Container -->
    <div id="toastContainer" class="fixed bottom-6 right-6 z-50 flex flex-col gap-3 pointer-events-none"></div>

    <script>
        // ===== LOGIKA DARK / LIGHT MODE SWITCH =====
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

        // Set ikon awal saat halaman dibuka
        updateThemeIcon();

        themeToggleBtn.addEventListener('click', () => {
            htmlEl.classList.toggle('dark');
            const isDark = htmlEl.classList.contains('dark');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
            updateThemeIcon();
            showNotification(isDark ? 'Mode Gelap diaktifkan' : 'Mode Terang diaktifkan');
        });
        // ===========================================

        // Script Animasi Slider Banner Bergerak Otomatis
        document.addEventListener("DOMContentLoaded", function() {
            const slides = document.querySelectorAll('.slide-item');
            if (slides.length > 1) {
                let currentIndex = 0;
                setInterval(() => {
                    slides[currentIndex].classList.remove('opacity-100', 'z-10');
                    slides[currentIndex].classList.add('opacity-0', 'z-0');

                    currentIndex = (currentIndex + 1) % slides.length;

                    slides[currentIndex].classList.remove('opacity-0', 'z-0');
                    slides[currentIndex].classList.add('opacity-100', 'z-10');
                }, 5000);
            }
        });

        // Toggle Profile Dropdown
        const profileBtn = document.getElementById('profileBtn');
        const profileDropdown = document.getElementById('profileDropdown');

        profileBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            profileDropdown.classList.toggle('hidden');
            searchResultsDropdown.classList.add('hidden');
        });

        document.addEventListener('click', (e) => {
            if (!profileBtn.contains(e.target) && !profileDropdown.contains(e.target)) {
                profileDropdown.classList.add('hidden');
            }
        });

        // Toggle expandable search bar & Live Search AJAX
        const searchContainer = document.getElementById('searchContainer');
        const searchToggleBtn = document.getElementById('searchToggleBtn');
        const searchInput = document.getElementById('searchInput');
        const searchDropdownList = document.getElementById('searchDropdownList');
        const searchResultsDropdown = document.getElementById('searchResultsDropdown');

        searchToggleBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            searchInput.focus();
            profileDropdown.classList.add('hidden');
        });

        document.addEventListener('click', (e) => {
            if (!searchContainer.contains(e.target)) {
                searchResultsDropdown.classList.add('hidden');
            }
        });

        // Fitur Live Search Ketik (AJAX)
        searchInput.addEventListener('input', function() {
            const keyword = this.value.trim();

            if (keyword.length > 0) {
                fetch('search_ajax.php?q=' + encodeURIComponent(keyword))
                    .then(response => response.text())
                    .then(data => {
                        searchDropdownList.innerHTML = data;
                        searchResultsDropdown.classList.remove('hidden');
                    })
                    .catch(error => {
                        console.error('Error:', error);
                    });
            } else {
                searchResultsDropdown.classList.add('hidden');
                searchDropdownList.innerHTML = '';
            }
        });

        // Toast Notification System
        function showNotification(message) {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = 'pointer-events-auto bg-white dark:bg-slate-900 border border-primaryNeon text-slate-900 dark:text-white px-5 py-3 rounded-xl shadow-xl flex items-center gap-3 transform translate-y-10 opacity-0 transition-all duration-300';
            toast.innerHTML = `<i class="fa-solid fa-circle-info text-primaryNeon"></i><span class="text-sm font-medium">${message}</span>`;
            
            container.appendChild(toast);
            
            setTimeout(() => {
                toast.classList.remove('translate-y-10', 'opacity-0');
            }, 10);

            setTimeout(() => {
                toast.classList.add('translate-y-10', 'opacity-0');
                setTimeout(() => { toast.remove(); }, 300);
            }, 3000);
        }
    </script>



// Memuat katalog anime otomatis dari AnimeDoc
document.addEventListener("DOMContentLoaded", async function () {
    const grid = document.getElementById("animeGrid");
    if (!grid) return;

    grid.innerHTML = `
        <div class="col-span-full text-center py-10 text-slate-400">
            <i class="fa-solid fa-spinner fa-spin text-2xl mb-3"></i>
            <p>Sedang memuat anime...</p>
        </div>
    `;

    function escapeHTML(value) {
        return String(value ?? "").replace(/[&<>"']/g, char => ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#039;"
        })[char]);
    }

    try {
        const response = await fetch("api-anime.php", {
            method: "GET",
            headers: {
                "Accept": "application/json"
            },
            cache: "no-store"
        });

        const raw = await response.text();

        let result;

        try {
            result = JSON.parse(raw);
        } catch (e) {
            console.error("Respons PHP bukan JSON:", raw);
            throw new Error(
                "PHP mengirim error HTML. Periksa pesan error di Console."
            );
        }

        if (!response.ok) {
            throw new Error(result.message || "HTTP " + response.status);
        }

        if (!result.success) {
            throw new Error(result.message || "API gagal mengambil data.");
        }

        const animeList = result.data?.anime;

        if (!Array.isArray(animeList) || animeList.length === 0) {
            throw new Error("Daftar anime kosong dari API.");
        }

        grid.innerHTML = "";

        animeList.forEach(anime => {
            const card = document.createElement("div");

            card.className =
                "anime-card group bg-white dark:bg-cardBg rounded-2xl " +
                "overflow-hidden border border-slate-200 dark:border-slate-800 " +
                "shadow-md hover:border-primaryNeon/50 transition-all flex flex-col";

            const title = escapeHTML(anime.title);
            const image = escapeHTML(anime.image_url);
            const score = escapeHTML(anime.score || "Belum ada");

            card.innerHTML = `
                <div class="relative aspect-[3/4] overflow-hidden">
                    <img
                        src="${image}"
                        alt="${title}"
                        loading="lazy"
                        class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500"
                        onerror="this.src='https://placehold.co/300x400/131b2e/ffffff?text=No+Image'">

                    <div class="absolute top-3 left-3 bg-darkBg/80 px-2.5 py-1 rounded-lg text-xs font-bold text-amber-400 border border-slate-700">
                        <i class="fa-solid fa-star"></i> ${score}
                    </div>
                </div>

                <div class="p-4 flex flex-col flex-grow">
                    <div class="text-xs text-primaryNeon font-semibold mb-1">
                        AnimeDoc
                    </div>
                    <h3 class="font-bold text-slate-900 dark:text-slate-100 line-clamp-2">
                        ${title}
                    </h3>
                    <span class="text-xs text-slate-500 mt-2">
                        Detail Anime
                    </span>
                </div>
            `;

            grid.appendChild(card);
        });

    } catch (error) {
        console.error("API Anime Error:", error);

        grid.innerHTML = `
            <div class="col-span-full text-center py-10 text-red-400">
                <i class="fa-solid fa-triangle-exclamation text-2xl mb-3"></i>
                <p>Gagal memuat anime otomatis.</p>
                <p class="text-xs text-slate-400 mt-2">
                    ${escapeHTML(error.message)}
                </p>
                <button onclick="location.reload()"
                    class="mt-4 px-5 py-2 bg-primaryNeon text-white rounded-lg">
                    Coba Lagi
                </button>
            </div>
        `;
    }
});


<?php include 'footer.php'; ?>

</body>
</html>