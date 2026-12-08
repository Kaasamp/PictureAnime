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
    echo json_encode(["status" => "error", "message" => "Koneksi database gagal"]);
    exit;
}
$conn->set_charset("utf8mb4");

// ===============================
// PERIKSA TABEL & TAMBAH KOLOM OTOMATIS
// ===============================
$tableCheck = $conn->query("SHOW TABLES LIKE 'anime_list'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Tabel anime_list tidak ditemukan"]);
    exit;
}

$columns = [];
$columnResult = $conn->query("SHOW COLUMNS FROM anime_list");
while ($column = $columnResult->fetch_assoc()) {
    $columns[] = $column["Field"];
}

$extraColumns = [
    "mal_id"        => "ALTER TABLE anime_list ADD COLUMN mal_id BIGINT NULL DEFAULT NULL",
    "score"         => "ALTER TABLE anime_list ADD COLUMN score DECIMAL(3,2) NULL DEFAULT NULL",
    "prev_rating"   => "ALTER TABLE anime_list ADD COLUMN prev_rating DECIMAL(3,2) NULL DEFAULT NULL",
    "status"        => "ALTER TABLE anime_list ADD COLUMN status VARCHAR(50) NULL DEFAULT NULL",
    "type"          => "ALTER TABLE anime_list ADD COLUMN type VARCHAR(30) NULL DEFAULT NULL",
    "mal_synced_at" => "ALTER TABLE anime_list ADD COLUMN mal_synced_at DATETIME NULL DEFAULT NULL"
];

foreach ($extraColumns as $col => $sql) {
    if (!in_array($col, $columns)) {
        if ($conn->query($sql)) {
            $columns[] = $col;
        }
    }
}

foreach (["id", "title", "image_url"] as $required) {
    if (!in_array($required, $columns)) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Kolom $required tidak ditemukan"]);
        exit;
    }
}

// ===============================
// HELPER REQUEST JIKAN API (MYANIMELIST)
// ===============================
function getJikan($endpoint, $timeout = 10) {
    $url = "https://api.jikan.moe/v4/" . $endpoint;

    if (function_exists("curl_init")) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) PicterAnime/1.0"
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
                "method"  => "GET",
                "timeout" => $timeout,
                "header"  => "User-Agent: PicterAnime/1.0\r\n"
            ],
            "ssl" => [
                "verify_peer"      => false,
                "verify_peer_name" => false
            ]
        ]);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            return false;
        }
    }

    $json = json_decode($response, true);
    if (!is_array($json) || !isset($json["data"])) {
        return false;
    }
    return $json;
}

// Pencarian bertahap jika judul terlalu panjang atau ada subjudul
function searchMalSmart($title, $savedMal = 0) {
    if ($savedMal > 0) {
        $res = getJikan("anime/$savedMal", 6);
        if ($res && !empty($res["data"])) {
            return $res["data"];
        }
    }

    $candidates = [];
    $cleanTitle = trim($title);
    if ($cleanTitle !== "") {
        $candidates[] = $cleanTitle;

        // Potong bagian setelah tanda titik dua (:) atau koma (,)
        $beforeColon = trim(preg_split('/[:,\-–]/', $cleanTitle)[0]);
        if ($beforeColon !== "" && !in_array($beforeColon, $candidates)) {
            $candidates[] = $beforeColon;
        }

        // Hapus embel-embel Season (2nd Season, 3rd Season, Season 2, Part 2)
        $noSeason = trim(preg_replace('/\b(\d+(st|nd|rd|th)\s+season|season\s+\d+|part\s+\d+)\b/i', '', $beforeColon));
        if ($noSeason !== "" && !in_array($noSeason, $candidates)) {
            $candidates[] = $noSeason;
        }

        // Ambil maksimal 4 kata pertama sebagai fallback terakhir
        $words = explode(' ', $noSeason);
        if (count($words) > 4) {
            $shortWords = implode(' ', array_slice($words, 0, 4));
            if (!in_array($shortWords, $candidates)) {
                $candidates[] = $shortWords;
            }
        }
    }

    foreach ($candidates as $queryTitle) {
        $res = getJikan("anime?q=" . urlencode($queryTitle) . "&limit=1", 6);
        if ($res && !empty($res["data"][0])) {
            return $res["data"][0];
        }
        usleep(350000);
    }

    return null;
}

function getEffectiveScore($row) {
    if (isset($row["score"]) && is_numeric($row["score"]) && (float)$row["score"] > 0) {
        return (float)$row["score"];
    }
    if (isset($row["rating"]) && is_numeric($row["rating"]) && (float)$row["rating"] > 0 && (float)$row["rating"] != 8.00) {
        return (float)$row["rating"];
    }
    return 0.0;
}

function formatAnimeRow($row) {
    $current = getEffectiveScore($row);
    $prev    = (isset($row["prev_rating"]) && $row["prev_rating"] !== null && is_numeric($row["prev_rating"]))
               ? (float)$row["prev_rating"]
               : $current;

    $diff  = round($current - $prev, 2);
    $trend = ($diff > 0) ? "up" : (($diff < 0) ? "down" : "same");

    $formatted = $current > 0 ? number_format($current, 1, ".", "") : "N/A";
    $row["score"]        = $formatted;
    $row["rating"]       = $formatted;
    $row["prev_rating"]  = $prev > 0 ? number_format($prev, 1, ".", "") : "N/A";
    $row["rating_trend"] = $trend;
    return $row;
}

// ===============================
// SIMPAN / UPDATE ANIME DARI JIKAN
// ===============================
function saveAnime($conn, $anime, $columns) {
    if (empty($anime["mal_id"]) || empty($anime["title"])) {
        return false;
    }

    $malId     = (int)$anime["mal_id"];
    $title     = $anime["title"];
    $image     = $anime["images"]["jpg"]["large_image_url"] ?? $anime["images"]["jpg"]["image_url"] ?? "";
    $score     = (isset($anime["score"]) && is_numeric($anime["score"])) ? round((float)$anime["score"], 2) : null;
    $synopsis  = $anime["synopsis"] ?? "";
    $status    = $anime["status"] ?? "Ongoing";
    $typeAnime = $anime["type"] ?? "TV";

    if (empty($image)) {
        return false;
    }

    $stmt = $conn->prepare("SELECT * FROM anime_list WHERE mal_id = ? LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param("i", $malId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        $localId  = (int)$existing["id"];
        $oldScore = getEffectiveScore($existing);

        $fields = [
            "title"     => $title,
            "image_url" => $image,
            "synopsis"  => $synopsis,
            "status"    => $status,
            "type"      => $typeAnime
        ];

        if ($score !== null && $score > 0) {
            $fields["score"] = $score;
            if (in_array("rating", $columns)) {
                $fields["rating"] = $score;
            }
            if ($oldScore > 0 && abs($score - $oldScore) >= 0.01 && in_array("prev_rating", $columns)) {
                $fields["prev_rating"] = $oldScore;
            }
        }

        $updates = [];
        $values  = [];
        $types   = "";

        foreach ($fields as $col => $val) {
            if (!in_array($col, $columns)) continue;
            $updates[] = "`$col` = ?";
            $values[]  = $val;
            $types    .= is_numeric($val) ? "d" : "s";
        }

        if (!empty($updates)) {
            $sql  = "UPDATE anime_list SET " . implode(", ", $updates) . " WHERE id = ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $types   .= "i";
                $values[] = $localId;
                $stmt->bind_param($types, ...$values);
                $stmt->execute();
                $stmt->close();
            }
        }
        return $localId;
    }

    $fields = [
        "mal_id"    => $malId,
        "title"     => $title,
        "image_url" => $image,
        "score"     => $score,
        "synopsis"  => $synopsis,
        "status"    => $status,
        "type"      => $typeAnime
    ];
    if (in_array("rating", $columns)) {
        $fields["rating"] = $score;
    }

    $fieldNames   = [];
    $placeholders = [];
    $insertValues = [];
    $types        = "";

    foreach ($fields as $col => $val) {
        if (!in_array($col, $columns)) continue;
        $fieldNames[]   = "`$col`";
        $placeholders[] = "?";
        $insertValues[] = $val;
        $types         .= (is_numeric($val) && $val !== null) ? "d" : "s";
    }

    $sql  = "INSERT INTO anime_list (" . implode(", ", $fieldNames) . ") VALUES (" . implode(", ", $placeholders) . ")";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;

    $stmt->bind_param($types, ...$insertValues);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }

    $localId = (int)$conn->insert_id;
    $stmt->close();
    return $localId;
}

// ============================================================
// ROUTE 1: SINKRONISASI SKOR & STATUS MYANIMELIST
// ============================================================
$action = $_GET["action"] ?? "";

if ($action === "sync_mal") {
    $force   = isset($_GET["force"]) && $_GET["force"] === "1";
    $animeId = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

    if ($animeId > 0) {
        $where = "WHERE id = $animeId";
    } elseif ($force) {
        $where = "ORDER BY id DESC LIMIT 15";
    } else {
        $where = "WHERE status IS NULL OR status = '' OR mal_synced_at IS NULL OR mal_synced_at < (NOW() - INTERVAL 6 HOUR) ORDER BY id DESC LIMIT 5";
    }

    $res    = $conn->query("SELECT * FROM anime_list $where");
    $synced = [];

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id       = (int)$row["id"];
            $title    = trim($row["title"] ?? "");
            $savedMal = !empty($row["mal_id"]) ? (int)$row["mal_id"] : 0;
            $oldScore = getEffectiveScore($row);

            $item = searchMalSmart($title, $savedMal);

            if ($item) {
                $newMalId  = (int)($item["mal_id"] ?? $savedMal);
                $newScore  = (isset($item["score"]) && is_numeric($item["score"])) ? round((float)$item["score"], 2) : null;
                $newStatus = !empty($item["status"]) ? $conn->real_escape_string($item["status"]) : "Ongoing";
                $newType   = !empty($item["type"]) ? $conn->real_escape_string($item["type"]) : "TV";

                $extraSet = "status = '$newStatus', type = '$newType', ";

                if ($newScore !== null && $newScore > 0) {
                    $prevSql   = ($oldScore > 0 && abs($newScore - $oldScore) >= 0.01) ? "prev_rating = '$oldScore'," : "";
                    $ratingSql = in_array("rating", $columns) ? "rating = '$newScore'," : "";
                    $conn->query("UPDATE anime_list SET $extraSet $prevSql $ratingSql score = '$newScore', mal_id = '$newMalId', mal_synced_at = NOW() WHERE id = $id");
                } else {
                    $ratingSql = (in_array("rating", $columns) && $oldScore > 0) ? "rating = '$oldScore'," : "";
                    $conn->query("UPDATE anime_list SET $extraSet $ratingSql mal_id = '$newMalId', mal_synced_at = NOW() WHERE id = $id");
                }
            } else {
                // Fallback jika judul tidak ditemukan di MAL anime: isi status default agar tag tetap tampil
                $fallbackStatus = !empty($row["status"]) ? $conn->real_escape_string($row["status"]) : "Ongoing";
                $fallbackType   = !empty($row["type"]) ? $conn->real_escape_string($row["type"]) : "TV";
                $conn->query("UPDATE anime_list SET status = '$fallbackStatus', type = '$fallbackType', mal_synced_at = NOW() WHERE id = $id");
            }

            $updatedRes = $conn->query("SELECT * FROM anime_list WHERE id = $id LIMIT 1");
            if ($updatedRes && $updatedRow = $updatedRes->fetch_assoc()) {
                $synced[] = formatAnimeRow($updatedRow);
            }

            usleep(350000);
        }
    }

    echo json_encode([
        "status"       => "success",
        "synced_count" => count($synced),
        "data"         => $synced
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $conn->close();
    exit;
}

// ============================================================
// ROUTE 2: FETCH KATALOG JIKAN API
// ============================================================
$type = $_GET["type"] ?? "popular";
$page = max(1, min((int)($_GET["page"] ?? 1), 100));
$endpoint = "";

switch ($type) {
    case "popular":
        $endpoint = "top/anime?filter=bypopularity&page=$page&limit=24&sfw=true";
        break;
    case "latest":
        $endpoint = "seasons/now?page=$page&limit=24&sfw=true";
        break;
    case "search":
        $keyword = trim($_GET["q"] ?? "");
        if ($keyword === "") {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Masukkan judul anime"]);
            exit;
        }
        $endpoint = "anime?q=" . urlencode($keyword) . "&page=$page&limit=24&sfw=true";
        break;
    case "detail":
        $malId = (int)($_GET["id"] ?? 0);
        if ($malId <= 0) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "ID anime tidak valid"]);
            exit;
        }
        $endpoint = "anime/$malId/full";
        break;
    default:
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Jenis API tidak dikenal"]);
        exit;
}

$result = getJikan($endpoint, 20);
if (!$result) {
    http_response_code(502);
    echo json_encode(["status" => "error", "message" => "Gagal mengambil data Jikan API. Coba lagi nanti."]);
    exit;
}

$data   = ($type === "detail") ? [$result["data"]] : $result["data"];
$output = [];

foreach ($data as $anime) {
    $localId = saveAnime($conn, $anime, $columns);
    if ($localId) {
        $rowRes = $conn->query("SELECT * FROM anime_list WHERE id = $localId LIMIT 1");
        $rowDb  = $rowRes ? $rowRes->fetch_assoc() : [];
        $output[] = [
            "id"        => $localId,
            "mal_id"    => (int)$anime["mal_id"],
            "title"     => $anime["title"] ?? "",
            "image_url" => $anime["images"]["jpg"]["large_image_url"] ?? $anime["images"]["jpg"]["image_url"] ?? "",
            "score"     => $rowDb["score"] ?? $anime["score"] ?? null,
            "status"    => $rowDb["status"] ?? $anime["status"] ?? "Ongoing",
            "synopsis"  => $anime["synopsis"] ?? ""
        ];
    }
}

echo json_encode([
    "status" => "success",
    "type"   => $type,
    "page"   => $page,
    "total"  => count($output),
    "data"   => $output
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$conn->close();
?>