<?php
// funtion.php - Kumpulan fungsi helper & Koneksi Database

// 1. KONEKSI DATABASE
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// 1.1 Fungsi query universal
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
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $basePath = rtrim(dirname($_SERVER['PHP_SELF'] ?? ''), '/\\');
    $apiUrl   = $protocol . "://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basePath . "/api-anime.php";
    $response = @file_get_contents($apiUrl);

    if (!$response) {
        return [];
    }

    $result = json_decode($response, true);
    return $result['data'] ?? [];
}

// 3. Fungsi untuk mengambil detail anime berdasarkan ID
function getAnimeDetail($id) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $basePath = rtrim(dirname($_SERVER['PHP_SELF'] ?? ''), '/\\');
    $apiUrl   = $protocol . "://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basePath . "/api-anime.php?id=" . intval($id);
    $response = @file_get_contents($apiUrl);

    if (!$response) {
        return null;
    }

    $result = json_decode($response, true);
    return $result['data'] ?? null;
}

// 4. Fungsi untuk memotong teks sinopsis yang terlalu panjang
function limitText($text, $limit = 150) {
    $text = (string)$text;
    if (strlen($text) <= $limit) {
        return $text;
    }
    return substr($text, 0, $limit) . '...';
}


// ==========================================
// MANAJEMEN GENRE
// ==========================================

function getAllGenres() {
    global $conn;
    $result = mysqli_query($conn, "SELECT * FROM genres ORDER BY nama_genre ASC");
    $rows = [];
    while ($result && $row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

function tambahGenre($data) {
    global $conn;
    $nama_genre = htmlspecialchars(trim($data['nama_genre'] ?? ''));

    if ($nama_genre === '') {
        return 0;
    }

    $safe = mysqli_real_escape_string($conn, $nama_genre);
    mysqli_query($conn, "INSERT INTO genres (nama_genre) VALUES ('$safe')");

    return mysqli_affected_rows($conn);
}

function hapusGenre($id) {
    global $conn;
    $id = intval($id);
    mysqli_query($conn, "DELETE FROM genres WHERE id = $id");
    return mysqli_affected_rows($conn);
}

function saveAnimeGenres($conn, $anime_id, $genres_arr) {
    $anime_id = mysqli_real_escape_string($conn, (string)$anime_id);
    mysqli_query($conn, "DELETE FROM anime_genres WHERE anime_id = '$anime_id'");

    if (!empty($genres_arr)) {
        foreach ($genres_arr as $genre_id) {
            $genre_id = mysqli_real_escape_string($conn, (string)$genre_id);
            mysqli_query($conn, "INSERT INTO anime_genres (anime_id, genre_id) VALUES ('$anime_id', '$genre_id')");
        }
    }
}

function getGenresByAnimeId($conn, $anime_id) {
    $anime_id = mysqli_real_escape_string($conn, (string)$anime_id);
    $query = mysqli_query($conn, "SELECT g.* FROM genres g 
                                   JOIN anime_genres ag ON g.id = ag.genre_id 
                                   WHERE ag.anime_id = '$anime_id'");
    $genres = [];
    while ($query && $row = mysqli_fetch_assoc($query)) {
        $genres[] = $row;
    }
    return $genres;
}

function timeAgo($timestamp) {
    $time_ago        = strtotime((string)$timestamp);
    $time_difference = time() - $time_ago;
    $seconds         = max(0, $time_difference);

    $minutes = round($seconds / 60);
    $hours   = round($seconds / 3600);
    $days    = round($seconds / 86400);

    if ($seconds <= 60) {
        return "Baru saja";
    } elseif ($minutes <= 60) {
        return "$minutes menit lalu";
    } elseif ($hours <= 24) {
        return "$hours jam lalu";
    } else {
        return "$days hari lalu";
    }
}


// ==========================================================
// RIWAYAT TONTONAN (MENDUKUNG ANIME API & DATABASE)
// ==========================================================

// Auto-setup kolom anime_slug, title, dan image_url pada tabel watch_history
function ensureWatchHistorySchema($conn) {
    static $checked = false;
    if ($checked || !$conn) return;
    $checked = true;

    $tblCheck = mysqli_query($conn, "SHOW TABLES LIKE 'watch_history'");
    if (!$tblCheck || mysqli_num_rows($tblCheck) === 0) return;

    $colSlug = mysqli_query($conn, "SHOW COLUMNS FROM watch_history LIKE 'anime_slug'");
    if ($colSlug && mysqli_num_rows($colSlug) === 0) {
        mysqli_query($conn, "ALTER TABLE watch_history 
            MODIFY anime_id INT(11) NULL DEFAULT NULL,
            ADD COLUMN anime_slug VARCHAR(255) NULL DEFAULT NULL AFTER anime_id,
            ADD COLUMN title VARCHAR(255) NULL DEFAULT NULL AFTER anime_slug,
            ADD COLUMN image_url TEXT NULL DEFAULT NULL AFTER title");
    }
}

// Simpan / perbarui riwayat tontonan user (mendukung slug API maupun id DB)
function saveWatchHistory($conn, $userId, array $data) {
    ensureWatchHistorySchema($conn);
    $userId = (int)$userId;
    if ($userId <= 0) return false;

    $animeId   = !empty($data['anime_id']) ? (int)$data['anime_id'] : null;
    $animeSlug = trim((string)($data['anime_slug'] ?? ''));
    $title     = mysqli_real_escape_string($conn, trim((string)($data['title'] ?? 'Tanpa Judul')));
    $imageUrl  = mysqli_real_escape_string($conn, trim((string)($data['image_url'] ?? '')));
    $episode   = mysqli_real_escape_string($conn, trim((string)($data['episode'] ?? '1')));
    $watchTime = (int)($data['watch_time'] ?? 0);

    if ($animeSlug !== '') {
        $safeSlug = mysqli_real_escape_string($conn, $animeSlug);
        $cek = mysqli_query($conn, "SELECT id FROM watch_history WHERE user_id = $userId AND anime_slug = '$safeSlug' LIMIT 1");

        if ($cek && mysqli_num_rows($cek) > 0) {
            $row = mysqli_fetch_assoc($cek);
            return mysqli_query($conn, "UPDATE watch_history 
                SET episode_number = '$episode', title = '$title', image_url = '$imageUrl', watch_time = $watchTime, updated_at = NOW() 
                WHERE id = " . (int)$row['id']);
        }

        return mysqli_query($conn, "INSERT INTO watch_history (user_id, anime_id, anime_slug, title, image_url, episode_number, watch_time, updated_at) 
            VALUES ($userId, NULL, '$safeSlug', '$title', '$imageUrl', '$episode', $watchTime, NOW())");
    }

    if ($animeId !== null) {
        $cek = mysqli_query($conn, "SELECT id FROM watch_history WHERE user_id = $userId AND anime_id = $animeId LIMIT 1");

        if ($cek && mysqli_num_rows($cek) > 0) {
            $row = mysqli_fetch_assoc($cek);
            return mysqli_query($conn, "UPDATE watch_history 
                SET episode_number = '$episode', watch_time = $watchTime, updated_at = NOW() 
                WHERE id = " . (int)$row['id']);
        }

        return mysqli_query($conn, "INSERT INTO watch_history (user_id, anime_id, episode_number, watch_time, updated_at) 
            VALUES ($userId, $animeId, '$episode', $watchTime, NOW())");
    }

    return false;
}

// Ambil riwayat tontonan user (gabungan API & Database)
function getWatchHistory($conn, $user_id, $limit = 5) {
    ensureWatchHistorySchema($conn);
    $user_id = intval($user_id);
    $limit   = intval($limit);

    $sql = "SELECT 
                wh.id,
                wh.user_id,
                wh.anime_id,
                wh.anime_slug,
                COALESCE(NULLIF(wh.title, ''), a.title, 'Tanpa Judul') AS title,
                COALESCE(NULLIF(wh.image_url, ''), a.image_url, 'https://placehold.co/300x420/131b2e/8b5cf6?text=PicterAnime') AS image_url,
                wh.episode_number AS episode,
                wh.watch_time,
                wh.updated_at
            FROM watch_history wh
            LEFT JOIN anime_list a ON wh.anime_id = a.id
            WHERE wh.user_id = $user_id
            ORDER BY wh.updated_at DESC
            LIMIT $limit";

    $query   = mysqli_query($conn, $sql);
    $history = [];
    while ($query && $row = mysqli_fetch_assoc($query)) {
        $row['detail_url'] = !empty($row['anime_slug'])
            ? 'detail.php?slug=' . urlencode($row['anime_slug'])
            : 'detail.php?id=' . intval($row['anime_id']);
        $history[] = $row;
    }
    return $history;
}


// ==========================================================
// SISTEM RANK & KOLEKSI BORDER AVATAR (RANK, MISI, BERBAYAR)
// ==========================================================

function ensureBorderSchema($conn) {
    static $checked = false;
    if ($checked || !$conn) return;
    $checked = true;

    $colCheck = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'active_border'");
    if ($colCheck && mysqli_num_rows($colCheck) === 0) {
        mysqli_query($conn, "ALTER TABLE users ADD COLUMN active_border VARCHAR(50) NULL DEFAULT NULL");
    }

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS user_borders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        border_id VARCHAR(50) NOT NULL,
        source VARCHAR(20) NOT NULL DEFAULT 'mission',
        unlocked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_border (user_id, border_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function getRankList() {
    return [
        ['rank' => 'F',    'title' => 'Warga Sipil',      'min_xp' => 0,     'icon' => 'fa-user',              'gradient' => 'from-slate-400 to-slate-600',                      'badge' => 'text-slate-300 bg-slate-500/15 border-slate-500/40',     'glow' => 'shadow-slate-500/20',   'ring' => 'border-slate-500/60',   'border_id' => 'rank_f'],
        ['rank' => 'E',    'title' => 'Petualang Pemula', 'min_xp' => 100,   'icon' => 'fa-compass',           'gradient' => 'from-amber-600 to-stone-500',                      'badge' => 'text-amber-200 bg-amber-700/20 border-amber-600/40',     'glow' => 'shadow-amber-700/25',   'ring' => 'border-amber-600/70',   'border_id' => 'rank_e'],
        ['rank' => 'D',    'title' => 'Penjelajah Anime', 'min_xp' => 300,   'icon' => 'fa-leaf',              'gradient' => 'from-emerald-400 to-teal-600',                     'badge' => 'text-emerald-300 bg-emerald-500/15 border-emerald-500/40','glow' => 'shadow-emerald-500/40', 'ring' => 'border-emerald-400',    'border_id' => 'rank_d'],
        ['rank' => 'C',    'title' => 'Otaku Sejati',     'min_xp' => 700,   'icon' => 'fa-bolt',              'gradient' => 'from-cyan-400 to-blue-600',                        'badge' => 'text-cyan-300 bg-cyan-500/15 border-cyan-500/40',        'glow' => 'shadow-cyan-500/45',    'ring' => 'border-cyan-400',       'border_id' => 'rank_c'],
        ['rank' => 'B',    'title' => 'Wibu Elite',       'min_xp' => 1500,  'icon' => 'fa-gem',               'gradient' => 'from-blue-400 to-indigo-600',                      'badge' => 'text-blue-300 bg-blue-500/15 border-blue-500/40',        'glow' => 'shadow-blue-500/50',    'ring' => 'border-blue-400',       'border_id' => 'rank_b'],
        ['rank' => 'A',    'title' => 'Master Marathon',  'min_xp' => 3000,  'icon' => 'fa-fire-flame-curved', 'gradient' => 'from-violet-400 to-purple-600',                    'badge' => 'text-violet-300 bg-violet-500/15 border-violet-500/40',  'glow' => 'shadow-violet-500/55',  'ring' => 'border-violet-400',     'border_id' => 'rank_a'],
        ['rank' => 'S',    'title' => 'Legenda Isekai',   'min_xp' => 6000,  'icon' => 'fa-star',              'gradient' => 'from-fuchsia-400 via-purple-500 to-pink-600',      'badge' => 'text-fuchsia-300 bg-fuchsia-500/20 border-fuchsia-400/50','glow' => 'shadow-fuchsia-500/60', 'ring' => 'border-fuchsia-400',    'border_id' => 'rank_s'],
        ['rank' => 'SS',   'title' => 'Overlord Anime',   'min_xp' => 12000, 'icon' => 'fa-dragon',            'gradient' => 'from-rose-400 via-pink-500 to-amber-500',          'badge' => 'text-rose-200 bg-rose-500/20 border-rose-400/50',        'glow' => 'shadow-rose-500/65',    'ring' => 'border-rose-400',       'border_id' => 'rank_ss'],
        ['rank' => 'SSS',  'title' => 'Dewa Dimensi',     'min_xp' => 25000, 'icon' => 'fa-crown',             'gradient' => 'from-amber-300 via-yellow-400 to-orange-500',      'badge' => 'text-amber-200 bg-amber-500/20 border-amber-400/60',     'glow' => 'shadow-amber-400/70',   'ring' => 'border-amber-400',      'border_id' => 'rank_sss'],
        ['rank' => 'SSS+', 'title' => 'Sang Pencipta',    'min_xp' => 50000, 'icon' => 'fa-sun',               'gradient' => 'from-amber-200 via-rose-400 to-violet-500',        'badge' => 'text-amber-100 bg-amber-500/25 border-amber-300/70',     'glow' => 'shadow-amber-400/80',   'ring' => 'border-amber-300',      'border_id' => 'rank_sssp'],
    ];
}

function getAllAvatarBorders() {
    return [
        // --- KATEGORI 1: HADIAH RANK ---
        'rank_f' => [
            'id' => 'rank_f', 'name' => 'Basic Citizen', 'category' => 'rank', 'req_rank' => 'F', 'min_xp' => 0,
            'desc' => 'Border standar bawaan semua member.',
            'frame_bg' => 'bg-slate-600', 'frame_anim' => '', 'ornament' => ''
        ],
        'rank_e' => [
            'id' => 'rank_e', 'name' => 'Bronze Explorer', 'category' => 'rank', 'req_rank' => 'E', 'min_xp' => 100,
            'desc' => 'Terbuka otomatis saat mencapai Rank E (100 XP).',
            'frame_bg' => 'bg-gradient-to-tr from-amber-700 via-stone-400 to-amber-600', 'frame_anim' => '', 'ornament' => ''
        ],
        'rank_d' => [
            'id' => 'rank_d', 'name' => 'Emerald Spirit', 'category' => 'rank', 'req_rank' => 'D', 'min_xp' => 300,
            'desc' => 'Terbuka otomatis saat mencapai Rank D (300 XP).',
            'frame_bg' => 'bg-gradient-to-tr from-emerald-500 via-teal-300 to-emerald-600', 'frame_anim' => 'shadow-[0_0_15px_rgba(52,211,153,0.55)]', 'ornament' => ''
        ],
        'rank_c' => [
            'id' => 'rank_c', 'name' => 'Cyan Lightning', 'category' => 'rank', 'req_rank' => 'C', 'min_xp' => 700,
            'desc' => 'Terbuka otomatis saat mencapai Rank C (700 XP).',
            'frame_bg' => 'bg-gradient-to-tr from-cyan-400 via-sky-200 to-blue-600', 'frame_anim' => 'shadow-[0_0_18px_rgba(34,211,238,0.65)]', 'ornament' => ''
        ],
        'rank_b' => [
            'id' => 'rank_b', 'name' => 'Sapphire Vortex', 'category' => 'rank', 'req_rank' => 'B', 'min_xp' => 1500,
            'desc' => 'Terbuka otomatis saat mencapai Rank B (1.500 XP).',
            'frame_bg' => 'bg-gradient-to-r from-blue-500 via-indigo-400 to-cyan-400', 'frame_anim' => 'animate-[spin_8s_linear_infinite] shadow-[0_0_20px_rgba(99,102,241,0.7)]', 'ornament' => ''
        ],
        'rank_a' => [
            'id' => 'rank_a', 'name' => 'Amethyst Flame', 'category' => 'rank', 'req_rank' => 'A', 'min_xp' => 3000,
            'desc' => 'Terbuka otomatis saat mencapai Rank A (3.000 XP).',
            'frame_bg' => 'bg-gradient-to-r from-violet-600 via-fuchsia-400 to-purple-600', 'frame_anim' => 'animate-[spin_6s_linear_infinite] shadow-[0_0_22px_rgba(139,92,246,0.75)]', 'ornament' => ''
        ],
        'rank_s' => [
            'id' => 'rank_s', 'name' => 'Isekai Astral', 'category' => 'rank', 'req_rank' => 'S', 'min_xp' => 6000,
            'desc' => 'Terbuka otomatis saat mencapai Rank S (6.000 XP).',
            'frame_bg' => 'bg-gradient-to-tr from-fuchsia-500 via-amber-300 to-purple-600', 'frame_anim' => 'animate-[spin_5s_linear_infinite] shadow-[0_0_25px_rgba(217,70,239,0.8)]', 'ornament' => 'fa-star text-fuchsia-300'
        ],
        'rank_ss' => [
            'id' => 'rank_ss', 'name' => 'Crimson Overlord', 'category' => 'rank', 'req_rank' => 'SS', 'min_xp' => 12000,
            'desc' => 'Terbuka otomatis saat mencapai Rank SS (12.000 XP).',
            'frame_bg' => 'bg-gradient-to-tr from-rose-500 via-amber-300 to-pink-600', 'frame_anim' => 'animate-[spin_4s_linear_infinite] shadow-[0_0_28px_rgba(244,63,94,0.85)]', 'ornament' => 'fa-dragon text-rose-300'
        ],
        'rank_sss' => [
            'id' => 'rank_sss', 'name' => 'Sovereign Gold', 'category' => 'rank', 'req_rank' => 'SSS', 'min_xp' => 25000,
            'desc' => 'Terbuka otomatis saat mencapai Rank SSS (25.000 XP).',
            'frame_bg' => 'bg-gradient-to-tr from-amber-300 via-yellow-100 to-orange-500', 'frame_anim' => 'animate-[spin_3.5s_linear_infinite] shadow-[0_0_30px_rgba(251,191,36,0.9)]', 'ornament' => 'fa-crown text-amber-300'
        ],
        'rank_sssp' => [
            'id' => 'rank_sssp', 'name' => 'Celestial Creator', 'category' => 'rank', 'req_rank' => 'SSS+', 'min_xp' => 50000,
            'desc' => 'Terbuka otomatis saat mencapai Rank tertinggi SSS+ (50.000 XP).',
            'frame_bg' => 'bg-gradient-to-tr from-amber-300 via-rose-500 to-cyan-400', 'frame_anim' => 'animate-[spin_3s_linear_infinite] shadow-[0_0_35px_rgba(251,191,36,0.95)]', 'ornament' => 'fa-crown text-amber-200'
        ],

        // --- KATEGORI 2: HADIAH MISI ---
        'mission_avatar' => [
            'id' => 'mission_avatar', 'name' => 'Identitas Sejati', 'category' => 'mission',
            'mission_type' => 'has_avatar', 'mission_target' => 1,
            'desc' => 'Misi: Upload foto atau GIF profil kustom milikmu.',
            'frame_bg' => 'bg-gradient-to-tr from-teal-400 via-emerald-300 to-lime-400', 'frame_anim' => 'shadow-[0_0_16px_rgba(45,212,191,0.65)]', 'ornament' => 'fa-camera text-teal-300'
        ],
        'mission_first' => [
            'id' => 'mission_first', 'name' => 'First Episode', 'category' => 'mission',
            'mission_type' => 'watch_count', 'mission_target' => 1,
            'desc' => 'Misi: Tonton minimal 1 episode anime di PicterAnime.',
            'frame_bg' => 'bg-gradient-to-r from-sky-400 via-blue-500 to-indigo-400', 'frame_anim' => 'shadow-[0_0_16px_rgba(56,189,248,0.65)]', 'ornament' => 'fa-play text-sky-300'
        ],
        'mission_marathon' => [
            'id' => 'mission_marathon', 'name' => 'Maraton 5 Episode', 'category' => 'mission',
            'mission_type' => 'watch_count', 'mission_target' => 5,
            'desc' => 'Misi: Tonton total 5 episode anime.',
            'frame_bg' => 'bg-gradient-to-tr from-orange-500 via-amber-300 to-red-500', 'frame_anim' => 'animate-[spin_6s_linear_infinite] shadow-[0_0_20px_rgba(249,115,22,0.75)]', 'ornament' => 'fa-fire text-orange-400'
        ],
        'mission_hardcore' => [
            'id' => 'mission_hardcore', 'name' => 'Wibu No-Life (20 Ep)', 'category' => 'mission',
            'mission_type' => 'watch_count', 'mission_target' => 20,
            'desc' => 'Misi: Tonton total 20 episode anime.',
            'frame_bg' => 'bg-gradient-to-tr from-purple-500 via-pink-400 to-cyan-400', 'frame_anim' => 'animate-[spin_4.5s_linear_infinite] shadow-[0_0_24px_rgba(168,85,247,0.8)]', 'ornament' => 'fa-bolt text-purple-300'
        ],

        // --- KATEGORI 3: BERBAYAR / VIP EKSKLUSIF ---
        'paid_sakura' => [
            'id' => 'paid_sakura', 'name' => 'Sakura Blossom', 'category' => 'paid', 'price' => 'Rp 15.000',
            'desc' => 'Border eksklusif kelopak sakura pink bercahaya lembut.',
            'frame_bg' => 'bg-gradient-to-tr from-pink-400 via-rose-200 to-fuchsia-500', 'frame_anim' => 'animate-[spin_5s_linear_infinite] shadow-[0_0_25px_rgba(244,114,182,0.85)]', 'ornament' => 'fa-fan text-pink-300'
        ],
        'paid_cyber' => [
            'id' => 'paid_cyber', 'name' => 'Cyberpunk Edgerunner', 'category' => 'paid', 'price' => 'Rp 25.000',
            'desc' => 'Border neon kuning-cyan futuristik berputar cepat.',
            'frame_bg' => 'bg-gradient-to-r from-yellow-300 via-cyan-400 to-pink-500', 'frame_anim' => 'animate-[spin_3.5s_linear_infinite] shadow-[0_0_28px_rgba(34,211,238,0.9)]', 'ornament' => 'fa-microchip text-yellow-300'
        ],
        'paid_shadow' => [
            'id' => 'paid_shadow', 'name' => 'Shadow Monarch', 'category' => 'paid', 'price' => 'Rp 35.000',
            'desc' => 'Aura gelap ungu-biru milik Raja Bayangan.',
            'frame_bg' => 'bg-gradient-to-tr from-indigo-950 via-purple-500 to-blue-400', 'frame_anim' => 'animate-[spin_3s_linear_infinite] shadow-[0_0_32px_rgba(129,140,248,0.95)]', 'ornament' => 'fa-skull text-indigo-300'
        ],
        'paid_divine' => [
            'id' => 'paid_divine', 'name' => 'Divine Seraphim', 'category' => 'paid', 'price' => 'Rp 50.000',
            'desc' => 'Border kasta tertinggi dengan aura emas surgawi.',
            'frame_bg' => 'bg-gradient-to-tr from-amber-200 via-yellow-400 to-rose-400', 'frame_anim' => 'animate-[spin_2.5s_linear_infinite] shadow-[0_0_38px_rgba(253,224,71,1)]', 'ornament' => 'fa-crown text-yellow-200'
        ],
    ];
}

function getUserMissionProgress($conn, $userData, $border) {
    $type   = $border['mission_type'] ?? '';
    $target = (int)($border['mission_target'] ?? 1);
    $uid    = (int)($userData['id'] ?? 0);

    if ($type === 'has_avatar') {
        $done = (!empty($userData['avatar']) && file_exists($userData['avatar'])) ? 1 : 0;
        return ['current' => $done, 'target' => 1, 'completed' => ($done >= 1)];
    }

    if ($type === 'watch_count') {
        $count = 0;
        $tblCheck = mysqli_query($conn, "SHOW TABLES LIKE 'watch_history'");
        if ($tblCheck && mysqli_num_rows($tblCheck) > 0) {
            $res = mysqli_query($conn, "SELECT COUNT(*) as total FROM watch_history WHERE user_id = '$uid'");
            if ($res && $row = mysqli_fetch_assoc($res)) {
                $count = (int)$row['total'];
            }
        }
        $xpCount = (int)floor(((int)($userData['xp'] ?? 0)) / 25);
        $actual  = max($count, $xpCount);
        return ['current' => min($actual, $target), 'target' => $target, 'completed' => ($actual >= $target)];
    }

    return ['current' => 0, 'target' => $target, 'completed' => false];
}

function getUserUnlockedBorderIds($conn, $userData) {
    ensureBorderSchema($conn);
    $uid     = (int)($userData['id'] ?? 0);
    $xp      = (int)($userData['xp'] ?? 0);
    $isAdmin = (strtolower($userData['role'] ?? '') === 'admin');
    $all     = getAllAvatarBorders();

    if ($isAdmin) {
        return array_keys($all);
    }

    $unlocked = [];

    foreach ($all as $bId => $b) {
        if ($b['category'] === 'rank' && $xp >= (int)$b['min_xp']) {
            $unlocked[] = $bId;
        }
    }

    $res = mysqli_query($conn, "SELECT border_id FROM user_borders WHERE user_id = '$uid'");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $unlocked[] = $row['border_id'];
        }
    }

    return array_unique($unlocked);
}

function getUserRankData($xp) {
    $xp           = max(0, (int)$xp);
    $ranks        = getRankList();
    $currentIndex = 0;

    foreach ($ranks as $index => $r) {
        if ($xp >= $r['min_xp']) {
            $currentIndex = $index;
        } else {
            break;
        }
    }

    $current = $ranks[$currentIndex];
    $next    = $ranks[$currentIndex + 1] ?? null;

    if ($next) {
        $xpInLevel   = $xp - $current['min_xp'];
        $xpNeeded    = $next['min_xp'] - $current['min_xp'];
        $xpRemaining = $next['min_xp'] - $xp;
        $percent     = min(100, round(($xpInLevel / $xpNeeded) * 100, 1));
    } else {
        $xpRemaining = 0;
        $percent     = 100;
    }

    return [
        'rank'         => $current['rank'],
        'title'        => $current['title'],
        'icon'         => $current['icon'],
        'gradient'     => $current['gradient'],
        'badge'        => $current['badge'],
        'glow'         => $current['glow'],
        'ring'         => $current['ring'],
        'border_id'    => $current['border_id'],
        'current_xp'   => $xp,
        'next_rank'    => $next['rank'] ?? 'MAX',
        'next_xp'      => $next['min_xp'] ?? $xp,
        'xp_remaining' => $xpRemaining,
        'percent'      => $percent
    ];
}

function getActiveBorderData($conn, $userData) {
    ensureBorderSchema($conn);
    $all      = getAllAvatarBorders();
    $unlocked = getUserUnlockedBorderIds($conn, $userData);
    $rankData = getUserRankData((int)($userData['xp'] ?? 0));
    $chosenId = $userData['active_border'] ?? '';

    if (!empty($chosenId) && isset($all[$chosenId]) && in_array($chosenId, $unlocked)) {
        return $all[$chosenId];
    }

    return $all[$rankData['border_id']] ?? $all['rank_f'];
}

function renderAvatarWithFrame($avatarPath, $username, $borderData, $size = 'lg', $fallbackGradient = 'from-primaryNeon to-accentNeon') {
    $sizes = [
        'sm' => ['wrap' => 'w-8 h-8',          'pad' => 'p-[2px]',   'inner' => 'p-[1px]',   'text' => 'text-xs',   'ornament' => 'hidden'],
        'md' => ['wrap' => 'w-11 h-11',        'pad' => 'p-[2.5px]', 'inner' => 'p-[1.5px]', 'text' => 'text-base', 'ornament' => 'hidden'],
        'lg' => ['wrap' => 'w-32 h-32 mx-auto', 'pad' => 'p-[4px]',   'inner' => 'p-[3px]',   'text' => 'text-4xl',  'ornament' => 'flex']
    ];

    $s        = $sizes[$size] ?? $sizes['lg'];
    $frameBg  = $borderData['frame_bg'] ?? 'bg-slate-600';
    $frameAni = $borderData['frame_anim'] ?? '';
    $ornament = $borderData['ornament'] ?? '';
    $initial  = strtoupper(substr($username ?: 'U', 0, 1));
    $hasImg   = (!empty($avatarPath) && file_exists($avatarPath));

    $html = '<div class="relative ' . $s['wrap'] . ' flex-shrink-0 select-none">';

    if (!empty($ornament) && $s['ornament'] !== 'hidden') {
        $html .= '<div class="absolute -top-4 left-1/2 -translate-x-1/2 z-20 ' . $s['ornament'] . ' items-center justify-center drop-shadow-[0_2px_8px_rgba(251,191,36,0.8)] animate-bounce">';
        $html .= '<i class="fa-solid ' . htmlspecialchars($ornament) . ' text-lg"></i>';
        $html .= '</div>';
    }

    $html .= '<div class="absolute inset-0 rounded-full ' . $frameBg . ' ' . $frameAni . '"></div>';
    $html .= '<div class="relative w-full h-full rounded-full ' . $s['pad'] . '">';
    $html .= '<div class="w-full h-full rounded-full bg-white dark:bg-darkBg ' . $s['inner'] . '">';
    $html .= '<div class="w-full h-full rounded-full overflow-hidden bg-slate-200 dark:bg-slate-900 flex items-center justify-center">';

    if ($hasImg) {
        $html .= '<img src="' . htmlspecialchars($avatarPath) . '" alt="Avatar" class="w-full h-full object-cover">';
    } else {
        $html .= '<div class="w-full h-full flex items-center justify-center bg-gradient-to-tr ' . $fallbackGradient . ' text-white ' . $s['text'] . ' font-black">' . $initial . '</div>';
    }

    $html .= '</div></div></div></div>';
    return $html;
}

function addWatchExp($conn, $user_id, $xp_gain = 25) {
    $user_id = (int)$user_id;
    $xp_gain = (int)$xp_gain;
    if ($user_id <= 0 || $xp_gain <= 0) return false;

    mysqli_query($conn, "UPDATE users SET xp = COALESCE(xp, 0) + $xp_gain WHERE id = $user_id");

    $res = mysqli_query($conn, "SELECT xp FROM users WHERE id = $user_id LIMIT 1");
    if ($res && $row = mysqli_fetch_assoc($res)) {
        $rankInfo     = getUserRankData($row['xp']);
        $newRankLabel = mysqli_real_escape_string($conn, "Rank " . $rankInfo['rank'] . " - " . $rankInfo['title']);
        mysqli_query($conn, "UPDATE users SET level = '$newRankLabel' WHERE id = $user_id");
        return $rankInfo;
    }
    return false;
}

function fetchMovieListApi($page = 1) {
    $page = max(1, intval($page));
    $cacheDir = __DIR__ . '/cache_movie';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);

    $cacheFile = $cacheDir . '/page_' . $page . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 600) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached)) return $cached;
    }

    // Endpoint sesuai dokumentasi: /anime/stream/movie/:page?
    $url = "https://www.sankavollerei.web.id/anime/stream/movie/" . ($page > 1 ? $page : '');

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_USERAGENT      => 'PicterAnime/1.0'
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res !== false && $code === 200) {
        $decoded = json_decode($res, true);
        // Menyesuaikan struktur data response API
        $data = $decoded['data']['animeList'] ?? $decoded['data'] ?? [];
        if (!empty($data)) {
            @file_put_contents($cacheFile, json_encode($data));
            return $data;
        }
    }
    return [];
}