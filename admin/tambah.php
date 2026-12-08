<?php
// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);

// Sertakan file funtion.php untuk mengambil fungsi getAllGenres dan saveAnimeGenres
require_once '../funtion.php'; // Sesuaikan path jika file funtion.php berada di luar folder admin

// Jika tombol simpan diklik
if (isset($_POST['submit'])) {
    $title     = mysqli_real_escape_string($conn, $_POST['title']);
    $score     = mysqli_real_escape_string($conn, $_POST['score']);
    $image_url = mysqli_real_escape_string($conn, $_POST['image_url']);
    $synopsis  = mysqli_real_escape_string($conn, $_POST['synopsis']);
    $embed_url = mysqli_real_escape_string($conn, $_POST['embed_url']);

    // 1. Masukkan data utama ke tabel anime_list
    $query = "INSERT INTO anime_list (title, score, image_url, synopsis, embed_url) VALUES ('$title', '$score', '$image_url', '$synopsis', '$embed_url')";
    
    if (mysqli_query($conn, $query)) {
        // Ambil ID anime yang baru saja dimasukkan
        $anime_id = mysqli_insert_id($conn);

        // 2. Simpan relasi genre jika ada yang dicentang
        if (isset($_POST['genre']) && !empty($_POST['genre'])) {
            saveAnimeGenres($conn, $anime_id, $_POST['genre']);
        }

        // 3. Jika embed_url diisi, otomatis masukkan juga sebagai Episode 1 ke tabel episodes
        if (!empty($embed_url)) {
            $episode_number = 1;
            $query_ep = "INSERT INTO episodes (anime_id, episode_number, embed_url) VALUES ('$anime_id', '$episode_number', '$embed_url')";
            mysqli_query($conn, $query_ep);
        }

        echo "<script>alert('Anime, Genre, dan Episode 1 berhasil ditambahkan!'); window.location='index.php?tab=anime';</script>";
    } else {
        echo "<script>alert('Gagal menambahkan anime: " . mysqli_error($conn) . "');</script>";
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Anime Baru - Admin Panel</title>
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

    <div class="max-w-2xl mx-auto bg-cardBg border border-slate-800 rounded-3xl p-6 sm:p-8 shadow-2xl">
        
        <!-- Header Form & Tombol Kembali -->
        <div class="flex items-center justify-between pb-6 mb-6 border-b border-slate-800">
            <h2 class="text-xl font-extrabold text-white flex items-center gap-2">
                <i class="fa-solid fa-plus text-primaryNeon"></i> Tambah Anime Baru
            </h2>
            <a href="index.php?tab=anime" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold rounded-xl transition-all border border-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-house"></i> Kembali
            </a>
        </div>

        <!-- Form Tambah -->
        <form action="" method="POST" class="space-y-4">
            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Judul Anime</label>
                <input type="text" name="title" placeholder="Contoh: Cowboy Bebop" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Skor / Rating (Contoh: 8.5)</label>
                <input type="text" name="score" placeholder="8.5" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">URL Gambar / Poster</label>
                <input type="text" name="image_url" placeholder="https://example.com/poster.jpg" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
            </div>

            <!-- Bagian Pilihan Genre (Checkbox) -->
            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Pilih Genre Anime</label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-slate-900 p-4 rounded-xl border border-slate-700 max-h-48 overflow-y-auto">
                    <?php 
                    $all_genres = getAllGenres();
                    if (!empty($all_genres)):
                        foreach ($all_genres as $g): 
                    ?>
                        <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer hover:text-primaryNeon transition-colors">
                            <input type="checkbox" name="genre[]" value="<?= $g['id']; ?>" class="rounded bg-slate-800 border-slate-700 text-primaryNeon focus:ring-primaryNeon">
                            <span class="truncate"><?= htmlspecialchars($g['nama_genre']); ?></span>
                        </label>
                    <?php 
                        endforeach;
                    else:
                    ?>
                        <p class="col-span-full text-xs text-slate-500 italic">Belum ada genre di database.</p>
                    <?php endif; ?>
                </div>
                <p class="text-[11px] text-slate-500 mt-1">*Kamu bisa memilih lebih dari satu genre.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Link Embed Video Episode 1</label>
                <input type="text" name="embed_url" placeholder="https://drive.google.com/file/d/.../preview" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
                <p class="text-[11px] text-slate-500 mt-1">*Link ini akan otomatis tersimpan sebagai **Episode 1** di tabel episodes.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Sinopsis</label>
                <textarea name="synopsis" rows="4" placeholder="Tulis sinopsis singkat anime..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500"></textarea>
            </div>

            <div class="pt-4">
                <button type="submit" name="submit" class="w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon text-white font-bold rounded-xl shadow-lg shadow-primaryNeon/20 hover:opacity-95 transition-all">
                    Simpan Anime, Genre & Episode 1
                </button>
            </div>
        </form>

    </div>

</body>
</html>