<?php
require_once __DIR__ . '/session_config.php';
require_once 'funtion.php';

function fetchScheduleApi($url, $ttl = 1800) {
    $cacheDir = __DIR__ . '/cache_api';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    $cacheFile = $cacheDir . '/' . md5($url) . '.json';

    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached)) return $cached;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_USERAGENT      => 'PicterAnime/1.0'
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res !== false && $code === 200) {
        $decoded = json_decode($res, true);
        if (is_array($decoded)) {
            @file_put_contents($cacheFile, json_encode($decoded), LOCK_EX);
            return $decoded;
        }
    }
    return [];
}

// Ambil data dari endpoint Jadwal Rilis
$resSchedule = fetchScheduleApi("https://www.sankavollerei.web.id/anime/animekuindo/schedule", 1800);
$rawSchedule = $resSchedule['data'] ?? [];

// Rapikan data berdasarkan nama hari (Senin, Selasa, dst.)
$scheduleByDay = [];
if (is_array($rawSchedule)) {
    foreach ($rawSchedule as $key => $val) {
        if (is_array($val) && isset($val['day'])) {
            $scheduleByDay[$val['day']] = $val['animeList'] ?? $val['anime'] ?? [];
        } elseif (is_string($key) && is_array($val)) {
            $scheduleByDay[$key] = $val['animeList'] ?? $val;
        }
    }
}

$days     = array_keys($scheduleByDay);
$firstDay = $days[0] ?? '';
$isLoggedIn = !empty($_SESSION['user_id']) || !empty($_SESSION['id']) || !empty($_SESSION['username']) || !empty($_SESSION['user']);
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <title>Jadwal Rilis Anime - PicterAnime</title>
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        html { scroll-behavior: smooth; -webkit-tap-highlight-color: transparent; }
        body {
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
            touch-action: manipulation;
            overscroll-behavior-y: contain;
            padding-bottom: calc(5rem + env(safe-area-inset-bottom, 0px));
        }
        @media (min-width: 768px) {
            body { padding-bottom: 0; overscroll-behavior-y: auto; }
        }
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

        .schedule-card:active {
            transform: scale(0.965);
            filter: brightness(1.06);
        }

        @media (max-width: 767px) {
            header {
                padding-top: env(safe-area-inset-top, 0px);
                background: rgba(11, 15, 25, 0.94) !important;
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
            }
            header > div:first-child { height: 58px !important; }
            main { padding-top: 16px !important; }
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300">

    <!-- Navbar -->
    <header class="sticky top-0 z-50 bg-white/90 dark:bg-darkBg/90 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-3.5 sm:px-6 lg:px-8 h-16 sm:h-20 flex items-center justify-between gap-2 sm:gap-4">
            <a href="index.php" class="flex items-center gap-2 flex-shrink-0 active:scale-95 transition-transform">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-12 sm:h-20 w-auto object-contain">
            </a>

            <nav class="hidden md:flex items-center gap-6 text-xs font-bold text-slate-600 dark:text-slate-300">
                <a href="index.php" class="hover:text-[#7c3aed] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-house"></i> Beranda
                </a>
                <a href="ongoing.php" class="hover:text-[#7c3aed] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-bolt"></i> Ongoing
                </a>
                <a href="completed.php" class="hover:text-[#7c3aed] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-check"></i> Completed
                </a>
                <a href="jadwal.php" class="text-[#7c3aed] transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-calendar-days"></i> Jadwal
                </a>
            </nav>

            <div class="flex items-center gap-2 sm:gap-3">
                <!-- Switch Gelap / Terang -->
                <button id="themeToggleBtn" type="button" aria-label="Ganti Tema" class="w-9 h-9 sm:w-10 sm:h-10 rounded-2xl sm:rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-[#7c3aed] active:scale-90 transition-all flex-shrink-0" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun text-xs sm:text-sm"></i>
                </button>

                <a href="index.php" class="btn-ref-purple px-3.5 sm:px-5 py-2 sm:py-2.5 text-xs font-bold rounded-xl flex items-center gap-1.5 sm:gap-2 flex-shrink-0">
                    <i class="fa-solid fa-arrow-left"></i> <span>Beranda</span>
                </a>
            </div>
        </div>

        <!-- Quick Menu Bar Horizontal ala Chip Android -->
        <div class="md:hidden flex items-center gap-2 px-3.5 py-2 bg-slate-100/90 dark:bg-slate-900/95 border-t border-slate-200/80 dark:border-slate-800/80 overflow-x-auto no-scrollbar text-[11px] font-bold">
            <a href="index.php" class="px-3.5 py-1.5 rounded-2xl bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-house text-[#7c3aed]"></i> Beranda
            </a>
            <a href="ongoing.php" class="px-3.5 py-1.5 rounded-2xl bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-bolt text-[#8b5cf6]"></i> Ongoing
            </a>
            <a href="completed.php" class="px-3.5 py-1.5 rounded-2xl bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 flex items-center gap-1.5 flex-shrink-0 active:scale-95 transition-transform">
                <i class="fa-solid fa-circle-check text-[#8b5cf6]"></i> Completed
            </a>
            <a href="jadwal.php" class="btn-ref-purple px-3.5 py-1.5 rounded-2xl font-extrabold flex items-center gap-1.5 flex-shrink-0">
                <i class="fa-solid fa-calendar-days"></i> Jadwal
            </a>
        </div>
    </header>

    <!-- Konten Utama -->
    <main class="max-w-7xl mx-auto px-3.5 sm:px-6 lg:px-8 py-6 sm:py-10 flex-grow w-full">
        <div class="mb-5 sm:mb-6 flex items-center justify-between gap-3">
            <div>
                <h1 class="text-xl sm:text-3xl font-black text-slate-900 dark:text-white flex items-center gap-2.5">
                    <span class="w-9 h-9 sm:w-11 sm:h-11 rounded-2xl bg-[#7c3aed]/15 text-[#8b5cf6] flex items-center justify-center text-base sm:text-lg flex-shrink-0">
                        <i class="fa-solid fa-calendar-days"></i>
                    </span>
                    <span>Jadwal Rilis Anime</span>
                </h1>
                <p class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 mt-1">Geser dan pilih hari untuk melihat anime yang tayang.</p>
            </div>
        </div>

        <?php if (!empty($scheduleByDay)): ?>
            <!-- Tombol Tab Hari (Swipeable Chip ala Android) -->
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-3.5 mb-5 sm:mb-6 border-b border-slate-200 dark:border-slate-800">
                <?php foreach ($days as $idx => $dayName): ?>
                    <button type="button"
                        onclick="switchScheduleDay('<?= htmlspecialchars($dayName, ENT_QUOTES); ?>', this)"
                        class="schedule-tab px-4 sm:px-5 py-2 sm:py-2.5 rounded-2xl text-xs font-extrabold whitespace-nowrap transition-all cursor-pointer flex-shrink-0 <?= $idx === 0 ? 'btn-ref-purple' : 'bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:border-[#7c3aed] active:scale-95'; ?>">
                        <?= htmlspecialchars($dayName); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- Daftar Anime per Hari -->
            <?php foreach ($scheduleByDay as $dayName => $items): ?>
                <div data-schedule-panel="<?= htmlspecialchars($dayName); ?>" class="schedule-panel <?= $dayName === $firstDay ? '' : 'hidden'; ?>">
                    <?php if (!empty($items)): ?>
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3 sm:gap-5">
                            <?php foreach ($items as $anime): 
                                $slug   = $anime['animeId'] ?? $anime['slug'] ?? '';
                                $title  = $anime['title'] ?? 'Tanpa Judul';
                                $poster = $anime['poster'] ?? 'https://placehold.co/300x420/131b2e/7c3aed?text=Jadwal';
                                $time   = $anime['releaseTime'] ?? $anime['time'] ?? $dayName;
                            ?>
                                <a href="detail.php?slug=<?= urlencode($slug); ?>" class="schedule-card group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-[#7c3aed] rounded-2xl overflow-hidden transition-all shadow-md hover:shadow-xl hover:shadow-[#7c3aed]/20 flex flex-col">
                                    <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                        <span class="absolute top-2 left-2 z-10 px-2 py-1 rounded-xl bg-black/80 backdrop-blur-md text-[#c4b5fd] text-[10px] font-bold border border-white/10">
                                            <i class="fa-regular fa-clock mr-1 text-[#8b5cf6]"></i><?= htmlspecialchars($time); ?>
                                        </span>
                                        <img src="<?= htmlspecialchars($poster); ?>" alt="<?= htmlspecialchars($title); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                    </div>
                                    <div class="p-2.5 sm:p-3.5 flex-grow flex items-center">
                                        <h2 class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-slate-100 group-hover:text-[#8b5cf6] line-clamp-2 transition-colors">
                                            <?= htmlspecialchars($title); ?>
                                        </h2>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                            Tidak ada jadwal anime untuk hari <?= htmlspecialchars($dayName); ?>.
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-2xl p-10 text-center">
                <i class="fa-solid fa-calendar-xmark text-3xl text-slate-400 dark:text-slate-500 mb-3"></i>
                <p class="text-sm font-bold text-slate-700 dark:text-slate-300">Data jadwal rilis belum tersedia.</p>
                <p class="text-xs text-slate-500 mt-1">Gagal mengambil data dari server API.</p>
            </div>
        <?php endif; ?>
    </main>

    <!-- ==================== ANDROID / MOBILE FLOATING PILL BOTTOM NAV ==================== -->
    <nav aria-label="Navigasi Bawah Mobile" class="md:hidden fixed bottom-2.5 inset-x-3 z-40 rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-white/10 shadow-2xl" style="margin-bottom: env(safe-area-inset-bottom, 0px);">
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
            <a href="jadwal.php" class="flex flex-col items-center justify-center gap-1 text-[#a78bfa] active:scale-95 transition-transform">
                <span class="w-7 h-7 rounded-xl flex items-center justify-center bg-[#7c3aed]/25">
                    <i class="fa-solid fa-calendar-days text-sm"></i>
                </span>
                <span>Jadwal</span>
            </a>
            <?php if ($isLoggedIn): ?>
                <a href="profile.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                    <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                        <i class="fa-solid fa-user text-sm"></i>
                    </span>
                    <span>Profil</span>
                </a>
            <?php else: ?>
                <a href="login.php" class="flex flex-col items-center justify-center gap-1 text-slate-400 active:scale-95 transition-transform">
                    <span class="w-7 h-7 rounded-xl flex items-center justify-center">
                        <i class="fa-solid fa-right-to-bracket text-sm"></i>
                    </span>
                    <span>Masuk</span>
                </a>
            <?php endif; ?>
        </div>
    </nav>

    <script>
        // Switch Hari
        function switchScheduleDay(day, btn) {
            document.querySelectorAll('.schedule-panel').forEach(p => {
                p.classList.toggle('hidden', p.dataset.schedulePanel !== day);
            });
            document.querySelectorAll('.schedule-tab').forEach(t => {
                t.className = 'schedule-tab px-4 sm:px-5 py-2 sm:py-2.5 rounded-2xl text-xs font-extrabold whitespace-nowrap transition-all cursor-pointer flex-shrink-0 bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:border-[#7c3aed] active:scale-95';
            });
            btn.className = 'schedule-tab btn-ref-purple px-4 sm:px-5 py-2 sm:py-2.5 rounded-2xl text-xs font-extrabold whitespace-nowrap transition-all cursor-pointer flex-shrink-0';
            btn.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }

        // Toggle Dark / Light Mode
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
    </script>
</body>
</html>