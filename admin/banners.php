<?php
require_once dirname(__DIR__) . '/session_config.php';
// Pastikan hanya admin yang bisa mengakses halaman ini
if (!isset($_SESSION['login']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Proses Tambah Banner
if (isset($_POST['submit_banner'])) {
    $title     = mysqli_real_escape_string($conn, $_POST['title']);
    $synopsis  = mysqli_real_escape_string($conn, $_POST['synopsis']);
    $anime_id  = intval($_POST['anime_id']);

    // Handle Upload Gambar Banner
    $nama_file   = $_FILES['banner_img']['name'];
    $ukuran_file = $_FILES['banner_img']['size'];
    $error       = $_FILES['banner_img']['error'];
    $tmp_name    = $_FILES['banner_img']['tmp_name'];

    if ($error === 0) {
        $ekstensi_valid = ['jpg', 'jpeg', 'png', 'webp'];
        $ekstensi_file  = explode('.', $nama_file);
        $ekstensi_file  = strtolower(end($ekstensi_file));

        if (in_array($ekstensi_file, $ekstensi_valid)) {
            // Buat nama file unik agar tidak bentrok
            $nama_file_baru = uniqid() . '.' . $ekstensi_file;
            $tujuan = '../assets/img/banners/' . $nama_file_baru;

            // Pastikan folder assets/img/banners/ sudah ada
            if (!is_dir('../assets/img/banners/')) {
                mkdir('../assets/img/banners/', 0777, true);
            }

            if (move_uploaded_file($tmp_name, $tujuan)) {
                $query = "INSERT INTO banners (title, synopsis, image_url, anime_id) VALUES ('$title', '$synopsis', 'assets/img/banners/$nama_file_baru', $anime_id)";
                if (mysqli_query($conn, $query)) {
                    echo "<script>alert('Banner berhasil ditambahkan!'); window.location='banner.php';</script>";
                } else {
                    echo "<script>alert('Gagal menyimpan ke database!');</script>";
                }
            } else {
                echo "<script>alert('Gagal mengupload gambar!');</script>";
            }
        } else {
            echo "<script>alert('Ekstensi file tidak valid! Gunakan JPG, JPEG, PNG, atau WEBP.');</script>";
        }
    } else {
        echo "<script>alert('Pilih gambar banner terlebih dahulu!');</script>";
    }
}

// Proses Hapus Banner
if (isset($_GET['hapus'])) {
    $id_banner = intval($_GET['hapus']);
    // Ambil data gambar untuk dihapus filenya dari folder
    $q_img = mysqli_query($conn, "SELECT image_url FROM banners WHERE id = $id_banner");
    $data_img = mysqli_fetch_assoc($q_img);
    if ($data_img && file_exists('../' . $data_img['image_url'])) {
        unlink('../' . $data_img['image_url']);
    }
    mysqli_query($conn, "DELETE FROM banners WHERE id = $id_banner");
    echo "<script>alert('Banner berhasil dihapus!'); window.location='banner.php';</script>";
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Banner - Admin PicterAnime</title>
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style> body { font-family: 'Inter', sans-serif; } </style>
</head>
<body class="bg-darkBg text-slate-100 min-h-screen p-6">
    <div class="max-w-5xl mx-auto">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-2xl font-bold">Kelola Hero Banner</h1>
                <p class="text-xs text-slate-400 mt-0.5">Tambah atau hapus banner slider di halaman utama website</p>
            </div>
            <a href="index.php" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-bold transition-all border border-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Dashboard
            </a>
        </div>

        <!-- Form Tambah Banner -->
        <div class="bg-cardBg border border-slate-800 rounded-2xl p-6 mb-8 shadow-xl">
            <h2 class="text-lg font-bold mb-4 text-primaryNeon flex items-center gap-2">
                <i class="fa-solid fa-plus-circle"></i> Tambah Banner Baru
            </h2>
            <form action="" method="POST" enctype="multipart/form-data" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Judul Anime</label>
                    <input type="text" name="title" required class="w-full bg-slate-900 border border-slate-700 rounded-xl p-3 text-sm text-white focus:outline-none focus:border-primaryNeon" placeholder="Contoh: Jujutsu Kaisen Season 2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Sinopsis Singkat</label>
                    <textarea name="synopsis" rows="3" required class="w-full bg-slate-900 border border-slate-700 rounded-xl p-3 text-sm text-white focus:outline-none focus:border-primaryNeon" placeholder="Tulis sinopsis singkat banner..."></textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">ID Anime (Untuk tombol Watch Now)</label>
                        <input type="number" name="anime_id" required class="w-full bg-slate-900 border border-slate-700 rounded-xl p-3 text-sm text-white focus:outline-none focus:border-primaryNeon" placeholder="Contoh: 1">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">File Gambar Banner (Landscape disarankan)</label>
                        <input type="file" name="banner_img" required class="w-full bg-slate-900 border border-slate-700 rounded-xl p-2 text-xs text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primaryNeon file:text-white hover:file:bg-primaryNeon/80">
                    </div>
                </div>
                <button type="submit" name="submit_banner" class="px-6 py-3 bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white font-bold text-sm rounded-xl shadow-lg transition-all flex items-center gap-2">
                    <i class="fa-solid fa-upload"></i> Simpan Banner
                </button>
            </form>
        </div>

        <!-- Daftar Banner Saat Ini -->
        <div class="bg-cardBg border border-slate-800 rounded-2xl p-6 shadow-xl">
            <h2 class="text-lg font-bold mb-4 text-primaryNeon flex items-center gap-2">
                <i class="fa-solid fa-images"></i> Daftar Banner Aktif
            </h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-800 text-xs text-slate-400">
                            <th class="p-3">Gambar</th>
                            <th class="p-3">Judul</th>
                            <th class="p-3">ID Anime</th>
                            <th class="p-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php
                        $res = mysqli_query($conn, "SELECT * FROM banners ORDER BY id DESC");
                        if (mysqli_num_rows($res) > 0):
                            while($row = mysqli_fetch_assoc($res)):
                        ?>
                        <tr class="border-b border-slate-800/50 hover:bg-slate-900/30">
                            <td class="p-3">
                                <img src="../<?= htmlspecialchars($row['image_url']); ?>" class="w-28 h-16 object-cover rounded-xl border border-slate-700">
                            </td>
                            <td class="p-3 font-semibold text-white"><?= htmlspecialchars($row['title']); ?></td>
                            <td class="p-3 text-slate-300 font-mono">ID: <?= htmlspecialchars($row['anime_id']); ?></td>
                            <td class="p-3">
                                <a href="banner.php?hapus=<?= $row['id']; ?>" onclick="return confirm('Yakin ingin menghapus banner ini?');" class="px-3 py-1.5 bg-red-500/20 text-red-400 hover:bg-red-500 hover:text-white rounded-xl text-xs font-bold transition-all inline-flex items-center gap-1.5">
                                    <i class="fa-solid fa-trash"></i> Hapus
                                </a>
                            </td>
                        </tr>
                        <?php 
                            endwhile;
                        else:
                        ?>
                        <tr>
                            <td colspan="4" class="text-center py-6 text-slate-400 text-xs">Belum ada banner yang ditambahkan.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>