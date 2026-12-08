
<?php
require_once __DIR__ . '/config.php';

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// REQUEST 1: Ambil contoh anime yang sudah diverifikasi bisa diputar
$sample = fetchAnimeDoc('/api/v2/anime/sample/', 'GET', [], 0);

$sampleData = $sample['data'] ?? [];
$titles = $sampleData['titles'] ?? [];

$anime = null;
foreach ($titles as $item) {
    if (($item['kind'] ?? '') === 'anime') {
        $anime = $item;
        break;
    }
}

$media = [];
$mediaError = '';

if ($anime) {
    // REQUEST 2: Ambil sumber video episode
    $params = [
        'subjectId' => $anime['subjectId'] ?? '',
        'detailPath' => $anime['detailPath'] ?? '',
        'se' => $anime['se'] ?? 1,
        'ep' => $anime['ep'] ?? 1
    ];

    $query = http_build_query($params);

    $media = fetchAnimeDoc(
        '/api/v2/anime/media-sources/?' . $query,
        'GET',
        [],
        0
    );

    if (empty($media['data'])) {
        $mediaError = $GLOBALS['animedoc_last_error'] ?? 'Tidak ada data media.';
    }
}

$mediaData = $media['data'] ?? [];
$downloads = $mediaData['downloads'] ?? [];

$playUrl = '';

foreach ($downloads as $download) {
    if (
        !empty($download['url']) &&
        empty($download['vipLocked'])
    ) {
        $playUrl = $download['url'];
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>PicterAnime Video Tester</title>

<style>
body {
    background:#10131b;
    color:white;
    font-family:Arial;
    padding:20px;
}
.container {
    max-width:850px;
    margin:auto;
}
.card {
    background:#1d2432;
    padding:20px;
    border-radius:12px;
    margin-bottom:18px;
}
.success {color:#55e6a5}
.error {color:#ff7777}
video {
    width:100%;
    background:black;
    border-radius:10px;
    margin-top:12px;
}
pre {
    background:#10131b;
    padding:12px;
    overflow:auto;
    white-space:pre-wrap;
    word-break:break-word;
}
button {
    background:#647cff;
    color:white;
    padding:12px 20px;
    border:0;
    border-radius:8px;
    cursor:pointer;
}
</style>
</head>

<body>
<div class="container">

<h1>PicterAnime Video Tester</h1>
<p>AnimeDoc API Integration Test</p>

<div class="card">
<h3>1. Sample Anime</h3>

<?php if ($anime): ?>
    <p class="success">Anime berhasil ditemukan!</p>
    <h2><?= h($anime['title'] ?? 'Unknown') ?></h2>
    <p>Subject ID: <?= h($anime['subjectId'] ?? '') ?></p>
    <p>Detail Path: <?= h($anime['detailPath'] ?? '') ?></p>
    <p>Season: <?= h($anime['se'] ?? 1) ?></p>
    <p>Episode: <?= h($anime['ep'] ?? 1) ?></p>
<?php else: ?>
    <p class="error">Sample anime tidak ditemukan.</p>
    <pre><?= h(json_encode($sample, JSON_PRETTY_PRINT)) ?></pre>
<?php endif; ?>
</div>

<div class="card">
<h3>2. Media Sources</h3>

<?php if (!empty($mediaData['playable'])): ?>
    <p class="success">Episode dinyatakan playable!</p>
<?php else: ?>
    <p class="error">Episode belum dinyatakan playable.</p>
<?php endif; ?>

<p>Jumlah sumber: <?= count($downloads) ?></p>

<?php foreach ($downloads as $source): ?>
    <p>
        Resolusi: <?= h($source['resolution'] ?? '-') ?>p |
        VIP Locked: <?= !empty($source['vipLocked']) ? 'Ya' : 'Tidak' ?> |
        URL: <?= !empty($source['url']) ? 'Tersedia' : 'Kosong' ?>
    </p>
<?php endforeach; ?>

<?php if ($mediaError): ?>
    <p class="error"><?= h($mediaError) ?></p>
<?php endif; ?>

</div>

<div class="card">
<h3>3. Video Player</h3>

<?php if ($playUrl): ?>
    <p class="success">URL video ditemukan.</p>
    <video controls preload="none">
        <source src="<?= h($playUrl) ?>">
        Browser tidak mendukung video.
    </video>
    <p>Jika video gagal diputar, CDN mungkin menolak hotlink dari website lain.</p>
<?php else: ?>
    <p class="error">Belum ada URL video yang bisa digunakan.</p>
<?php endif; ?>

</div>

<div class="card">
<h3>4. JSON Media Response</h3>
<pre><?= h(json_encode(
    $media,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
)) ?></pre>
</div>

<button onclick="location.reload()">Tes Ulang</button>

</div>
</body>
</html>
