<?php
// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);

// Sertakan file funtion.php (sesuaikan jalur foldernya jika diperlukan, misal '../funtion.php')
require_once '../funtion.php'; 

// Ambil ID dari URL
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Jika tombol update diklik
if (isset($_POST['update'])) {
    $title     = mysqli_real_escape_string($conn, $_POST['title']);
    $score     = mysqli_real_escape_string($conn, $_POST['score']); // Ditambahkan kembali agar input score ikut tersimpan
    $image_url = mysqli_real_escape_string($conn, $_POST['image_url']);
    $synopsis  = mysqli_real_escape_string($conn, $_POST['synopsis']);
    $embed_url = mysqli_real_escape_string($conn, $_POST['embed_url']);

    // 1. Update data utama anime
    $query = "UPDATE anime_list SET title='$title', score='$score', image_url='$image_url', synopsis='$synopsis', embed_url='$embed_url' WHERE id='$id'";
    
    if (mysqli_query($conn, $query)) {
        // 2. Perbarui relasi genre (fungsi di funtion.php otomatis menghapus yang lama dan memasukkan yang dicentang baru)
        $selected_genres = isset($_POST['genre']) ? $_POST['genre'] : [];
        saveAnimeGenres($conn, $id, $selected_genres);

        echo "<script>alert('Data anime dan genre berhasil diperbarui!'); window.location='index.php?tab=anime';</script>";
    } else {
        echo "<script>alert('Gagal memperbarui data: " . mysqli_error($conn) . "');</script>";
    }
}

// Ambil data lama berdasarkan ID
$result = mysqli_query($conn, "SELECT * FROM anime_list WHERE id='$id'");
$anime = mysqli_fetch_assoc($result);

if (!$anime) {
    echo "<script>alert('Data anime tidak ditemukan!'); window.location='index.php?tab=anime';</script>";
    exit;
}

// Ambil daftar ID genre yang sudah dimiliki anime ini (untuk mencentang checkbox secara otomatis)
$current_genres_query = mysqli_query($conn, "SELECT genre_id FROM anime_genres WHERE anime_id='$id'");
$current_genres = [];
while ($row = mysqli_fetch_assoc($current_genres_query)) {
    $current_genres[] = $row['genre_id'];
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Data Anime - Admin Panel</title>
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
        
        <!-- Header Form & Tombol Hapus -->
        <div class="flex items-center justify-between pb-6 mb-6 border-b border-slate-800">
            <h2 class="text-xl font-extrabold text-white flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-primaryNeon"></i> Edit Data Anime
            </h2>
            <div class="flex items-center gap-3">
                <!-- Tombol Hapus Anime -->
                <a href="hapus.php?id=<?= $anime['id']; ?>" onclick="return confirm('Yakin ingin menghapus anime ini?')" class="px-4 py-2 bg-red-500/10 hover:bg-red-500 text-red-400 hover:text-white border border-red-500/30 text-xs font-bold rounded-xl transition-all flex items-center gap-1.5">
                    <i class="fa-solid fa-trash"></i> Hapus Anime
                </a>
                <a href="index.php?tab=anime" class="text-xs font-bold text-slate-400 hover:text-white flex items-center gap-1">
                    <i class="fa-solid fa-xmark"></i> Batal
                </a>
            </div>
        </div>

        <!-- Form Edit -->
        <form action="" method="POST" class="space-y-4">
            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Judul Anime</label>
                <input type="text" name="title" value="<?= htmlspecialchars($anime['title']); ?>" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Skor / Rating (Contoh: 8.5)</label>
                <input type="text" name="score" value="<?= htmlspecialchars($anime['score'] ?? '8.0'); ?>" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">URL Gambar / Poster</label>
                <input type="text" name="image_url" value="<?= htmlspecialchars($anime['image_url']); ?>" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
            </div>

            <!-- Bagian Genre (Checkbox yang otomatis tercentang sesuai data lama) -->
            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Pilih Genre Anime</label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-slate-900 p-4 rounded-xl border border-slate-700 max-h-48 overflow-y-auto">
                    <?php 
                    $all_genres = getAllGenres();
                    if (!empty($all_genres)):
                        foreach ($all_genres as $g): 
                            // Cek apakah genre ini sudah dimiliki anime (jika ya, beri atribut checked)
                            $isChecked = in_array($g['id'], $current_genres) ? 'checked' : '';
                    ?>
                        <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer hover:text-primaryNeon transition-colors">
                            <input type="checkbox" name="genre[]" value="<?= $g['id']; ?>" <?= $isChecked; ?> class="rounded bg-slate-800 border-slate-700 text-primaryNeon focus:ring-primaryNeon">
                            <span class="truncate"><?= htmlspecialchars($g['nama_genre']); ?></span>
                        </label>
                    <?php 
                        endforeach;
                    else:
                    ?>
                        <p class="col-span-full text-xs text-slate-500 italic">Belum ada genre di database.</p>
                    <?php endif; ?>
                </div>
                <p class="text-[11px] text-slate-500 mt-1">*Centang atau hilangkan centang untuk mengubah kategori genre.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Link Embed Video (Google Drive / Preview)</label>
                <input type="text" name="embed_url" value="<?= htmlspecialchars($anime['embed_url'] ?? ''); ?>" placeholder="https://drive.google.com/file/d/.../preview" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500">
                <p class="text-[11px] text-slate-500 mt-1">*Ubah link Google Drive bagian belakangnya menjadi <code class="text-primaryNeon">/preview</code></p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-300 mb-2">Sinopsis</label>
                <textarea name="synopsis" rows="4" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500"><?= htmlspecialchars($anime['synopsis'] ?? ''); ?></textarea>
            </div>

            <div class="pt-4">
                <button type="submit" name="update" class="w-full py-3 bg-gradient-to-r from-primaryNeon to-accentNeon text-white font-bold rounded-xl shadow-lg shadow-primaryNeon/20 hover:opacity-95 transition-all">
                    Simpan Perubahan
                </button>
            </div>
        </form>

    </div>

</body>
</html>