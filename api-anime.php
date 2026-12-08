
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
