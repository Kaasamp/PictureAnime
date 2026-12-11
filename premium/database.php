
<?php

require_once __DIR__ . '/config.php';

// ==================================
// KONEKSI DATABASE
// ==================================

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(
        'localhost',
        'root',
        '',
        'db_picteranime'
    );

    $conn->set_charset('utf8mb4');

} catch (Throwable $e) {
    error_log($e->getMessage());

    http_response_code(500);
    exit('Koneksi database gagal.');
}

// ==================================
// SESSION
// ==================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==================================
// CEK LOGIN
// ==================================

function premiumRequireLogin()
{
    if (
        empty($_SESSION['login']) ||
        $_SESSION['login'] !== true ||
        empty($_SESSION['user_id'])
    ) {
        header('Location: ../login.php');
        exit;
    }
}

// ==================================
// CEK AKSES PREMIUM
// ADMIN DAN USER DIPERBOLEHKAN
// ==================================

function premiumRequireUser()
{
    premiumRequireLogin();

    // Tidak ada redirect berdasarkan role.
    // Admin dan user dapat membuka Premium.
}

// ==================================
// CEK STATUS PREMIUM
// ==================================

function premiumIsActive($premiumUntil)
{
    return (
        !empty($premiumUntil) &&
        strtotime($premiumUntil) > time()
    );
}
