<?php
session_start();
header("Content-Type: application/json; charset=UTF-8");

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Koneksi database gagal"]);
    exit;
}
mysqli_set_charset($conn, "utf8mb4");

require_once 'funtion.php';
ensureBorderSchema($conn);

$userId = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$action = $_GET['action'] ?? 'fetch';

if ($action === 'send') {
    if (empty($userId)) {
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => "Silakan login terlebih dahulu untuk mengirim pesan."]);
        exit;
    }

    $uid     = (int)$userId;
    $message = trim($_POST['message'] ?? '');

    if ($message === '') {
        echo json_encode(["status" => "error", "message" => "Pesan tidak boleh kosong."]);
        exit;
    }

    if (mb_strlen($message) > 500) {
        $message = mb_substr($message, 0, 500);
    }

    $safeMsg = mysqli_real_escape_string($conn, $message);
    $insert  = mysqli_query($conn, "INSERT INTO global_chat (user_id, message) VALUES ('$uid', '$safeMsg')");

    if (!$insert) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Gagal menyimpan pesan."]);
        exit;
    }

    echo json_encode(["status" => "success", "id" => (int)mysqli_insert_id($conn)]);
    exit;
}

// Default: action === 'fetch'
$afterId = isset($_GET['after_id']) ? max(0, (int)$_GET['after_id']) : 0;

if ($afterId > 0) {
    $sql = "
        SELECT c.id, c.user_id, c.message, c.created_at,
               u.username, u.avatar, u.xp, u.role, u.active_border
        FROM global_chat c
        INNER JOIN users u ON u.id = c.user_id
        WHERE c.id > $afterId
        ORDER BY c.id ASC
        LIMIT 50
    ";
} else {
    $sql = "
        SELECT * FROM (
            SELECT c.id, c.user_id, c.message, c.created_at,
                   u.username, u.avatar, u.xp, u.role, u.active_border
            FROM global_chat c
            INNER JOIN users u ON u.id = c.user_id
            ORDER BY c.id DESC
            LIMIT 40
        ) sub
        ORDER BY id ASC
    ";
}

$res      = mysqli_query($conn, $sql);
$messages = [];

if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $rankData   = getUserRankData((int)($row['xp'] ?? 0));
        $borderData = getActiveBorderData($conn, $row);
        $avatarHtml = renderAvatarWithFrame(
            $row['avatar'] ?? '',
            $row['username'] ?? 'User',
            $borderData,
            'sm',
            $rankData['gradient']
        );

        $messages[] = [
            "id"          => (int)$row['id'],
            "username"    => $row['username'],
            "role"        => strtolower($row['role'] ?? 'member'),
            "rank"        => $rankData['rank'],
            "rank_badge"  => $rankData['gradient'],
            "avatar_html" => $avatarHtml,
            "message"     => $row['message'],
            "time"        => date("H:i", strtotime($row['created_at']))
        ];
    }
}

echo json_encode([
    "status"   => "success",
    "messages" => $messages
], JSON_UNESCAPED_UNICODE);