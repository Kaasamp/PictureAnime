<?php
require_once __DIR__ . '/session_config.php';
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    exit('Koneksi gagal');
}

// Cek apakah user sedang login
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
if (!$user_id) {
    // Coba cari berdasarkan session username jika ada
    $username = $_SESSION['username'] ?? null;
    if ($username) {
        $res = mysqli_query($conn, "SELECT id FROM users WHERE username = '$username'");
        if ($row = mysqli_fetch_assoc($res)) {
            $user_id = $row['id'];
        }
    }
}

if ($user_id) {
    // Ambil data user saat ini
    $query = mysqli_query($conn, "SELECT xp, level FROM users WHERE id = '$user_id'");
    $user = mysqli_fetch_assoc($query);
    
    if ($user) {
        $current_xp = (int)$user['xp'];
        
        // Aturan: Nonton 29 menit naik 2 level (atau tambah XP yang setara, misal +200 XP)
        // Kita asumsikan setiap 1 level butuh 100 XP. Kalau naik 2 level bererti +200 XP.
        $tambah_xp = 200; 
        $new_xp = $current_xp + $tambah_xp;
        
        // Hitung level baru berdasarkan total XP
        // Contoh: < 300 = Otaku Pemula, < 600 = Wibu Menengah, < 1000 = Master Anime, dst.
        $new_level = "Otaku Pemula";
        if ($new_xp >= 1000) {
            $new_level = "Sepuh Anime (Legend)";
        } elseif ($new_xp >= 600) {
            $new_level = "Master Anime";
        } elseif ($new_xp >= 300) {
            $new_level = "Wibu Menengah";
        } else {
            $new_level = "Otaku Pemula";
        }
        
        // Update ke database
        mysqli_query($conn, "UPDATE users SET xp = '$new_xp', level = '$new_level' WHERE id = '$user_id'");
        echo json_encode(['status' => 'success', 'message' => 'XP dan Level berhasil bertambah!']);
    }
}
?>