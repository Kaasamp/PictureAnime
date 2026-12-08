<?php
// Lakukan koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime"; // Sesuaikan dengan nama database Anda
$conn = mysqli_connect($host, $user, $pass, $db);

// Cek koneksi
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$ep = isset($_GET['ep']) ? intval($_GET['ep']) : 1;

// 1. Ambil data spesifik anime berdasarkan ID dari database lokal
$dbAnime = null;
if ($stmt = $conn->prepare("SELECT * FROM anime_list WHERE id = ?")) {
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $dbAnime = $result->fetch_assoc();
    $stmt->close();
}

// 2. Ambil juga data tambahan dari API lokal untuk cadangan judul jika diperlukan
$apiUrl = "http://localhost/api-anime.php";
$response = @file_get_contents($apiUrl);
$data = $response ? json_decode($response, true) : null;

$apiAnime = null;
if (isset($data['status']) && $data['status'] === 'success' && is_array($data['data'])) {
    foreach ($data['data'] as $item) {
        if (isset($item['mal_id']) && $item['mal_id'] == $id) {
            $apiAnime = $item;
            break;
        }
    }
}

// Gabungkan informasi anime
$anime = [
    'mal_id' => $id,
    'title'  => $dbAnime['title'] ?? ($apiAnime['title'] ?? 'Anime Tidak Ditemukan'),
];

// --- AMBIL TOTAL EPISODE MAKSIMUM DARI DATABASE UNTUK DINAMIS ---
$max_episode = 12; // Default fallback
$maxQuery = $conn->prepare("SELECT MAX(episode_number) as max_ep FROM episodes WHERE anime_id = ?");
if ($maxQuery) {
    $maxQuery->bind_param("i", $id);
    $maxQuery->execute();
    $maxRes = $maxQuery->get_result();
    if ($maxRow = $maxRes->fetch_assoc()) {
        if (!empty($maxRow['max_ep']) && $maxRow['max_ep'] > 0) {
            $max_episode = intval($maxRow['max_ep']);
        }
    }
    $maxQuery->close();
}

// 3. AMBIL LINK EMBED DENGAN VALIDASI KETAT
// Pertama, ambil link Episode 1 sebagai dasar/fallback utama
$embedUrl = "";
$fallbackStmt = $conn->prepare("SELECT embed_url FROM episodes WHERE anime_id = ? AND episode_number = 1");
if ($fallbackStmt) {
    $fallbackStmt->bind_param("i", $id);
    $fallbackStmt->execute();
    $fallbackRes = $fallbackStmt->get_result();
    if ($fallbackRow = $fallbackRes->fetch_assoc()) {
        $embedUrl = $fallbackRow['embed_url'];
    }
    $fallbackStmt->close();
}

// Jika Episode 1 di tabel episodes kosong, gunakan embed_url dari tabel anime_list
if (empty($embedUrl)) {
    $embedUrl = $dbAnime['embed_url'] ?? "https://www.youtube.com/embed/dQw4w9WgXcQ";
}

// 4. Cek apakah episode yang diminta ($ep) benar-benar sudah ada di database
$ep_stmt = $conn->prepare("SELECT embed_url FROM episodes WHERE anime_id = ? AND episode_number = ?");
if ($ep_stmt) {
    $ep_stmt->bind_param("ii", $id, $ep);
    $ep_stmt->execute();
    $ep_result = $ep_stmt->get_result();
    if ($ep_row = $ep_result->fetch_assoc()) {
        if (!empty($ep_row['embed_url'])) {
            // Jika episode yang diminta ADA, gunakan link ini
            $embedUrl = $ep_row['embed_url'];
        } else {
            // Jika kolom embed_url kosong, paksa arahkan kembali ke episode 1 / redirect
            header("Location: watch.php?id=" . $id . "&ep=1");
            exit;
        }
    } else {
        // Jika data episode tersebut BELUM ADA di database sama sekali, 
        // paksa redirect kembali ke Episode 1 supaya tidak memutar video yang salah!
        if ($ep > 1) {
            header("Location: watch.php?id=" . $id . "&ep=1");
            exit;
        }
    }
    $ep_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nonton <?= htmlspecialchars($anime['title']); ?> - Episode <?= $ep; ?> - Picter Anime</title>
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
<body class="bg-darkBg text-slate-100 min-h-screen">

    <header class="sticky top-0 z-50 bg-darkBg/80 backdrop-blur-md border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <img src="assets/img/PicterAnimeLogo.png" alt="Picter Anime Logo" class="h-20 sm:h-24 w-37 object-contain">
            </div>
            <a href="detail.php?id=<?= $id; ?>" class="px-5 py-2.5 bg-slate-800/80 hover:bg-slate-700 text-slate-200 text-sm font-semibold rounded-xl border border-slate-700 flex items-center gap-2 transition-all">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Detail
            </a>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Pemutar Video Stream Online (Iframe) -->
        <div class="relative w-full aspect-video bg-black rounded-3xl overflow-hidden border border-slate-800 shadow-2xl mb-6">
            <iframe src="<?= htmlspecialchars($embedUrl); ?>" 
                    class="w-full h-full border-0 absolute inset-0" 
                    allowfullscreen 
                    scrolling="no">
            </iframe>
        </div>

        <!-- Info & Navigasi Episode -->
        <div class="bg-cardBg border border-slate-800 rounded-3xl p-6 sm:p-8 shadow-xl">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-6 border-b border-slate-800">
                <div>
                    <span class="px-3 py-1 bg-primaryNeon/20 text-primaryNeon rounded-full text-xs font-bold">Sub Indo</span>
                    <h1 class="text-xl sm:text-2xl font-bold text-white mt-2"><?= htmlspecialchars($anime['title']); ?> - Episode <?= $ep; ?></h1>
                </div>
                <div class="flex items-center gap-3">
                    <?php if ($ep > 1): ?>
                        <a href="watch.php?id=<?= $id; ?>&ep=<?= $ep - 1; ?>" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-bold transition-colors">
                            <i class="fa-solid fa-chevron-left mr-1"></i> Prev Ep
                        </a>
                    <?php endif; ?>
                    <?php if ($ep < $max_episode): ?>
                        <a href="watch.php?id=<?= $id; ?>&ep=<?= $ep + 1; ?>" class="px-4 py-2 bg-primaryNeon hover:bg-primaryNeon/80 text-white rounded-xl text-xs font-bold transition-colors shadow-lg shadow-primaryNeon/30">
                            Next Ep <i class="fa-solid fa-chevron-right ml-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <h3 class="text-sm font-bold text-slate-300 mb-3">Pilih Episode Lain (1 - <?= $max_episode; ?>):</h3>
            <div class="grid grid-cols-6 sm:grid-cols-12 gap-2">
                <?php for ($i = 1; $i <= $max_episode; $i++): 
                    // Cek apakah episode ini benar-benar ada di database
                    $check_btn = $conn->prepare("SELECT id FROM episodes WHERE anime_id = ? AND episode_number = ?");
                    $check_btn->bind_param("ii", $id, $i);
                    $check_btn->execute();
                    $btn_res = $check_btn->get_result();
                    $is_uploaded = ($btn_res->num_rows > 0);
                    $check_btn->close();

                    $is_active = ($i == $ep);
                ?>
                    <?php if ($is_uploaded): ?>
                        <!-- Jika episode sudah di-upload, tombol bisa diklik normal -->
                        <a href="watch.php?id=<?= $id; ?>&ep=<?= $i; ?>" class="py-2.5 text-center rounded-xl text-xs font-bold border transition-all <?= $is_active ? 'bg-primaryNeon text-white border-primaryNeon shadow-md shadow-primaryNeon/40' : 'bg-slate-900 text-slate-300 border-slate-800 hover:border-primaryNeon/50'; ?>">
                            <?= $i; ?>
                        </a>
                    <?php else: ?>
                        <!-- Jika episode belum di-upload, tombol mati / abu-abu dan tidak bisa diklik -->
                        <span class="py-2.5 text-center rounded-xl text-xs font-bold bg-slate-900/50 text-slate-600 border border-slate-800/80 cursor-not-allowed select-none" title="Episode belum dirilis">
                            <?= $i; ?>
                        </span>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
        </div>
    </main>

    <script>
    // Kirim data riwayat tontonan otomatis saat halaman watch.php dibuka
    document.addEventListener("DOMContentLoaded", function() {
        const urlParams = new URLSearchParams(window.location.search);
        const animeId = urlParams.get('id');
        const episodeNum = urlParams.get('ep') || 1; 

        if (animeId) {
            let formData = new FormData();
            formData.append('anime_id', animeId);
            formData.append('episode_number', episodeNum);
            formData.append('watch_time', 0);

            fetch('save_history.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(data => {
                console.log("Riwayat tontonan berhasil dicatat:", data);
            })
            .catch(error => {
                console.error("Gagal mencatat riwayat:", error);
            });
        }
    });
</script>

<script>
// Timer 29 menit = 29 * 60 * 1000 milidetik = 1.740.000 ms
const WAKTU_MENONTON_MS = 29 * 60 * 1000; 

let sudahDapatXP = false;

setTimeout(() => {
    if (!sudahDapatXP) {
        sudahDapatXP = true;
        
        // Kirim sinyal ke file update_xp.php di background
        fetch('update_xp.php', {
            method: 'POST',
        })
        .then(response => response.json())
        .then(data => {
            if(data.status === 'success') {
                console.log("Selamat! Level naik karena sudah menonton 29 menit.");
            }
        })
        .catch(error => console.error('Error:', error));
    }
}, WAKTU_MENONTON_MS);
</script>
<?php include 'footer.php'; ?>
</body>
</html>