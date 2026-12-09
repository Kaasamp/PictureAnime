<?php
session_start();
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
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
                        primaryNeon: '#8b5cf6',
                        accentNeon: '#ec4899',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300">

    <!-- Navbar -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-4">
            <a href="index.php" class="flex items-center gap-3">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-20 w-37 object-contain">
            </a>

            <div class="flex items-center gap-2.5 sm:gap-3">
                <!-- Switch Gelap / Terang -->
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all flex-shrink-0" title="Ganti Tema">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>

                <a href="index.php" class="px-4 sm:px-5 py-2.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-xl border border-slate-300 dark:border-slate-700 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda
                </a>
            </div>
        </div>
    </header>

    <!-- Konten Utama -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex-grow w-full">
        <div class="mb-6">
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white flex items-center gap-3">
                <i class="fa-solid fa-calendar-days text-amber-400"></i> Jadwal Rilis Anime
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Pilih hari di bawah untuk melihat daftar anime yang tayang.</p>
        </div>

        <?php if (!empty($scheduleByDay)): ?>
            <!-- Tombol Tab Hari -->
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-4 mb-6 border-b border-slate-200 dark:border-slate-800">
                <?php foreach ($days as $idx => $dayName): ?>
                    <button type="button"
                        onclick="switchScheduleDay('<?= htmlspecialchars($dayName, ENT_QUOTES); ?>', this)"
                        class="schedule-tab px-5 py-2.5 rounded-xl text-xs font-extrabold whitespace-nowrap transition-all cursor-pointer <?= $idx === 0 ? 'bg-gradient-to-r from-primaryNeon to-accentNeon text-white shadow-lg shadow-primaryNeon/25' : 'bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:border-primaryNeon'; ?>">
                        <?= htmlspecialchars($dayName); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- Daftar Anime per Hari -->
            <?php foreach ($scheduleByDay as $dayName => $items): ?>
                <div data-schedule-panel="<?= htmlspecialchars($dayName); ?>" class="schedule-panel <?= $dayName === $firstDay ? '' : 'hidden'; ?>">
                    <?php if (!empty($items)): ?>
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                            <?php foreach ($items as $anime): 
                                $slug   = $anime['animeId'] ?? $anime['slug'] ?? '';
                                $title  = $anime['title'] ?? 'Tanpa Judul';
                                $poster = $anime['poster'] ?? 'https://placehold.co/300x420/131b2e/8b5cf6?text=Jadwal';
                                $time   = $anime['releaseTime'] ?? $anime['time'] ?? $dayName;
                            ?>
                                <a href="detail.php?slug=<?= urlencode($slug); ?>" class="group bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 hover:border-amber-400 rounded-2xl overflow-hidden transition-all shadow-md hover:shadow-xl flex flex-col">
                                    <div class="relative aspect-[3/4] overflow-hidden bg-slate-900">
                                        <span class="absolute top-2.5 left-2.5 z-10 px-2.5 py-1 rounded-lg bg-black/80 backdrop-blur-md text-amber-400 text-[10px] font-bold">
                                            <i class="fa-regular fa-clock mr-1"></i><?= htmlspecialchars($time); ?>
                                        </span>
                                        <img src="<?= htmlspecialchars($poster); ?>" alt="<?= htmlspecialchars($title); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                    </div>
                                    <div class="p-3.5 flex-grow flex items-center">
                                        <h2 class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 group-hover:text-amber-500 dark:group-hover:text-amber-400 line-clamp-2 transition-colors">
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

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

    <script>
        // Switch Hari
        function switchScheduleDay(day, btn) {
            document.querySelectorAll('.schedule-panel').forEach(p => {
                p.classList.toggle('hidden', p.dataset.schedulePanel !== day);
            });
            document.querySelectorAll('.schedule-tab').forEach(t => {
                t.className = 'schedule-tab px-5 py-2.5 rounded-xl text-xs font-extrabold whitespace-nowrap transition-all cursor-pointer bg-white dark:bg-cardBg text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:border-primaryNeon';
            });
            btn.className = 'schedule-tab px-5 py-2.5 rounded-xl text-xs font-extrabold whitespace-nowrap transition-all cursor-pointer bg-gradient-to-r from-primaryNeon to-accentNeon text-white shadow-lg shadow-primaryNeon/25';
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