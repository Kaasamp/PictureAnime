
<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$url = ANIME_API_URL . '/api/v2/anime/home/';

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => [
        'X-API-Key: ' . ANIME_API_KEY,
        'Accept: application/json'
    ]
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);

curl_close($ch);

if ($response === false) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Koneksi gagal: ' . $error
    ]);
    exit;
}

http_response_code($httpCode);

echo $response;
