<?php
session_start();
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";
$conn = mysqli_connect($host, $user, $pass, $db);

$genre_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Ambil nama genre yang sedang dipilih
$genre_q = mysqli_query($conn, "SELECT * FROM genres WHERE id = $genre_id");
$current_genre = mysqli_fetch_assoc($genre_q);

// Ambil daftar anime yang memiliki genre tersebut
$anime_list = [];
$query = mysqli_query($conn, "SELECT a.* FROM anime_list a 
                              JOIN anime_genres ag ON a.id = ag.anime_id 
                              WHERE ag.genre_id = $genre_id");
if ($query) {
    while ($row = mysqli_fetch_assoc($query)) {
        $anime_list[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Genre: <?= $current_genre['nama_genre'] ?? 'Pilihan'; ?> - Picter Anime</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-[#0b0f19] text-slate-100 min-h-screen">

    <!-- Header Navbar -->
    <header class="sticky top-0 z-50 bg-[#0b0f19]/80 backdrop-blur-md border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-4 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-purple-600 to-pink-600 flex items-center justify-center shadow-lg">
                    <i class="fa-solid fa-play text-white text-lg"></i>
                </div>
                <span class="text-2xl font-extrabold tracking-wider text-white">Picter<span class="text-pink-500">Anime</span></span>
            </div>
            <a href="index.php" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold rounded-xl border border-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </div>
    </header>

    <!-- Konten Daftar Anime Berdasarkan Genre -->
    <main class="max-w-7xl mx-auto px-4 py-10">
        <div class="mb-8">
            <span class="px-3 py-1 bg-purple-500/10 border border-purple-500/20 text-purple-400 rounded-full text-xs font-bold uppercase tracking-wider">Kategori Genre</span>
            <h1 class="text-3xl font-extrabold text-white mt-2"><?= htmlspecialchars($current_genre['nama_genre'] ?? 'Semua Anime'); ?></h1>
        </div>

        <?php if (empty($anime_list)): ?>
            <div class="bg-[#131b2e] border border-slate-800 rounded-2xl p-10 text-center text-slate-400">
                <i class="fa-solid fa-film text-4xl mb-3 text-slate-600"></i>
                <p>Belum ada anime dengan genre ini.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-6">
                <?php foreach ($anime_list as $anime): ?>
                    <a href="detail.php?id=<?= $anime['id']; ?>" class="bg-[#131b2e] border border-slate-800 rounded-2xl overflow-hidden hover:border-purple-500 transition-all group flex flex-col">
                        <div class="aspect-[3/4] overflow-hidden relative">
                            <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                        </div>
                        <div class="p-4 flex flex-col flex-grow justify-between">
                            <h3 class="font-bold text-white text-sm line-clamp-1 group-hover:text-purple-400 transition-colors"><?= htmlspecialchars($anime['title']); ?></h3>
                            <span class="text-[11px] text-slate-400 mt-2">Lihat Detail &rarr;</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

<?php include 'footer.php'; ?>

</body>
</html>