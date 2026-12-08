<?php
// Fungsi bantu memanggil API
function panggilApi($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

$baseApi   = "https://www.sankavollerei.web.id";
$episodeId = $_GET['id'] ?? '';
$serverId  = $_GET['server'] ?? '';

// 1. Jika ?id= kosong, otomatis ambil 1 episode terbaru dari anime ongoing
if (empty($episodeId)) {
    $home = panggilApi("{$baseApi}/anime/home");
    $animeId = $home['data']['ongoing']['animeList'][0]['animeId'] ?? 'chii-fuyo-sub-indo';

    $detail = panggilApi("{$baseApi}/anime/anime/" . urlencode($animeId));
    $episodeList = $detail['data']['episodeList'] ?? [];

    if (!empty($episodeList)) {
        $episodeId = $episodeList[0]['episodeId'] ?? '';
    }
}

// 2. Ambil detail episode
$resEp = panggilApi("{$baseApi}/anime/episode/" . urlencode($episodeId));
$ep    = $resEp['data'] ?? [];

$judulEpisode = $ep['title'] ?? $episodeId;
$streamUrl    = $ep['defaultStreamingUrl'] ?? '';
$prevEp       = $ep['prevEpisode']['episodeId'] ?? '';
$nextEp       = $ep['nextEpisode']['episodeId'] ?? '';
$qualities    = $ep['server']['qualities'] ?? [];
$downloads    = $ep['downloadUrl']['qualities'] ?? [];

// 3. Jika user memilih server/resolusi lain (?server=...), ambil URL stream barunya
if (!empty($serverId)) {
    $resServer = panggilApi("{$baseApi}/anime/server/" . urlencode($serverId));
    if (!empty($resServer['data']['url'])) {
        $streamUrl = $resServer['data']['url'];
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($judulEpisode) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #0f1115; color: #e4e6eb; margin: 0; padding: 20px; }
        .container { max-width: 960px; margin: 0 auto; }
        h1 { font-size: 1.4rem; margin-bottom: 10px; }
        .player-wrapper { position: relative; width: 100%; aspect-ratio: 16/9; background: #000; border-radius: 8px; overflow: hidden; border: 1px solid #2a2e37; }
        iframe { width: 100%; height: 100%; border: none; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin: 15px 0; }
        .btn { display: inline-block; padding: 8px 14px; background: #2563eb; color: #fff; text-decoration: none; border-radius: 6px; font-size: 0.9rem; }
        .btn:hover { background: #1d4ed8; }
        .btn-secondary { background: #262932; border: 1px solid #383c47; }
        .btn-secondary:hover { background: #323642; }
        .btn-active { background: #16a34a; border-color: #16a34a; }
        .box { background: #181a20; padding: 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #262932; }
        .box h3 { margin-top: 0; font-size: 1rem; color: #9ca3af; }
        .quality-row { margin-bottom: 10px; display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
        .badge { background: #2d313d; padding: 4px 10px; border-radius: 4px; font-weight: bold; font-size: 0.85rem; min-width: 60px; text-align: center; }
        .alert { background: #2b2111; border: 1px solid #78350f; color: #fcd34d; padding: 10px 14px; border-radius: 6px; font-size: 0.85rem; margin-bottom: 15px; }
    </style>
</head>
<body>

<div class="container">
    <h1><?= htmlspecialchars($judulEpisode) ?></h1>

    <div class="alert">
        Jika layar video menampilkan <b>"refused to connect"</b> karena pemblokiran iframe di localhost, pilih <b>Server lain</b> di bawah atau klik <b>Buka Video di Tab Baru</b>.
    </div>

    <!-- Pemutar Video -->
    <div class="player-wrapper">
        <?php if (!empty($streamUrl)): ?>
            <iframe src="<?= htmlspecialchars($streamUrl) ?>" allowfullscreen></iframe>
        <?php else: ?>
            <div style="display:flex; height:100%; align-items:center; justify-content:center; color:#888;">
                Video tidak tersedia untuk episode ini.
            </div>
        <?php endif; ?>
    </div>

    <!-- Navigasi Episode & Tab Baru -->
    <div class="toolbar">
        <div>
            <?php if ($prevEp): ?>
                <a class="btn btn-secondary" href="?id=<?= urlencode($prevEp) ?>">&laquo; Prev Episode</a>
            <?php endif; ?>
            <?php if ($nextEp): ?>
                <a class="btn btn-secondary" href="?id=<?= urlencode($nextEp) ?>">Next Episode &raquo;</a>
            <?php endif; ?>
        </div>

        <?php if (!empty($streamUrl)): ?>
            <a class="btn" href="<?= htmlspecialchars($streamUrl) ?>" target="_blank" rel="noopener">
                Buka Video di Tab Baru &#8599;
            </a>
        <?php endif; ?>
    </div>

    <!-- Pilihan Server & Resolusi -->
    <?php if (!empty($qualities)): ?>
    <div class="box">
        <h3>Pilih Server / Resolusi Streaming</h3>
        <?php foreach ($qualities as $q): ?>
            <div class="quality-row">
                <span class="badge"><?= htmlspecialchars($q['title'] ?? 'Server') ?></span>
                <?php foreach ($q['serverList'] ?? [] as $srv): ?>
                    <?php 
                        $sId = $srv['serverId'] ?? ''; 
                        $isActive = ($serverId === $sId) ? 'btn-active' : 'btn-secondary';
                    ?>
                    <a class="btn <?= $isActive ?>" href="?id=<?= urlencode($episodeId) ?>&server=<?= urlencode($sId) ?>">
                        <?= htmlspecialchars($srv['title'] ?? 'Mirror') ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Link Download -->
    <?php if (!empty($downloads)): ?>
    <div class="box">
        <h3>Link Download</h3>
        <?php foreach ($downloads as $dl): ?>
            <div class="quality-row">
                <span class="badge"><?= htmlspecialchars($dl['title'] ?? '') ?></span>
                <?php foreach ($dl['urls'] ?? [] as $u): ?>
                    <a class="btn btn-secondary" href="<?= htmlspecialchars($u['url'] ?? '#') ?>" target="_blank" rel="noopener">
                        <?= htmlspecialchars($u['title'] ?? 'Download') ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

</body>
</html>