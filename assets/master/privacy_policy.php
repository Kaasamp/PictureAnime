<?php
session_start();
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kebijakan Privasi - Picter Anime</title>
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
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-darkBg text-slate-100 min-h-screen flex flex-col justify-between selection:bg-primaryNeon selection:text-white">

    <!-- Header Navbar -->
    <header class="sticky top-0 z-50 bg-darkBg/80 backdrop-blur-md border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <div class="flex items-center gap-3 cursor-pointer" onclick="window.location.href='index.php'">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-primaryNeon to-accentNeon flex items-center justify-center shadow-lg shadow-primaryNeon/30">
                    <i class="fa-solid fa-play text-white text-lg"></i>
                </div>
                <span class="text-2xl font-extrabold tracking-wider bg-gradient-to-r from-white via-slate-200 to-primaryNeon bg-clip-text text-transparent">Picter<span class="text-accentNeon">Anime</span></span>
            </div>
            <a href="../../index.php" class="px-5 py-2.5 bg-slate-800/80 hover:bg-slate-700 text-slate-200 text-sm font-semibold rounded-xl border border-slate-700 flex items-center gap-2 transition-all">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda
            </a>
        </div>
    </header>

    <!-- Main Content Privacy Policy -->
    <main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12 flex-grow">
        <div class="bg-cardBg border border-slate-800 rounded-3xl p-6 sm:p-10 shadow-2xl">
            <div class="flex items-center gap-3 mb-6 pb-4 border-b border-slate-800">
                <div class="w-12 h-12 rounded-2xl bg-primaryNeon/10 border border-primaryNeon/20 flex items-center justify-center text-primaryNeon text-xl">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-white">Kebijakan Privasi</h1>
                    <p class="text-xs text-slate-400">Terakhir diperbarui: Oktober 2026</p>
                </div>
            </div>

            <div class="space-y-6 text-sm text-slate-300 leading-relaxed">
                <div>
                    <h2 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-circle text-[6px] text-primaryNeon"></i> 1. Informasi yang Kami Kumpulkan
                    </h2>
                    <p class="text-slate-400 pl-4">
                        Kami mengumpulkan informasi dasar saat Anda mendaftar akun, seperti nama pengguna (username) dan kata sandi (password). Kami juga mencatat riwayat tontonan dan aktivitas situs secara otomatis untuk meningkatkan pengalaman menonton Anda di Picter Anime.
                    </p>
                </div>

                <div>
                    <h2 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-circle text-[6px] text-primaryNeon"></i> 2. Penggunaan Data Pengguna
                    </h2>
                    <p class="text-slate-400 pl-4">
                        Data seperti riwayat tontonan digunakan sepenuhnya untuk keperluan fungsional situs, seperti fitur "Lanjutkan Tontonan" di halaman beranda akun Anda. Kami tidak pernah memperjualbelikan data pribadi Anda kepada pihak ketiga.
                    </p>
                </div>

                <div>
                    <h2 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-circle text-[6px] text-primaryNeon"></i> 3. Keamanan Data
                    </h2>
                    <p class="text-slate-400 pl-4">
                        Kami berupaya melindungi informasi akun Anda dengan sistem keamanan database lokal yang wajar. Namun, perlu diingat bahwa tidak ada metode transmisi internet yang 100% aman.
                    </p>
                </div>

                <div>
                    <h2 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-circle text-[6px] text-primaryNeon"></i> 4. Hak Cipta & Pihak Ketiga
                    </h2>
                    <p class="text-slate-400 pl-4">
                        Website ini tidak menyimpan file video apa pun di server sendiri. Seluruh video dan tautan disematkan (embed) dari penyedia layanan video pihak ketiga yang independen.
                    </p>
                </div>

                <div>
                    <h2 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-circle text-[6px] text-primaryNeon"></i> 5. Perubahan Kebijakan
                    </h2>
                    <p class="text-slate-400 pl-4">
                        Kebijakan privasi ini dapat diubah sewaktu-waktu demi kenyamanan bersama. Perubahan akan langsung ditampilkan pada halaman ini.
                    </p>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer Include -->
    <?php include '../../footer.php'; ?>

</body>
</html>