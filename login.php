<?php
session_start();
require_once 'otp_helper.php';

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";
$conn = mysqli_connect($host, $user, $pass, $db);

$success_message = "";
if (isset($_GET['verified']) && $_GET['verified'] == '1') {
    $verified_notice = "Akun berhasil diverifikasi! Silakan login.";
}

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
        // 2. Fallback untuk akun lama (KaaL & kinknaai) lalu otomatis upgrade ke hash
        elseif ($password === $row['password']) {
            $login_valid = true;
            $new_hash = password_hash($password, PASSWORD_DEFAULT);
            $upd_pass = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd_pass, "si", $new_hash, $row['id']);
            mysqli_stmt_execute($upd_pass);
        }

        if ($login_valid) {
            // Cek apakah akun sudah terverifikasi OTP
            if ($row['is_verified'] == 0) {
                $new_otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $new_expires = date('Y-m-d H:i:s', strtotime('+10 minutes'));
                $method      = !empty($row['email']) ? 'gmail' : 'whatsapp';
                $tujuan      = ($method === 'gmail') ? $row['email'] : $row['whatsapp'];

                $upd_otp = mysqli_prepare($conn, "UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE id = ?");
                mysqli_stmt_bind_param($upd_otp, "ssi", $new_otp, $new_expires, $row['id']);
                mysqli_stmt_execute($upd_otp);

                kirimOTP($method, $tujuan, $row['username'], $new_otp);

                $_SESSION['pending_verify_id']     = $row['id'];
                $_SESSION['pending_verify_method'] = $method;
                header("Location: verify_otp.php");
                exit;
            }

            $_SESSION['login']    = true;
            $_SESSION['user_id']  = $row['id']; // Menyimpan ID user untuk sistem iklan 30 menit
            $_SESSION['username'] = $row['username'];
            $_SESSION['role']     = $row['role'];

            $redirect_url = ($row['role'] == 'admin') ? 'admin/index.php' : 'index.php';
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
                    }
                }
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>

    <?php if (!empty($success_message)) : ?>
        <script>
            setTimeout(function() {
                window.location.href = "<?= $redirect_url; ?>";
            }, 1200);
        </script>
    <?php endif; ?>
</head>
<body class="bg-[#0b0f19] text-slate-100 flex items-center justify-center min-h-screen p-4">

    <div class="w-full max-w-md bg-[#131b2e] border border-slate-800/80 rounded-3xl p-8 shadow-2xl">
        
        <div class="text-center mb-8">
            <h2 class="text-2xl font-extrabold text-white tracking-wide">Selamat Datang</h2>
            <p class="text-xs text-slate-400 mt-1">Masuk untuk melanjutkan menonton anime</p>
        </div>

        <?php if (isset($verified_notice)) : ?>
            <div class="mb-4 text-xs text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 p-3 rounded-xl text-center font-medium">
                <i class="fa-solid fa-circle-check mr-1"></i> <?= $verified_notice; ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($success_message)) : ?>
            <div class="mb-4 text-xs text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 p-3 rounded-xl text-center font-bold flex items-center justify-center gap-2 animate-pulse">
                <i class="fa-solid fa-check-circle"></i> <?= $success_message; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error)) : ?>
            <div class="mb-4 text-xs text-red-400 bg-red-500/10 border border-red-500/20 p-3 rounded-xl text-center font-medium">
                <?= $error; ?>
            </div>
        <?php endif; ?>

        <form action="" method="POST" class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-2">Username</label>
                <input type="text" name="username" required class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl px-4 py-3 text-sm text-slate-200 focus:outline-none focus:border-purple-500 transition-all">
            </div>
            
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-2">Password</label>
                <input type="password" name="password" required class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl px-4 py-3 text-sm text-slate-200 focus:outline-none focus:border-purple-500 transition-all">
            </div>

            <div class="pt-2">
                <button type="submit" name="login" class="w-full py-3.5 bg-gradient-to-r from-purple-600 to-pink-500 text-white font-bold text-sm rounded-xl shadow-lg shadow-purple-500/20 hover:opacity-95 transition-all">
                    Masuk
                </button>
            </div>
        </form>

        <p class="text-xs text-slate-400 text-center mt-6">
            Belum punya akun? <a href="register.php" class="text-purple-400 font-bold hover:underline">Daftar di sini</a>
        </p>
    </div>

</body>
</html>