<?php
// funtion.php - Kumpulan fungsi helper & Koneksi Database

// 1. KONEKSI DATABASE
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime"; // Disamakan dengan phpMyAdmin

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// 1.1 TAMBAHAN: Fungsi query universal untuk mengatasi error pemanggilan query
function query($sql) {
    global $conn;
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        die("Query Error: " . mysqli_error($conn));
    }
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

// 2. Fungsi untuk mengambil semua daftar anime dari API lokal
function getAllAnime() {
    $apiUrl = "http://localhost/api-anime.php";
    $response = @file_get_contents($apiUrl);
    
    if (!$response) {
        return [];
    }
    
    $result = json_decode($response, true);
    return $result['data'] ?? [];
}

// 3. Fungsi untuk mengambil detail anime berdasarkan ID
function getAnimeDetail($id) {
    $apiUrl = "http://localhost/api-anime.php?id=" . intval($id);
    $response = @file_get_contents($apiUrl);
    
    if (!$response) {
        return null;
    }
    
    $result = json_decode($response, true);
    return $result['data'] ?? null;
}

// 4. Fungsi untuk memotong teks sinopsis yang terlalu panjang
function limitText($text, $limit = 150) {
    if (strlen($text) <= $limit) {
        return $text;
    }
    return substr($text, 0, $limit) . '...';
}


// ==========================================
// MANAJEMEN GENRE
// ==========================================

// Mengambil semua daftar genre dari database
function getAllGenres() {
    global $conn; 
    $result = mysqli_query($conn, "SELECT * FROM genres ORDER BY nama_genre ASC");
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

// Menambah genre baru
function tambahGenre($data) {
    global $conn;
    $nama_genre = htmlspecialchars($data['nama_genre']);
    
    if (empty($nama_genre)) {
        return 0;
    }

    $query = "INSERT INTO genres (nama_genre) VALUES ('$nama_genre')";
    mysqli_query($conn, $query);

    return mysqli_affected_rows($conn);
}

// Menghapus genre
function hapusGenre($id) {
    global $conn;
    mysqli_query($conn, "DELETE FROM genres WHERE id = $id");
    return mysqli_affected_rows($conn);
}

// Fungsi untuk menyimpan genre anime (dipanggil saat tambah/edit anime)
function saveAnimeGenres($conn, $anime_id, $genres_arr) {
    // Hapus dulu relasi lama agar tidak duplikat saat proses update/edit
    mysqli_query($conn, "DELETE FROM anime_genres WHERE anime_id = '$anime_id'");

    // Jika ada genre yang dipilih, masukkan satu per satu ke database
    if (!empty($genres_arr)) {
        foreach ($genres_arr as $genre_id) {
            $genre_id = mysqli_real_escape_string($conn, $genre_id);
            mysqli_query($conn, "INSERT INTO anime_genres (anime_id, genre_id) VALUES ('$anime_id', '$genre_id')");
        }
    }
}

// Fungsi untuk mengambil daftar genre yang dimiliki oleh suatu anime (biasanya untuk halaman detail atau edit)
function getGenresByAnimeId($conn, $anime_id) {
    $query = mysqli_query($conn, "SELECT g.* FROM genres g 
                                   JOIN anime_genres ag ON g.id = ag.genre_id 
                                   WHERE ag.anime_id = '$anime_id'");
    $genres = [];
    while ($row = mysqli_fetch_assoc($query)) {
        $genres[] = $row;
    }
    return $genres;
}

// Fungsi untuk memformat waktu menjadi "X jam lalu", "X menit lalu", dll.
function timeAgo($timestamp) {
    $time_ago = strtotime($timestamp);
    $current_time = time();
    $time_difference = $current_time - $time_ago;
    $seconds = $time_difference;
    
    $minutes = round($seconds / 60); // value 60 is seconds
    $hours = round($seconds / 3600); // value 3600 is 60 minutes
    $days = round($seconds / 86400); // 86400 = 24 * 60 * 60
    
    if ($seconds <= 60) {
        return "Baru saja";
    } else if ($minutes <= 60) {
        return "$minutes menit lalu";
    } else if ($hours <= 24) {
        return "$hours jam lalu";
    } else {
        $days = round($seconds / 86400);
        return "$days hari lalu";
    }
}

// Fungsi untuk mengambil data riwayat tontonan berdasarkan user yang login
function getWatchHistory($conn, $user_id, $limit = 5) {
    // Pastikan hanya mengambil riwayat milik user_id yang sedang aktif
    $user_id = intval($user_id);
    $query = mysqli_query($conn, "SELECT wh.*, a.title, a.image_url 
                                   FROM watch_history wh 
                                   JOIN anime_list a ON wh.anime_id = a.id 
                                   WHERE wh.user_id = $user_id 
                                   ORDER BY wh.updated_at DESC LIMIT $limit");
    $history = [];
    while ($row = mysqli_fetch_assoc($query)) {
        $history[] = $row;
    }
    return $history;
}

// Daftar Tingkatan Rank dari F sampai SSS+
function getRankList() {
    return [
        ['rank' => 'F',    'title' => 'Warga Sipil',        'min_xp' => 0,      'color' => 'text-slate-400 border-slate-500/40 bg-slate-500/10'],
        ['rank' => 'E',    'title' => 'Petualang Pemula',   'min_xp' => 100,    'color' => 'text-stone-300 border-stone-400/40 bg-stone-500/10'],
        ['rank' => 'D',    'title' => 'Penjelajah Anime',   'min_xp' => 300,    'color' => 'text-emerald-400 border-emerald-500/40 bg-emerald-500/10'],
        ['rank' => 'C',    'title' => 'Otaku Sejati',       'min_xp' => 700,    'color' => 'text-teal-400 border-teal-500/40 bg-teal-500/10'],
        ['rank' => 'B',    'title' => 'Wibu Elite',         'min_xp' => 1500,   'color' => 'text-sky-400 border-sky-500/40 bg-sky-500/10'],
        ['rank' => 'A',    'title' => 'Master Marathon',    'min_xp' => 3000,   'color' => 'text-indigo-400 border-indigo-500/40 bg-indigo-500/10'],
        ['rank' => 'S',    'title' => 'Legenda Isekai',     'min_xp' => 6000,   'color' => 'text-purple-400 border-purple-500/40 bg-purple-500/10'],
        ['rank' => 'SS',   'title' => 'Overlord Anime',     'min_xp' => 12000,  'color' => 'text-pink-400 border-pink-500/40 bg-pink-500/10'],
        ['rank' => 'SSS',  'title' => 'Dewa Dimensi',       'min_xp' => 25000,  'color' => 'text-amber-400 border-amber-500/40 bg-amber-500/10'],
        ['rank' => 'SSS+', 'title' => 'Sang Pencipta',      'min_xp' => 50000,  'color' => 'text-red-400 border-red-500/50 bg-gradient-to-r from-amber-500/20 via-red-500/20 to-pink-500/20'],
    ];
}

// Menghitung detail Rank saat ini & progress ke Rank berikutnya berdasarkan XP
function getUserRankData($xp) {
    $xp = max(0, (int)$xp);
    $ranks = getRankList();
    $currentIndex = 0;

    foreach ($ranks as $index => $r) {
        if ($xp >= $r['min_xp']) {
            $currentIndex = $index;
        } else {
            break;
        }
    }

    $current = $ranks[$currentIndex];
    $next = $ranks[$currentIndex + 1] ?? null;

    if ($next) {
        $xpInLevel = $xp - $current['min_xp'];
        $xpNeeded  = $next['min_xp'] - $current['min_xp'];
        $percent   = min(100, round(($xpInLevel / $xpNeeded) * 100, 1));
    } else {
        // Sudah mencapai Rank tertinggi (SSS+)
        $percent = 100;
    }

    return [
        'rank'       => $current['rank'],
        'title'      => $current['title'],
        'color'      => $current['color'],
        'current_xp' => $xp,
        'next_rank'  => $next['rank'] ?? 'MAX',
        'next_xp'    => $next['min_xp'] ?? $xp,
        'percent'    => $percent
    ];
}

// Fungsi untuk menambah XP saat user menonton & otomatis update kolom 'level' di DB
function addWatchExp($conn, $user_id, $xp_gain = 10) {
    $user_id = (int)$user_id;
    $xp_gain = (int)$xp_gain;
    if ($user_id <= 0 || $xp_gain <= 0) return false;

    mysqli_query($conn, "UPDATE users SET xp = COALESCE(xp, 0) + $xp_gain WHERE id = $user_id");

    // Sinkronkan nama rank terbaru ke kolom 'level' di database
    $res = mysqli_query($conn, "SELECT xp FROM users WHERE id = $user_id LIMIT 1");
    if ($res && $row = mysqli_fetch_assoc($res)) {
        $rankInfo = getUserRankData($row['xp']);
        $newRankLabel = mysqli_real_escape_string($conn, "Rank " . $rankInfo['rank'] . " - " . $rankInfo['title']);
        mysqli_query($conn, "UPDATE users SET level = '$newRankLabel' WHERE id = $user_id");
        return $rankInfo;
    }
    return false;
}

?>