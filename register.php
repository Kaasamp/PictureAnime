<?php
session_start();
require_once 'otp_helper.php';

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";
$conn = mysqli_connect($host, $user, $pass, $db);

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
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-[#0b0f19] text-slate-100 flex items-center justify-center min-h-screen p-4">
    <div class="w-full max-w-md bg-[#131b2e] border border-slate-800/80 rounded-3xl p-8 shadow-2xl">
        <h2 class="text-2xl font-extrabold text-white mb-1 text-center">Buat Akun Baru</h2>
        <p class="text-xs text-slate-400 text-center mb-6">Daftar untuk mulai menonton anime favoritmu</p>
        
        <?php if (isset($error)) : ?>
            <div class="mb-4 text-xs text-red-400 bg-red-500/10 border border-red-500/20 p-3 rounded-xl text-center font-medium">
                <?= htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="" method="POST" class="space-y-3.5">
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">Username</label>
                <input type="text" name="username" placeholder="Masukkan username" value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>" required class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500 transition-all">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">Email (Gmail)</label>
                <input type="email" name="email" placeholder="contoh@gmail.com" value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" required class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500 transition-all">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">Nomor WhatsApp</label>
                <input type="tel" name="whatsapp" placeholder="083-xxx-xxx" value="<?= isset($_POST['whatsapp']) ? htmlspecialchars($_POST['whatsapp']) : '' ?>" required class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500 transition-all">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">Password</label>
                    <input type="password" name="password" placeholder="Masukkan password" required class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500 transition-all">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">Konfirmasi</label>
                    <input type="password" name="confirm_password" placeholder="Konfirmasi password" required class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl px-4 py-2.5 text-sm text-slate-200 focus:outline-none focus:border-purple-500 transition-all">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-2">Pilih Metode Verifikasi OTP</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="cursor-pointer">
                        <input type="radio" name="otp_method" value="gmail" class="peer sr-only" checked>
                        <div class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl bg-[#0b0f19] border border-slate-700/80 text-slate-400 text-xs font-bold peer-checked:border-purple-500 peer-checked:bg-purple-500/10 peer-checked:text-purple-400 transition-all">
                            <i class="fa-solid fa-envelope"></i> Gmail
                        </div>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="otp_method" value="whatsapp" class="peer sr-only">
                        <div class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl bg-[#0b0f19] border border-slate-700/80 text-slate-400 text-xs font-bold peer-checked:border-emerald-500 peer-checked:bg-emerald-500/10 peer-checked:text-emerald-400 transition-all">
                            <i class="fa-brands fa-whatsapp text-sm"></i> WhatsApp
                        </div>
                    </label>
                </div>
            </div>

            <div class="pt-2">
                <button type="submit" name="register" class="w-full py-3.5 bg-gradient-to-r from-purple-600 to-pink-500 text-white font-bold text-sm rounded-xl shadow-lg shadow-purple-500/20 hover:opacity-95 transition-all">
                    Daftar & Kirim OTP
                </button>
            </div>
        </form>

        <p class="text-xs text-slate-400 text-center mt-6">
            Sudah punya akun? <a href="login.php" class="text-purple-400 font-bold hover:underline">Login di sini</a>
        </p>
    </div>
</body>
</html>