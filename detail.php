<?php
session_start();

// 1. Koneksi ke database MySQL
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Sertakan file funtion.php untuk helper function (seperti timeAgo, dll)
require_once 'funtion.php';

// Ambil ID dari URL
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// 2. Ambil data anime berdasarkan ID dari tabel database lokal
$query = "SELECT * FROM anime_list WHERE id = $id";
$result = mysqli_query($conn, $query);
$anime = mysqli_fetch_assoc($result);

// Fallback jika anime tidak ditemukan di database
if (!$anime) {
    $anime = [
        'id' => $id,
        'title' => 'Anime Tidak Ditemukan',
        'synopsis' => 'Maaf, data anime tidak ditemukan di dalam database.',
        'image_url' => 'https://placehold.co/300x400/131b2e/ffffff?text=Not+Found',
        'score' => '0.0'
    ];
}

// 3. Ambil data episode yang benar-benar sudah di-upload dari tabel 'episodes'
$uploaded_episodes = [];
$epQuery = mysqli_query($conn, "SELECT * FROM episodes WHERE anime_id = $id ORDER BY episode_number ASC");
if ($epQuery) {
    while ($ep = mysqli_fetch_assoc($epQuery)) {
        $uploaded_episodes[] = intval($ep['episode_number']);
    }
}

// Tentukan total episode maksimum yang akan ditampilkan (ambil dari episode tertinggi yang di-upload, atau minimal 12)
$max_episode = !empty($uploaded_episodes) ? max($uploaded_episodes) : 12;

// --- CEK DURASI AKSES 30 MENIT SEBELUM NONTON ---
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;

// Jika user mengklik episode tertentu
if (isset($_GET['action']) && $_GET['action'] == 'play' && isset($_GET['ep'])) {
    $target_ep = intval($_GET['ep']);
    
    if ($user_id) {
        // --- CATAT / UPDATE RIWAYAT TONTONAN PER AKUN ---
        $cek_history = mysqli_query($conn, "SELECT * FROM watch_history WHERE user_id = '$user_id' AND anime_id = '$id'");
        if (mysqli_num_rows($cek_history) > 0) {
            // Jika sudah ada, update nomor episode dan waktu aksesnya
            mysqli_query($conn, "UPDATE watch_history SET episode_number = '$target_ep', updated_at = NOW() WHERE user_id = '$user_id' AND anime_id = '$id'");
        } else {
            // Jika belum ada, masukkan data riwayat baru
            mysqli_query($conn, "INSERT INTO watch_history (user_id, anime_id, episode_number, watch_time, updated_at) VALUES ('$user_id', '$id', '$target_ep', 0, NOW())");
        }

        // Cek masa aktif iklan 30 menit
        $check_ad = mysqli_query($conn, "SELECT ad_expires_at FROM users WHERE id = '$user_id'");
        if ($check_ad && $row_ad = mysqli_fetch_assoc($check_ad)) {
            $ad_expires = $row_ad['ad_expires_at'];
            $current_time = date('Y-m-d H:i:s');
            
            // Jika waktu 30 menit sudah habis atau belum pernah nonton iklan
            if (empty($ad_expires) || $current_time > $ad_expires) {
                // Arahkan ke halaman iklan dulu dengan membawa parameter ID anime dan episode
                header("Location: watch_ad.php?id=$id&ep=$target_ep");
                exit;
            }
        }
    } else {
        // Jika belum login, arahkan ke halaman login
        header("Location: login.php");
        exit;
    }
    
    // Jika masa aktif 30 menit masih ada, langsung loloskan ke halaman watch.php
    header("Location: watch.php?id=$id&ep=$target_ep");
    exit;
}

?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($anime['title']); ?> - Picter Anime</title>
    <!-- Tailwind CSS CDN -->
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
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #0b0f19; }
        ::-webkit-scrollbar-thumb { background: #1f293d; border-radius: 4px; }
    </style>
</head>
<body class="bg-darkBg text-slate-100 min-h-screen selection:bg-primaryNeon selection:text-white">

    <!-- Header Navbar -->
    <header class="sticky top-0 z-50 bg-darkBg/80 backdrop-blur-md border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-20 sm:h-24 w-37 object-contain">
            </div>
            <a href="index.php" class="px-5 py-2.5 bg-slate-800/80 hover:bg-slate-700 text-slate-200 text-sm font-semibold rounded-xl border border-slate-700 flex items-center gap-2 transition-all">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </div>
    </header>

    <!-- Main Content Detail -->
    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="bg-cardBg border border-slate-800 rounded-3xl p-6 sm:p-8 shadow-2xl flex flex-col md:flex-row gap-8">
            
            <!-- Poster & Tombol Aksi -->
            <div class="w-full md:w-72 flex-shrink-0 flex flex-col gap-4">
                <div class="rounded-2xl overflow-hidden border border-slate-700 shadow-xl aspect-[3/4]">
                    <img src="<?= htmlspecialchars($anime['image_url']); ?>" alt="<?= htmlspecialchars($anime['title']); ?>" class="w-full h-full object-cover">
                </div>

                <div class="flex flex-col gap-2.5">
                    <button onclick="openRatingModal()" class="w-full py-3 bg-slate-900 hover:bg-slate-800 border border-slate-700 hover:border-amber-400 text-amber-400 font-bold text-xs rounded-xl shadow transition-all flex items-center justify-center gap-2">
                        <i class="fa-solid fa-star"></i> Beri Rating Anime
                    </button>

                    <button onclick="toggleFavorite(<?= $anime['id']; ?>)" id="favBtn" class="w-full py-3 bg-slate-900 hover:bg-slate-800 border border-slate-700 hover:border-accentNeon text-slate-200 hover:text-accentNeon font-bold text-xs rounded-xl shadow transition-all flex items-center justify-center gap-2">
                        <i class="fa-solid fa-heart text-accentNeon" id="favIcon"></i> <span id="favText">Tambah ke Favorit</span>
                    </button>
                </div>
            </div>

            <!-- Detail Info & Episode Selector -->
            <div class="flex-grow flex flex-col justify-between">
                <div>
                    <div class="flex items-center gap-3 mb-3">
                        <span class="px-3 py-1 bg-amber-400/10 border border-amber-400/20 text-amber-400 rounded-full text-xs font-bold flex items-center gap-1.5">
                            <i class="fa-solid fa-star"></i> <?= htmlspecialchars($anime['score'] ?? '8.0'); ?>
                        </span>
                        <span class="px-3 py-1 bg-purple-500/10 border border-purple-500/20 text-purple-400 rounded-full text-xs font-bold">TV Series</span>
                        <span class="px-3 py-1 bg-slate-800 text-slate-300 rounded-full text-xs font-medium">Sub Indo</span>
                    </div>

                    <h1 class="text-3xl sm:text-4xl font-extrabold text-white mb-4"><?= htmlspecialchars($anime['title']); ?></h1>

                    <h3 class="text-sm font-semibold text-slate-400 uppercase tracking-wider mb-2">Sinopsis:</h3>
                    <p class="text-slate-300 text-sm sm:text-base leading-relaxed mb-6">
                        <?= htmlspecialchars($anime['synopsis'] ?? 'Belum ada sinopsis untuk anime ini.'); ?>
                    </p>
                </div>

                <!-- Pilihan Episode Dinamis Berdasarkan Database -->
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-bold text-white flex items-center gap-2">
                            <i class="fa-solid fa-list text-primaryNeon"></i> Daftar Episode
                        </h3>
                    </div>

                    <div class="grid grid-cols-4 sm:grid-cols-6 gap-2.5 max-h-48 overflow-y-auto p-1 bg-slate-950/40 rounded-2xl border border-slate-800/80">
                        <?php for ($i = 1; $i <= $max_episode; $i++): ?>
                            <?php 
                                $isUploaded = in_array($i, $uploaded_episodes); 
                            ?>

                            <?php if ($isUploaded): ?>
                                <!-- Kotak Episode Aktif -->
                                <a href="?id=<?= $anime['id']; ?>&action=play&ep=<?= $i; ?>" class="py-2.5 px-2 bg-slate-900 hover:bg-primaryNeon hover:text-white border border-slate-700/80 hover:border-primaryNeon rounded-xl text-xs font-bold text-slate-300 transition-all flex flex-col items-center justify-center gap-1 group">
                                    <span class="text-[10px] text-slate-500 group-hover:text-white/80">Ep</span>
                                    <span><?= $i; ?></span>
                                </a>
                            <?php else: ?>
                                <!-- Kotak Episode Terkunci -->
                                <div class="py-2.5 px-2 bg-slate-950 border border-slate-900 rounded-xl text-xs font-bold text-slate-600 flex flex-col items-center justify-center gap-1 cursor-not-allowed opacity-30 select-none" title="Episode belum di-upload">
                                    <span class="text-[10px] text-slate-700">Ep</span>
                                    <span><?= $i; ?></span>
                                </div>
                            <?php endif; ?>

                        <?php endfor; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal Rating Sederhana -->
    <div id="ratingModal" class="fixed inset-0 bg-darkBg/80 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-cardBg border border-slate-700 rounded-2xl p-6 w-full max-w-sm shadow-2xl text-center">
            <h3 class="text-lg font-bold text-white mb-2">Beri Rating Anime</h3>
            <p class="text-xs text-slate-400 mb-4">Seberapa bagus anime <?= htmlspecialchars($anime['title']); ?>?</p>
            
            <div class="flex justify-center gap-2 mb-6 text-2xl text-amber-400 cursor-pointer">
                <i class="fa-regular fa-star hover:text-amber-300" onclick="alert('Terima kasih atas rating Anda!')"></i>
                <i class="fa-regular fa-star hover:text-amber-300" onclick="alert('Terima kasih atas rating Anda!')"></i>
                <i class="fa-regular fa-star hover:text-amber-300" onclick="alert('Terima kasih atas rating Anda!')"></i>
                <i class="fa-regular fa-star hover:text-amber-300" onclick="alert('Terima kasih atas rating Anda!')"></i>
                <i class="fa-regular fa-star hover:text-amber-300" onclick="alert('Terima kasih atas rating Anda!')"></i>
            </div>

            <button onclick="closeRatingModal()" class="w-full py-2.5 bg-slate-800 hover:bg-slate-700 text-white rounded-xl text-xs font-bold transition-all">Tutup</button>
        </div>
    </div>

    <script>
        function openRatingModal() {
            document.getElementById('ratingModal').classList.remove('hidden');
        }
        function closeRatingModal() {
            document.getElementById('ratingModal').classList.add('hidden');
        }

        function toggleFavorite(animeId) {
            const btnText = document.getElementById('favText');
            const favIcon = document.getElementById('favIcon');
            
            if (btnText.innerText.includes('Tambah')) {
                btnText.innerText = 'Tersimpan di Favorit';
                favIcon.className = 'fa-solid fa-heart text-accentNeon';
                alert('Berhasil ditambahkan ke daftar favorit!');
            } else {
                btnText.innerText = 'Tambah ke Favorit';
                favIcon.className = 'fa-regular fa-heart text-accentNeon';
                alert('Dihapus dari daftar favorit.');
            }
        }
    </script>

<?php include 'footer.php'; ?>

</body>
</html>