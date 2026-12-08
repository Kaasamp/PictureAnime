<?php
session_start();
require_once 'funtion.php';
ensureBorderSchema($conn);

// 1. Cek Data User Login, Rank, & Border Aktif
$navUser   = null;
$navRank   = null;
$navBorder = null;

$sess_id   = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$sess_user = $_SESSION['username'] ?? $_SESSION['user'] ?? null;

if (!empty($sess_id)) {
    $qNav = mysqli_query($conn, "SELECT * FROM users WHERE id = '" . intval($sess_id) . "' LIMIT 1");
    if ($qNav && mysqli_num_rows($qNav) > 0) {
        $navUser = mysqli_fetch_assoc($qNav);
    }
} elseif (!empty($sess_user)) {
    $safeUser = mysqli_real_escape_string($conn, $sess_user);
    $qNav = mysqli_query($conn, "SELECT * FROM users WHERE username = '$safeUser' LIMIT 1");
    if ($qNav && mysqli_num_rows($qNav) > 0) {
        $navUser = mysqli_fetch_assoc($qNav);
        $_SESSION['user_id'] = $navUser['id'];
    }
}

if ($navUser) {
    $navRank   = getUserRankData((int)($navUser['xp'] ?? 0));
    $navBorder = getActiveBorderData($conn, $navUser);
}

// 2. Ambil Daftar Anime langsung dari API (api-anime.php)
$animeList = getAllAnime();
if (empty($animeList)) {
    $tblAnime = mysqli_query($conn, "SHOW TABLES LIKE 'anime_list'");
    if ($tblAnime && mysqli_num_rows($tblAnime) > 0) {
        $qAnime = mysqli_query($conn, "SELECT * FROM anime_list ORDER BY id DESC");
        if ($qAnime) {
            while ($row = mysqli_fetch_assoc($qAnime)) {
                $r    = isset($row['rating']) && is_numeric($row['rating']) ? (float)$row['rating'] : 8.00;
                $prev = (isset($row['prev_rating']) && $row['prev_rating'] !== null) ? (float)$row['prev_rating'] : $r;
                $row['rating']       = number_format($r, 2, '.', '');
                $row['prev_rating']  = number_format($prev, 2, '.', '');
                $row['rating_trend'] = ($r > $prev) ? 'up' : (($r < $prev) ? 'down' : 'same');
                $animeList[] = $row;
            }
        }
    }
}

// 3. Ambil Daftar Genre
$genres = [];
$tblGenre = mysqli_query($conn, "SHOW TABLES LIKE 'genres'");
if ($tblGenre && mysqli_num_rows($tblGenre) > 0) {
    $genres = getAllGenres();
}

// 4. Ambil Riwayat Tontonan User
$watchHistory = [];
if ($navUser) {
    $tblHistory = mysqli_query($conn, "SHOW TABLES LIKE 'watch_history'");
    if ($tblHistory && mysqli_num_rows($tblHistory) > 0) {
        $watchHistory = getWatchHistory($conn, $navUser['id'], 4);
    }
}

// Anime Unggulan untuk Hero Banner
$featuredAnime = $animeList[0] ?? null;
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PicterAnime - Streaming Anime Sub Indo</title>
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
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        @keyframes pulsePop {
            0% { transform: scale(1); }
            50% { transform: scale(1.14); }
            100% { transform: scale(1); }
        }
        .rating-pop { animation: pulsePop 0.35s ease-out; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300">

    <!-- ==================== NAVBAR ==================== -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-4">
            
            <!-- Brand Logo -->
            <a href="index.php" class="flex items-center gap-3 flex-shrink-0">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-primaryNeon to-accentNeon flex items-center justify-center shadow-lg shadow-primaryNeon/30">
                    <i class="fa-solid fa-play text-white text-lg"></i>
                </div>
                <span class="text-xl sm:text-2xl font-extrabold tracking-wider bg-gradient-to-r from-slate-900 via-slate-700 to-primaryNeon dark:from-white dark:via-slate-200 dark:to-primaryNeon bg-clip-text text-transparent">
                    Picter<span class="text-accentNeon">Anime</span>
                </span>
            </a>

            <!-- Menu Navigasi Desktop -->
            <nav class="hidden md:flex items-center gap-6 text-xs font-bold text-slate-600 dark:text-slate-300">
                <a href="index.php" class="text-primaryNeon flex items-center gap-1.5">
                    <i class="fa-solid fa-house"></i> Beranda
                </a>
                <a href="#daftar-anime" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-fire"></i> Terbaru
                </a>
                <a href="genre.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-layer-group"></i> Genre
                </a>
            </nav>

            <!-- Search Bar + Theme Toggle + Profil Border -->
            <div class="flex items-center gap-2.5 sm:gap-3">
                
                <!-- Live Search Input -->
                <div class="relative hidden sm:block w-48 lg:w-64">
                    <input type="text" id="liveSearchInput" placeholder="Cari judul anime..." autocomplete="off"
                        class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-full py-2 pl-9 pr-4 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-primaryNeon transition-all">
                    <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    
                    <div id="liveSearchResults" class="hidden absolute left-0 right-0 mt-2 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl overflow-hidden z-50 max-h-80 overflow-y-auto"></div>
                </div>

                <!-- Tombol Dark / Light Mode -->
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all flex-shrink-0" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>

                <!-- Profil User + Border Dinamis -->
                <?php if ($navUser && $navBorder): ?>
                    <div class="relative" id="profileMenuWrapper">
                        <button id="profileBtn" type="button" class="flex items-center gap-2.5 pl-1.5 pr-3 py-1 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 hover:border-primaryNeon transition-all">
                            <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'sm', $navRank['gradient']); ?>
                            
                            <div class="hidden sm:flex flex-col text-left">
                                <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100 max-w-[95px] truncate leading-tight">
                                    <?= htmlspecialchars($navUser['username']); ?>
                                </span>
                                <span class="text-[9px] font-bold bg-gradient-to-r <?= $navRank['gradient']; ?> bg-clip-text text-transparent leading-tight">
                                    Rank <?= htmlspecialchars($navRank['rank']); ?>
                                </span>
                            </div>
                            <i class="fa-solid fa-chevron-down text-[10px] text-slate-400"></i>
                        </button>

                        <!-- Popup Dropdown Profil -->
                        <div id="profileDropdown" class="hidden absolute right-0 mt-3 w-72 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl p-4 z-50">
                            <div class="flex items-center gap-3 pb-3.5 border-b border-slate-200 dark:border-slate-800">
                                <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'md', $navRank['gradient']); ?>
                                
                                <div class="overflow-hidden flex-1">
                                    <p class="text-sm font-extrabold text-slate-900 dark:text-white truncate">
                                        <?= htmlspecialchars($navUser['username']); ?>
                                    </p>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black text-white bg-gradient-to-r <?= $navRank['gradient']; ?>">
                                            <i class="fa-solid <?= $navRank['icon']; ?> text-[9px]"></i> Rank <?= htmlspecialchars($navRank['rank']); ?>
                                        </span>
                                        <span class="text-[10px] font-semibold text-primaryNeon truncate">
                                            <?= htmlspecialchars($navBorder['name']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Mini Progress XP -->
                            <div class="my-3 p-2.5 rounded-xl bg-slate-100 dark:bg-slate-900/80 border border-slate-200/70 dark:border-slate-800">
                                <div class="flex justify-between text-[10px] font-bold mb-1">
                                    <span class="text-slate-500 dark:text-slate-400"><?= htmlspecialchars($navRank['title']); ?></span>
                                    <span class="text-primaryNeon"><?= number_format($navRank['current_xp']); ?> XP</span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-200 dark:bg-slate-950 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full bg-gradient-to-r <?= $navRank['gradient']; ?>" style="width: <?= $navRank['percent']; ?>%;"></div>
                                </div>
                            </div>

                            <!-- Menu Link -->
                            <div class="flex flex-col gap-1 text-xs font-semibold">
                                <a href="profile.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-slate-700 dark:text-slate-200 hover:bg-primaryNeon/10 hover:text-primaryNeon transition-all">
                                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-circle-dot w-4 text-primaryNeon"></i> Profil & Ganti Border</span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-primaryNeon/15 text-primaryNeon">Edit</span>
                                </a>

                                <?php if (strtolower($navUser['role'] ?? '') === 'admin'): ?>
                                    <a href="admin/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-amber-500 hover:bg-amber-500/10 transition-all">
                                        <i class="fa-solid fa-shield-halved w-4"></i> Dashboard Admin
                                    </a>
                                <?php endif; ?>

                                <a href="logout.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-red-500 hover:bg-red-500/10 transition-all">
                                    <i class="fa-solid fa-right-from-bracket w-4"></i> Keluar Akun
                                </a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white text-xs font-bold shadow-lg shadow-primaryNeon/25 transition-all flex items-center gap-2">
                        <i class="fa-solid fa-right-to-bracket"></i> Masuk
                    </a>
                <?php endif; ?>

            </div>
        </div>
    </header>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex-grow w-full space-y-10">

        <!-- HERO BANNER (SPLIT POSTER UTUH + RATING POJOK KIRI ATAS) -->
        <?php if ($featuredAnime): 
            $heroId     = intval($featuredAnime['id']);
            $heroImg    = $featuredAnime['image_url'] ?? $featuredAnime['poster'] ?? $featuredAnime['cover'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime';
            $heroRating = number_format((float)($featuredAnime['rating'] ?? 8.00), 2, '.', '');
            $heroTrend  = $featuredAnime['rating_trend'] ?? 'same';
        ?>
        <section class="relative rounded-3xl overflow-hidden border border-slate-200 dark:border-slate-800 shadow-2xl bg-slate-900">
            <img src="<?= htmlspecialchars($heroImg); ?>" alt="" aria-hidden="true" class="absolute inset-0 w-full h-full object-cover opacity-35 scale-110 blur-2xl pointer-events-none">
            <div class="absolute inset-0 bg-gradient-to-r from-darkBg/95 via-darkBg/80 to-darkBg/60"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-darkBg via-transparent to-darkBg/40"></div>

            <div class="relative z-10 p-6 sm:p-10 flex flex-col-reverse md:flex-row items-center justify-between gap-6 md:gap-10">
                
                <!-- Info Anime (Kiri) -->
                <div class="flex-1 text-center md:text-left">
                    <div class="inline-flex items-center gap-2 mb-3 flex-wrap justify-center md:justify-start">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider bg-primaryNeon/20 text-primaryNeon border border-primaryNeon/40">
                            <i class="fa-solid fa-sparkles"></i> Rekomendasi Utama
                        </span>
                    </div>

                    <h1 class="text-2xl sm:text-4xl font-black text-white leading-tight">
                        <?= htmlspecialchars($featuredAnime['title'] ?? 'Judul Anime'); ?>
                    </h1>

                    <p class="text-xs sm:text-sm text-slate-300 mt-3 line-clamp-3 leading-relaxed max-w-2xl mx-auto md:mx-0">
                        <?= htmlspecialchars(limitText($featuredAnime['synopsis'] ?? $featuredAnime['description'] ?? 'Nikmati streaming anime subtitle Indonesia kualitas HD hanya di PicterAnime.', 200)); ?>
                    </p>

                    <div class="mt-6 flex flex-wrap items-center justify-center md:justify-start gap-3">
                        <a href="detail.php?id=<?= $heroId; ?>" class="px-6 py-3 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white text-xs font-extrabold shadow-lg shadow-primaryNeon/30 flex items-center gap-2 transition-all">
                            <i class="fa-solid fa-play"></i> Tonton Sekarang
                        </a>
                        <?php if (!empty($featuredAnime['status'])): ?>
                            <span class="px-4 py-3 rounded-xl bg-white/10 backdrop-blur-md text-white text-xs font-bold border border-white/15">
                                <?= htmlspecialchars($featuredAnime['status']); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Poster Utuh + Rating Naik-Turun di Pojok Kiri Atas -->
                <div class="relative w-44 sm:w-52 md:w-56 aspect-[3/4] rounded-2xl overflow-hidden border-2 border-white/15 shadow-2xl flex-shrink-0 bg-slate-950 group">
                    <!-- Badge Rating Naik-Turun Pojok Kiri Atas -->
                    <div data-rating-badge="<?= $heroId; ?>" class="absolute top-2.5 left-2.5 z-20 flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 shadow-lg">
                        <i class="fa-solid fa-star text-amber-400 text-[10px]"></i>
                        <span class="rating-value text-[11px] font-black text-white tracking-tight"><?= $heroRating; ?></span>
                        
                        <!-- Ikon Tren Naik / Turun -->
                        <span class="rating-trend-icon text-[10px] font-black <?= $heroTrend === 'up' ? 'text-emerald-400' : ($heroTrend === 'down' ? 'text-rose-400' : 'text-slate-400'); ?>">
                            <?php if ($heroTrend === 'up'): ?>
                                <i class="fa-solid fa-caret-up"></i>
                            <?php elseif ($heroTrend === 'down'): ?>
                                <i class="fa-solid fa-caret-down"></i>
                            <?php else: ?>
                                <i class="fa-solid fa-minus text-[8px]"></i>
                            <?php endif; ?>
                        </span>

                        <!-- Kontrol Naik / Turun API -->
                        <div class="flex flex-col leading-none ml-0.5 pl-1.5 border-l border-white/15">
                            <button type="button" onclick="rateAnime(<?= $heroId; ?>, 'up')" title="Naikkan Rating" class="text-[9px] text-slate-300 hover:text-emerald-400 transition-colors leading-none py-0.5">
                                <i class="fa-solid fa-chevron-up"></i>
                            </button>
                            <button type="button" onclick="rateAnime(<?= $heroId; ?>, 'down')" title="Turunkan Rating" class="text-[9px] text-slate-300 hover:text-rose-400 transition-colors leading-none py-0.5">
                                <i class="fa-solid fa-chevron-down"></i>
                            </button>
                        </div>
                    </div>

                    <a href="detail.php?id=<?= $heroId; ?>" class="block w-full h-full">
                        <img src="<?= htmlspecialchars($heroImg); ?>" alt="<?= htmlspecialchars($featuredAnime['title'] ?? 'Featured'); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    </a>
                </div>

            </div>
        </section>
        <?php endif; ?>

        <!-- LANJUTKAN MENONTON -->
        <?php if (!empty($watchHistory)): ?>
        <section>
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-accentNeon/15 text-accentNeon flex items-center justify-center">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </span>
                    Lanjutkan Menonton
                </h2>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <?php foreach ($watchHistory as $hist): ?>
                    <a href="detail.php?id=<?= intval($hist['anime_id']); ?>" class="group flex items-center gap-3.5 p-3 rounded-2xl bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon transition-all shadow-sm">
                        <img src="<?= htmlspecialchars($hist['image_url'] ?? ''); ?>" alt="" class="w-16 h-20 rounded-xl object-cover flex-shrink-0 bg-slate-800">
                        <div class="overflow-hidden">
                            <h3 class="text-xs font-extrabold text-slate-900 dark:text-white truncate group-hover:text-primaryNeon transition-colors">
                                <?= htmlspecialchars($hist['title']); ?>
                            </h3>
                            <p class="text-[11px] font-semibold text-primaryNeon mt-1">
                                Episode <?= htmlspecialchars($hist['episode'] ?? '1'); ?>
                            </p>
                            <p class="text-[10px] text-slate-400 mt-1">
                                <?= !empty($hist['updated_at']) ? timeAgo($hist['updated_at']) : 'Baru saja'; ?>
                            </p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- FILTER GENRE -->
        <?php if (!empty($genres)): ?>
        <section>
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1">
                <a href="index.php" class="px-4 py-2 rounded-full bg-primaryNeon text-white text-xs font-bold flex-shrink-0 shadow-md shadow-primaryNeon/25">
                    Semua Anime
                </a>
                <?php foreach ($genres as $g): ?>
                    <a href="genre.php?id=<?= intval($g['id']); ?>" class="px-4 py-2 rounded-full bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon text-slate-700 dark:text-slate-300 hover:text-primaryNeon text-xs font-bold flex-shrink-0 transition-all">
                        <?= htmlspecialchars($g['nama_genre']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- DAFTAR ANIME TERBARU -->
        <section id="daftar-anime">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-primaryNeon/15 text-primaryNeon flex items-center justify-center">
                            <i class="fa-solid fa-film"></i>
                        </span>
                        Daftar Anime Terbaru
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Rating di pojok kiri atas tersinkron otomatis dengan API & dapat dinaik-turunkan.</p>
                </div>
            </div>

            <?php if (!empty($animeList)): ?>
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                    <?php foreach ($animeList as $anime): 
                        $aid     = intval($anime['id']);
                        $imgUrl  = $anime['image_url'] ?? $anime['poster'] ?? $anime['cover'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=No+Image';
                        $rVal    = number_format((float)($anime['rating'] ?? 8.00), 2, '.', '');
                        $rTrend  = $anime['rating_trend'] ?? 'same';
                    ?>
                        <div class="group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon rounded-2xl overflow-hidden shadow-md hover:shadow-xl hover:shadow-primaryNeon/10 hover:-translate-y-1 transition-all duration-300 flex flex-col">
                            
                            <!-- Poster Wrapper -->
                            <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                
                                <!-- RATING NAIK-TURUN DI POJOK KIRI ATAS (TERHUBUNG API) -->
                                <div data-rating-badge="<?= $aid; ?>" class="absolute top-2.5 left-2.5 z-20 flex items-center gap-1.5 px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 shadow-lg">
                                    <i class="fa-solid fa-star text-amber-400 text-[10px]"></i>
                                    <span class="rating-value text-[11px] font-black text-white tracking-tight"><?= $rVal; ?></span>
                                    
                                    <!-- Ikon Indikator Naik (Hijau) / Turun (Merah) -->
                                    <span class="rating-trend-icon text-[10px] font-black <?= $rTrend === 'up' ? 'text-emerald-400' : ($rTrend === 'down' ? 'text-rose-400' : 'text-slate-400'); ?>">
                                        <?php if ($rTrend === 'up'): ?>
                                            <i class="fa-solid fa-caret-up"></i>
                                        <?php elseif ($rTrend === 'down'): ?>
                                            <i class="fa-solid fa-caret-down"></i>
                                        <?php else: ?>
                                            <i class="fa-solid fa-minus text-[8px]"></i>
                                        <?php endif; ?>
                                    </span>

                                    <!-- Tombol Naik & Turun Rating -->
                                    <div class="flex flex-col leading-none ml-0.5 pl-1.5 border-l border-white/15">
                                        <button type="button" onclick="rateAnime(<?= $aid; ?>, 'up')" title="Naikkan Rating (+0.10)" class="text-[9px] text-slate-300 hover:text-emerald-400 transition-colors leading-none py-0.5 cursor-pointer">
                                            <i class="fa-solid fa-chevron-up"></i>
                                        </button>
                                        <button type="button" onclick="rateAnime(<?= $aid; ?>, 'down')" title="Turunkan Rating (-0.10)" class="text-[9px] text-slate-300 hover:text-rose-400 transition-colors leading-none py-0.5 cursor-pointer">
                                            <i class="fa-solid fa-chevron-down"></i>
                                        </button>
                                    </div>
                                </div>

                                <?php if (!empty($anime['status'])): ?>
                                    <span class="absolute top-2.5 right-2.5 z-10 px-2 py-0.5 rounded-lg bg-primaryNeon/90 text-white text-[10px] font-bold pointer-events-none">
                                        <?= htmlspecialchars($anime['status']); ?>
                                    </span>
                                <?php endif; ?>

                                <a href="detail.php?id=<?= $aid; ?>" class="block w-full h-full">
                                    <img src="<?= htmlspecialchars($imgUrl); ?>" alt="<?= htmlspecialchars($anime['title'] ?? ''); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">

                                    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                        <div class="w-12 h-12 rounded-full bg-primaryNeon text-white flex items-center justify-center shadow-lg shadow-primaryNeon/50">
                                            <i class="fa-solid fa-play ml-0.5"></i>
                                        </div>
                                    </div>
                                </a>
                            </div>

                            <!-- Info Judul & EXP -->
                            <a href="detail.php?id=<?= $aid; ?>" class="p-3.5 flex-grow flex flex-col justify-between">
                                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-primaryNeon transition-colors">
                                    <?= htmlspecialchars($anime['title'] ?? 'Tanpa Judul'); ?>
                                </h3>
                                <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                    <span><?= htmlspecialchars($anime['type'] ?? 'TV'); ?></span>
                                    <span class="text-primaryNeon font-bold">+25 EXP</span>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="p-12 text-center bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl">
                    <i class="fa-solid fa-ghost text-4xl text-slate-400 mb-3"></i>
                    <p class="text-sm font-bold text-slate-700 dark:text-slate-300">Belum ada data anime yang tersedia.</p>
                    <p class="text-xs text-slate-500 mt-1">Silakan tambahkan anime melalui halaman Admin.</p>
                </div>
            <?php endif; ?>
        </section>

    </main>

    <!-- Footer -->
    <?php if (file_exists('footer.php')): ?>
        <?php include 'footer.php'; ?>
    <?php endif; ?>

    <script>
        // ========================================================
        // 1. SISTEM RATING NAIK-TURUN TERHUBUNG KE api-anime.php
        // ========================================================
        function applyRatingUI(animeId, rating, trend) {
            const badges = document.querySelectorAll(`[data-rating-badge="${animeId}"]`);
            badges.forEach(badge => {
                const valEl   = badge.querySelector('.rating-value');
                const trendEl = badge.querySelector('.rating-trend-icon');

                if (valEl && valEl.textContent !== rating) {
                    valEl.textContent = rating;
                    badge.classList.remove('rating-pop');
                    void badge.offsetWidth; // trigger reflow animasi
                    badge.classList.add('rating-pop');
                }

                if (trendEl) {
                    trendEl.className = 'rating-trend-icon text-[10px] font-black';
                    if (trend === 'up') {
                        trendEl.classList.add('text-emerald-400');
                        trendEl.innerHTML = '<i class="fa-solid fa-caret-up"></i>';
                    } else if (trend === 'down') {
                        trendEl.classList.add('text-rose-400');
                        trendEl.innerHTML = '<i class="fa-solid fa-caret-down"></i>';
                    } else {
                        trendEl.classList.add('text-slate-400');
                        trendEl.innerHTML = '<i class="fa-solid fa-minus text-[8px]"></i>';
                    }
                }
            });
        }

        function rateAnime(animeId, direction) {
            const formData = new FormData();
            formData.append('action', 'rate');
            formData.append('anime_id', animeId);
            formData.append('direction', direction);

            fetch('api-anime.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(res => {
                if (res.status === 'success' && res.data) {
                    applyRatingUI(animeId, res.data.rating, res.data.rating_trend);
                }
            })
            .catch(err => console.error('Gagal update rating API:', err));
        }

        // Auto-sync rating setiap 10 detik dari api-anime.php
        setInterval(() => {
            fetch('api-anime.php')
                .then(res => res.json())
                .then(res => {
                    if (res.status === 'success' && Array.isArray(res.data)) {
                        res.data.forEach(item => {
                            applyRatingUI(item.id, item.rating, item.rating_trend);
                        });
                    }
                })
                .catch(() => {});
        }, 10000);

        // ========================================================
        // 2. TOGGLE POPUP DROPDOWN PROFIL
        // ========================================================
        const profileBtn = document.getElementById('profileBtn');
        const profileDropdown = document.getElementById('profileDropdown');
        const profileMenuWrapper = document.getElementById('profileMenuWrapper');

        if (profileBtn && profileDropdown) {
            profileBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                profileDropdown.classList.toggle('hidden');
            });

            document.addEventListener('click', (e) => {
                if (profileMenuWrapper && !profileMenuWrapper.contains(e.target)) {
                    profileDropdown.classList.add('hidden');
                }
            });
        }

        // ========================================================
        // 3. LIVE SEARCH AJAX
        // ========================================================
        const searchInput = document.getElementById('liveSearchInput');
        const searchResults = document.getElementById('liveSearchResults');

        if (searchInput && searchResults) {
            let searchTimeout = null;
            searchInput.addEventListener('input', () => {
                clearTimeout(searchTimeout);
                const keyword = searchInput.value.trim();

                if (keyword.length < 2) {
                    searchResults.classList.add('hidden');
                    searchResults.innerHTML = '';
                    return;
                }

                searchTimeout = setTimeout(() => {
                    fetch('search_ajax.php?q=' + encodeURIComponent(keyword))
                        .then(res => res.text())
                        .then(html => {
                            searchResults.innerHTML = html;
                            searchResults.classList.remove('hidden');
                        })
                        .catch(() => {
                            searchResults.classList.add('hidden');
                        });
                }, 250);
            });

            document.addEventListener('click', (e) => {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                    searchResults.classList.add('hidden');
                }
            });
        }

        // ========================================================
        // 4. TOGGLE DARK / LIGHT MODE
        // ========================================================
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