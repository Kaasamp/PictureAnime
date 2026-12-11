
<?php
require_once __DIR__ . '/session_config.php';
require_once 'funtion.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$packages = [
    'basic' => [
        'name' => 'Basic',
        'price' => 5000,
        'days' => 7
    ],
    'pro' => [
        'name' => 'Pro',
        'price' => 10000,
        'days' => 30
    ],
    'vip' => [
        'name' => 'VIP',
        'price' => 15000,
        'days' => 60
    ],
    'ultimate' => [
        'name' => 'Ultimate',
        'price' => 20000,
        'days' => 90
    ]
];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $packageKey = $_POST['package'] ?? '';
    $method = $_POST['method'] ?? '';

    if (!isset($packages[$packageKey])) {
        $error = 'Paket tidak valid.';
    } elseif (!in_array($method, ['QRIS', 'DANA', 'GOPAY'], true)) {
        $error = 'Metode pembayaran tidak valid.';
    } else {
        $_SESSION['premium_checkout'] = [
            'package' => $packageKey,
            'method' => $method
        ];

        header('Location: payment.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Premium - PicterAnime</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;
    font-family:Arial,sans-serif;
    background:#10111b;
    color:#fff;
}
.container{
    max-width:1050px;
    margin:45px auto;
    padding:20px;
}
h1{text-align:center;margin-bottom:10px}
.subtitle{text-align:center;color:#aaa;margin-bottom:35px}
.packages{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(210px,1fr));
    gap:18px;
}
.card{
    background:#1b1d2b;
    border:1px solid #34364b;
    border-radius:15px;
    padding:25px 20px;
    text-align:center;
}
.card h2{color:#a78bfa}
.price{font-size:27px;font-weight:bold;margin:20px 0}
.days{color:#aaa}
select,button{
    width:100%;
    padding:12px;
    margin-top:12px;
    border:0;
    border-radius:8px;
    font-size:15px;
}
select{background:#292b3d;color:white}
button{
    background:#7c3aed;
    color:white;
    font-weight:bold;
    cursor:pointer;
}
button:hover{background:#6d28d9}
.error{
    background:#7f1d1d;
    padding:12px;
    border-radius:8px;
    margin-bottom:20px;
}
.back{
    display:block;
    text-align:center;
    color:#c4b5fd;
    margin-top:25px;
    text-decoration:none;
}
</style>
</head>
<body>
<div class="container">
    <h1>⭐ PicterAnime Premium</h1>
    <p class="subtitle">Pilih paket Premium sesuai kebutuhanmu</p>

    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="packages">
        <?php foreach ($packages as $key => $package): ?>
        <div class="card">
            <h2><?= htmlspecialchars($package['name']) ?></h2>
            <div class="price">
                Rp<?= number_format($package['price'], 0, ',', '.') ?>
            </div>
            <p class="days"><?= $package['days'] ?> Hari Premium</p>

            <form method="POST">
                <input type="hidden" name="package"
                       value="<?= htmlspecialchars($key) ?>">

                <select name="method" required>
                    <option value="">Pilih pembayaran</option>
                    <option value="QRIS">QRIS</option>
                    <option value="DANA">DANA</option>
                    <option value="GOPAY">GoPay</option>
                </select>

                <button type="submit">Beli Paket</button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>

    <a href="index.php" class="back">← Kembali ke Beranda</a>
</div>
</body>
</html>
