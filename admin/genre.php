<?php
require_once dirname(__DIR__) . '/session_config.php';
// Sesuaikan path file koneksi/funtion berdasarkan posisi folder admin
require '../funtion.php'; 

// Cek jika tombol tambah genre ditekan
if (isset($_POST['submit_genre'])) {
    if (tambahGenre($_POST) > 0) {
        echo "<script>alert('Genre baru berhasil ditambahkan!'); window.location='genres.php';</script>";
    } else {
        echo "<script>alert('Gagal menambahkan genre.');</script>";
    }
}

// Cek jika tombol hapus ditekan
if (isset($_GET['hapus'])) {
    $id = $_GET['hapus'];
    if (hapusGenre($id) > 0) {
        echo "<script>alert('Genre berhasil dihapus!'); window.location='genres.php';</script>";
    }
}

// Ambil semua data genre
$genres = query("SELECT * FROM genres ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Genre - Admin Panel</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style> body { font-family: 'Inter', sans-serif; } </style>
</head>
<body class="bg-[#0b0f19] text-slate-100 min-h-screen">

    <div class="max-w-5xl mx-auto px-4 py-10">
        <!-- Tombol Kembali / Navigasi Admin -->
        <div class="flex items-center justify-between mb-8">
            <h1 class="text-2xl font-bold flex items-center gap-3">
                <i class="fa-solid fa-tags text-purple-500"></i> Kelola Genre Anime
            </h1>
            <a href="index.php" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Dashboard
            </a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <!-- Form Tambah Genre -->
            <div class="bg-[#131b2e] p-6 rounded-2xl border border-slate-800 h-fit">
                <h2 class="text-lg font-bold mb-4 text-white">Tambah Genre Baru</h2>
                <form action="" method="POST">
                    <div class="mb-4">
                        <label class="block text-xs font-semibold text-slate-400 mb-2">Nama Genre</label>
                        <input type="text" name="nama_genre" required placeholder="Contoh: Isekai, Action..." class="w-full px-4 py-2.5 bg-slate-900 border border-slate-700 rounded-xl text-sm focus:outline-none focus:border-purple-500 text-white">
                    </div>
                    <button type="submit" name="submit_genre" class="w-full py-2.5 bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold rounded-xl transition-all shadow-lg shadow-purple-500/20">
                        <i class="fa-solid fa-plus mr-1"></i> Simpan Genre
                    </button>
                </form>
            </div>

            <!-- Tabel Daftar Genre -->
            <div class="md:col-span-2 bg-[#131b2e] p-6 rounded-2xl border border-slate-800">
                <h2 class="text-lg font-bold mb-4 text-white">Daftar Genre</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-800 text-slate-400 text-xs uppercase">
                                <th class="py-3 px-4">No</th>
                                <th class="py-3 px-4">Nama Genre</th>
                                <th class="py-3 px-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="text-sm divide-y divide-slate-800/60">
                            <?php if (!empty($genres)): ?>
                                <?php $no = 1; foreach ($genres as $g): ?>
                                    <tr class="hover:bg-slate-800/40 transition-colors">
                                        <td class="py-3 px-4 text-slate-400"><?= $no++; ?></td>
                                        <td class="py-3 px-4 font-semibold text-white"><?= htmlspecialchars($g['nama_genre']); ?></td>
                                        <td class="py-3 px-4 text-center">
                                            <a href="genres.php?hapus=<?= $g['id']; ?>" onclick="return confirm('Yakin ingin menghapus genre ini?')" class="px-3 py-1.5 bg-rose-500/20 text-rose-400 hover:bg-rose-500 hover:text-white rounded-lg text-xs font-bold transition-all border border-rose-500/30">
                                                <i class="fa-solid fa-trash"></i> Hapus
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3" class="text-center py-6 text-slate-500">Belum ada genre yang ditambahkan.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</body>
</html>