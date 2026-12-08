
<?php
require_once __DIR__ . '/config.php';

error_reporting(0);

$catalog = getAnimeDocCatalog();
$error = $GLOBALS['animedoc_last_error'] ?? '';

$raw = fetchAnimeDoc('/api/v2/anime/home/', 'GET', [], 0);

// Cari kemungkinan URL video di respons API
$videoFields = [];

function findVideoFields($data, $path = '') {
    global $videoFields;

    if (!is_array($data)) return;

    foreach ($data as $key => $value) {
        $current = $path . '/' . $key;

        if (preg_match('/video|play|stream|source|episode|m3u8|mp4/i', $key)) {
            $videoFields[$current] = $value;
        }

        if (is_array($value)) {
            findVideoFields($value, $current);
        }
    }
}

findVideoFields($raw);

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>AnimeDoc API Tester</title>
<style>
body {
    background:#10131b;
    color:#fff;
    font-family:Arial,sans-serif;
    padding:25px;
}
.container {
    max-width:900px;
    margin:auto;
}
.card {
    background:#1c2230;
    padding:20px;
    border-radius:12px;
    margin-bottom:15px;
}
h1 {color:#7c9cff}
.success {color:#55e6a5}
.error {color:#ff7373}
pre {
    background:#0b0e15;
    padding:15px;
    border-radius:8px;
    overflow:auto;
    white-space:pre-wrap;
    word-break:break-word;
}
button {
    background:#617cff;
    color:white;
    border:0;
    padding:12px 20px;
    border-radius:8px;
    cursor:pointer;
}
</style>
</head>
<body>
<div class="container">

<h1>AnimeDoc API Tester</h1>
<p>PicterAnime - API Diagnostic</p>

<div class="card">
<h3>Status API</h3>

<?php if (!empty($catalog)): ?>
<p class="success">BERHASIL: Katalog anime ditemukan.</p>
<?php else: ?>
<p class="error">GAGAL: Katalog kosong atau API bermasalah.</p>
<?php endif; ?>

<p>Jumlah anime: <b><?= count($catalog) ?></b></p>

<?php if ($error): ?>
<p class="error"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>
</div>

<div class="card">
<h3>Pemeriksaan Video</h3>

<?php if (!empty($videoFields)): ?>
<p class="success">Ditemukan field yang mungkin berhubungan dengan video.</p>
<?php else: ?>
<p class="error">Belum ditemukan field video dalam respons katalog.</p>
<?php endif; ?>

<pre><?= htmlspecialchars(
    json_encode($videoFields, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
) ?></pre>
</div>

<div class="card">
<h3>Daftar Anime</h3>
<pre><?= htmlspecialchars(
    json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
) ?></pre>
</div>

<div class="card">
<h3>Respons JSON Asli</h3>
<pre><?= htmlspecialchars(
    json_encode($raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
) ?></pre>
</div>

<button onclick="location.reload()">Tes Ulang API</button>

</div>
</body>
</html>
