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

// 2. Ambil Khusus Anime Completed / Tamat
$completedList = [];
$tblAnime      = mysqli_query($conn, "SHOW TABLES LIKE 'anime_list'");
if ($tblAnime && mysqli_num_rows($tblAnime) > 0) {
    $qCompleted = mysqli_query($conn, "
        SELECT * FROM anime_list 
        WHERE LOWER(status) LIKE '%complet%' 
           OR LOWER(status) LIKE '%tamat%' 
           OR LOWER(status) LIKE '%finished%' 
        ORDER BY id DESC
    ");
    if ($qCompleted) {
        while ($row = mysqli_fetch_assoc($qCompleted)) {
            $r = 0;
            if (isset($row['score']) && is_numeric($row['score']) && (float)$row['score'] > 0) {
                $r = (float)$row['score'];
            } elseif (isset($row['rating']) && is_numeric($row['rating']) && (float)$row['rating'] > 0) {
                $r = (float)$row['rating'];
            }

            $prev = (isset($row['prev_rating']) && $row['prev_rating'] !== null && is_numeric($row['prev_rating']))
                    ? (float)$row['prev_rating']
                    : $r;

            $row['rating']       = $r > 0 ? number_format($r, 1, '.', '') : 'N/A';
            $row['rating_trend'] = ($r > $prev) ? 'up' : (($r < $prev) ? 'down' : 'same');
            $completedList[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Anime Completed - PicterAnime</title>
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
                <a href="index.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-house"></i> Beranda
                </a>
                <a href="ongoing.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-bolt"></i> Ongoing
                </a>
                <a href="completed.php" class="text-primaryNeon flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-check"></i> Completed
                </a>
                <a href="genre.php" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-layer-group"></i> Genre
                </a>
            </nav>

            <!-- Search Bar + Theme Toggle + Profil -->
            <div class="flex items-center gap-2.5 sm:gap-3">
                <div class="relative hidden sm:block w-48 lg:w-64">
                    <input type="text" id="liveSearchInput" placeholder="Cari judul anime..." autocomplete="off"
                        class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-full py-2 pl-9 pr-4 text-xs text-slate-900 dark:text-slate-200 focus:outline-none focus:border-primaryNeon transition-all">
                    <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <div id="liveSearchResults" class="hidden absolute left-0 right-0 mt-2 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl overflow-hidden z-50 max-h-80 overflow-y-auto"></div>
                </div>

                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all flex-shrink-0" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>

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

                        <div id="profileDropdown" class="hidden absolute right-0 mt-3 w-72 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl p-4 z-50">
                            <div class="flex items-center gap-3 pb-3.5 border-b border-slate-200 dark:border-slate-800">
                                <?= renderAvatarWithFrame($navUser['avatar'] ?? '', $navUser['username'], $navBorder, 'md', $navRank['gradient']); ?>
                                <div class="overflow-hidden flex-1">
                                    <p class="text-sm font-extrabold text-slate-900 dark:text-white truncate"><?= htmlspecialchars($navUser['username']); ?></p>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 mt-1 rounded-full text-[10px] font-black text-white bg-gradient-to-r <?= $navRank['gradient']; ?>">
                                        <i class="fa-solid <?= $navRank['icon']; ?> text-[9px]"></i> Rank <?= htmlspecialchars($navRank['rank']); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="flex flex-col gap-1 text-xs font-semibold mt-3">
                                <a href="profile.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-slate-700 dark:text-slate-200 hover:bg-primaryNeon/10 hover:text-primaryNeon transition-all">
                                    <i class="fa-solid fa-circle-dot w-4 text-primaryNeon"></i> Profil & Ganti Border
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
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex-grow w-full space-y-8">
        
        <!-- Header Halaman Completed -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200 dark:border-slate-800">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-2xl bg-primaryNeon/15 text-primaryNeon flex items-center justify-center text-lg">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Anime Completed</h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Koleksi anime yang sudah tamat dan siap ditonton maraton.</p>
                </div>
            </div>
            <span class="self-start sm:self-auto px-3.5 py-1.5 rounded-xl bg-primaryNeon/15 text-primaryNeon border border-primaryNeon/30 text-xs font-extrabold">
                <?= count($completedList); ?> Anime Tamat
            </span>
        </div>

        <!-- Grid Anime Completed -->
        <?php if (!empty($completedList)): ?>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                <?php foreach ($completedList as $anime): 
                    $aid    = intval($anime['id']);
                    $imgUrl = $anime['image_url'] ?? $anime['poster'] ?? $anime['cover'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=No+Image';
                    $rVal   = $anime['rating'];
                    $rTrend = $anime['rating_trend'] ?? 'same';
                ?>
                    <a href="detail.php?id=<?= $aid; ?>" class="group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-primaryNeon rounded-2xl overflow-hidden shadow-md hover:shadow-xl hover:shadow-primaryNeon/10 hover:-translate-y-1 transition-all duration-300 flex flex-col">
                        <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                            <!-- Rating Pojok Kiri Atas -->
                            <div class="absolute top-2.5 left-2.5 z-20 flex items-center gap-1 px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md border border-white/15 shadow-lg">
                                <i class="fa-solid fa-star text-amber-400 text-[10px]"></i>
                                <span class="text-[11px] font-black text-white tracking-tight"><?= htmlspecialchars($rVal); ?></span>
                                <?php if ($rTrend === 'up'): ?>
                                    <i class="fa-solid fa-caret-up text-emerald-400 text-[10px]"></i>
                                <?php elseif ($rTrend === 'down'): ?>
                                    <i class="fa-solid fa-caret-down text-rose-400 text-[10px]"></i>
                                <?php endif; ?>
                            </div>

                            <!-- Badge Status Completed -->
                            <span class="absolute top-2.5 right-2.5 z-10 px-2 py-0.5 rounded-lg bg-primaryNeon/90 text-white text-[10px] font-bold">
                                <?= htmlspecialchars($anime['status'] ?: 'Completed'); ?>
                            </span>

                            <img src="<?= htmlspecialchars($imgUrl); ?>" alt="<?= htmlspecialchars($anime['title'] ?? ''); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">

                            <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                <div class="w-12 h-12 rounded-full bg-primaryNeon text-white flex items-center justify-center shadow-lg shadow-primaryNeon/50">
                                    <i class="fa-solid fa-play ml-0.5"></i>
                                </div>
                            </div>
                        </div>

                        <div class="p-3.5 flex-grow flex flex-col justify-between">
                            <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white line-clamp-2 group-hover:text-primaryNeon transition-colors">
                                <?= htmlspecialchars($anime['title'] ?? 'Tanpa Judul'); ?>
                            </h3>
                            <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400">
                                <span><?= htmlspecialchars($anime['type'] ?? 'TV'); ?></span>
                                <span class="text-primaryNeon font-bold">+25 EXP</span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="p-12 text-center bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl">
                <i class="fa-solid fa-box-open text-4xl text-slate-400 mb-3"></i>
                <p class="text-sm font-bold text-slate-700 dark:text-slate-300">Belum ada anime dengan status Completed.</p>
            </div>
        <?php endif; ?>

    </main>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

    <script>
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

        const searchInput = document.getElementById('liveSearchInput');
        const searchResults = document.getElementById('liveSearchResults');
        if (searchInput && searchResults) {
            let searchTimeout = null;
            searchInput.addEventListener('input', () => {
                clearTimeout(searchTimeout);
                const keyword = searchInput.value.trim();
                if (keyword.length < 2) {
                    searchResults.classList.add('hidden');
                    return;
                }
                searchTimeout = setTimeout(() => {
                    fetch('search_ajax.php?q=' + encodeURIComponent(keyword))
                        .then(res => res.text())
                        .then(html => {
                            searchResults.innerHTML = html;
                            searchResults.classList.remove('hidden');
                        });
                }, 250);
            });
        }

        const themeToggleBtn = document.getElementById('themeToggleBtn');
        const themeIcon = document.getElementById('themeIcon');
        const htmlEl = document.documentElement;
        function updateThemeIcon() {
            themeIcon.className = htmlEl.classList.contains('dark') ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
        }
        updateThemeIcon();
        themeToggleBtn.addEventListener('click', () => {
            htmlEl.classList.toggle('dark');
            localStorage.setItem('theme', htmlEl.classList.contains('dark') ? 'dark' : 'light');
            updateThemeIcon();
        });
    </script>
</body>
</html>