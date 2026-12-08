<?php
function panggilApi($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

// Ambil ID episode dari URL (?id=...), jika kosong otomatis ambil dari anime pertama
$episodeId = $_GET['id'] ?? '';

if (empty($episodeId)) {
    // 1. Ambil 1 anime aktif dari /anime/home
    $home = panggilApi("https://www.sankavollerei.web.id/anime/home");
    $animeId = $home['data']['ongoing']['animeList'][0]['animeId'] ?? 'chii-fuyo-sub-indo';

    // 2. Ambil daftar episode dari detail anime tersebut
    $detail = panggilApi("https://www.sankavollerei.web.id/anime/anime/" . urlencode($animeId));
    $episodeList = $detail['data']['episodeList'] ?? [];

    // Ambil episodeId yang tersedia (biasanya indeks 0 adalah episode terbaru atau episode 1)
    if (!empty($episodeList)) {
        $episodeId = $episodeList[0]['episodeId'] ?? $episodeList[0]['slug'] ?? '';
    }
}

// 3. Panggil endpoint episode untuk mendapatkan link video
$episodeData = [];
if (!empty($episodeId)) {
    $resEp = panggilApi("https://www.sankavollerei.web.id/anime/episode/" . urlencode($episodeId));
    $episodeData = $resEp['data'] ?? $resEp;
}

// Ambil judul & link streaming utama
$judulEpisode = $episodeData['title'] ?? $episodeId;
$streamUrl    = $episodeData['defaultStreamingUrl'] ?? $episodeData['stream_url'] ?? $episodeData['streamUrl'] ?? '';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($judulEpisode) ?></title>
    <style>
        body { font-family: sans-serif; background: #121212; color: #fff; padding: 20px; }
        .player-box { width: 100%; max-width: 850px; aspect-ratio: 16/9; background: #000; margin-bottom: 20px; }
        iframe { width: 100%; height: 100%; border: none; }
        pre { background: #1e1e1e; padding: 15px; overflow-x: auto; color: #a6e22e; font-size: 13px; }
    </style>
</head>
<body>

    <h2><?= htmlspecialchars($judulEpisode) ?></h2>
    <p style="color: #aaa; font-size: 14px;">Episode ID: <code><?= htmlspecialchars($episodeId) ?></code></p>

    <!-- Pemutar Video -->
    <?php if (!empty($streamUrl)): ?>
        <div class="player-box">
            <iframe src="<?= htmlspecialchars($streamUrl) ?>" allowfullscreen></iframe>
        </div>
    <?php else: ?>
        <p style="color: #ff6b6b;">Link streaming utama belum terdeteksi otomatis. Cek nama key di bawah:</p>
    <?php endif; ?>

    <!-- Debug struktur JSON episode -->
    <details open>
        <summary style="cursor: pointer; margin-bottom: 10px;">Struktur Data Episode (JSON)</summary>
        <pre><?php print_r($episodeData); ?></pre>
    </details>

</body>
</html>