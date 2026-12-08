<?php
// Atur header agar merespons sebagai JSON dan mengizinkan akses (CORS)
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");

// Konfigurasi Database XAMPP
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Koneksi database gagal: " . $e->getMessage()
    ]);
    exit;
}

// Cek apakah ada parameter 'id' di URL (contoh: api-anime.php?id=1)
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    $stmt = $pdo->prepare("SELECT * FROM anime WHERE mal_id = ?");
    $stmt->execute([$id]);
    $anime = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($anime) {
        echo json_encode([
            "status" => "success",
            "data" => $anime
        ]);
    } else {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Anime tidak ditemukan"
        ]);
    }
} else {
    // Ambil semua data anime langsung dari database MySQL
    $stmt = $pdo->query("SELECT * FROM anime");
    $animeList = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "status" => "success",
        "total" => count($animeList),
        "data" => $animeList
    ]);
}
?>