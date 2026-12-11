<?php
require_once dirname(__DIR__) . '/session_config.php';
if (!isset($_SESSION['login']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";
$conn = mysqli_connect($host, $user, $pass, $db);

// Ambil daftar anime untuk pilihan dropdown
$anime_list = mysqli_query($conn, "SELECT id, title FROM anime_list");

if (isset($_POST['submit'])) {
    $anime_id       = intval($_POST['anime_id']);
    $episode_number = intval($_POST['episode_number']);
    $embed_url      = mysqli_real_escape_string($conn, $_POST['embed_url']);

    $query = "INSERT INTO episodes (anime_id, episode_number, embed_url) VALUES ('$anime_id', '$episode_number', '$embed_url')";
    
    if (mysqli_query($conn, $query)) {
        echo "<script>alert('Episode berhasil ditambahkan!'); window.location='index.php?tab=anime';</script>";
    } else {
        echo "<script>alert('Gagal: " . mysqli_error($conn) . "');</script>";
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Episode - Admin Panel</title>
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
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-darkBg text-slate-100 min-h-screen py-10 px-4">
    <div class="max-w-xl mx-auto bg-cardBg border border-slate-800 rounded-3xl p-6 sm:p-8 shadow-2xl">
        
        <div class="flex items-center justify-between pb-6 mb-6 border-b border-slate-800">
            <h2 class="text-xl font-extrabold text-white flex items-center gap-2">
                <i class="fa-solid fa-plus text-primaryNeon"></i> Tambah Episode Lain
            </h2>
            <a href="index.php?tab=anime" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold rounded-xl transition-all border border-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-house"></i> Kembali
            </a>
        </div>
        
        <form action="" method="POST" class="space-y-4">
            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Pilih Judul Anime</label>
                <select name="anime_id" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
                    <option value="">-- Pilih Anime --</option>
                    <?php while ($row = mysqli_fetch_assoc($anime_list)): ?>
                        <option value="<?= $row['id']; ?>"><?= htmlspecialchars($row['title']); ?></option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Nomor Episode</label>
                <input type="number" name="episode_number" min="1" placeholder="Contoh: 2" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Link Embed Video Episode</label>
                <input type="text" name="embed_url" placeholder="https://drive.google.com/file/d/.../preview" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
            </div>

            <div class="pt-4">
                <button type="submit" name="submit" class="w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon text-white font-bold rounded-xl shadow-lg shadow-primaryNeon/20 hover:opacity-95 transition-all">
                    Simpan Episode
                </button>
            </div>
        </form>
    </div>
</body>
</html>