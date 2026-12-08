
<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

mysqli_report(MYSQLI_REPORT_OFF);

// ===============================
// KONEKSI DATABASE
// ===============================
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Koneksi database gagal"
    ]);
    exit;
}

$conn->set_charset("utf8mb4");

// ===============================
// PERIKSA TABEL
// ===============================
$tableCheck = $conn->query("SHOW TABLES LIKE 'anime_list'");

if (!$tableCheck || $tableCheck->num_rows === 0) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Tabel anime_list tidak ditemukan"
    ]);
    exit;
}

// Ambil kolom database
$columns = [];
$columnResult = $conn->query("SHOW COLUMNS FROM anime_list");

while ($column = $columnResult->fetch_assoc()) {
    $columns[] = $column["Field"];
}

// Tambahkan mal_id otomatis
if (!in_array("mal_id", $columns)) {
    if (!$conn->query(
        "ALTER TABLE anime_list ADD COLUMN mal_id BIGINT NULL"
    )) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Gagal menambahkan mal_id"
        ]);
        exit;
    }

    $columns[] = "mal_id";
}

// Periksa kolom wajib
foreach (["id", "title", "image_url"] as $required) {
    if (!in_array($required, $columns)) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Kolom $required tidak ditemukan"
        ]);
        exit;
    }
}

// ===============================
// FUNGSI REQUEST JIKAN API
// ===============================
function getJikan($endpoint) {

    $url = "https://api.jikan.moe/v4/" . $endpoint;

    if (function_exists("curl_init")) {

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => "PicterAnime/1.0"
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            return false;
        }

    } else {

        $context = stream_context_create([
            "http" => [
                "method" => "GET",
                "timeout" => 30,
                "header" => "User-Agent: PicterAnime/1.0\r\n"
            ]
        ]);

        $response = @file_get_contents(
            $url,
            false,
            $context
        );

        if ($response === false) {
            return false;
        }
    }

    $json = json_decode($response, true);

    if (
        !is_array($json) ||
        !isset($json["data"])
    ) {
        return false;
    }

    return $json;
}

// ===============================
// SIMPAN / UPDATE ANIME
// ===============================
function saveAnime($conn, $anime, $columns) {

    if (
        empty($anime["mal_id"]) ||
        empty($anime["title"])
    ) {
        return false;
    }

    $malId = (int)$anime["mal_id"];

    $title = $anime["title"];

    $image =
        $anime["images"]["jpg"]["large_image_url"]
        ?? $anime["images"]["jpg"]["image_url"]
        ?? "";

    $score = $anime["score"] ?? null;
    $synopsis = $anime["synopsis"] ?? "";

    if (empty($image)) {
        return false;
    }

    $values = [
        "mal_id" => $malId,
        "title" => $title,
        "image_url" => $image,
        "score" => $score,
        "synopsis" => $synopsis
    ];

    $fields = [];

    foreach ($values as $field => $value) {
        if (in_array($field, $columns)) {
            $fields[$field] = $value;
        }
    }

    // Cek anime berdasarkan mal_id
    $stmt = $conn->prepare(
        "SELECT id FROM anime_list WHERE mal_id = ? LIMIT 1"
    );

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("i", $malId);
    $stmt->execute();

    $check = $stmt->get_result();
    $existing = $check->fetch_assoc();

    $stmt->close();

    // ===============================
    // UPDATE DATA LAMA
    // ===============================
    if ($existing) {

        $localId = (int)$existing["id"];

        $updates = [];
        $updateValues = [];

        foreach ($fields as $field => $value) {

            if ($field === "mal_id") {
                continue;
            }

            $updates[] = "`$field` = ?";
            $updateValues[] = $value;
        }

        if (!empty($updates)) {

            $sql = "UPDATE anime_list SET "
                . implode(", ", $updates)
                . " WHERE id = ?";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                return false;
            }

            $types = "";

            foreach ($updateValues as $value) {
                $types .= is_numeric($value) && $value !== null
                    ? "d"
                    : "s";
            }

            $types .= "i";
            $updateValues[] = $localId;

            $stmt->bind_param(
                $types,
                ...$updateValues
            );

            $stmt->execute();
            $stmt->close();
        }

        return $localId;
    }

    // ===============================
    // INSERT DATA BARU
    // ===============================
    $fieldNames = [];
    $placeholders = [];
    $insertValues = [];

    foreach ($fields as $field => $value) {

        $fieldNames[] = "`$field`";
        $placeholders[] = "?";
        $insertValues[] = $value;
    }

    $sql = "INSERT INTO anime_list ("
        . implode(", ", $fieldNames)
        . ") VALUES ("
        . implode(", ", $placeholders)
        . ")";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return false;
    }

    $types = "";

    foreach ($insertValues as $value) {
        $types .= is_numeric($value) && $value !== null
            ? "d"
            : "s";
    }

    $stmt->bind_param(
        $types,
        ...$insertValues
    );

    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }

    $localId = (int)$conn->insert_id;

    $stmt->close();

    return $localId;
}

// ===============================
// PARAMETER API
// ===============================
$type = $_GET["type"] ?? "popular";

$page = isset($_GET["page"])
    ? (int)$_GET["page"]
    : 1;

$page = max(1, min($page, 100));

$endpoint = "";

switch ($type) {

    case "popular":

        $endpoint =
            "top/anime?filter=bypopularity"
            . "&page=$page&limit=24&sfw=true";

        break;

    case "latest":

        $endpoint =
            "seasons/now?page=$page&limit=24&sfw=true";

        break;

    case "search":

        $keyword = trim($_GET["q"] ?? "");

        if ($keyword === "") {
            http_response_code(400);

            echo json_encode([
                "status" => "error",
                "message" => "Masukkan judul anime"
            ]);

            exit;
        }

        $endpoint =
            "anime?q=" . urlencode($keyword)
            . "&page=$page&limit=24&sfw=true";

        break;

    case "detail":

        $malId = isset($_GET["id"])
            ? (int)$_GET["id"]
            : 0;

        if ($malId <= 0) {
            http_response_code(400);

            echo json_encode([
                "status" => "error",
                "message" => "ID anime tidak valid"
            ]);

            exit;
        }

        $endpoint = "anime/$malId/full";

        break;

    default:

        http_response_code(400);

        echo json_encode([
            "status" => "error",
            "message" => "Jenis API tidak dikenal"
        ]);

        exit;
}

// ===============================
// REQUEST API
// ===============================
$result = getJikan($endpoint);

if (!$result) {

    http_response_code(502);

    echo json_encode([
        "status" => "error",
        "message" => "Gagal mengambil data Jikan API. Coba lagi nanti."
    ]);

    exit;
}

// ===============================
// SIMPAN DATA DATABASE
// ===============================
$data = $result["data"];

if ($type === "detail") {
    $data = [$data];
}

$output = [];

foreach ($data as $anime) {

    $localId = saveAnime(
        $conn,
        $anime,
        $columns
    );

    if ($localId) {

        $output[] = [
            "id" => $localId,
            "mal_id" => (int)$anime["mal_id"],
            "title" => $anime["title"] ?? "",
            "image_url" =>
                $anime["images"]["jpg"]["large_image_url"]
                ?? $anime["images"]["jpg"]["image_url"]
                ?? "",
            "score" => $anime["score"] ?? null,
            "synopsis" => $anime["synopsis"] ?? ""
        ];
    }
}

// Tambah kolom hanya jika belum ada (tidak menjalankan ALTER TABLE berulang kali)
function ensureMalRatingSchema($conn) {
    $tbl = mysqli_query($conn, "SHOW TABLES LIKE 'anime_list'");
    if (!$tbl || mysqli_num_rows($tbl) === 0) return;

    $columns = [
        'rating'        => "ALTER TABLE anime_list ADD COLUMN rating DECIMAL(3,2) NOT NULL DEFAULT 8.00",
        'prev_rating'   => "ALTER TABLE anime_list ADD COLUMN prev_rating DECIMAL(3,2) NULL DEFAULT NULL",
        'mal_id'        => "ALTER TABLE anime_list ADD COLUMN mal_id INT NULL DEFAULT NULL",
        'mal_synced_at' => "ALTER TABLE anime_list ADD COLUMN mal_synced_at DATETIME NULL DEFAULT NULL"
    ];

    foreach ($columns as $col => $sql) {
        $check = mysqli_query($conn, "SHOW COLUMNS FROM anime_list LIKE '$col'");
        if ($check && mysqli_num_rows($check) === 0) {
            mysqli_query($conn, $sql);
        }
    }
}

ensureMalRatingSchema($conn);

// Format data anime & hitung status naik/turun dari skor MyAnimeList sebelumnya
function formatAnimeRow($row) {
    $rating = (isset($row['rating']) && is_numeric($row['rating'])) ? (float)$row['rating'] : 8.00;
    $prev   = (isset($row['prev_rating']) && $row['prev_rating'] !== null && is_numeric($row['prev_rating']))
              ? (float)$row['prev_rating']
              : $rating;

    $diff = round($rating - $prev, 2);
    $trend = ($diff > 0) ? 'up' : (($diff < 0) ? 'down' : 'same');

    $row['rating']       = number_format($rating, 2, '.', '');
    $row['prev_rating']  = number_format($prev, 2, '.', '');
    $row['rating_trend'] = $trend;
    $row['rating_diff']  = ($diff > 0 ? '+' : '') . number_format($diff, 2, '.', '');
    return $row;
}

// Helper request ke Jikan API (MyAnimeList) dengan timeout singkat
function fetchMalData($title, $malId = null) {
    if (!empty($malId)) {
        $url = "https://api.jikan.moe/v4/anime/" . intval($malId);
    } else {
        $url = "https://api.jikan.moe/v4/anime?q=" . urlencode($title) . "&limit=1";
    }

    $response = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_USERAGENT      => 'PicterAnime/1.0',
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 4,
                'header'  => "User-Agent: PicterAnime/1.0\r\n"
            ]
        ]);
        $response = @file_get_contents($url, false, $ctx);
    }

    if (!$response) return null;

    $json = json_decode($response, true);
    $item = !empty($malId) ? ($json['data'] ?? null) : ($json['data'][0] ?? null);

    if (!$item || !isset($item['score']) || !is_numeric($item['score'])) {
        return null;
    }

    return [
        'mal_id' => intval($item['mal_id'] ?? $malId ?? 0),
        'score'  => round((float)$item['score'], 2)
    ];
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ============================================================
// 1. SINKRONISASI OTOMATIS SKOR DARI MYANIMELIST (BACKGROUND)
// ============================================================
if ($action === 'sync_mal') {
    $force   = isset($_GET['force']) && $_GET['force'] === '1';
    $animeId = intval($_GET['id'] ?? 0);

    if ($animeId > 0) {
        $where = "WHERE id = $animeId";
    } elseif ($force) {
        $where = "ORDER BY id DESC LIMIT 5";
    } else {
        // Hanya sinkronkan anime yang belum pernah di-sync atau sudah lewat 6 jam
        $where = "WHERE mal_synced_at IS NULL OR mal_synced_at < (NOW() - INTERVAL 6 HOUR) ORDER BY id DESC LIMIT 4";
    }

    $query  = mysqli_query($conn, "SELECT * FROM anime_list $where");
    $synced = [];

    if ($query) {
        while ($row = mysqli_fetch_assoc($query)) {
            $id        = intval($row['id']);
            $title     = trim($row['title'] ?? '');
            $savedMal  = !empty($row['mal_id']) ? intval($row['mal_id']) : null;
            $oldRating = (isset($row['rating']) && is_numeric($row['rating'])) ? (float)$row['rating'] : 8.00;

            if (empty($title) && empty($savedMal)) continue;

            $malInfo = fetchMalData($title, $savedMal);

            if ($malInfo !== null) {
                $newScore = $malInfo['score'];
                $newMalId = $malInfo['mal_id'];

                // Simpan prev_rating hanya jika skor MAL berubah dari skor tersimpan
                if (abs($newScore - $oldRating) >= 0.01) {
                    mysqli_query($conn, "UPDATE anime_list SET prev_rating = '$oldRating', rating = '$newScore', mal_id = '$newMalId', mal_synced_at = NOW() WHERE id = $id");
                } else {
                    mysqli_query($conn, "UPDATE anime_list SET mal_id = '$newMalId', mal_synced_at = NOW() WHERE id = $id");
                }

                $resNew   = mysqli_query($conn, "SELECT * FROM anime_list WHERE id = $id LIMIT 1");
                if ($resNew && $updated = mysqli_fetch_assoc($resNew)) {
                    $synced[] = formatAnimeRow($updated);
                }
            } else {
                // Tandai waktu cek agar tidak terus mengulang judul yang tidak ditemukan di MAL
                mysqli_query($conn, "UPDATE anime_list SET mal_synced_at = NOW() WHERE id = $id");
            }

            // Jeda 0.35 detik agar aman dari rate-limit Jikan API (3 req/detik)
            usleep(350000);
        }
    }

    echo json_encode([
        'status'       => 'success',
        'synced_count' => count($synced),
        'data'         => $synced
    ]);
    exit;
}

// ============================================================
// 2. GET DETAIL ATAU DAFTAR ANIME
// ============================================================
if (isset($_GET['id'])) {
    $id  = intval($_GET['id']);
    $res = mysqli_query($conn, "SELECT * FROM anime_list WHERE id = $id LIMIT 1");

    if ($res && mysqli_num_rows($res) > 0) {
        echo json_encode([
            'status' => 'success',
            'data'   => formatAnimeRow(mysqli_fetch_assoc($res))
        ]);
    } else {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Anime tidak ditemukan']);
    }
    exit;
}

$data = [];
$res  = mysqli_query($conn, "SELECT * FROM anime_list ORDER BY id DESC");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $data[] = formatAnimeRow($row);
    }
}

echo json_encode([
    'status' => 'success',
    'total'  => count($data),
    'data'   => $data
]);
// ===============================
// RESPONSE JSON
// ===============================
echo json_encode([
    "status" => "success",
    "type" => $type,
    "page" => $page,
    "total" => count($output),
    "data" => $output
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$conn->close();
?>