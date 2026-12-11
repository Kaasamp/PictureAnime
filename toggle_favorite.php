<?php
require_once __DIR__ . '/session_config.php';
header('Content-Type: application/json');
require_once 'funtion.php';

if (!isset($conn) || !$conn) {
    $conn = mysqli_connect("localhost", "root", "", "db_picteranime");
    if (!$conn) {
        echo json_encode(['status' => 'error', 'message' => 'Koneksi database gagal.']);
        exit;
    }
}

$user_id = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['status' => 'unauthorized', 'message' => 'Silakan login terlebih dahulu untuk menyimpan favorit!']);
    exit;
}

$anime_id  = trim((string)($_POST['anime_id'] ?? ''));
$title     = trim((string)($_POST['title'] ?? ''));
$image_url = trim((string)($_POST['image_url'] ?? ''));
$score     = trim((string)($_POST['score'] ?? '8.5'));

if ($anime_id === '' || $title === '') {
    echo json_encode(['status' => 'error', 'message' => 'Data anime tidak lengkap.']);
    exit;
}

// Cek apakah sudah ada di favorit user
$cek = $conn->prepare("SELECT id FROM favorites WHERE user_id = ? AND anime_id = ? LIMIT 1");
$cek->bind_param("is", $user_id, $anime_id);
$cek->execute();
$res = $cek->get_result();

if ($res && $res->num_rows > 0) {
    // Hapus dari favorit
    $row = $res->fetch_assoc();
    $cek->close();

    $del = $conn->prepare("DELETE FROM favorites WHERE id = ?");
    $del->bind_param("i", $row['id']);
    $del->execute();
    $del->close();

    echo json_encode(['status' => 'removed', 'message' => 'Dihapus dari daftar favorit.']);
} else {
    $cek->close();

    // Tambahkan ke favorit
    $ins = $conn->prepare("INSERT INTO favorites (user_id, anime_id, title, image_url, score) VALUES (?, ?, ?, ?, ?)");
    $ins->bind_param("issss", $user_id, $anime_id, $title, $image_url, $score);

    if ($ins->execute()) {
        $ins->close();
        echo json_encode(['status' => 'added', 'message' => 'Berhasil ditambahkan ke favorit!']);
    } else {
        $ins->close();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan ke favorit.']);
    }
}
?>