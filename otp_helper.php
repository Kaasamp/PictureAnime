<?php
date_default_timezone_set('Asia/Jakarta');

// ============================================================
// KONFIGURASI PENGIRIMAN OTP
// ============================================================
$DEV_MODE = false; // Ubah ke false jika Gmail App Password / Token Fonnte sudah diisi

// 1. Konfigurasi Gmail SMTP (Gunakan App Password Google 16 digit)
define('SMTP_EMAIL', 'pppe77405@gmail.com');
define('SMTP_APP_PASSWORD', 'qjly vcmy vayc xkee');

// 2. Konfigurasi WhatsApp API (Daftar gratis di fonnte.com untuk dapat Token)
define('FONNTE_TOKEN', 'zK26jEoB6mTgiF7DsQSF');

/**
 * Normalisasi nomor WhatsApp (0812xxx -> 62812xxx)
 */
function formatNomorWA($nomor) {
    $nomor = preg_replace('/[^0-9]/', '',$nomor);
    if (substr($nomor, 0, 1) === '0') {$nomor = '62' . substr($nomor, 1); } elseif (substr($nomor, 0, 1) === '8') {
        $nomor = '62' .$nomor;
    }
    return $nomor;
}

/**
 * Fungsi Utama Kirim OTP
 */
function kirimOTP($metode,$tujuan, $username,$otp) {
    global $DEV_MODE;

    // Jika mode simulasi aktif, simpan OTP di session untuk ditampilkan di layar testing
    if ($DEV_MODE) {$_SESSION['dev_otp_info'] = "Mode Simulasi: Kode OTP untuk <b>$tujuan</b> adalah <b class='text-white underline'>$otp</b>";
        return ['status' => true, 'message' => 'OTP berhasil dibuat (Mode Simulasi).'];
    }

    unset($_SESSION['dev_otp_info']);

    if ($metode === 'whatsapp') {
        return kirimOTPViaWhatsApp($tujuan, $username,$otp);
    } else {
        return kirimOTPViaGmail($tujuan, $username,$otp);
    }
}

/**
 * Kirim OTP via WhatsApp (Fonnte API)
 */
function kirimOTPViaWhatsApp($nomorWA,$username, $otp) {$pesan = "*PicterAnime - Verifikasi Akun*\n\n"
           . "Halo *$username*,\n"
           . "Kode OTP pendaftaran kamu adalah: *$otp*\n\n"
           . "Kode ini berlaku selama 10 menit. Jangan berikan kode ini kepada siapa pun.";

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => 'https://api.fonnte.com/send',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => [
            'target' => $nomorWA,
            'message' => $pesan,
        ],
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . FONNTE_TOKEN
        ],
    ]);

    $response = curl_exec($curl);
    $err = curl_error($curl);
    curl_close($curl);

    if ($err) {
        return ['status' => false, 'message' => 'Gagal terhubung ke server WhatsApp: ' . $err];
    }

    $res = json_decode($response, true);
    if (isset($res['status']) &&$res['status'] == true) {
        return ['status' => true, 'message' => 'Kode OTP telah dikirim ke WhatsApp kamu.'];
    }

    return ['status' => false, 'message' => 'Gagal mengirim OTP WhatsApp. Cek token API Fonnte kamu.'];
}

/**
 * Kirim OTP via Gmail SMTP (PHPMailer)
 */
function kirimOTPViaGmail($emailTujuan, $username,$otp) {
    // Pastikan folder PHPMailer atau vendor/autoload.php sudah ada
    if (file_exists(__DIR__ . '/vendor/autoload.php')) {
        require_once __DIR__ . '/vendor/autoload.php';
    } elseif (file_exists(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
        require_once __DIR__ . '/PHPMailer/src/Exception.php';
        require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/PHPMailer/src/SMTP.php';
    } else {
        return ['status' => false, 'message' => 'Library PHPMailer belum terpasang di folder project.'];
    }

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';$mail->SMTPAuth   = true;
        $mail->Username   = SMTP_EMAIL;
        $mail->Password   = SMTP_APP_PASSWORD;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom(SMTP_EMAIL, 'PicterAnime');$mail->addAddress($emailTujuan,$username);

        $mail->isHTML(true);$mail->Subject = "Kode OTP Verifikasi Akun - PicterAnime";
        $mail->Body    = "
            <div style='font-family: Arial, sans-serif; background:#0b0f19; color:#f1f5f9; padding:24px; border-radius:16px;'>
                <h2 style='color:#a855f7; margin-top:0;'>PicterAnime</h2>
                <p>Halo <b>$username</b>,</p>
                <p>Gunakan kode OTP berikut untuk mengaktifkan akun kamu:</p>
                <div style='background:#131b2e; border:1px solid #334155; padding:16px; text-align:center; font-size:28px; font-weight:bold; letter-spacing:8px; color:#ec4899; border-radius:12px; margin:20px 0;'>
                    $otp
                </div>
                <p style='font-size:12px; color:#94a3b8;'>Kode berlaku selama 10 menit. Abaikan email ini jika kamu tidak merasa mendaftar.</p>
            </div>
        ";

        $mail->send();
        return ['status' => true, 'message' => 'Kode OTP telah dikirim ke Gmail kamu.'];
    } catch (Exception $e) {
        return ['status' => false, 'message' => 'Gagal mengirim email OTP: ' . $mail->ErrorInfo];
    }
}
?>