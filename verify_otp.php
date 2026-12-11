<?php
require_once __DIR__ . '/session_config.php';
require_once 'otp_helper.php';

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";
$conn = mysqli_connect($host, $user, $pass, $db);

if (!isset($_SESSION['pending_verify_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = (int)$_SESSION['pending_verify_id'];
$method  = $_SESSION['pending_verify_method'] ?? 'gmail';

$stmt = mysqli_prepare($conn, "SELECT id, username, email, whatsapp, otp_code, otp_expires_at, is_verified FROM users WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$userData = mysqli_fetch_assoc($result);

if (!$userData || $userData['is_verified'] == 1) {
    unset($_SESSION['pending_verify_id'], $_SESSION['pending_verify_method'], $_SESSION['dev_otp_info'], $_SESSION['google_auto_login']);
    header("Location: login.php");
    exit;
}

$tujuan_label = ($method === 'whatsapp') ? $userData['whatsapp'] : $userData['email'];

// Proses Verifikasi OTP
if (isset($_POST['verify'])) {
    $input_otp = trim($_POST['otp_code']);

    if ($input_otp !== $userData['otp_code']) {
        $error = "Kode OTP salah! Silakan periksa kembali.";
    } elseif (strtotime($userData['otp_expires_at']) < time()) {
        $error = "Kode OTP sudah kadaluarsa. Klik 'Kirim Ulang OTP' di bawah.";
    } else {
        $upd = mysqli_prepare($conn, "UPDATE users SET is_verified = 1, otp_code = NULL, otp_expires_at = NULL WHERE id = ?");
        mysqli_stmt_bind_param($upd, "i", $user_id);
        mysqli_stmt_execute($upd);

        $isGoogleLogin = !empty($_SESSION['google_auto_login']);
        unset($_SESSION['pending_verify_id'], $_SESSION['pending_verify_method'], $_SESSION['dev_otp_info'], $_SESSION['google_auto_login']);

        if ($isGoogleLogin) {
            $_SESSION['user_id']  = $user_id;
            $_SESSION['id']       = $user_id;
            $_SESSION['username'] = $userData['username'];
            header("Location: index.php");
            exit;
        }

        header("Location: login.php?verified=1");
        exit;
    }
}

// Proses Kirim Ulang OTP
if (isset($_POST['resend'])) {
    $new_otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $new_expires = date('Y-m-d H:i:s', strtotime('+10 minutes'));

    $upd = mysqli_prepare($conn, "UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE id = ?");
    mysqli_stmt_bind_param($upd, "ssi", $new_otp, $new_expires, $user_id);
    mysqli_stmt_execute($upd);

    $kirim = kirimOTP($method, $tujuan_label, $userData['username'], $new_otp);
    if ($kirim['status']) {
        $success = "Kode OTP baru berhasil dikirim!";
    } else {
        $error = $kirim['message'];
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi OTP - PicterAnime</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-[#0b0f19] text-slate-100 flex items-center justify-center min-h-screen p-4">
    <div class="w-full max-w-md bg-[#131b2e] border border-slate-800/80 rounded-3xl p-8 shadow-2xl">
        <div class="text-center mb-6">
            <div class="w-12 h-12 rounded-2xl bg-purple-500/10 border border-purple-500/20 text-purple-400 flex items-center justify-center mx-auto mb-3 text-xl">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h2 class="text-2xl font-extrabold text-white">Verifikasi Akun</h2>
            <p class="text-xs text-slate-400 mt-1">
                Masukkan 6 digit kode OTP yang dikirim via <span class="text-purple-400 font-semibold uppercase"><?= htmlspecialchars($method); ?></span> ke:<br>
                <span class="text-slate-200 font-semibold"><?= htmlspecialchars($tujuan_label); ?></span>
            </p>
        </div>

        <?php if (!empty($_SESSION['dev_otp_info'])) : ?>
            <div class="mb-4 text-xs text-amber-300 bg-amber-500/10 border border-amber-500/20 p-3 rounded-xl text-center">
                <?= $_SESSION['dev_otp_info']; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($success)) : ?>
            <div class="mb-4 text-xs text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 p-3 rounded-xl text-center font-medium">
                <?= htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error)) : ?>
            <div class="mb-4 text-xs text-red-400 bg-red-500/10 border border-red-500/20 p-3 rounded-xl text-center font-medium">
                <?= htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="" method="POST" class="space-y-4">
            <div>
                <input type="text" name="otp_code" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="••••••" required autofocus
                    class="w-full bg-[#0b0f19] border border-slate-700/80 rounded-xl px-4 py-3.5 text-center text-2xl font-extrabold tracking-[0.5em] text-white focus:outline-none focus:border-purple-500 transition-all">
            </div>

            <button type="submit" name="verify" class="w-full py-3.5 bg-gradient-to-r from-purple-600 to-pink-500 text-white font-bold text-sm rounded-xl shadow-lg shadow-purple-500/20 hover:opacity-95 transition-all">
                Verifikasi & Aktifkan Akun
            </button>
        </form>

        <form action="" method="POST" class="mt-4 text-center">
            <button type="submit" name="resend" class="text-xs text-slate-400 hover:text-purple-400 font-semibold transition-colors">
                Tidak menerima kode? <span class="underline">Kirim Ulang OTP</span>
            </button>
        </form>
    </div>
</body>
</html>