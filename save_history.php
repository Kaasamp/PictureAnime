<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);

if (isset($_POST['anime_id']) && isset($_POST['episode_number'])) {
    $anime_id = intval($_POST['anime_id']);
    $episode_number = intval($_POST['episode_number']);
    $watch_time = intval($_POST['watch_time'] ?? 0);

    // Cek apakah riwayat anime & episode ini sudah ada
    $check = mysqli_query($conn, "SELECT id FROM watch_history WHERE anime_id = '$anime_id' AND episode_number = '$episode_number'");
    
    if (mysqli_num_rows($check) > 0) {
        mysqli_query($conn, "UPDATE watch_history SET watch_time = '$watch_time', updated_at = NOW() WHERE anime_id = '$anime_id' AND episode_number = '$episode_number'");
    } else {
        mysqli_query($conn, "INSERT INTO watch_history (anime_id, episode_number, watch_time, updated_at) VALUES ('$anime_id', '$episode_number', '$watch_time', NOW())");
    }
    echo "success";
}
?>