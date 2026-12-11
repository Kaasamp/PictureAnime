<?php
require_once __DIR__ . '/session_config.php';
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";
$conn = mysqli_connect($host, $user, $pass, $db);

$anime_id = $_GET['id'] ?? 1;
$episode  = $_GET['ep'] ?? 1;

// Jika tombol 'Lewati Iklan / Selesai' diklik setelah timer habis
if (isset($_POST['claim_ad'])) {
    $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
    if ($user_id) {
        // Set waktu kedaluwarsa 30 menit ke depan
        $expires_at = date('Y-m-d H:i:s', strtotime('+30 minutes'));
        mysqli_query($conn, "UPDATE users SET ad_expires_at = '$expires_at' WHERE id = '$user_id'");
    }
    // Lanjut ke halaman nonton
    header("Location: watch.php?id=$anime_id&ep=$episode");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tonton Iklan - Picter Anime</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#0b0f19] text-slate-100 min-h-screen flex items-center justify-center p-4">
    <div class="bg-[#131b2e] border border-slate-800 rounded-3xl p-8 max-w-md w-full text-center shadow-2xl">
        <h2 class="text-2xl font-extrabold mb-2 text-white">Sponsor / Iklan</h2>
        <p class="text-xs text-slate-400 mb-6">Harap tunggu sebentar sebelum melanjutkan ke episode anime.</p>
        
        <!-- Kotak Simulasi Iklan -->
        <div class="bg-slate-900 border border-slate-700 h-48 rounded-2xl flex items-center justify-center mb-6 relative overflow-hidden">
            <span class="text-slate-500 font-bold">IKLAN SPONSOR (Banner/Video)</span>
            <div id="timerBadge" class="absolute top-3 right-3 bg-black/70 px-3 py-1 rounded-full text-xs font-bold text-amber-400">
                Tunggu <span id="countdown">10</span> detik
            </div>
        </div>

        <!-- Form untuk lanjut setelah timer habis -->
        <form method="POST" id="adForm">
            <button type="submit" name="claim_ad" id="skipBtn" disabled 
                class="w-full py-3 bg-slate-800 text-slate-500 font-bold text-xs rounded-xl cursor-not-allowed transition-all">
                Harap Tunggu...
            </button>
        </form>
    </div>

    <script>
        let timeLeft = 10;
        const countdownEl = document.getElementById('countdown');
        const skipBtn = document.getElementById('skipBtn');
        const timerBadge = document.getElementById('timerBadge');

        const timer = setInterval(() => {
            timeLeft--;
            countdownEl.innerText = timeLeft;
            if (timeLeft <= 0) {
                clearInterval(timer);
                timerBadge.innerHTML = '<span class="text-green-400">Iklan Selesai!</span>';
                skipBtn.disabled = false;
                skipBtn.classList.remove('bg-slate-800', 'text-slate-500', 'cursor-not-allowed');
                skipBtn.classList.add('bg-purple-600', 'hover:bg-purple-500', 'text-white', 'shadow-lg', 'shadow-purple-600/30');
                skipBtn.innerText = 'Lanjutkan Menonton ';
            }
        }, 1000);
    </script>
    
</body>
</html>