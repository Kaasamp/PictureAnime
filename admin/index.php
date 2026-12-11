<?php
require_once dirname(__DIR__) . '/session_config.php';
// Cek apakah sudah login dan rolenya admin
if (!isset($_SESSION['login']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Hubungkan ke file functions.php yang ada di folder luar (disesuaikan dengan nama file aslinya)
require '../funtion.php';

// Pastikan tabel banners sudah ada atau buat secara otomatis
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS banners (
  id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  synopsis TEXT NOT NULL,
  image_url TEXT NOT NULL,
  anime_id INT(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// ==================== MANAJEMEN USER ====================
if (isset($_POST['add_user'])) {
    $new_user = mysqli_real_escape_string($conn, $_POST['username']);
    $new_pass = mysqli_real_escape_string($conn, $_POST['password']);
    $new_role = $_POST['role'];

    $check = mysqli_query($conn, "SELECT * FROM users WHERE username = '$new_user'");
    if (mysqli_num_rows($check) > 0) {
        $error_user = "Username sudah digunakan!";
    } else {
        $query_insert = "INSERT INTO users (username, password, role) VALUES ('$new_user', '$new_pass', '$new_role')";
        if (mysqli_query($conn, $query_insert)) {
            $success_user = "Berhasil menambahkan pengguna baru!";
        } else {
            $error_user = "Gagal menambahkan pengguna.";
        }
    }
}

if (isset($_POST['update_role'])) {
    $id_user = $_POST['id'];
    $updated_role = $_POST['role'];
    mysqli_query($conn, "UPDATE users SET role = '$updated_role' WHERE id = '$id_user'");
    header("Location: index.php?tab=users");
    exit;
}

if (isset($_GET['delete_user'])) {
    $id_user = $_GET['delete_user'];
    $current_username = $_SESSION['username'];
    
    $check_user = mysqli_query($conn, "SELECT username FROM users WHERE id = '$id_user'");
    $row_del = mysqli_fetch_assoc($check_user);

    if ($row_del['username'] === $current_username) {
        $error_user = "Anda tidak dapat menghapus akun yang sedang digunakan saat ini!";
    } else {
        mysqli_query($conn, "DELETE FROM users WHERE id = '$id_user'");
        header("Location: index.php?tab=users");
        exit;
    }
}

// ==================== MANAJEMEN ANIME (Hapus) ====================
if (isset($_GET['delete_anime'])) {
    $id_anime = $_GET['delete_anime'];
    mysqli_query($conn, "DELETE FROM anime_list WHERE id = '$id_anime'");
    // Hapus juga episode & relasi genre terkait anime tersebut agar bersih
    mysqli_query($conn, "DELETE FROM episodes WHERE anime_id = '$id_anime'");
    mysqli_query($conn, "DELETE FROM anime_genres WHERE anime_id = '$id_anime'");
    header("Location: index.php?tab=anime");
    exit;
}

// ==================== MANAJEMEN GENRE ====================
if (isset($_POST['submit_genre'])) {
    $tambah_status = tambahGenre($_POST);
    if ($tambah_status > 0) {
        header("Location: index.php?tab=genres&success_genre=1");
        exit;
    } else {
        $error_genre = "Gagal menambahkan genre atau nama genre kosong.";
    }
}

if (isset($_GET['delete_genre'])) {
    $id_genre = intval($_GET['delete_genre']);
    hapusGenre($id_genre);
    header("Location: index.php?tab=genres");
    exit;
}

// ==================== MANAJEMEN BANNER ====================
if (isset($_POST['submit_banner'])) {
    $title     = mysqli_real_escape_string($conn, $_POST['title']);
    $synopsis  = mysqli_real_escape_string($conn, $_POST['synopsis']);
    $anime_id  = intval($_POST['anime_id']);

    $nama_file   = $_FILES['banner_img']['name'];
    $ukuran_file = $_FILES['banner_img']['size'];
    $error       = $_FILES['banner_img']['error'];
    $tmp_name    = $_FILES['banner_img']['tmp_name'];

    if ($error === 0) {
        $ekstensi_valid = ['jpg', 'jpeg', 'png', 'webp'];
        $ekstensi_file  = explode('.', $nama_file);
        $ekstensi_file  = strtolower(end($ekstensi_file));

        if (in_array($ekstensi_file, $ekstensi_valid)) {
            $nama_file_baru = uniqid() . '.' . $ekstensi_file;
            $tujuan = '../assets/img/banners/' . $nama_file_baru;

            if (!is_dir('../assets/img/banners/')) {
                mkdir('../assets/img/banners/', 0777, true);
            }

            if (move_uploaded_file($tmp_name, $tujuan)) {
                $query = "INSERT INTO banners (title, synopsis, image_url, anime_id) VALUES ('$title', '$synopsis', 'assets/img/banners/$nama_file_baru', $anime_id)";
                if (mysqli_query($conn, $query)) {
                    header("Location: index.php?tab=banner&success=1");
                    exit;
                } else {
                    $error_banner = "Gagal menyimpan ke database!";
                }
            } else {
                $error_banner = "Gagal mengupload gambar!";
            }
        } else {
            $error_banner = "Ekstensi file tidak valid! Gunakan JPG, JPEG, PNG, atau WEBP.";
        }
    } else {
        $error_banner = "Pilih gambar banner terlebih dahulu!";
    }
}

if (isset($_GET['delete_banner'])) {
    $id_banner = intval($_GET['delete_banner']);
    $q_img = mysqli_query($conn, "SELECT image_url FROM banners WHERE id = $id_banner");
    $data_img = mysqli_fetch_assoc($q_img);
    if ($data_img && file_exists('../' . $data_img['image_url'])) {
        unlink('../' . $data_img['image_url']);
    }
    mysqli_query($conn, "DELETE FROM banners WHERE id = $id_banner");
    header("Location: index.php?tab=banner");
    exit;
}

// Ambil data untuk tabel
$users_result  = mysqli_query($conn, "SELECT * FROM users ORDER BY id DESC");
$anime_result  = mysqli_query($conn, "SELECT * FROM anime_list ORDER BY id DESC");
$genres_list   = getAllGenres();
$banner_result = mysqli_query($conn, "SELECT * FROM banners ORDER BY id DESC");

// Tentukan tab aktif berdasarkan URL (?tab=...)
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'users';
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - PicterAnime</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        darkBg: '#0b0f19',
                        cardBg: '#131b2e',
                        primaryNeon: '#8b5cf6',
                        accentNeon: '#ec4899',
                    }
                }
            }
        }
    </script>
    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style> body { font-family: 'Inter', sans-serif; } </style>
</head>
<body class="bg-darkBg text-slate-100 min-h-screen">

    <!-- Navbar Admin -->
    <header class="bg-cardBg border-b border-slate-800 px-6 py-4 flex items-center justify-between shadow-md">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-primaryNeon to-accentNeon flex items-center justify-center shadow-lg shadow-primaryNeon/30">
                <i class="fa-solid fa-gauge text-white"></i>
            </div>
            <div>
                <h1 class="text-lg font-bold text-white">Admin Panel</h1>
                <p class="text-xs text-slate-400">Kelola Pengguna, List Anime, Genre & Hero Banner</p>
            </div>
        </div>
        <div class="flex items-center gap-4">
            <a href="../index.php" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold rounded-xl transition-all border border-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-house"></i> Lihat Website
            </a>
            <a href="../logout.php" class="px-4 py-2 bg-red-500/10 hover:bg-red-500 text-red-400 hover:text-white text-xs font-bold rounded-xl transition-all border border-red-500/20 flex items-center gap-2">
                <i class="fa-solid fa-right-from-bracket"></i> Logout
            </a>
        </div>
    </header>

    <!-- Navigation Tabs -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-8 flex flex-wrap gap-3 border-b border-slate-800 pb-4">
        <a href="index.php?tab=users" class="px-5 py-2.5 rounded-xl font-bold text-xs flex items-center gap-2 transition-all <?= $active_tab == 'users' ? 'bg-primaryNeon text-white shadow-lg shadow-primaryNeon/30' : 'bg-cardBg text-slate-400 hover:text-white border border-slate-800'; ?>">
            <i class="fa-solid fa-users"></i> Kelola Pengguna
        </a>
        <a href="index.php?tab=anime" class="px-5 py-2.5 rounded-xl font-bold text-xs flex items-center gap-2 transition-all <?= $active_tab == 'anime' ? 'bg-primaryNeon text-white shadow-lg shadow-primaryNeon/30' : 'bg-cardBg text-slate-400 hover:text-white border border-slate-800'; ?>">
            <i class="fa-solid fa-video"></i> Kelola Anime
        </a>
        <a href="index.php?tab=genres" class="px-5 py-2.5 rounded-xl font-bold text-xs flex items-center gap-2 transition-all <?= $active_tab == 'genres' ? 'bg-primaryNeon text-white shadow-lg shadow-primaryNeon/30' : 'bg-cardBg text-slate-400 hover:text-white border border-slate-800'; ?>">
            <i class="fa-solid fa-tags"></i> Kelola Genre
        </a>
        <a href="index.php?tab=banner" class="px-5 py-2.5 rounded-xl font-bold text-xs flex items-center gap-2 transition-all <?= $active_tab == 'banner' ? 'bg-primaryNeon text-white shadow-lg shadow-primaryNeon/30' : 'bg-cardBg text-slate-400 hover:text-white border border-slate-800'; ?>">
            <i class="fa-solid fa-image"></i> Kelola Banner
        </a>
    </div>

    <!-- Main Container -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        
        <!-- TAB 1: KELOLA PENGGUNA -->
        <?php if ($active_tab == 'users'): ?>
            <?php if (isset($success_user)): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 rounded-2xl text-sm flex items-center gap-3">
                    <i class="fa-solid fa-circle-check text-lg"></i> <?= $success_user; ?>
                </div>
            <?php endif; ?>
            <?php if (isset($error_user)): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/30 text-red-400 rounded-2xl text-sm flex items-center gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-lg"></i> <?= $error_user; ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Form Tambah User -->
                <div class="bg-cardBg border border-slate-800 rounded-2xl p-6 shadow-xl h-fit">
                    <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-user-plus text-primaryNeon"></i> Tambah Pengguna Baru
                    </h2>
                    <form action="index.php?tab=users" method="POST" class="flex flex-col gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">Username</label>
                            <input type="text" name="username" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-primaryNeon">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">Password</label>
                            <input type="password" name="password" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-primaryNeon">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">Role / Hak Akses</label>
                            <select name="role" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-primaryNeon">
                                <option value="user">User</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <button type="submit" name="add_user" class="w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-bold text-xs rounded-xl shadow-lg shadow-primaryNeon/30 transition-all mt-2">
                            Simpan Pengguna
                        </button>
                    </form>
                </div>

                <!-- Tabel Daftar User -->
                <div class="lg:col-span-2 bg-cardBg border border-slate-800 rounded-2xl p-6 shadow-xl">
                    <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-users text-accentNeon"></i> Daftar Akun Pengguna
                    </h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-800 text-xs text-slate-400 uppercase tracking-wider">
                                    <th class="py-3 px-4">ID</th>
                                    <th class="py-3 px-4">Username</th>
                                    <th class="py-3 px-4">Role Saat Ini</th>
                                    <th class="py-3 px-4 text-center">Ganti Role</th>
                                    <th class="py-3 px-4 text-center">Hapus</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60 text-sm">
                                <?php while ($row = mysqli_fetch_assoc($users_result)): ?>
                                    <tr class="hover:bg-slate-900/50 transition-colors">
                                        <td class="py-3 px-4 text-slate-400">#<?= $row['id']; ?></td>
                                        <td class="py-3 px-4 font-semibold text-white"><?= htmlspecialchars($row['username']); ?></td>
                                        <td class="py-3 px-4">
                                            <span class="px-2.5 py-1 rounded-full text-xs font-bold uppercase <?= $row['role'] == 'admin' ? 'bg-purple-500/20 text-purple-300 border border-purple-500/30' : 'bg-blue-500/20 text-blue-300 border border-blue-500/30'; ?>">
                                                <?= $row['role']; ?>
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 text-center">
                                            <form action="index.php?tab=users" method="POST" class="inline-flex items-center gap-2">
                                                <input type="hidden" name="id" value="<?= $row['id']; ?>">
                                                <select name="role" class="bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-xs text-slate-200 focus:outline-none focus:border-primaryNeon">
                                                    <option value="user" <?= $row['role'] == 'user' ? 'selected' : ''; ?>>User</option>
                                                    <option value="admin" <?= $row['role'] == 'admin' ? 'selected' : ''; ?>>Admin</option>
                                                </select>
                                                <button type="submit" name="update_role" class="px-2.5 py-1 bg-primaryNeon hover:bg-primaryNeon/80 text-white font-bold text-xs rounded-lg transition-all shadow" title="Simpan Role">
                                                    <i class="fa-solid fa-check"></i>
                                                </button>
                                            </form>
                                        </td>
                                        <td class="py-3 px-4 text-center">
                                            <a href="index.php?tab=users&delete_user=<?= $row['id']; ?>" onclick="return confirm('Yakin ingin menghapus akun <?= htmlspecialchars($row['username']); ?>?')" class="w-8 h-8 bg-red-500/10 hover:bg-red-500 text-red-400 hover:text-white rounded-lg inline-flex items-center justify-center transition-all border border-red-500/20" title="Hapus Akun">
                                                <i class="fa-solid fa-trash text-xs"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <!-- TAB 2: KELOLA ANIME -->
        <?php elseif ($active_tab == 'anime'): ?>

            <div class="bg-cardBg border border-slate-800 rounded-2xl p-6 shadow-xl">
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-6">
                    <h2 class="text-lg font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-film text-accentNeon"></i> Daftar List Anime
                    </h2>
                    <a href="tambah.php" class="px-4 py-2.5 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-bold text-xs rounded-xl shadow-lg shadow-primaryNeon/30 transition-all flex items-center gap-2">
                        <i class="fa-solid fa-plus"></i> Tambah Anime Baru
                    </a>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-800 text-xs text-slate-400 uppercase tracking-wider">
                                <th class="py-3 px-4">Poster</th>
                                <th class="py-3 px-4">Judul Anime</th>
                                <th class="py-3 px-4 text-center">Aksi (Tambah Episode / Edit / Hapus)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/60 text-sm">
                            <?php while ($anime = mysqli_fetch_assoc($anime_result)): ?>
                                <tr class="hover:bg-slate-900/50 transition-colors">
                                    <td class="py-3 px-4">
                                        <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="Poster" class="w-10 h-14 object-cover rounded-lg border border-slate-700" onerror="this.src='https://images.unsplash.com/photo-1578632767115-351597cf2477?q=80&w=100&auto=format&fit=crop'">
                                    </td>
                                    <td class="py-3 px-4 font-semibold text-white">
                                        <?= htmlspecialchars($anime['title']); ?>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <div class="inline-flex items-center gap-2">
                                            <a href="episode.php?anime_id=<?= $anime['id']; ?>" class="px-3 py-1.5 bg-purple-500/10 hover:bg-purple-500 text-purple-300 hover:text-white rounded-lg text-xs font-bold transition-all border border-purple-500/20 inline-flex items-center gap-1.5" title="Tambah Episode Anime Ini">
                                                <i class="fa-solid fa-circle-plus"></i> Tambah Episode
                                            </a>
                                            <a href="edit.php?id=<?= $anime['id']; ?>" class="px-3 py-1.5 bg-blue-500/10 hover:bg-blue-500 text-blue-400 hover:text-white rounded-lg text-xs font-bold transition-all border border-blue-500/20 inline-flex items-center gap-1.5" title="Edit Anime">
                                                <i class="fa-solid fa-pen-to-square"></i> Edit
                                            </a>
                                            <a href="index.php?tab=anime&delete_anime=<?= $anime['id']; ?>" onclick="return confirm('Yakin ingin menghapus anime <?= htmlspecialchars($anime['title']); ?>?')" class="px-3 py-1.5 bg-red-500/10 hover:bg-red-500 text-red-400 hover:text-white rounded-lg text-xs font-bold transition-all border border-red-500/20" title="Hapus Anime">
                                                <i class="fa-solid fa-trash"></i> Hapus
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <!-- TAB 3: KELOLA GENRE -->
        <?php elseif ($active_tab == 'genres'): ?>
            <?php if (isset($_GET['success_genre'])): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 rounded-2xl text-sm flex items-center gap-3">
                    <i class="fa-solid fa-circle-check text-lg"></i> Genre baru berhasil ditambahkan!
                </div>
            <?php endif; ?>
            <?php if (isset($error_genre)): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/30 text-red-400 rounded-2xl text-sm flex items-center gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-lg"></i> <?= $error_genre; ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Form Tambah Genre -->
                <div class="bg-cardBg border border-slate-800 rounded-2xl p-6 shadow-xl h-fit">
                    <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-tag text-primaryNeon"></i> Tambah Genre Baru
                    </h2>
                    <form action="index.php?tab=genres" method="POST" class="flex flex-col gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">Nama Genre</label>
                            <input type="text" name="nama_genre" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-primaryNeon" placeholder="Contoh: Isekai, Action...">
                        </div>
                        <button type="submit" name="submit_genre" class="w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-bold text-xs rounded-xl shadow-lg shadow-primaryNeon/30 transition-all mt-2">
                            Simpan Genre
                        </button>
                    </form>
                </div>

                <!-- Tabel Daftar Genre -->
                <div class="lg:col-span-2 bg-cardBg border border-slate-800 rounded-2xl p-6 shadow-xl">
                    <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-tags text-accentNeon"></i> Daftar Genre Anime
                    </h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-800 text-xs text-slate-400 uppercase tracking-wider">
                                    <th class="py-3 px-4">ID</th>
                                    <th class="py-3 px-4">Nama Genre</th>
                                    <th class="py-3 px-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60 text-sm">
                                <?php if (!empty($genres_list)): ?>
                                    <?php foreach ($genres_list as $g): ?>
                                        <tr class="hover:bg-slate-900/50 transition-colors">
                                            <td class="py-3 px-4 text-slate-400">#<?= $g['id']; ?></td>
                                            <td class="py-3 px-4 font-semibold text-white"><?= htmlspecialchars($g['nama_genre']); ?></td>
                                            <td class="py-3 px-4 text-center">
                                                <a href="index.php?tab=genres&delete_genre=<?= $g['id']; ?>" onclick="return confirm('Yakin ingin menghapus genre <?= htmlspecialchars($g['nama_genre']); ?>?')" class="px-3 py-1.5 bg-red-500/10 hover:bg-red-500 text-red-400 hover:text-white rounded-lg text-xs font-bold transition-all border border-red-500/20 inline-flex items-center gap-1.5">
                                                    <i class="fa-solid fa-trash"></i> Hapus
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" class="text-center py-6 text-slate-400 text-xs">Belum ada genre yang ditambahkan.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <!-- TAB 4: KELOLA BANNER -->
        <?php elseif ($active_tab == 'banner'): ?>
            <?php if (isset($_GET['success'])): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 rounded-2xl text-sm flex items-center gap-3">
                    <i class="fa-solid fa-circle-check text-lg"></i> Banner berhasil ditambahkan!
                </div>
            <?php endif; ?>
            <?php if (isset($error_banner)): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/30 text-red-400 rounded-2xl text-sm flex items-center gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-lg"></i> <?= $error_banner; ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Form Tambah Banner -->
                <div class="bg-cardBg border border-slate-800 rounded-2xl p-6 shadow-xl h-fit">
                    <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-plus-circle text-primaryNeon"></i> Tambah Banner Baru
                    </h2>
                    <form action="index.php?tab=banner" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">Judul Anime</label>
                            <input type="text" name="title" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-primaryNeon" placeholder="Contoh: Jujutsu Kaisen">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">Sinopsis Singkat</label>
                            <textarea name="synopsis" rows="3" required class="w-full bg-slate-900 border border-slate-700 rounded-xl p-3 text-sm text-slate-200 focus:outline-none focus:border-primaryNeon" placeholder="Tulis sinopsis singkat..."></textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">ID Anime (Untuk tombol Watch Now)</label>
                            <input type="number" name="anime_id" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-primaryNeon" placeholder="Contoh: 1">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">Gambar Banner (Landscape)</label>
                            <input type="file" name="banner_img" required class="w-full bg-slate-900 border border-slate-700 rounded-xl p-2 text-xs text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primaryNeon file:text-white hover:file:bg-primaryNeon/80">
                        </div>
                        <button type="submit" name="submit_banner" class="w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-bold text-xs rounded-xl shadow-lg shadow-primaryNeon/30 transition-all mt-2">
                            Simpan Banner
                        </button>
                    </form>
                </div>

                <!-- Tabel Daftar Banner -->
                <div class="lg:col-span-2 bg-cardBg border border-slate-800 rounded-2xl p-6 shadow-xl">
                    <h2 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-images text-accentNeon"></i> Daftar Banner Aktif
                    </h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-800 text-xs text-slate-400 uppercase tracking-wider">
                                    <th class="py-3 px-4">Gambar</th>
                                    <th class="py-3 px-4">Judul</th>
                                    <th class="py-3 px-4">ID Anime</th>
                                    <th class="py-3 px-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60 text-sm">
                                <?php if (mysqli_num_rows($banner_result) > 0): ?>
                                    <?php while ($banner = mysqli_fetch_assoc($banner_result)): ?>
                                        <tr class="hover:bg-slate-900/50 transition-colors">
                                            <td class="py-3 px-4">
                                                <img src="../<?= htmlspecialchars($banner['image_url']); ?>" class="w-24 h-14 object-cover rounded-lg border border-slate-700">
                                            </td>
                                            <td class="py-3 px-4 font-semibold text-white"><?= htmlspecialchars($banner['title']); ?></td>
                                            <td class="py-3 px-4 text-slate-300 font-mono">ID: <?= htmlspecialchars($banner['anime_id']); ?></td>
                                            <td class="py-3 px-4 text-center">
                                                <a href="index.php?tab=banner&delete_banner=<?= $banner['id']; ?>" onclick="return confirm('Yakin ingin menghapus banner ini?');" class="px-3 py-1.5 bg-red-500/10 hover:bg-red-500 text-red-400 hover:text-white rounded-lg text-xs font-bold transition-all border border-red-500/20 inline-flex items-center gap-1.5">
                                                    <i class="fa-solid fa-trash"></i> Hapus
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center py-6 text-slate-400 text-xs">Belum ada banner aktif.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php endif; ?>

    </main>

</body>
</html>