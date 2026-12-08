<?php
// Memulai sesi
session_start();

// Menghapus semua variabel sesi
$_SESSION = array();

// Menghancurkan sesi
session_destroy();

// Mengarahkan kembali ke halaman utama (index.php)
header("Location: index.php");
exit;
?>