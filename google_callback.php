<?php
require_once __DIR__ . '/session_config.php';
header('Content-Type: application/json');
require_once 'otp_helper.php';

$conn = mysqli_connect("localhost", "root", "", "db_picteranime");
if (!$conn) {
    echo json_encode(['status' => 'error', 'message' => 'Koneksi database gagal.']);
    exit;
}

// GANTI DENGAN CLIENT ID ANDA DARI GOOGLE CLOUD CONSOLE
$GOOGLE_CLIENT_ID = "1030724550963-9hmpg21qu1fa1t2dg642nkibgabtm0gj.apps.googleusercontent.com";

$credential = trim((string)($_POST['credential'] ?? ''));
if ($credential === '') {
    echo json_encode(['status' => 'error', 'message' => 'Token Google tidak ditemukan.']);
    exit;
}

// Verifikasi ID Token ke Google
$verifyUrl = "https://oauth2.googleapis.com/tokeninfo?id_token=" . urlencode($credential);
$ch = curl_init($verifyUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT        => 10
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$payload = json_decode((string)$res, true);
if ($code !== 200 || empty($payload['email']) || ($payload['aud'] ?? '') !== $GOOGLE_CLIENT_ID) {
    echo json_encode(['status' => 'error', 'message' => 'Verifikasi akun Google gagal.']);
    exit;
}

$googleId = $payload['sub'];
$email    = $payload['email'];
$name     = $payload['name'] ?? explode('@', $email)[0];
$avatar   = $payload['picture'] ?? '';

// Buat 6 digit OTP (berlaku 10 menit sesuai otp_helper.php)
$otpCode    = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$otpExpires = date('Y-m-d H:i:s', strtotime('+10 minutes'));

// Cek apakah email sudah ada di tabel users
$stmt = mysqli_prepare($conn, "SELECT id, username FROM users WHERE email = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "s", $email);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($result && mysqli_num_rows($result) > 0) {
    // Akun sudah ada -> Update google_id, set is_verified = 0 agar wajib OTP dulu
    $user = mysqli_fetch_assoc($result);
    $userId   = (int)$user['id'];
    $username = $user['username'];

    $upd = mysqli_prepare($conn, "UPDATE users SET google_id = ?, avatar = IF(avatar IS NULL OR avatar = '', ?, avatar), is_verified = 0, otp_code = ?, otp_expires_at = ? WHERE id = ?");
    mysqli_stmt_bind_param($upd, "ssssi", $googleId, $avatar, $otpCode, $otpExpires, $userId);
    mysqli_stmt_execute($upd);
} else {
    // Akun baru (Register via Google) -> Simpan ke database dengan is_verified = 0
    $randomPass = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $ins = mysqli_prepare($conn, "INSERT INTO users (username, email, password, google_id, avatar, is_verified, otp_code, otp_expires_at) VALUES (?, ?, ?, ?, ?, 0, ?, ?)");
    mysqli_stmt_bind_param($ins, "sssssss", $name, $email, $randomPass, $googleId, $avatar, $otpCode, $otpExpires);

    if (!mysqli_stmt_execute($ins)) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal membuat akun baru di database.']);
        exit;
    }

    $userId   = (int)mysqli_insert_id($conn);
    $username = $name;
}

// Kirim OTP via Gmail menggunakan fungsi bawaan otp_helper.php
$kirim = kirimOTP('gmail', $email, $username, $otpCode);
if (!$kirim['status']) {
    echo json_encode(['status' => 'error', 'message' => $kirim['message']]);
    exit;
}

// Set session persis seperti yang dibaca oleh verify_otp.php
$_SESSION['pending_verify_id']     = $userId;
$_SESSION['pending_verify_method'] = 'gmail';
$_SESSION['google_auto_login']     = true; // Penanda agar setelah OTP valid bisa langsung masuk index.php

echo json_encode([
    'status'   => 'otp_required',
    'redirect' => 'verify_otp.php'
]);
?>