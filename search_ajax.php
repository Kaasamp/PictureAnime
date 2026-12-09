<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = @mysqli_connect($host, $user, $pass, $db);

$rawKeyword = trim($_GET['q'] ?? '');
if (mb_strlen($rawKeyword) < 2) {
    exit;
}

// Helper panggil API Search dengan cache singkat (5 menit) agar live search tetap cepat
function searchAnimeApi($keyword) {
    $url      = "https://www.sankavollerei.web.id/anime/search/" . rawurlencode($keyword);
    $cacheDir = __DIR__ . '/cache_api';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/ajax_' . md5($url) . '.json';

    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 300) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached)) return $cached;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json, text/plain, */*',
            'Referer: https://www.sankavollerei.web.id/'
        ]
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res !== false && $code === 200) {
        $decoded = json_decode($res, true);
        if (is_array($decoded)) {
            @file_put_contents($cacheFile, json_encode($decoded));
            return $decoded;
        }
    }
    return [];
}

$foundItems = [];

// 1. Cari di Database Lokal (maksimal 3 hasil)
if ($conn) {
    $safeKeyword = mysqli_real_escape_string($conn, $rawKeyword);
    $query       = "SELECT id, title, image_url, score, status FROM anime_list WHERE title LIKE '%$safeKeyword%' LIMIT 3";
    $result      = @mysqli_query($conn, $query);

    if ($result && mysqli_num_rows($result) > 0) {
        while ($row = mysqli_fetch_assoc($result)) {
            $foundItems[] = [
                'url'    => 'detail.php?id=' . intval($row['id']),
                'image'  => $row['image_url'] ?? '',
                'title'  => $row['title'] ?? 'Tanpa Judul',
                'meta'   => 'Rating: ' . (!empty($row['score']) ? $row['score'] : '8.0'),
                'badge'  => !empty($row['status']) ? $row['status'] : 'Lokal',
            ];
        }
    }
}

// 2. Cari di API Sanka Vollerei: GET /anime/search/:keyword (maksimal 6 hasil)
$apiRes  = searchAnimeApi($rawKeyword);
$apiList = $apiRes['data']['animeList'] ?? (is_array($apiRes['data'] ?? null) ? $apiRes['data'] : []);

foreach (array_slice($apiList, 0, 6) as $item) {
    $slug = $item['animeId'] ?? '';
    if ($slug === '') continue;

    $scoreText = !empty($item['score']) ? '★ ' . $item['score'] : 'Sub Indo';
    $foundItems[] = [
        'url'    => 'detail.php?slug=' . urlencode($slug),
        'image'  => $item['poster'] ?? '',
        'title'  => $item['title'] ?? 'Tanpa Judul',
        'meta'   => $scoreText,
        'badge'  => $item['status'] ?? 'Stream',
    ];
}

// 3. Render HTML Dropdown
if (!empty($foundItems)) {
    echo '<div class="p-1.5 space-y-1">';
    foreach ($foundItems as $item) {
        echo '<a href="' . htmlspecialchars($item['url']) . '" class="flex items-center gap-3 p-2 hover:bg-slate-100 dark:hover:bg-slate-800/90 rounded-xl transition-all group">
                <img src="' . htmlspecialchars($item['image']) . '" alt="" class="w-10 h-14 object-cover rounded-lg flex-shrink-0 bg-slate-800" onerror="this.src=\'https://placehold.co/40x56/131b2e/ffffff?text=?\'">
                <div class="overflow-hidden flex-1 min-w-0">
                    <h4 class="text-xs font-bold text-slate-900 dark:text-white group-hover:text-primaryNeon truncate">' . htmlspecialchars($item['title']) . '</h4>
                    <div class="flex items-center gap-2 mt-1">
                        <span class="text-[10px] font-semibold text-amber-500">' . htmlspecialchars($item['meta']) . '</span>
                        <span class="text-[9px] px-1.5 py-0.5 rounded bg-primaryNeon/15 text-primaryNeon font-bold">' . htmlspecialchars($item['badge']) . '</span>
                    </div>
                </div>
              </a>';
    }
    echo '<a href="index.php?q=' . urlencode($rawKeyword) . '" class="block text-center py-2 text-[11px] font-bold text-primaryNeon hover:underline border-t border-slate-200 dark:border-slate-800 mt-1">
            Lihat semua hasil untuk "' . htmlspecialchars($rawKeyword) . '" →
          </a>';
    echo '</div>';
} else {
    echo '<div class="text-xs text-slate-500 dark:text-slate-400 text-center py-4">Anime "' . htmlspecialchars($rawKeyword) . '" tidak ditemukan</div>';
}