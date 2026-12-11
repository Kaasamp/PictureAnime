<?php
require_once __DIR__ . '/session_config.php';
require_once 'otp_helper.php';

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
mysqli_set_charset($conn, "utf8mb4");

$success_message = "";
$redirect_url    = "index.php";

if (isset($_GET['verified']) && $_GET['verified'] == '1') {
    $verified_notice = "Akun berhasil diverifikasi! Silakan masuk dengan akun kamu.";
}

if (isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ss", $username, $username);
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
            // Jika akun belum verifikasi OTP, arahkan ke halaman verify_otp.php
            if (isset($row['is_verified']) && (int)$row['is_verified'] === 0) {
                $new_otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $new_expires = date('Y-m-d H:i:s', strtotime('+10 minutes'));
                $upd_otp     = mysqli_prepare($conn, "UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE id = ?");
                mysqli_stmt_bind_param($upd_otp, "ssi", $new_otp, $new_expires, $row['id']);
                mysqli_stmt_execute($upd_otp);

                kirimOTP('gmail', $row['email'], $row['username'], $new_otp);

                $_SESSION['pending_verify_id']     = (int)$row['id'];
                $_SESSION['pending_verify_method'] = 'gmail';
                header("Location: verify_otp.php");
                exit;
            }

            $_SESSION['login']    = true;
            $_SESSION['user_id']  = $row['id'];
            $_SESSION['id']       = $row['id'];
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Masuk - PicterAnime</title>
    <link rel="icon" type="image/png" href="assets/img/PicterAnimeLogo.png">

    <!-- Anti-Kedip Theme Sync -->
    <script>
        document.documentElement.classList.toggle('dark', localStorage.getItem('theme') !== 'light');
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
                        accentNeon: '#8b5cf6',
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
        html { scroll-behavior: smooth; -webkit-tap-highlight-color: transparent; }
        body {
            font-family: 'Inter', sans-serif;
            overscroll-behavior-y: contain;
            touch-action: manipulation;
        }
        button, a { -webkit-tap-highlight-color: transparent; user-select: none; }
        .bg-grid-pattern {
            background-image: radial-gradient(rgba(139, 92, 246, 0.14) 1px, transparent 1px);
            background-size: 24px 24px;
        }

        /* ==================== PURE CSS INSTANT LOADER & CURTAIN ==================== */
        #pageLoader {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: #0b0f19;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: opacity 0.35s ease, visibility 0.35s ease;
        }
        #pageLoader.loader-done {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }
        #pageTransitionCurtain {
            position: fixed;
            inset: 0;
            z-index: 9998;
            background: linear-gradient(180deg, #0b0f19 0%, #17122b 100%);
            border-bottom: 2px solid #8b5cf6;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transform-origin: top;
            transform: scaleY(0);
            pointer-events: none;
            transition: transform 0.36s cubic-bezier(0.77, 0, 0.175, 1);
        }
        #pageTransitionCurtain.is-entering {
            transform-origin: bottom;
            transform: scaleY(1);
        }
        .pure-ring-wrap {
            position: relative;
            width: 72px;
            height: 72px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
        }
        .pure-ring-outer {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            border: 3px solid rgba(139, 92, 246, 0.18);
            border-top-color: #8b5cf6;
            animation: pureSpin 0.85s linear infinite;
        }
        .pure-ring-inner {
            position: absolute;
            inset: 10px;
            border-radius: 50%;
            border: 3px solid transparent;
            border-bottom-color: #a78bfa;
            animation: pureSpin 1.2s linear infinite reverse;
        }
        .pure-play-core {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #8b5cf6;
            box-shadow: 0 0 20px rgba(139, 92, 246, 0.65);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .pure-play-triangle {
            width: 0;
            height: 0;
            margin-left: 3px;
            border-top: 6px solid transparent;
            border-bottom: 6px solid transparent;
            border-left: 10px solid #ffffff;
        }
        @keyframes pureSpin { to { transform: rotate(360deg); } }
        @keyframes loaderBar {
            0% { width: 0%; transform: translateX(-20%); }
            50% { width: 75%; }
            100% { width: 100%; transform: translateX(0%); }
        }
        .animate-loader-bar { animation: loaderBar 1.2s ease-in-out infinite; }

        /* ==================== ANIMASI UI ==================== */
        @keyframes topBarDrop {
            0% { opacity: 0; transform: translateY(-20px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes cardEntrance {
            0% { opacity: 0; transform: translateY(24px) scale(0.975); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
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

        .top-nav-anim { animation: topBarDrop 0.6s cubic-bezier(0.22, 1, 0.36, 1) both; }
        .login-card-anim { animation: cardEntrance 0.65s cubic-bezier(0.22, 1, 0.36, 1) both; }
        .bg-orb-1 { animation: orbDrift1 15s ease-in-out infinite; }
        .bg-orb-2 { animation: orbDrift2 19s ease-in-out infinite; }
        .spark-dot { position: absolute; border-radius: 9999px; pointer-events: none; animation: sparkFloat linear infinite; }
        .theme-spin { animation: themeSpin 0.5s cubic-bezier(0.34, 1.56, 0.64, 1); }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        /* ==================== ANDROID APK NATIVE MOBILE UI ==================== */
        @media (max-width: 767px) {
            body {
                padding-top: calc(64px + env(safe-area-inset-top, 0px));
                padding-bottom: calc(24px + env(safe-area-inset-bottom, 0px));
            }
            .top-nav-anim {
                top: 0 !important;
                left: 0 !important;
                right: 0 !important;
                padding: calc(10px + env(safe-area-inset-top, 0px)) 14px 10px 14px;
                background: rgba(11, 15, 25, 0.92);
                backdrop-filter: blur(18px);
                -webkit-backdrop-filter: blur(18px);
                border-bottom: 1px solid rgba(148, 163, 184, 0.14);
            }
            .spark-dot { display: none !important; }
        }
    </style>

    <?php if (!empty($success_message)) : ?>
        <script>
            setTimeout(function() {
                window.location.href = "<?= $redirect_url; ?>";
            }, 1100);
        </script>
    <?php endif; ?>
</head>
<body class="bg-slate-50 dark:bg-darkBg text-slate-900 dark:text-slate-100 min-h-[100dvh] flex flex-col justify-center px-3.5 sm:p-6 relative overflow-x-hidden bg-grid-pattern selection:bg-[#8b5cf6] selection:text-white transition-colors duration-300">

    <!-- ==================== 1. SMOOTH PAGE TRANSITION CURTAIN ==================== -->
    <div id="pageTransitionCurtain" aria-hidden="true">
        <div class="pure-ring-wrap">
            <div class="pure-ring-outer"></div>
            <div class="pure-ring-inner"></div>
            <div class="pure-play-core">
                <div class="pure-play-triangle"></div>
            </div>
        </div>
        <span style="color:#f8fafc;font-size:12px;font-weight:800;letter-spacing:2px;text-transform:uppercase;">
            Memuat <span style="color:#8b5cf6;">Halaman...</span>
        </span>
    </div>

    <!-- ==================== 2. PURE CSS INSTANT PAGE LOADER ==================== -->
    <div id="pageLoader">
        <div class="pure-ring-wrap">
            <div class="pure-ring-outer"></div>
            <div class="pure-ring-inner"></div>
            <div class="pure-play-core">
                <div class="pure-play-triangle"></div>
            </div>
        </div>
        <p style="color:#f8fafc;font-size:13px;font-weight:800;letter-spacing:2px;text-transform:uppercase;margin-bottom:10px;">
            Picter <span style="color:#8b5cf6;">Anime</span>
        </p>
        <div style="width:150px;height:4px;background:#1e293b;border-radius:999px;overflow:hidden;">
            <div class="animate-loader-bar" style="height:100%;background:#8b5cf6;border-radius:999px;"></div>
        </div>
    </div>

    <!-- Ambient Glow, Sparks & Interactive Cursor Spotlight -->
    <div id="ambientParticles" class="fixed inset-0 pointer-events-none overflow-hidden z-0" aria-hidden="true">
        <div id="cursorGlow" class="pointer-events-none fixed w-[500px] h-[500px] rounded-full bg-[#8b5cf6]/15 blur-[120px] -translate-x-1/2 -translate-y-1/2 transition-transform duration-75 hidden md:block"></div>
        <div class="bg-orb-1 fixed -top-32 -left-32 w-96 h-96 bg-[#8b5cf6]/20 rounded-full blur-3xl pointer-events-none"></div>
        <div class="bg-orb-2 fixed -bottom-32 -right-32 w-96 h-96 bg-[#8b5cf6]/15 rounded-full blur-3xl pointer-events-none"></div>
    </div>

    <!-- Top Navigation / Android App Bar -->
    <div class="top-nav-anim fixed md:top-5 md:left-5 md:right-5 flex items-center justify-between z-30 max-w-6xl mx-auto">
        <a href="index.php" class="group inline-flex items-center gap-2 px-3.5 py-2 rounded-xl md:rounded-full bg-slate-800/80 md:bg-white/80 md:dark:bg-cardBg/80 backdrop-blur-md border border-slate-700/80 md:border-slate-200 md:dark:border-slate-800 text-xs font-bold text-slate-100 md:text-slate-600 md:dark:text-slate-300 hover:border-[#8b5cf6] hover:text-[#8b5cf6] active:scale-95 transition-all shadow-sm">
            <i class="fa-solid fa-arrow-left transition-transform duration-300 group-hover:-translate-x-1"></i>
            <span>Beranda</span>
        </a>

        <span class="md:hidden text-xs font-extrabold tracking-wide text-white">Akun PicterAnime</span>

        <button id="themeToggle" type="button" class="w-9 h-9 rounded-xl md:rounded-full bg-slate-800/80 md:bg-white/80 md:dark:bg-cardBg/80 backdrop-blur-md border border-slate-700/80 md:border-slate-200 md:dark:border-slate-800 flex items-center justify-center text-amber-400 md:text-slate-600 md:dark:text-amber-400 hover:border-[#8b5cf6] active:scale-95 transition-all shadow-sm" title="Ganti Tema">
            <i id="themeIcon" class="fa-solid fa-sun text-xs"></i>
        </button>
    </div>

    <!-- Main Container (Split Card) -->
    <div class="login-card-anim w-full max-w-4xl mx-auto grid grid-cols-1 lg:grid-cols-12 bg-white/95 dark:bg-cardBg/95 backdrop-blur-2xl border border-slate-200/80 dark:border-slate-800/80 hover:border-[#8b5cf6]/40 rounded-3xl shadow-2xl overflow-hidden relative z-10 my-2 md:my-6 transition-colors duration-300 <?= isset($error) ? 'animate-shake' : ''; ?>">

        <!-- Sisi Kiri: Showcase Fitur & Identitas (Desktop) -->
        <div class="hidden lg:flex lg:col-span-5 relative bg-gradient-to-br from-slate-900 via-[#161e35] to-slate-950 p-8 flex-col justify-between text-white overflow-hidden border-r border-slate-800">
            <div class="absolute inset-0 opacity-20 transition-transform duration-700 hover:scale-105" style="background-image: url('https://images.unsplash.com/photo-1578632767115-351597cf2477?q=80&w=800&auto=format&fit=crop'); background-size: cover; background-position: center;"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-darkBg via-darkBg/80 to-transparent"></div>

            <div class="relative z-10">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime" class="h-14 w-auto object-contain mb-6 animate-float drop-shadow-[0_0_14px_rgba(139,92,246,0.45)]">
                <span class="inline-block px-3 py-1 rounded-full bg-[#8b5cf6]/20 border border-[#8b5cf6]/40 text-[#8b5cf6] text-[10px] font-bold uppercase tracking-wider mb-3">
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
                    <div class="w-7 h-7 rounded-lg bg-[#8b5cf6]/20 text-[#8b5cf6] flex items-center justify-center flex-shrink-0 transition-transform duration-300 group-hover:scale-110">
                        <i class="fa-solid fa-bolt"></i>
                    </div>
                    <span>Dapatkan <strong>+25 EXP</strong> setiap menonton</span>
                </div>
                <div class="group flex items-center gap-3 text-xs text-slate-300 hover:text-white transition-colors">
                    <div class="w-7 h-7 rounded-lg bg-[#8b5cf6]/20 text-[#8b5cf6] flex items-center justify-center flex-shrink-0 transition-transform duration-300 group-hover:scale-110">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </div>
                    <span>Lanjutkan menit terakhir secara otomatis</span>
                </div>
            </div>
        </div>

        <!-- Sisi Kanan: Form Login Interaktif -->
        <div class="lg:col-span-7 p-5 sm:p-8 md:p-10 flex flex-col justify-center">
            <div class="text-center lg:text-left mb-5 sm:mb-6">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime" class="h-14 mx-auto lg:hidden mb-2.5 object-contain animate-float">
                <h1 class="text-xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                    Selamat Datang
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                    Masuk untuk melanjutkan menonton anime
                </p>
            </div>

            <!-- Notifikasi Verifikasi OTP Berhasil -->
            <?php if (!empty($verified_notice)) : ?>
                <div class="mb-4 text-xs text-emerald-500 dark:text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 p-3.5 rounded-2xl font-bold flex items-center gap-2.5">
                    <i class="fa-solid fa-circle-check text-sm flex-shrink-0"></i>
                    <span><?= htmlspecialchars($verified_notice); ?></span>
                </div>
            <?php endif; ?>

            <!-- Notifikasi Sukses Login -->
            <?php if (!empty($success_message)) : ?>
                <div class="mb-4 text-xs text-emerald-500 dark:text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 p-3.5 rounded-2xl font-bold flex items-center justify-center gap-2.5 animate-pulse">
                    <i class="fa-solid fa-circle-notch fa-spin text-sm"></i>
                    <span><?= htmlspecialchars($success_message); ?></span>
                </div>
            <?php endif; ?>

            <!-- Notifikasi Error Login / Google Auth -->
            <div id="clientErrorBox" class="<?= isset($error) ? '' : 'hidden'; ?> mb-4 text-xs text-red-500 dark:text-red-400 bg-red-500/10 border border-red-500/20 p-3.5 rounded-2xl flex items-center gap-2.5 font-medium">
                <i class="fa-solid fa-circle-exclamation text-sm flex-shrink-0 animate-bounce"></i>
                <span id="clientErrorText"><?= htmlspecialchars($error ?? ''); ?></span>
            </div>

            <form id="loginForm" action="" method="POST" class="space-y-4">
                <!-- Username / Email -->
                <div>
                    <label for="usernameInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                        Username atau Email
                    </label>
                    <div class="relative group">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 group-focus-within:text-[#8b5cf6] transition-all">
                            <i class="fa-solid fa-user text-xs"></i>
                        </span>
                        <input type="text" id="usernameInput" name="username" required autocomplete="username" autocapitalize="none"
                            value="<?= htmlspecialchars($_POST['username'] ?? ''); ?>"
                            placeholder="Masukkan username atau email..."
                            class="w-full min-h-[48px] bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-2xl md:rounded-xl py-3 pl-11 pr-4 text-base sm:text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-[#8b5cf6] focus:ring-4 focus:ring-[#8b5cf6]/15 transition-all">
                    </div>
                </div>

                <!-- Password -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="passwordInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                            Password
                        </label>
                        <span id="capsWarning" class="hidden text-[10px] font-bold text-amber-500 flex items-center gap-1 animate-pulse">
                            <i class="fa-solid fa-triangle-exclamation"></i> CapsLock Aktif
                        </span>
                    </div>
                    <div class="relative group">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 group-focus-within:text-[#8b5cf6] transition-all">
                            <i class="fa-solid fa-lock text-xs"></i>
                        </span>
                        <input type="password" id="passwordInput" name="password" required autocomplete="current-password"
                            placeholder="Masukkan password..."
                            class="w-full min-h-[48px] bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-2xl md:rounded-xl py-3 pl-11 pr-12 text-base sm:text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-[#8b5cf6] focus:ring-4 focus:ring-[#8b5cf6]/15 transition-all">
                        <button type="button" id="togglePassBtn" aria-label="Lihat Password" class="absolute inset-y-0 right-0 w-12 flex items-center justify-center text-slate-400 hover:text-[#8b5cf6] active:scale-90 transition-all">
                            <i id="eyeIcon" class="fa-solid fa-eye text-sm"></i>
                        </button>
                    </div>
                </div>

                <!-- Tombol Submit -->
                <div class="pt-1">
                    <button type="submit" id="submitBtn" name="login"
                        class="w-full min-h-[48px] py-3.5 bg-[#8b5cf6] hover:bg-[#7c3aed] text-white font-extrabold text-sm rounded-2xl md:rounded-xl shadow-lg shadow-[#8b5cf6]/30 active:scale-[0.98] transition-all flex items-center justify-center gap-2 cursor-pointer">
                        <span id="btnText">Masuk Sekarang</span>
                        <i id="btnIcon" class="fa-solid fa-right-to-bracket text-xs transition-transform"></i>
                    </button>
                </div>
            </form>

            <!-- Pembatas & Masuk dengan Google + OTP -->
            <div class="relative my-5">
                <div class="absolute inset-0 flex items-center">
                    <div class="w-full border-t border-slate-200 dark:border-slate-800"></div>
                </div>
                <div class="relative flex justify-center text-[11px]">
                    <span class="px-3 bg-white dark:bg-cardBg text-slate-400 font-medium">atau masuk dengan Google (OTP Gmail)</span>
                </div>
            </div>

            <script src="https://accounts.google.com/gsi/client" async defer></script>
            <div id="googleAuthContainer" class="flex flex-col items-center justify-center min-h-[44px]">
                <div id="g_id_onload"
                     data-client_id="1030724550963-9hmpg21qu1fa1t2dg642nkibgabtm0gj.apps.googleusercontent.com"
                     data-context="signin"
                     data-ux_mode="popup"
                     data-callback="handleGoogleAuth"
                     data-auto_prompt="false">
                </div>
                <div class="g_id_signin"
                     data-type="standard"
                     data-shape="pill"
                     data-theme="filled_black"
                     data-text="signin_with"
                     data-size="large"
                     data-logo_alignment="left">
                </div>
            </div>

            <p class="text-xs text-slate-500 dark:text-slate-400 text-center mt-6 pt-4 border-t border-slate-200/80 dark:border-slate-800">
                Belum punya akun? <a href="register.php" class="text-[#8b5cf6] font-extrabold hover:underline ml-1 transition-colors">Daftar di sini</a>
            </p>
        </div>
    </div>

    <script>
        // ==================== FAST PAGE LOADER (ANTI BLANK) ====================
        (function () {
            const loader = document.getElementById('pageLoader');
            if (!loader) return;

            function hideLoader() {
                if (loader.dataset.hidden) return;
                loader.dataset.hidden = '1';
                loader.classList.add('loader-done');
                setTimeout(() => loader.remove(), 400);
            }

            if (document.readyState === 'interactive' || document.readyState === 'complete') {
                setTimeout(hideLoader, 150);
            } else {
                document.addEventListener('DOMContentLoaded', () => setTimeout(hideLoader, 150));
            }
            setTimeout(hideLoader, 1200);
        })();

        // Helper tampilkan error tanpa alert() browser
        function showClientError(msg) {
            const box  = document.getElementById('clientErrorBox');
            const text = document.getElementById('clientErrorText');
            if (box && text) {
                text.textContent = msg;
                box.classList.remove('hidden');
            }
        }

        // ==================== GOOGLE OAUTH + OTP HANDLER ====================
        function handleGoogleAuth(response) {
            const container = document.getElementById('googleAuthContainer');
            const originalHtml = container ? container.innerHTML : '';
            if (container) {
                container.innerHTML = '<div class="py-2 text-xs font-bold text-[#8b5cf6] flex items-center gap-2"><i class="fa-solid fa-circle-notch fa-spin"></i> Mengirim kode OTP ke Gmail Anda...</div>';
            }

            const formData = new FormData();
            formData.append('credential', response.credential);

            fetch('google_callback.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'otp_required') {
                    window.location.href = data.redirect;
                } else {
                    if (container) container.innerHTML = originalHtml;
                    showClientError(data.message || 'Autentikasi Google gagal.');
                }
            })
            .catch(() => {
                if (container) container.innerHTML = originalHtml;
                showClientError('Terjadi kesalahan jaringan saat menghubungkan ke Google.');
            });
        }

        // ==================== TRANSITION CURTAIN & SPARKS ====================
        document.addEventListener('DOMContentLoaded', () => {
            const curtain = document.getElementById('pageTransitionCurtain');
            if (curtain) {
                document.querySelectorAll('a[href]').forEach(link => {
                    const href = link.getAttribute('href');
                    if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank') return;

                    link.addEventListener('click', (e) => {
                        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
                        e.preventDefault();
                        curtain.classList.add('is-entering');
                        setTimeout(() => {
                            window.location.href = href;
                        }, 330);
                    });
                });

                window.addEventListener('pageshow', (e) => {
                    if (e.persisted) curtain.classList.remove('is-entering');
                });
            }

            const particleContainer = document.getElementById('ambientParticles');
            if (particleContainer && window.innerWidth >= 768) {
                const colors = ['rgba(139,92,246,0.55)', 'rgba(167,139,250,0.5)', 'rgba(56,189,248,0.45)', 'rgba(251,191,36,0.45)'];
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

        // 1. Efek Cahaya Mengikuti Kursor (Desktop)
        const cursorGlow = document.getElementById('cursorGlow');
        document.addEventListener('mousemove', (e) => {
            if (cursorGlow && window.innerWidth >= 768) {
                cursorGlow.style.left = e.clientX + 'px';
                cursorGlow.style.top = e.clientY + 'px';
            }
        });

        // 2. Toggle Show / Hide Password
        const togglePassBtn = document.getElementById('togglePassBtn');
        const passwordInput = document.getElementById('passwordInput');
        const eyeIcon       = document.getElementById('eyeIcon');

        togglePassBtn?.addEventListener('click', () => {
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
        passwordInput?.addEventListener('keyup', (e) => {
            if (e.getModifierState && e.getModifierState('CapsLock')) {
                capsWarning?.classList.remove('hidden');
            } else {
                capsWarning?.classList.add('hidden');
            }
        });

        // 4. Animasi Loading saat Tombol Submit Ditekan
        const loginForm = document.getElementById('loginForm');
        const submitBtn = document.getElementById('submitBtn');
        const btnText   = document.getElementById('btnText');
        const btnIcon   = document.getElementById('btnIcon');

        loginForm?.addEventListener('submit', () => {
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
            const isDark = htmlEl.classList.contains('dark');
            themeIcon.classList.toggle('fa-sun', isDark);
            themeIcon.classList.toggle('fa-moon', !isDark);
        }
        syncIcon();

        themeToggle?.addEventListener('click', () => {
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