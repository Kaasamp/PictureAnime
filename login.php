<?php
session_start();

// Jika sudah login, langsung arahkan sesuai role
if (isset($_SESSION['login']) && $_SESSION['login'] === true) {
    $dest = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') ? 'admin/index.php' : 'index.php';
    header("Location: " . $dest);
    exit;
}

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";
$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

$success_message = "";
$redirect_url    = "index.php";

if (isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE username = ?");
    mysqli_stmt_bind_param($stmt, "s", $username);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (mysqli_num_rows($result) === 1) {
        $row = mysqli_fetch_assoc($result);
        $login_valid = false;

        // 1. Cek password hash modern
        if (password_verify($password, $row['password'])) {
            $login_valid = true;
        }
        // 2. Fallback untuk akun lama lalu otomatis upgrade ke hash
        elseif ($password === $row['password']) {
            $login_valid = true;
            $new_hash = password_hash($password, PASSWORD_DEFAULT);
            $upd_pass = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd_pass, "si", $new_hash, $row['id']);
            mysqli_stmt_execute($upd_pass);
        }

        if ($login_valid) {
            $_SESSION['login']    = true;
            $_SESSION['user_id']  = $row['id']; // Menyimpan ID user untuk sistem iklan 30 menit & EXP
            $_SESSION['username'] = $row['username'];
            $_SESSION['role']     = $row['role'];

            $redirect_url    = ($row['role'] == 'admin') ? 'admin/index.php' : 'index.php';
            $success_message = "Login Berhasil! Mengalihkan...";
        } else {
            $error = "Username atau Password salah!";
        }
    } else {
        $error = "Username atau Password salah!";
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - PicterAnime</title>
    <link rel="icon" type="image/png" href="assets/img/PicterAnimeLogo.png">

    <!-- Anti-Kedip Theme Sync -->
    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.documentElement.classList.remove('dark');
        } else {
            document.documentElement.classList.add('dark');
        }
    </script>

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
                    },
                    keyframes: {
                        shake: {
                            '0%, 100%': { transform: 'translateX(0)' },
                            '20%, 60%': { transform: 'translateX(-6px)' },
                            '40%, 80%': { transform: 'translateX(6px)' },
                        },
                        float: {
                            '0%, 100%': { transform: 'translateY(0px)' },
                            '50%': { transform: 'translateY(-8px)' },
                        }
                    },
                    animation: {
                        shake: 'shake 0.4s ease-in-out',
                        float: 'float 4s ease-in-out infinite',
                    }
                }
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">

    <style>
        body { font-family: 'Inter', sans-serif; }
        .bg-grid-pattern {
            background-image: radial-gradient(rgba(139, 92, 246, 0.15) 1px, transparent 1px);
            background-size: 24px 24px;
        }

        /* ==================== ULTRA SMOOTH ANIMATION SUITE ==================== */
        @keyframes topBarDrop {
            0% { opacity: 0; transform: translateY(-20px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes cardEntrance {
            0% { opacity: 0; transform: translateY(26px) scale(0.97); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes btnShimmer {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        @keyframes textGradientFlow {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        @keyframes sparkFloat {
            0% { transform: translateY(100vh) scale(0) rotate(0deg); opacity: 0; }
            15% { opacity: 0.65; }
            85% { opacity: 0.45; }
            100% { transform: translateY(-12vh) scale(1.2) rotate(360deg); opacity: 0; }
        }
        @keyframes orbDrift1 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(45px, 28px) scale(1.14); }
        }
        @keyframes orbDrift2 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(-40px, -25px) scale(1.14); }
        }
        @keyframes themeSpin {
            0% { transform: rotate(0deg) scale(1); }
            50% { transform: rotate(180deg) scale(1.22); }
            100% { transform: rotate(360deg) scale(1); }
        }

        #scrollProgressBar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            width: 0%;
            z-index: 999;
            background: linear-gradient(90deg, #8b5cf6, #ec4899, #38bdf8, #8b5cf6);
            background-size: 300% 100%;
            animation: textGradientFlow 4s linear infinite;
            box-shadow: 0 0 12px rgba(139, 92, 246, 0.7);
            pointer-events: none;
            transition: width 0.08s linear;
        }

        .top-nav-anim {
            animation: topBarDrop 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        .login-card-anim {
            animation: cardEntrance 0.7s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        .gradient-btn-anim {
            background-size: 220% 220%;
            animation: btnShimmer 3.8s ease infinite;
        }

        .bg-orb-1 { animation: orbDrift1 15s ease-in-out infinite; }
        .bg-orb-2 { animation: orbDrift2 19s ease-in-out infinite; }

        .spark-dot {
            position: absolute;
            border-radius: 9999px;
            pointer-events: none;
            animation: sparkFloat linear infinite;
        }

        .theme-spin {
            animation: themeSpin 0.5s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>

    <?php if (!empty($success_message)) : ?>
        <script>
            setTimeout(function() {
                window.location.href = "<?= $redirect_url; ?>";
            }, 1200);
        </script>
    <?php endif; ?>
</head>
<body class="bg-slate-50 dark:bg-darkBg text-slate-900 dark:text-slate-100 min-h-screen flex items-center justify-center p-4 sm:p-6 relative overflow-hidden bg-grid-pattern selection:bg-primaryNeon selection:text-white transition-colors duration-300">

    <!-- ==================== TOP SCROLL PROGRESS BAR ==================== -->
    <div id="scrollProgressBar" aria-hidden="true"></div>

    <!-- Ambient Glow, Sparks & Interactive Cursor Spotlight -->
    <div id="ambientParticles" class="fixed inset-0 pointer-events-none overflow-hidden z-0" aria-hidden="true">
        <div id="cursorGlow" class="pointer-events-none fixed w-[500px] h-[500px] rounded-full bg-primaryNeon/15 blur-[120px] -translate-x-1/2 -translate-y-1/2 transition-transform duration-75 hidden md:block"></div>
        <div class="bg-orb-1 fixed -top-32 -left-32 w-96 h-96 bg-primaryNeon/20 rounded-full blur-3xl pointer-events-none"></div>
        <div class="bg-orb-2 fixed -bottom-32 -right-32 w-96 h-96 bg-accentNeon/20 rounded-full blur-3xl pointer-events-none"></div>
    </div>

    <!-- Top Navigation Bar -->
    <div class="top-nav-anim fixed top-5 left-5 right-5 flex items-center justify-between z-20 max-w-6xl mx-auto">
        <a href="index.php" class="group inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/80 dark:bg-cardBg/80 backdrop-blur-md border border-slate-200 dark:border-slate-800 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:border-primaryNeon hover:text-primaryNeon hover:-translate-x-0.5 active:scale-95 transition-all shadow-sm">
            <i class="fa-solid fa-arrow-left transition-transform duration-300 group-hover:-translate-x-1"></i>
            <span>Kembali ke Beranda</span>
        </a>

        <button id="themeToggle" type="button" class="w-9 h-9 rounded-full bg-white/80 dark:bg-cardBg/80 backdrop-blur-md border border-slate-200 dark:border-slate-800 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon hover:scale-105 active:scale-95 transition-all shadow-sm" title="Ganti Tema">
            <i id="themeIcon" class="fa-solid fa-sun text-xs"></i>
        </button>
    </div>

    <!-- Main Container (Split Card) -->
    <div class="login-card-anim w-full max-w-4xl grid grid-cols-1 lg:grid-cols-12 bg-white/90 dark:bg-cardBg/90 backdrop-blur-2xl border border-slate-200/80 dark:border-slate-800/80 hover:border-primaryNeon/40 rounded-3xl shadow-2xl overflow-hidden relative z-10 transition-colors duration-300 <?= isset($error) ? 'animate-shake' : ''; ?>">

        <!-- Sisi Kiri: Showcase Fitur & Identitas (Desktop) -->
        <div class="hidden lg:flex lg:col-span-5 relative bg-gradient-to-br from-slate-900 via-[#161e35] to-slate-950 p-8 flex-col justify-between text-white overflow-hidden border-r border-slate-800">
            <div class="absolute inset-0 opacity-20 transition-transform duration-700 hover:scale-105" style="background-image: url('https://images.unsplash.com/photo-1578632767115-351597cf2477?q=80&w=800&auto=format&fit=crop'); background-size: cover; background-position: center;"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-darkBg via-darkBg/80 to-transparent"></div>

            <div class="relative z-10">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime" class="h-14 w-auto object-contain mb-6 animate-float drop-shadow-[0_0_14px_rgba(139,92,246,0.45)]">
                <span class="inline-block px-3 py-1 rounded-full bg-primaryNeon/20 border border-primaryNeon/40 text-primaryNeon text-[10px] font-bold uppercase tracking-wider mb-3">
                    PicterAnime Member
                </span>
                <h2 class="text-2xl font-extrabold leading-snug">
                    Nonton Anime Favorit & Naikkan Rank Kamu!
                </h2>
                <p class="text-xs text-slate-400 mt-2 leading-relaxed">
                    Simpan riwayat tontonan otomatis, kumpulkan EXP dari setiap episode, dan buka badge eksklusif di profilmu.
                </p>
            </div>

            <!-- Mini Feature Badges -->
            <div class="relative z-10 space-y-2.5 pt-6 border-t border-slate-800/80">
                <div class="group flex items-center gap-3 text-xs text-slate-300 hover:text-white transition-colors">
                    <div class="w-7 h-7 rounded-lg bg-primaryNeon/20 text-primaryNeon flex items-center justify-center flex-shrink-0 transition-transform duration-300 group-hover:scale-110">
                        <i class="fa-solid fa-bolt"></i>
                    </div>
                    <span>Dapatkan <strong>+25 EXP</strong> setiap menonton</span>
                </div>
                <div class="group flex items-center gap-3 text-xs text-slate-300 hover:text-white transition-colors">
                    <div class="w-7 h-7 rounded-lg bg-accentNeon/20 text-accentNeon flex items-center justify-center flex-shrink-0 transition-transform duration-300 group-hover:scale-110">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </div>
                    <span>Lanjutkan menit terakhir secara otomatis</span>
                </div>
            </div>
        </div>

        <!-- Sisi Kanan: Form Login Interaktif -->
        <div class="lg:col-span-7 p-7 sm:p-10 flex flex-col justify-center">
            <div class="text-center lg:text-left mb-7">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime" class="h-12 mx-auto lg:hidden mb-3 object-contain animate-float">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                    Selamat Datang
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                    Masuk untuk melanjutkan menonton anime
                </p>
            </div>

            <!-- Notifikasi Sukses Login -->
            <?php if (!empty($success_message)) : ?>
                <div class="mb-5 text-xs text-emerald-500 dark:text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 p-3.5 rounded-2xl font-bold flex items-center justify-center gap-2.5 animate-pulse">
                    <i class="fa-solid fa-circle-notch fa-spin text-sm"></i>
                    <span><?= htmlspecialchars($success_message); ?></span>
                </div>
            <?php endif; ?>

            <!-- Notifikasi Error Login -->
            <?php if (isset($error)) : ?>
                <div class="mb-5 text-xs text-red-500 dark:text-red-400 bg-red-500/10 border border-red-500/20 p-3.5 rounded-2xl flex items-center gap-2.5 font-medium">
                    <i class="fa-solid fa-circle-exclamation text-sm flex-shrink-0 animate-bounce"></i>
                    <span><?= htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <form id="loginForm" action="" method="POST" class="space-y-5">
                <!-- Username -->
                <div>
                    <label for="usernameInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-2">
                        Username
                    </label>
                    <div class="relative group">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 group-focus-within:text-primaryNeon group-focus-within:scale-110 transition-all">
                            <i class="fa-solid fa-user text-xs"></i>
                        </span>
                        <input type="text" id="usernameInput" name="username" required autofocus
                            value="<?= htmlspecialchars($_POST['username'] ?? ''); ?>"
                            placeholder="Masukkan username..."
                            class="w-full bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-xl py-3.5 pl-11 pr-4 text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-primaryNeon focus:ring-4 focus:ring-primaryNeon/15 transition-all">
                    </div>
                </div>

                <!-- Password -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label for="passwordInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                            Password
                        </label>
                        <span id="capsWarning" class="hidden text-[10px] font-bold text-amber-500 flex items-center gap-1 animate-pulse">
                            <i class="fa-solid fa-triangle-exclamation"></i> CapsLock Aktif
                        </span>
                    </div>
                    <div class="relative group">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 group-focus-within:text-primaryNeon group-focus-within:scale-110 transition-all">
                            <i class="fa-solid fa-lock text-xs"></i>
                        </span>
                        <input type="password" id="passwordInput" name="password" required
                            placeholder="Masukkan password..."
                            class="w-full bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-xl py-3.5 pl-11 pr-11 text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-primaryNeon focus:ring-4 focus:ring-primaryNeon/15 transition-all">
                        <button type="button" id="togglePassBtn" class="absolute inset-y-0 right-0 pr-4 flex items-center text-slate-400 hover:text-primaryNeon hover:scale-110 active:scale-95 transition-all" title="Lihat / Sembunyikan Password">
                            <i id="eyeIcon" class="fa-solid fa-eye text-xs"></i>
                        </button>
                    </div>
                </div>

                <!-- Tombol Submit -->
                <div class="pt-2">
                    <button type="submit" id="submitBtn" name="login"
                        class="w-full py-3.5 bg-gradient-to-r from-primaryNeon to-accentNeon gradient-btn-anim text-white font-bold text-sm rounded-xl shadow-lg shadow-primaryNeon/25 hover:opacity-95 hover:scale-[1.01] active:scale-[0.98] transition-all flex items-center justify-center gap-2 cursor-pointer">
                        <span id="btnText">Masuk</span>
                        <i id="btnIcon" class="fa-solid fa-right-to-bracket text-xs transition-transform"></i>
                    </button>
                </div>
            </form>

            <p class="text-xs text-slate-500 dark:text-slate-400 text-center mt-7 pt-5 border-t border-slate-200/80 dark:border-slate-800">
                Belum punya akun? <a href="register.php" class="text-primaryNeon dark:text-purple-400 font-bold hover:underline ml-1 transition-colors">Daftar di sini</a>
            </p>
        </div>
    </div>

    <script>
        // ==================== SCROLL PROGRESS & FLOATING SPARKS ====================
        document.addEventListener('DOMContentLoaded', () => {
            const progressBar = document.getElementById('scrollProgressBar');
            window.addEventListener('scroll', () => {
                if (!progressBar) return;
                const docHeight = document.documentElement.scrollHeight - window.innerHeight;
                const scrolled = docHeight > 0 ? (window.scrollY / docHeight) * 100 : 0;
                progressBar.style.width = scrolled + '%';
            }, { passive: true });

            const particleContainer = document.getElementById('ambientParticles');
            if (particleContainer && window.innerWidth >= 640) {
                const colors = ['rgba(139,92,246,0.55)', 'rgba(236,72,153,0.55)', 'rgba(56,189,248,0.45)', 'rgba(251,191,36,0.45)'];
                for (let i = 0; i < 12; i++) {
                    const dot = document.createElement('span');
                    const size = Math.floor(Math.random() * 5) + 3;
                    dot.className = 'spark-dot';
                    dot.style.width = size + 'px';
                    dot.style.height = size + 'px';
                    dot.style.left = (Math.random() * 100) + '%';
                    dot.style.background = colors[i % colors.length];
                    dot.style.boxShadow = `0 0 ${size * 3}px ${colors[i % colors.length]}`;
                    dot.style.animationDuration = (Math.random() * 12 + 12) + 's';
                    dot.style.animationDelay = '-' + (Math.random() * 15) + 's';
                    particleContainer.appendChild(dot);
                }
            }
        });

        // 1. Efek Cahaya Mengikuti Kursor
        const cursorGlow = document.getElementById('cursorGlow');
        document.addEventListener('mousemove', (e) => {
            if (cursorGlow) {
                cursorGlow.style.left = e.clientX + 'px';
                cursorGlow.style.top = e.clientY + 'px';
            }
        });

        // 2. Toggle Show / Hide Password
        const togglePassBtn = document.getElementById('togglePassBtn');
        const passwordInput = document.getElementById('passwordInput');
        const eyeIcon       = document.getElementById('eyeIcon');

        togglePassBtn.addEventListener('click', () => {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            eyeIcon.classList.toggle('fa-eye', !isHidden);
            eyeIcon.classList.toggle('fa-eye-slash', isHidden);
            eyeIcon.classList.remove('theme-spin');
            void eyeIcon.offsetWidth;
            eyeIcon.classList.add('theme-spin');
        });

        // 3. Deteksi CapsLock Otomatis
        const capsWarning = document.getElementById('capsWarning');
        passwordInput.addEventListener('keyup', (e) => {
            if (e.getModifierState && e.getModifierState('CapsLock')) {
                capsWarning.classList.remove('hidden');
            } else {
                capsWarning.classList.add('hidden');
            }
        });

        // 4. Animasi Loading saat Tombol Submit Ditekan
        const loginForm = document.getElementById('loginForm');
        const submitBtn = document.getElementById('submitBtn');
        const btnText   = document.getElementById('btnText');
        const btnIcon   = document.getElementById('btnIcon');

        loginForm.addEventListener('submit', () => {
            setTimeout(() => {
                submitBtn.classList.add('opacity-80', 'pointer-events-none');
                btnText.textContent = 'Memproses...';
                btnIcon.className = 'fa-solid fa-circle-notch fa-spin text-xs';
            }, 10);
        });

        // 5. Switch Dark / Light Mode
        const themeToggle = document.getElementById('themeToggle');
        const themeIcon   = document.getElementById('themeIcon');
        const htmlEl      = document.documentElement;

        function syncIcon() {
            if (htmlEl.classList.contains('dark')) {
                themeIcon.classList.replace('fa-moon', 'fa-sun');
            } else {
                themeIcon.classList.replace('fa-sun', 'fa-moon');
            }
        }
        syncIcon();

        themeToggle.addEventListener('click', () => {
            htmlEl.classList.toggle('dark');
            localStorage.setItem('theme', htmlEl.classList.contains('dark') ? 'dark' : 'light');
            syncIcon();
            themeIcon.classList.remove('theme-spin');
            void themeIcon.offsetWidth;
            themeIcon.classList.add('theme-spin');
        });
    </script>
</body>
</html>