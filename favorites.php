<?php
require_once __DIR__ . '/session_config.php';
require_once 'funtion.php';

if (!isset($conn) || !$conn) {
    $conn = mysqli_connect("localhost", "root", "", "db_picteranime");
    if (!$conn) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }
}

$user_id = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
if ($user_id <= 0) {
    header("Location: login.php");
    exit;
}

$favList = [];
$stmt = $conn->prepare("SELECT * FROM favorites WHERE user_id = ? ORDER BY created_at DESC");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $favList[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Anime Favorit Saya - Picter Anime</title>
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
                        surfaceHigh: '#1b2640',
                        primaryNeon: '#8b5cf6',
                        accentNeon: '#ec4899',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        html {
            scroll-behavior: smooth;
            -webkit-tap-highlight-color: transparent;
        }
        body {
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
            touch-action: manipulation;
            user-select: none;
            -webkit-user-select: none;
            padding-bottom: calc(5rem + env(safe-area-inset-bottom, 0px));
        }
        input, textarea {
            user-select: text;
            -webkit-user-select: text;
        }
        @media (min-width: 768px) {
            body {
                padding-bottom: 0;
                user-select: auto;
                -webkit-user-select: auto;
            }
        }

        /* Android press & elevation feel */
        .android-card {
            transition: transform 0.16s cubic-bezier(0.2, 0, 0, 1), opacity 0.2s ease, border-color 0.2s ease;
        }
        .android-card:active {
            transform: scale(0.96);
        }
        .android-btn:active {
            transform: scale(0.94);
        }

        /* Active pill indicator ala Android bottom nav */
        .nav-pill {
            transition: background-color 0.2s ease, color 0.2s ease, transform 0.15s ease;
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen transition-colors duration-300">

    <!-- ==================== ANDROID TOP APP BAR ==================== -->
    <header class="sticky top-0 z-40 bg-white/95 dark:bg-darkBg/95 backdrop-blur-xl border-b border-slate-200/80 dark:border-slate-800/80">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 h-14 sm:h-20 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0">
                <a href="index.php" aria-label="Kembali ke Beranda"
                   class="android-btn w-9 h-9 sm:w-10 sm:h-10 rounded-full flex items-center justify-center text-slate-700 dark:text-slate-200 hover:bg-slate-200/70 dark:hover:bg-slate-800 transition-colors flex-shrink-0">
                    <i class="fa-solid fa-arrow-left text-base sm:text-lg"></i>
                </a>
                <a href="index.php" class="hidden sm:flex items-center gap-2 flex-shrink-0">
                    <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-14 w-auto object-contain">
                </a>
                <div class="sm:hidden min-w-0">
                    <h1 class="text-base font-extrabold tracking-tight truncate flex items-center gap-1.5">
                        <i class="fa-solid fa-heart text-accentNeon text-sm"></i>
                        <span>Favorit Saya</span>
                    </h1>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <span class="sm:hidden px-2.5 py-1 rounded-full text-[11px] font-bold bg-primaryNeon/15 text-primaryNeon">
                    <span id="favBadgeCount"><?= count($favList); ?></span>
                </span>
                <?php if (!empty($favList)): ?>
                    <button type="button" id="toggleMobileSearch" aria-label="Cari Favorit"
                            class="android-btn sm:hidden w-9 h-9 rounded-full flex items-center justify-center text-slate-700 dark:text-slate-200 hover:bg-slate-200/70 dark:hover:bg-slate-800 transition-colors">
                        <i class="fa-solid fa-magnifying-glass text-sm"></i>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Collapsible Android Search Bar (Mobile) -->
        <?php if (!empty($favList)): ?>
            <div id="mobileSearchWrap" class="hidden sm:hidden px-3 pb-2.5">
                <div class="relative flex items-center">
                    <i class="fa-solid fa-magnifying-glass absolute left-3.5 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="text" id="favSearchMobile" placeholder="Cari anime di favorit..." autocomplete="off"
                           class="w-full bg-slate-100 dark:bg-surfaceHigh border border-slate-200 dark:border-slate-700/80 rounded-full py-2 pl-9 pr-9 text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:border-primaryNeon">
                    <button type="button" id="clearMobileSearch" aria-label="Hapus Pencarian"
                            class="hidden absolute right-2.5 w-6 h-6 rounded-full items-center justify-center text-slate-400 hover:text-slate-200">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>
            </div>
        <?php endif; ?>
    </header>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 pt-4 sm:pt-8 pb-6">
        <!-- Desktop / Tablet Header + Search -->
        <div class="hidden sm:flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-7">
            <div>
                <h1 class="text-2xl lg:text-3xl font-extrabold flex items-center gap-3">
                    <i class="fa-solid fa-heart text-accentNeon"></i> Anime Favorit Saya
                </h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                    Total <strong id="favTotalCount" class="text-slate-900 dark:text-white"><?= count($favList); ?></strong> anime tersimpan di daftar favoritmu
                </p>
            </div>

            <?php if (!empty($favList)): ?>
                <div class="relative w-full sm:w-72">
                    <input type="text" id="favSearchDesktop" placeholder="Cari di favoritmu..." autocomplete="off"
                           class="w-full bg-white dark:bg-cardBg border border-slate-300 dark:border-slate-700 rounded-full py-2.5 pl-10 pr-4 text-xs sm:text-sm text-slate-900 dark:text-slate-200 focus:outline-none focus:border-primaryNeon transition-colors">
                    <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                </div>
            <?php endif; ?>
        </div>

        <!-- Mobile Sub-summary strip -->
        <div class="flex sm:hidden items-center justify-between mb-3 px-1">
            <p class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                <strong id="favTotalCountMobile" class="text-slate-800 dark:text-slate-200"><?= count($favList); ?></strong> anime tersimpan
            </p>
            <span class="text-[11px] text-slate-400">Ketuk poster untuk detail</span>
        </div>

        <?php if (!empty($favList)): ?>
            <div id="favGrid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-2.5 sm:gap-5">
                <?php foreach ($favList as $fav):
                    $animeId = (string)$fav['anime_id'];
                    $detailUrl = ctype_digit($animeId)
                        ? 'detail.php?id=' . urlencode($animeId)
                        : 'detail.php?slug=' . urlencode($animeId);
                ?>
                    <article data-fav-title="<?= htmlspecialchars(strtolower((string)$fav['title'])); ?>"
                             class="android-card fav-card group relative bg-white dark:bg-cardBg border border-slate-200/90 dark:border-slate-800 hover:border-primaryNeon rounded-2xl overflow-hidden shadow-sm dark:shadow-lg flex flex-col">
                        <a href="<?= htmlspecialchars($detailUrl); ?>" class="block relative aspect-[3/4] overflow-hidden bg-slate-900">
                            <img src="<?= htmlspecialchars($fav['image_url']); ?>"
                                 alt="<?= htmlspecialchars($fav['title']); ?>"
                                 loading="lazy"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">

                            <!-- Rating Chip -->
                            <span class="absolute top-2 left-2 px-2 py-0.5 bg-black/75 backdrop-blur-md text-amber-400 text-[10px] sm:text-[11px] font-bold rounded-full flex items-center gap-1">
                                <i class="fa-solid fa-star text-[9px]"></i> <?= htmlspecialchars($fav['score'] ?: 'N/A'); ?>
                            </span>

                            <!-- Quick Remove Icon on Poster (Android action feel) -->
                            <button type="button"
                                    aria-label="Hapus <?= htmlspecialchars($fav['title'], ENT_QUOTES); ?>"
                                    onclick="event.preventDefault(); event.stopPropagation(); removeFavorite(this, '<?= htmlspecialchars($animeId, ENT_QUOTES); ?>', '<?= htmlspecialchars($fav['title'], ENT_QUOTES); ?>')"
                                    class="android-btn absolute top-2 right-2 w-8 h-8 rounded-full bg-black/65 hover:bg-rose-600 text-white/90 hover:text-white backdrop-blur-md flex items-center justify-center text-xs transition-colors">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </a>

                        <div class="p-2.5 sm:p-3.5 flex-grow flex flex-col justify-between gap-2">
                            <a href="<?= htmlspecialchars($detailUrl); ?>"
                               class="text-xs sm:text-sm font-bold leading-snug text-slate-900 dark:text-white group-hover:text-primaryNeon line-clamp-2 transition-colors">
                                <?= htmlspecialchars($fav['title']); ?>
                            </a>

                            <button type="button"
                                    onclick="removeFavorite(this, '<?= htmlspecialchars($animeId, ENT_QUOTES); ?>', '<?= htmlspecialchars($fav['title'], ENT_QUOTES); ?>')"
                                    class="android-btn hidden sm:flex w-full py-2 bg-rose-500/10 hover:bg-rose-500 text-rose-500 hover:text-white border border-rose-500/30 rounded-xl text-xs font-bold transition-colors items-center justify-center gap-1.5 cursor-pointer">
                                <i class="fa-solid fa-trash-can"></i> Hapus
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <!-- Empty Search Result -->
            <div id="favFilterEmpty" class="hidden text-center py-12 px-4 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl mt-4">
                <div class="w-12 h-12 rounded-full bg-slate-100 dark:bg-surfaceHigh mx-auto flex items-center justify-center mb-3">
                    <i class="fa-solid fa-magnifying-glass text-lg text-slate-400"></i>
                </div>
                <p class="text-xs sm:text-sm font-bold text-slate-700 dark:text-slate-300">Tidak ada anime favorit yang cocok.</p>
                <p class="text-[11px] text-slate-400 mt-1">Coba kata kunci lain.</p>
            </div>
        <?php else: ?>
            <!-- Empty Favorites State -->
            <div class="text-center py-14 sm:py-20 px-5 bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl shadow-sm dark:shadow-xl">
                <div class="w-16 h-16 rounded-2xl bg-accentNeon/10 text-accentNeon mx-auto flex items-center justify-center mb-4">
                    <i class="fa-regular fa-heart text-3xl"></i>
                </div>
                <h2 class="text-base sm:text-xl font-extrabold text-slate-800 dark:text-slate-100">Belum Ada Anime Favorit</h2>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1.5 mb-6 max-w-sm mx-auto">
                    Simpan anime kesukaanmu agar mudah diakses kapan saja dari perangkatmu.
                </p>
                <a href="index.php"
                   class="android-btn inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-primaryNeon to-accentNeon text-white text-xs sm:text-sm font-bold rounded-full shadow-lg shadow-primaryNeon/25">
                    <i class="fa-solid fa-compass"></i> Jelajahi Anime
                </a>
            </div>
        <?php endif; ?>
    </main>

    <!-- ==================== ANDROID SNACKBAR / TOAST ==================== -->
    <div id="androidSnackbar"
         class="fixed bottom-20 md:bottom-6 left-1/2 -translate-x-1/2 z-50 pointer-events-none opacity-0 translate-y-3 transition-all duration-200 px-4 py-2.5 rounded-full bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 text-xs font-semibold shadow-xl flex items-center gap-2 max-w-[90vw]">
        <i class="fa-solid fa-circle-check text-emerald-400 dark:text-emerald-600"></i>
        <span id="snackbarText">Dihapus dari favorit</span>
    </div>

    <!-- ==================== ANDROID MATERIAL BOTTOM NAVIGATION ==================== -->
    <nav aria-label="Navigasi Bawah Android"
         class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 dark:bg-cardBg/95 backdrop-blur-xl border-t border-slate-200/90 dark:border-slate-800/90"
         style="padding-bottom: env(safe-area-inset-bottom, 0px);">
        <div class="grid grid-cols-4 h-16 items-center px-1">
            <a href="index.php" class="flex flex-col items-center justify-center gap-1 text-slate-500 dark:text-slate-400">
                <span class="nav-pill w-12 h-7 rounded-full flex items-center justify-center">
                    <i class="fa-solid fa-house text-sm"></i>
                </span>
                <span class="text-[10px] font-semibold">Beranda</span>
            </a>

            <a href="ongoing.php" class="flex flex-col items-center justify-center gap-1 text-slate-500 dark:text-slate-400">
                <span class="nav-pill w-12 h-7 rounded-full flex items-center justify-center">
                    <i class="fa-solid fa-bolt text-sm"></i>
                </span>
                <span class="text-[10px] font-semibold">Ongoing</span>
            </a>

            <a href="completed.php" class="flex flex-col items-center justify-center gap-1 text-slate-500 dark:text-slate-400">
                <span class="nav-pill w-12 h-7 rounded-full flex items-center justify-center">
                    <i class="fa-solid fa-circle-check text-sm"></i>
                </span>
                <span class="text-[10px] font-semibold">Completed</span>
            </a>

            <a href="profile.php" aria-current="page" class="flex flex-col items-center justify-center gap-1 text-accentNeon">
                <span class="nav-pill w-12 h-7 rounded-full bg-accentNeon/15 flex items-center justify-center">
                    <i class="fa-solid fa-user text-sm"></i>
                </span>
                <span class="text-[10px] font-extrabold">Profil</span>
            </a>
        </div>
    </nav>

    <script>
        let snackbarTimer = null;
        function showSnackbar(message) {
            const bar = document.getElementById('androidSnackbar');
            const text = document.getElementById('snackbarText');
            if (!bar || !text) return;
            text.textContent = message;
            bar.classList.remove('opacity-0', 'translate-y-3');
            bar.classList.add('opacity-100', 'translate-y-0');
            clearTimeout(snackbarTimer);
            snackbarTimer = setTimeout(() => {
                bar.classList.remove('opacity-100', 'translate-y-0');
                bar.classList.add('opacity-0', 'translate-y-3');
            }, 2200);
        }

        function updateCounts(remaining) {
            ['favTotalCount', 'favTotalCountMobile', 'favBadgeCount'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.textContent = remaining;
            });
        }

        function removeFavorite(btn, animeId, title) {
            if (btn.disabled) return;
            btn.disabled = true;

            const formData = new FormData();
            formData.append('anime_id', animeId);
            formData.append('title', title);

            fetch('toggle_favorite.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'removed') {
                    const card = btn.closest('.fav-card');
                    showSnackbar(`"${title}" dihapus dari favorit`);
                    if (card) {
                        card.style.opacity = '0';
                        card.style.transform = 'scale(0.92)';
                        setTimeout(() => {
                            card.remove();
                            const remaining = document.querySelectorAll('.fav-card').length;
                            updateCounts(remaining);
                            if (remaining === 0) {
                                setTimeout(() => location.reload(), 350);
                            }
                        }, 180);
                    }
                } else {
                    btn.disabled = false;
                }
            })
            .catch(() => {
                btn.disabled = false;
            });
        }

        // Mobile search toggle
        const toggleMobileSearch = document.getElementById('toggleMobileSearch');
        const mobileSearchWrap = document.getElementById('mobileSearchWrap');
        const favSearchMobile = document.getElementById('favSearchMobile');
        const clearMobileSearch = document.getElementById('clearMobileSearch');
        const favSearchDesktop = document.getElementById('favSearchDesktop');
        const favFilterEmpty = document.getElementById('favFilterEmpty');

        if (toggleMobileSearch && mobileSearchWrap && favSearchMobile) {
            toggleMobileSearch.addEventListener('click', () => {
                const isHidden = mobileSearchWrap.classList.toggle('hidden');
                if (!isHidden) {
                    setTimeout(() => favSearchMobile.focus(), 60);
                }
            });
        }

        function filterFavorites(query) {
            const q = query.trim().toLowerCase();
            const cards = document.querySelectorAll('.fav-card');
            let visible = 0;

            cards.forEach(card => {
                const title = card.getAttribute('data-fav-title') || '';
                const match = q === '' || title.includes(q);
                card.classList.toggle('hidden', !match);
                if (match) visible++;
            });

            if (favFilterEmpty) {
                favFilterEmpty.classList.toggle('hidden', visible > 0);
            }
            if (clearMobileSearch) {
                clearMobileSearch.classList.toggle('hidden', q === '');
                clearMobileSearch.classList.toggle('flex', q !== '');
            }
        }

        if (favSearchMobile) {
            favSearchMobile.addEventListener('input', (e) => {
                filterFavorites(e.target.value);
                if (favSearchDesktop) favSearchDesktop.value = e.target.value;
            });
        }
        if (clearMobileSearch && favSearchMobile) {
            clearMobileSearch.addEventListener('click', () => {
                favSearchMobile.value = '';
                if (favSearchDesktop) favSearchDesktop.value = '';
                filterFavorites('');
                favSearchMobile.focus();
            });
        }
        if (favSearchDesktop) {
            favSearchDesktop.addEventListener('input', (e) => {
                filterFavorites(e.target.value);
                if (favSearchMobile) favSearchMobile.value = e.target.value;
            });
        }
    </script>
</body>
</html>