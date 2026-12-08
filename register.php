<?php
session_start();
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
                // Jika akun belum diverifikasi, arahkan ulang ke halaman verifikasi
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
                    // Hapus data sementara jika pengiriman OTP gagal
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - PicterAnime</title>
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
        body { font-family: 'Inter', sans-serif; }
        .bg-grid-pattern {
            background-image: radial-gradient(rgba(139, 92, 246, 0.15) 1px, transparent 1px);
            background-size: 24px 24px;
        }
    </style>
</head>
<body class="bg-slate-50 dark:bg-darkBg text-slate-900 dark:text-slate-100 min-h-screen flex items-center justify-center p-4 sm:p-6 relative overflow-x-hidden bg-grid-pattern selection:bg-primaryNeon selection:text-white transition-colors duration-300">

    <!-- Ambient Glow & Interactive Cursor Spotlight -->
    <div id="cursorGlow" class="pointer-events-none fixed w-[500px] h-[500px] rounded-full bg-accentNeon/15 blur-[120px] -translate-x-1/2 -translate-y-1/2 transition-transform duration-75 hidden md:block"></div>
    <div class="fixed -top-32 -right-32 w-96 h-96 bg-primaryNeon/20 rounded-full blur-3xl pointer-events-none"></div>
    <div class="fixed -bottom-32 -left-32 w-96 h-96 bg-accentNeon/20 rounded-full blur-3xl pointer-events-none"></div>

    <!-- Top Navigation Bar -->
    <div class="fixed top-4 left-4 right-4 flex items-center justify-between z-20 max-w-6xl mx-auto">
        <a href="index.php" class="group inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/80 dark:bg-cardBg/80 backdrop-blur-md border border-slate-200 dark:border-slate-800 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:border-primaryNeon hover:text-primaryNeon transition-all shadow-sm">
            <i class="fa-solid fa-arrow-left transition-transform group-hover:-translate-x-1"></i>
            <span>Kembali ke Beranda</span>
        </a>

        <button id="themeToggle" type="button" class="w-9 h-9 rounded-full bg-white/80 dark:bg-cardBg/80 backdrop-blur-md border border-slate-200 dark:border-slate-800 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all shadow-sm" title="Ganti Tema">
            <i id="themeIcon" class="fa-solid fa-sun text-xs"></i>
        </button>
    </div>

    <!-- Main Container (Split Card) -->
    <div class="w-full max-w-4xl grid grid-cols-1 lg:grid-cols-12 bg-white/90 dark:bg-cardBg/90 backdrop-blur-2xl border border-slate-200/80 dark:border-slate-800/80 rounded-3xl shadow-2xl overflow-hidden relative z-10 my-14 lg:my-6 <?= isset($error) ? 'animate-shake' : ''; ?>">

        <!-- Sisi Kiri: Showcase Benefit Member (Desktop) -->
        <div class="hidden lg:flex lg:col-span-5 relative bg-gradient-to-br from-slate-900 via-[#1a1635] to-slate-950 p-8 flex-col justify-between text-white overflow-hidden border-r border-slate-800">
            <div class="absolute inset-0 opacity-20" style="background-image: url('https://images.unsplash.com/photo-1618336753974-aae8e04506aa?q=80&w=800&auto=format&fit=crop'); background-size: cover; background-position: center;"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-darkBg via-darkBg/80 to-transparent"></div>

            <div class="relative z-10">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime" class="h-14 w-auto object-contain mb-6 animate-float">
                <span class="inline-block px-3 py-1 rounded-full bg-accentNeon/20 border border-accentNeon/40 text-accentNeon text-[10px] font-bold uppercase tracking-wider mb-3">
                    Gratis & Instan
                </span>
                <h2 class="text-2xl font-extrabold leading-snug">
                    Mulai Petualangan Anime Kamu!
                </h2>
                <p class="text-xs text-slate-400 mt-2 leading-relaxed">
                    Daftar dalam hitungan detik dengan verifikasi OTP cepat melalui Gmail atau WhatsApp.
                </p>
            </div>

            <!-- Langkah Registrasi -->
            <div class="relative z-10 space-y-3 pt-6 border-t border-slate-800/80">
                <div class="flex items-center gap-3 text-xs text-slate-300">
                    <div class="w-7 h-7 rounded-lg bg-primaryNeon/20 text-primaryNeon flex items-center justify-center flex-shrink-0 font-bold">
                        1
                    </div>
                    <span>Isi data akun & pilih tujuan OTP</span>
                </div>
                <div class="flex items-center gap-3 text-xs text-slate-300">
                    <div class="w-7 h-7 rounded-lg bg-accentNeon/20 text-accentNeon flex items-center justify-center flex-shrink-0 font-bold">
                        2
                    </div>
                    <span>Masukkan 6 digit kode verifikasi</span>
                </div>
                <div class="flex items-center gap-3 text-xs text-slate-300">
                    <div class="w-7 h-7 rounded-lg bg-emerald-500/20 text-emerald-400 flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-crown text-[11px]"></i>
                    </div>
                    <span>Akses penuh streaming & sistem Rank!</span>
                </div>
            </div>
        </div>

        <!-- Sisi Kanan: Form Register Interaktif -->
        <div class="lg:col-span-7 p-6 sm:p-9 flex flex-col justify-center">
            <div class="text-center lg:text-left mb-6">
                <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime" class="h-12 mx-auto lg:hidden mb-3 object-contain">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                    Buat Akun Baru
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                    Daftar untuk mulai menonton anime favoritmu
                </p>
            </div>
            
            <!-- Alert Error -->
            <?php if (isset($error)) : ?>
                <div class="mb-4 text-xs text-red-500 dark:text-red-400 bg-red-500/10 border border-red-500/20 p-3 rounded-2xl flex items-center gap-2.5 font-medium">
                    <i class="fa-solid fa-circle-exclamation text-sm flex-shrink-0"></i>
                    <span><?= htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <form id="registerForm" action="" method="POST" class="space-y-3.5">
                <!-- Username -->
                <div>
                    <label for="usernameInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                        Username
                    </label>
                    <div class="relative group">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-primaryNeon transition-colors">
                            <i class="fa-solid fa-user text-xs"></i>
                        </span>
                        <input type="text" id="usernameInput" name="username" placeholder="Masukkan username"
                            value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>" required
                            class="w-full bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-xl py-2.5 pl-10 pr-4 text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-primaryNeon focus:ring-4 focus:ring-primaryNeon/15 transition-all">
                    </div>
                </div>

                <!-- Email & WhatsApp Sejajar di Layar Medium+ -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="emailInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                            Email (Gmail)
                        </label>
                        <div class="relative group">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-primaryNeon transition-colors">
                                <i class="fa-solid fa-envelope text-xs"></i>
                            </span>
                            <input type="email" id="emailInput" name="email" placeholder="contoh@gmail.com"
                                value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" required
                                class="w-full bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-xl py-2.5 pl-10 pr-3 text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-primaryNeon focus:ring-4 focus:ring-primaryNeon/15 transition-all">
                        </div>
                    </div>

                    <div>
                        <label for="waInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                            Nomor WhatsApp
                        </label>
                        <div class="relative group">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-emerald-500 transition-colors">
                                <i class="fa-brands fa-whatsapp text-sm"></i>
                            </span>
                            <input type="tel" id="waInput" name="whatsapp" placeholder="083-xxx-xxx"
                                value="<?= isset($_POST['whatsapp']) ? htmlspecialchars($_POST['whatsapp']) : '' ?>" required
                                class="w-full bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-xl py-2.5 pl-10 pr-3 text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/15 transition-all">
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
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-primaryNeon transition-colors">
                                <i class="fa-solid fa-lock text-xs"></i>
                            </span>
                            <input type="password" id="passInput" name="password" placeholder="Masukkan password" required
                                class="w-full bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-xl py-2.5 pl-10 pr-9 text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-primaryNeon focus:ring-4 focus:ring-primaryNeon/15 transition-all">
                            <button type="button" data-target="passInput" class="toggle-pass absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-primaryNeon transition-colors">
                                <i class="fa-solid fa-eye text-xs"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="confirmInput" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                                Konfirmasi
                            </label>
                            <span id="matchBadge" class="text-[10px] font-bold hidden"></span>
                        </div>
                        <div class="relative group">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 group-focus-within:text-primaryNeon transition-colors">
                                <i class="fa-solid fa-shield-check text-xs"></i>
                            </span>
                            <input type="password" id="confirmInput" name="confirm_password" placeholder="Ulangi password" required
                                class="w-full bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 rounded-xl py-2.5 pl-10 pr-9 text-sm text-slate-900 dark:text-slate-200 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-primaryNeon focus:ring-4 focus:ring-primaryNeon/15 transition-all">
                            <button type="button" data-target="confirmInput" class="toggle-pass absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-primaryNeon transition-colors">
                                <i class="fa-solid fa-eye text-xs"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Pilihan Metode Verifikasi OTP -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-2">
                        Pilih Metode Verifikasi OTP
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="cursor-pointer">
                            <input type="radio" name="otp_method" value="gmail" class="peer sr-only" <?= (!isset($_POST['otp_method']) || $_POST['otp_method'] === 'gmail') ? 'checked' : ''; ?>>
                            <div class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 text-slate-500 dark:text-slate-400 text-xs font-bold peer-checked:border-purple-500 peer-checked:bg-purple-500/10 peer-checked:text-purple-600 dark:peer-checked:text-purple-400 transition-all">
                                <i class="fa-solid fa-envelope"></i> Gmail
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="otp_method" value="whatsapp" class="peer sr-only" <?= (isset($_POST['otp_method']) && $_POST['otp_method'] === 'whatsapp') ? 'checked' : ''; ?>>
                            <div class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl bg-slate-100/80 dark:bg-darkBg border border-slate-300 dark:border-slate-700/80 text-slate-500 dark:text-slate-400 text-xs font-bold peer-checked:border-emerald-500 peer-checked:bg-emerald-500/10 peer-checked:text-emerald-600 dark:peer-checked:text-emerald-400 transition-all">
                                <i class="fa-brands fa-whatsapp text-sm"></i> WhatsApp
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="pt-1">
                    <button type="submit" id="submitBtn" name="register"
                        class="w-full py-3.5 bg-gradient-to-r from-purple-600 to-pink-500 text-white font-bold text-sm rounded-xl shadow-lg shadow-purple-500/25 hover:opacity-95 active:scale-[0.99] transition-all flex items-center justify-center gap-2 cursor-pointer">
                        <span id="btnText">Daftar & Kirim OTP</span>
                        <i id="btnIcon" class="fa-solid fa-paper-plane text-xs"></i>
                    </button>
                </div>
            </form>

            <p class="text-xs text-slate-500 dark:text-slate-400 text-center mt-5 pt-4 border-t border-slate-200/80 dark:border-slate-800">
                Sudah punya akun? <a href="login.php" class="text-primaryNeon dark:text-purple-400 font-bold hover:underline ml-1">Login di sini</a>
            </p>
        </div>
    </div>

    <script>
        // 1. Efek Cahaya Mengikuti Kursor
        const cursorGlow = document.getElementById('cursorGlow');
        document.addEventListener('mousemove', (e) => {
            if (cursorGlow) {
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
                matchBadge.className   = 'text-[10px] font-bold text-emerald-500';
            } else {
                matchBadge.textContent = '✕ Tidak cocok';
                matchBadge.className   = 'text-[10px] font-bold text-red-400';
            }
        }
        passInput.addEventListener('input', checkPasswordMatch);
        confirmInput.addEventListener('input', checkPasswordMatch);

        // 4. Loading State saat Form Dikirim
        const registerForm = document.getElementById('registerForm');
        const submitBtn    = document.getElementById('submitBtn');
        const btnText      = document.getElementById('btnText');
        const btnIcon      = document.getElementById('btnIcon');

        registerForm.addEventListener('submit', () => {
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
        });
    </script>
</body>
</html>