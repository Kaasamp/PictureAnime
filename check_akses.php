<?php
// check_access.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function checkUserAdAccess($conn, $anime_id, $episode_number) {
    $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
    
    // Jika belum login, biarkan atau arahkan ke login (sesuaikan sistem web kamu)
    if (!$user_id) {
        header("Location: login.php");
        exit;
    }

    $check_ad = mysqli_query($conn, "SELECT ad_expires_at FROM users WHERE id = '$user_id'");
    if ($check_ad && $row_ad = mysqli_fetch_assoc($check_ad)) {
        $ad_expires = $row_ad['ad_expires_at'];
        $current_time = date('Y-m-d H:i:s');
        
        // Jika belum pernah nonton iklan atau waktu 30 menitnya sudah habis
        if (empty($ad_expires) || $current_time > $ad_expires) {
            // Lempar ke halaman iklan dengan membawa parameter anime dan episode yang dituju
            header("Location: watch_ad.php?id=$anime_id&ep=$episode_number");
            exit;
        }
    }
}
?>