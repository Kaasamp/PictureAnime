<?php
session_start();
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FAQ - Tanya Jawab - Picter Anime</title>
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

    <!-- Main Content FAQ -->
    <main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12 flex-grow">
        <div class="bg-cardBg border border-slate-800 rounded-3xl p-6 sm:p-10 shadow-2xl">
            <div class="flex items-center gap-3 mb-8 pb-4 border-b border-slate-800">
                <div class="w-12 h-12 rounded-2xl bg-primaryNeon/10 border border-primaryNeon/20 flex items-center justify-center text-primaryNeon text-xl">
                    <i class="fa-solid fa-circle-question"></i>
                </div>
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-white">Frequently Asked Questions (FAQ)</h1>
                    <p class="text-xs text-slate-400">Pertanyaan yang sering diajukan seputar Picter Anime</p>
                </div>
            </div>

            <div class="space-y-6 text-sm text-slate-300">
                <div class="p-4 bg-slate-900/50 border border-slate-800 rounded-2xl">
                    <h2 class="font-bold text-white text-base mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-q text-primaryNeon"></i> Apakah menonton anime di Picter Anime gratis?
                    </h2>
                    <p class="text-slate-400 pl-6">
                        Ya, seluruh anime yang tersedia di platform ini dapat ditonton secara gratis dengan sistem akses tayang yang mudah.
                    </p>
                </div>

                <div class="p-4 bg-slate-900/50 border border-slate-800 rounded-2xl">
                    <h2 class="font-bold text-white text-base mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-q text-primaryNeon"></i> Mengapa riwayat tontonan saya tidak tersimpan?
                    </h2>
                    <p class="text-slate-400 pl-6">
                        Pastikan Anda sudah **login** ke dalam akun Anda. Fitur riwayat tontonan otomatis akan mencatat anime dan episode yang sedang Anda tonton khusus untuk akun yang aktif.
                    </p>
                </div>

                <div class="p-4 bg-slate-900/50 border border-slate-800 rounded-2xl">
                    <h2 class="font-bold text-white text-base mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-q text-primaryNeon"></i> Bagaimana jika video atau episode anime mengalami error/rusak?
                    </h2>
                    <p class="text-slate-400 pl-6">
                        Jika Anda menemukan link atau video yang tidak bisa diputar, Anda bisa segera melaporkannya melalui menu **Customer Service (CS)** atau **Contact Us** di bagian bawah halaman web.
                    </p>
                </div>

                <div class="p-4 bg-slate-900/50 border border-slate-800 rounded-2xl">
                    <h2 class="font-bold text-white text-base mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-q text-primaryNeon"></i> Apakah Picter Anime memiliki aplikasi mobile?
                    </h2>
                    <p class="text-slate-400 pl-6">
                        Saat ini Picter Anime hanya tersedia dalam versi web. Namun, kami sedang mengembangkan aplikasi mobile untuk Android dan iOS agar pengalaman menonton lebih nyaman.
                    </p>
                </div>                

                <div class="p-4 bg-slate-900/50 border border-slate-800 rounded-2xl">
                    <h2 class="font-bold text-white text-base mb-2 flex items-center gap-2">
                        <i class="fa-solid fa-q text-primaryNeon"></i> Apakah saya harus membuat akun untuk menonton?
                    </h2>
                    <p class="text-slate-400 pl-6">
                        Anda tetap bisa menikmati tayangan anime, namun memiliki akun akan memberikan keuntungan seperti mencatat riwayat tontonan terakhir dan fitur interaktif lainnya.
                    </p>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer Include -->
    <?php include '../../footer.php'; ?>

</body>
</html>