
<?php
session_start();
require_once __DIR__ . '/../database.php';

premiumRequireLogin();

$adminId = (int) $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();

if (!$admin || $admin['role'] !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

$totalUsers = (int) $conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc()['total'];

$totalPremium = (int) $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE premium_until > NOW()
")->fetch_assoc()['total'];

$totalTransactions = (int) $conn->query("
    SELECT COUNT(*) AS total
    FROM premium_transactions
")->fetch_assoc()['total'];

$pending = (int) $conn->query("
    SELECT COUNT(*) AS total
    FROM premium_transactions
    WHERE payment_status = 'pending'
")->fetch_assoc()['total'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin Premium - PicterAnime</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#0b0c14;color:#f8fafc;font-family:Arial,sans-serif;padding:25px}
.container{max-width:1100px;margin:auto}
h1{margin-bottom:5px}
.sub{color:#94a3b8;margin-bottom:30px}
.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:15px}
.card{background:#171a29;border:1px solid #292d42;padding:22px;border-radius:15px}
.card small{color:#94a3b8}
.number{font-size:30px;font-weight:bold;margin-top:12px;color:#c4b5fd}
.nav{display:flex;gap:10px;flex-wrap:wrap;margin-top:25px}
a{background:#7c3aed;color:white;text-decoration:none;padding:13px 18px;border-radius:9px;font-size:14px}
.secondary{background:#25283b}
@media(max-width:700px){.grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:400px){.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="container">
<h1>🎬 Admin Premium</h1>
<p class="sub">Panel pengelolaan Premium PicterAnime</p>

<div class="grid">
<div class="card">
<small>Total Pengguna</small>
<div class="number"><?= $totalUsers ?></div>
</div>
<div class="card">
<small>Pengguna Premium Aktif</small>
<div class="number"><?= $totalPremium ?></div>
</div>
<div class="card">
<small>Total Transaksi</small>
<div class="number"><?= $totalTransactions ?></div>
</div>
<div class="card">
<small>Menunggu Pembayaran</small>
<div class="number"><?= $pending ?></div>
</div>
</div>

<div class="nav">
<a href="users.php">Kelola Pengguna</a>
<a href="history.php" class="secondary">Riwayat Admin</a>
<a href="../paket.php" class="secondary">Halaman Premium</a>
<a href="../../index.php" class="secondary">Kembali ke Website</a>
</div>
</div>
</body>
</html>
