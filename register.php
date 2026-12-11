<?php
require_once __DIR__ . '/session_config.php';
require_once 'otp_helper.php';

// Jika sudah login, langsung arahkan ke beranda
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

if (isset($_POST['register'])) {
    $username         = trim($_POST['username']);
    $email            = trim($_POST['email']);
    $whatsapp         = formatNomorWA(trim($_POST['whatsapp']));
    $password         = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $otp_method       = ($_POST['otp_method'] === 'whatsapp') ? 'whatsapp' : 'gmail';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format alamat Gmail/Email tidak valid!";
    } elseif (strlen($whatsapp) < 10) {
        $error = "Nomor WhatsApp tidak valid!";
    } elseif ($password !== $confirm_password) {
        $error = "Konfirmasi password tidak sesuai!";
    } else {
        // Cek apakah username, email, atau nomor WhatsApp sudah terdaftar
        $stmt_cek = mysqli_prepare($conn, "SELECT id, is_verified FROM users WHERE username = ? OR email = ? OR whatsapp = ?");
        mysqli_stmt_bind_param($stmt_cek, "sss", $username, $email, $whatsapp);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);

        if (mysqli_num_rows($res_cek) > 0) {
            $existing = mysqli_fetch_assoc($res_cek);
            if ($existing['is_verified'] == 0) {
                $_SESSION['pending_verify_id']     = $existing['id'];
                $_SESSION['pending_verify_method'] = $otp_method;
                header("Location: verify_otp.php");
                exit;
            }
            $error = "Username, Email, atau Nomor WhatsApp sudah terdaftar!";
        } else {
            // Hash password & buat kode OTP 6 digit
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $otp_code        = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otp_expires_at  = date('Y-m-d H:i:s', strtotime('+10 minutes'));
            $role            = 'user';
            $is_verified     = 0;

            $stmt_ins = mysqli_prepare($conn, "INSERT INTO users (username, email, whatsapp, password, otp_code, otp_expires_at, is_verified, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt_ins, "ssssssis", $username, $email, $whatsapp, $hashed_password, $otp_code, $otp_expires_at, $is_verified, $role);

            if (mysqli_stmt_execute($stmt_ins)) {
                $new_user_id = mysqli_insert_id($conn);
                $tujuan_otp  = ($otp_method === 'whatsapp') ? $whatsapp : $email;

                $kirim = kirimOTP($otp_method, $tujuan_otp, $username, $otp_code);

                if ($kirim['status']) {
                    $_SESSION['pending_verify_id']     = $new_user_id;
                    $_SESSION['pending_verify_method'] = $otp_method;
                    header("Location: verify_otp.php");
                    exit;
                } else {
                    mysqli_query($conn, "DELETE FROM users WHERE id = $new_user_id");
                    $error = $kirim['message'];
                }
            } else {
                $error = "Gagal mendaftarkan akun. Silakan coba lagi.";
            }
        }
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
    <title>Daftar Akun - PicterAnime</title>
    <link rel="icon" type="image/png" href="assets/img/PicterAnimeLogo.png">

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
                            '50%': { transform: 'translateY(-6px)' },
                        }
                    },
                    animation: {
                        shake: 'shake 0.4s ease-in-out',
                        float: 'float 3.5s ease-in-out infinite',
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
        button, a, label { -webkit-tap-highlight-color: transparent; user-select: none; }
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
        .register-card-anim { animation: cardEntrance 0.65s cubic-bezier(0.22, 1, 0.36, 1) both; }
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

    <div id="ambientParticles" class="fixed inset-0 pointer-events-none overflow-hidden z-0" aria-hidden="true">
        <div id="cursorGlow" class="pointer-events-none fixed w-[500px] h-[500px] rounded-full bg-[#8b5cf6]/15 blur-[120px] -translate-x-1/2 -translate-y-1/2 transition-transform duration-75 hidden md:block"></div>
        <div class="bg-orb-1 fixed -top-32 -right-32 w-96 h-96 bg-[#8b5cf6]/20 rounded-full blur-3xl pointer-events-none"></div>
        <div class="bg-orb-2 fixed -bottom-32 -left-32 w-96 h-96 bg-[#8b5cf6]/15 rounded-full blur-3xl pointer-events-none"></div>
    </div>

    <!-- Top Navigation / Android App Bar -->
    <div class="top-nav-anim fixed md:top-4 md:left-4 md:right-4 flex items-center justify-between z-30 max-w-6xl mx-auto">
        <a href="index.php" class="group inline-flex items-center gap-2 px-3.5 py-2 rounded-xl md:rounded-full bg-slate-800/80 md:bg-white/80 md:dark:bg-cardBg/80 backdrop-blur-md border border-slate-700/80 md:border-slate-200 md:dark:border-slate-800 text-xs font-bold text-slate-100 md:text-slate-600 md:dark:text-slate-300 hover:border-[#8b5cf6] hover:text-[#8b5cf6] active:scale-95 transition-all shadow-sm">
            <i class="fa-solid fa-arrow-left transition-transform duration-300 group-hover:-translate-x-1"></i>
            <span>Beranda</span>
        </a>

        <span class="md:hidden text-xs font-extrabold tracking-wide text-white">Daftar Akun Baru</span>

        <button id="themeToggle" type="button" class="w-9 h-9 rounded-xl md:rounded-full bg-slate-800/80 md:bg-white/80 md:dark:bg-cardBg/80 backdrop-blur-md border border-slate-700/80 md:border-slate-200 md:dark:border-slate-800 flex items-center justify-center text-amber-400 md:text-slate-600 md:dark:text-amber-400 hover:border-[#8b5cf6] active:scale-95 transition-all shadow-sm" title="Ganti Tema">
            <i id="themeIcon" class="fa-solid fa-sun text-xs"></i>
        </button>
    </div>

    <!-- Main Container -->
    <div class="register-card-anim w-full max-w-4xl mx-auto grid grid-cols-1 lg:grid-cols-12 bg-white/95 dark:bg-cardBg/95 backdrop-blur-2xl border border-slate-200/80 dark:border-slate-800/80 hover:border-[#8b5cf6]/40 rounded-3xl shadow-2xl overflow-hidden relative z-10 my-2 md:my-6 transition-colors duration-300 <?= isset($error) ? 'animate-shake' : ''; ?>">

        <!-- Sisi Kiri: Showcase Benefit Member -->
        <div class="hidden lg:flex lg:col-span-5 relative bg-gradient-to-br from-slate-900 via-[#1a1635] to-slate-950 p-8 flex-col justify-between text-white overflow-hidden border-r border-slate-800">
            <div class="absolute inset-0 opacity-20 transition-transform duration-700 hover:scale-105" style="background-image: url('https://images.unsplash.com/photo-1618336753974-aae8e04506aa?q=80&w=800&auto=format&fit=crop'); background-size: cover; background-position: center;"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-darkBg via-darkBg/80 to-transparent"></div>

            <div class="relative z-10">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime" class="h-14 w-auto object-contain mb-6 animate-float drop-shadow-[0_0_14px_rgba(139,92,246,0.45)]">
                <span class="inline-block px-3 py-1 rounded-full bg-[#8b5cf6]/20 border border-[#8b5cf6]/40 text-[#8b5cf6] text-[10px] font-bold uppercase tracking-wider mb-3">
                    Gratis & Instan
                </span>
                <h2 class="text-2xl font-extrabold leading-snug">
                    Mulai Petualangan Anime Kamu!
                </h2>
                <p class="text-xs text-slate-400 mt-2 leading-relaxed">
                    Daftar cepat dengan akun Google atau verifikasi OTP melalui Gmail maupun WhatsApp.
                </p>
            </div>

            <div class="relative z-10 space-y-3 pt-6 border-t border-slate-800/80">
                <div class="group flex items-center gap-3 text-xs text-slate-300 hover:text-white transition-colors">
                    <div class="w-7 h-7 rounded-lg bg-[#8b5cf6]/20 text-[#8b5cf6] flex items-center justify-center flex-shrink-0 font-bold transition-transform duration-300 group-hover:scale-110">
                        1
                    </div>
                    <span>Pilih Daftar Google atau isi form</span>
                </div>
                <div class="group flex items-center gap-3 text-xs text-slate-300 hover:text-white transition-colors">
                    <div class="w-7 h-7 rounded-lg bg-[#8b5cf6]/20 text-[#8b5cf6] flex items-center justify-center flex-shrink-0 font-bold transition-transform duration-300 group-hover:scale-110">
                        2
                    </div>
                    <span>Masukkan 6 digit kode verifikasi OTP</span>
                </div>
                <div class="group flex items-center gap-3 text-xs text-slate-300 hover:text-white transition-colors">
                    <div class="w-7 h-7 rounded-lg bg-emerald-500/20 text-emerald-400 flex items-center justify-center flex-shrink-0 transition-transform duration-300 group-hover:scale-110">
                        <i class="fa-solid fa-crown text-[11px]"></i>
                    </div>
                    <span>Akses penuh streaming & sistem Rank!</span>
                </div>
            </div>
        </div>

        <!-- Sisi Kanan: Form Register Interaktif -->
        <div class="lg:col-span-7 p-5 sm:p-8 md:p-9 flex flex-col justify-center">
            <div class="text-center lg:text-left mb-4 sm:mb-5">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime" class="h-14 mx-auto lg:hidden mb-2 object-contain animate-float">
                <h1 class="text-xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                    Buat Akun Baru
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                    Daftar untuk mulai menonton anime favoritmu
                </p>
            </div>
            
            <!-- Alert Error Server / Client -->
            <div id="clientErrorBox" class="<?= isset($error) ? '' : 'hidden'; ?> mb-4 text-xs text-red-500 dark:text-red-400 bg-red-500/10 border border-red-500/20 p-3 rounded-2xl flex items-center gap-2.5 font-medium">
                <i class="fa-solid fa-circle-exclamation text-sm flex-shrink-0 animate-bounce"></i>
                <span id="clientErrorText"><?= htmlspecialchars($error ?? ''); ?></span>
            </div>

            <form id="registerForm" action="" method="POST" class="space-y-3.5">
                <!-- Username -->
                <div>
                    <label for="usernameInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                        Username
                    </label>
                    <div class="relative group">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-[#8b5cf6] transition-all">
                            <i class="fa-solid fa-user text-xs"></i>
                        </span>
                        <input type="text" id="usernameInput" name="username" placeholder="Masukkan username" autocomplete="username" autocapitalize="none"
                            value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>" required
                            class="w-full min-h-[46px] bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-2xl md:rounded-xl py-2.5 pl-10 pr-4 text-base sm:text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-[#8b5cf6] focus:ring-4 focus:ring-[#8b5cf6]/15 transition-all">
                    </div>
                </div>

                <!-- Email & WhatsApp -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="emailInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                            Email (Gmail)
                        </label>
                        <div class="relative group">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-[#8b5cf6] transition-all">
                                <i class="fa-solid fa-envelope text-xs"></i>
                            </span>
                            <input type="email" id="emailInput" name="email" placeholder="contoh@gmail.com" autocomplete="email" inputmode="email"
                                value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" required
                                class="w-full min-h-[46px] bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-2xl md:rounded-xl py-2.5 pl-10 pr-3 text-base sm:text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-[#8b5cf6] focus:ring-4 focus:ring-[#8b5cf6]/15 transition-all">
                        </div>
                    </div>

                    <div>
                        <label for="waInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                            Nomor WhatsApp
                        </label>
                        <div class="relative group">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-emerald-500 transition-all">
                                <i class="fa-brands fa-whatsapp text-sm"></i>
                            </span>
                            <input type="tel" id="waInput" name="whatsapp" placeholder="083-xxx-xxx" autocomplete="tel" inputmode="tel"
                                value="<?= isset($_POST['whatsapp']) ? htmlspecialchars($_POST['whatsapp']) : '' ?>" required
                                class="w-full min-h-[46px] bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-2xl md:rounded-xl py-2.5 pl-10 pr-3 text-base sm:text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/15 transition-all">
                        </div>
                    </div>
                </div>

                <!-- Password & Konfirmasi -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="passInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                            Password
                        </label>
                        <div class="relative group">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-[#8b5cf6] transition-all">
                                <i class="fa-solid fa-lock text-xs"></i>
                            </span>
                            <input type="password" id="passInput" name="password" placeholder="Masukkan password" autocomplete="new-password" required
                                class="w-full min-h-[46px] bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-2xl md:rounded-xl py-2.5 pl-10 pr-11 text-base sm:text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-[#8b5cf6] focus:ring-4 focus:ring-[#8b5cf6]/15 transition-all">
                            <button type="button" data-target="passInput" aria-label="Lihat Password" class="toggle-pass absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-400 hover:text-[#8b5cf6] active:scale-90 transition-all">
                                <i class="fa-solid fa-eye text-sm"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="confirmInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                                Konfirmasi
                            </label>
                            <span id="matchBadge" class="text-[10px] font-bold hidden transition-all"></span>
                        </div>
                        <div class="relative group">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-[#8b5cf6] transition-all">
                                <i class="fa-solid fa-shield-check text-xs"></i>
                            </span>
                            <input type="password" id="confirmInput" name="confirm_password" placeholder="Ulangi password" autocomplete="new-password" required
                                class="w-full min-h-[46px] bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-2xl md:rounded-xl py-2.5 pl-10 pr-11 text-base sm:text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-[#8b5cf6] focus:ring-4 focus:ring-[#8b5cf6]/15 transition-all">
                            <button type="button" data-target="confirmInput" aria-label="Lihat Konfirmasi Password" class="toggle-pass absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-400 hover:text-[#8b5cf6] active:scale-90 transition-all">
                                <i class="fa-solid fa-eye text-sm"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Pilihan Metode Verifikasi OTP -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                        Pilih Metode Verifikasi OTP
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="cursor-pointer group">
                            <input type="radio" name="otp_method" value="gmail" class="peer sr-only" <?= (!isset($_POST['otp_method']) || $_POST['otp_method'] === 'gmail') ? 'checked' : ''; ?>>
                            <div class="min-h-[44px] flex items-center justify-center gap-2 py-2.5 px-3 rounded-2xl md:rounded-xl bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 text-slate-500 dark:text-slate-400 text-xs font-bold peer-checked:border-[#8b5cf6] peer-checked:bg-[#8b5cf6]/15 peer-checked:text-[#8b5cf6] active:scale-95 transition-all">
                                <i class="fa-solid fa-envelope"></i> Gmail
                            </div>
                        </label>
                        <label class="cursor-pointer group">
                            <input type="radio" name="otp_method" value="whatsapp" class="peer sr-only" <?= (isset($_POST['otp_method']) && $_POST['otp_method'] === 'whatsapp') ? 'checked' : ''; ?>>
                            <div class="min-h-[44px] flex items-center justify-center gap-2 py-2.5 px-3 rounded-2xl md:rounded-xl bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 text-slate-500 dark:text-slate-400 text-xs font-bold peer-checked:border-emerald-500 peer-checked:bg-emerald-500/15 peer-checked:text-emerald-600 dark:peer-checked:text-emerald-400 active:scale-95 transition-all">
                                <i class="fa-brands fa-whatsapp text-sm"></i> WhatsApp
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="pt-1">
                    <button type="submit" id="submitBtn" name="register"
                        class="w-full min-h-[48px] py-3.5 bg-[#8b5cf6] hover:bg-[#7c3aed] text-white font-extrabold text-sm rounded-2xl md:rounded-xl shadow-lg shadow-[#8b5cf6]/30 active:scale-[0.98] transition-all flex items-center justify-center gap-2 cursor-pointer">
                        <span id="btnText">Daftar & Kirim OTP</span>
                        <i id="btnIcon" class="fa-solid fa-paper-plane text-xs transition-transform"></i>
                    </button>
                </div>
            </form>

            <!-- Pembatas & Daftar dengan Google + OTP -->
            <div class="relative my-4">
                <div class="absolute inset-0 flex items-center">
                    <div class="w-full border-t border-slate-200 dark:border-slate-800"></div>
                </div>
                <div class="relative flex justify-center text-[11px]">
                    <span class="px-3 bg-white dark:bg-cardBg text-slate-400 font-medium">atau daftar cepat dengan Google (OTP Gmail)</span>
                </div>
            </div>

            <script src="https://accounts.google.com/gsi/client" async defer></script>
            <div id="googleAuthContainer" class="flex flex-col items-center justify-center min-h-[44px]">
                <div id="g_id_onload"
                     data-client_id="1030724550963-9hmpg21qu1fa1t2dg642nkibgabtm0gj.apps.googleusercontent.com"
                     data-context="signup"
                     data-ux_mode="popup"
                     data-callback="handleGoogleAuth"
                     data-auto_prompt="false">
                </div>
                <div class="g_id_signin"
                     data-type="standard"
                     data-shape="pill"
                     data-theme="filled_black"
                     data-text="signup_with"
                     data-size="large"
                     data-logo_alignment="left">
                </div>
            </div>

            <p class="text-xs text-slate-500 dark:text-slate-400 text-center mt-5 pt-4 border-t border-slate-200/80 dark:border-slate-800">
                Sudah punya akun? <a href="login.php" class="text-[#8b5cf6] font-extrabold hover:underline ml-1 transition-colors">Login di sini</a>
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
                    showClientError(data.message || 'Pendaftaran dengan Google gagal.');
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

        // 2. Toggle Show / Hide Password pada Kedua Kolom
        document.querySelectorAll('.toggle-pass').forEach(btn => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-target');
                const input    = document.getElementById(targetId);
                const icon     = btn.querySelector('i');
                const isHidden = input.type === 'password';

                input.type = isHidden ? 'text' : 'password';
                icon.classList.toggle('fa-eye', !isHidden);
                icon.classList.toggle('fa-eye-slash', isHidden);
                icon.classList.remove('theme-spin');
                void icon.offsetWidth;
                icon.classList.add('theme-spin');
                input.focus();
            });
        });

        // 3. Cek Kecocokan Password Real-Time
        const passInput    = document.getElementById('passInput');
        const confirmInput = document.getElementById('confirmInput');
        const matchBadge   = document.getElementById('matchBadge');

        function checkPasswordMatch() {
            if (!confirmInput.value) {
                matchBadge.classList.add('hidden');
                return;
            }
            matchBadge.classList.remove('hidden');
            if (passInput.value === confirmInput.value) {
                matchBadge.textContent = '✓ Cocok';
                matchBadge.className   = 'text-[10px] font-bold text-emerald-500 transition-all';
            } else {
                matchBadge.textContent = '✕ Tidak cocok';
                matchBadge.className   = 'text-[10px] font-bold text-red-400 transition-all';
            }
        }
        passInput?.addEventListener('input', checkPasswordMatch);
        confirmInput?.addEventListener('input', checkPasswordMatch);

        // 4. Loading State saat Form Dikirim
        const registerForm = document.getElementById('registerForm');
        const submitBtn    = document.getElementById('submitBtn');
        const btnText      = document.getElementById('btnText');
        const btnIcon      = document.getElementById('btnIcon');

        registerForm?.addEventListener('submit', () => {
            setTimeout(() => {
                submitBtn.classList.add('opacity-80', 'pointer-events-none');
                btnText.textContent = 'Mengirim OTP...';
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