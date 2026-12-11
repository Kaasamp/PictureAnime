<?php
require_once __DIR__ . '/session_config.php';
ob_start();
header("Content-Type: application/json; charset=UTF-8");

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = @mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    ob_clean();
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Koneksi database gagal"]);
    exit;
}
mysqli_set_charset($conn, "utf8mb4");

if (file_exists('funtion.php')) {
    require_once 'funtion.php';
    if (function_exists('ensureBorderSchema')) {
        ensureBorderSchema($conn);
    }
}

$userId = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$action = $_GET['action'] ?? 'fetch';

if ($action === 'send') {
    if (empty($userId)) {
        ob_clean();
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => "Silakan login terlebih dahulu untuk mengirim pesan."]);
        exit;
    }

    $uid     = (int)$userId;
    $message = trim($_POST['message'] ?? '');

    if ($message === '') {
        ob_clean();
        echo json_encode(["status" => "error", "message" => "Pesan tidak boleh kosong."]);
        exit;
    }

    if (mb_strlen($message) > 500) {
        $message = mb_substr($message, 0, 500);
    }

    $safeMsg = mysqli_real_escape_string($conn, $message);
    $insert  = mysqli_query($conn, "INSERT INTO global_chat (user_id, message) VALUES ('$uid', '$safeMsg')");

    if (!$insert) {
        ob_clean();
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Gagal menyimpan pesan."]);
        exit;
    }

    ob_clean();
    echo json_encode(["status" => "success", "id" => (int)mysqli_insert_id($conn)]);
    exit;
}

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
        $rankData   = function_exists('getUserRankData')
            ? getUserRankData((int)($row['xp'] ?? 0))
            : ['rank' => 'Member', 'gradient' => 'from-purple-500 to-pink-500'];

        $borderData = function_exists('getActiveBorderData')
            ? getActiveBorderData($conn, $row)
            : null;

        $avatarHtml = function_exists('renderAvatarWithFrame')
            ? renderAvatarWithFrame($row['avatar'] ?? '', $row['username'] ?? 'User', $borderData, 'sm', $rankData['gradient'])
            : '<div class="w-8 h-8 rounded-full bg-purple-600 text-white flex items-center justify-center text-xs font-bold">' . strtoupper(substr($row['username'] ?? 'U', 0, 1)) . '</div>';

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

ob_clean();
echo json_encode([
    "status"   => "success",
    "messages" => $messages
], JSON_UNESCAPED_UNICODE);