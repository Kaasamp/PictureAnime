<?php
require_once __DIR__ . '/database.php';

premiumRequireUser();

// Generate CSRF token sesuai dengan yang divalidasi di co.php
if (empty($_SESSION['premium_csrf'])) {
    $_SESSION['premium_csrf'] = bin2hex(random_bytes(32));
}

// Daftar paket disamakan persis dengan co.php
$packages = [
    'premium_7' => [
        'name' => 'Premium 7 Hari',
        'price' => 9000,
        'days' => 7,
        'popular' => false,
        'badge' => 'Coba Dulu',
        'features' => [
            'Akses penuh gambar HD tanpa batas',
            'Bebas iklan saat menjelajah',
            'Kecepatan download maksimal'
        ]
    ],
    'premium_30' => [
        'name' => 'Premium 30 Hari',
        'price' => 19000,
        'days' => 30,
        'popular' => true,
        'badge' => '🔥 Paling Laris',
        'features' => [
            'Semua fitur paket 7 Hari',
            'Akses koleksi eksklusif Member',
            'Kualitas gambar Ultra HD (4K)',
            'Prioritas request karakter/anime'
        ]
    ],
    'premium_365' => [
        'name' => 'Premium 1 Tahun',
        'price' => 59000,
        'days' => 365,
        'popular' => false,
        'badge' => '💎 Super Hemat',
        'features' => [
            'Semua fitur paket 30 Hari',
            'Hemat lebih dari 70% dibanding bulanan',
            'Badge eksklusif Sultan di profil',
            'Akses awal rilis galeri terbaru'
        ]
    ]
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Premium - PicterAnime</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root {
    --bg-dark: #0b0c14;
    --card-bg: #151725;
    --card-border: #26293d;
    --primary: #7c3aed;
    --primary-hover: #6d28d9;
    --accent: #a78bfa;
    --text-main: #f8fafc;
    --text-muted: #94a3b8;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: 'Plus Jakarta Sans', sans-serif;
    background-color: var(--bg-dark);
    background-image: 
        radial-gradient(circle at 15% 15%, rgba(124, 58, 237, 0.16) 0%, transparent 45%),
        radial-gradient(circle at 85% 85%, rgba(56, 189, 248, 0.12) 0%, transparent 45%);
    color: var(--text-main);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.container {
    max-width: 1060px;
    width: 100%;
    margin: 40px auto;
    padding: 0 20px;
}

.header {
    text-align: center;
    margin-bottom: 48px;
}

.badge-top {
    display: inline-block;
    background: rgba(124, 58, 237, 0.15);
    border: 1px solid rgba(167, 139, 250, 0.3);
    color: var(--accent);
    padding: 6px 14px;
    border-radius: 99px;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 14px;
}

.header h1 {
    font-size: clamp(28px, 4vw, 40px);
    font-weight: 800;
    letter-spacing: -0.02em;
    background: linear-gradient(135deg, #ffffff 0%, #c4b5fd 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    margin-bottom: 10px;
}

.subtitle {
    color: var(--text-muted);
    font-size: 16px;
    max-width: 520px;
    margin: 0 auto;
    line-height: 1.5;
}

.packages {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 24px;
    align-items: stretch;
}

.card {
    position: relative;
    background: var(--card-bg);
    border: 1px solid var(--card-border);
    border-radius: 22px;
    padding: 32px 26px;
    display: flex;
    flex-direction: column;
    transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
}

.card:hover {
    transform: translateY(-6px);
    border-color: rgba(167, 139, 250, 0.5);
    box-shadow: 0 20px 35px -15px rgba(0, 0, 0, 0.65);
}

.card.popular {
    background: linear-gradient(180deg, #1d1a36 0%, #151725 100%);
    border: 2px solid var(--primary);
    box-shadow: 0 15px 35px -10px rgba(124, 58, 237, 0.28);
}

.card-badge {
    position: absolute;
    top: -13px;
    left: 50%;
    transform: translateX(-50%);
    background: #272b42;
    border: 1px solid #3c4263;
    color: #e2e8f0;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    padding: 5px 14px;
    border-radius: 99px;
    white-space: nowrap;
}

.card.popular .card-badge {
    background: linear-gradient(90deg, #7c3aed, #ec4899);
    border: 0;
    color: #fff;
}

.card-header {
    text-align: center;
    padding-bottom: 22px;
    border-bottom: 1px solid var(--card-border);
}

.card h2 {
    font-size: 20px;
    font-weight: 700;
    color: var(--accent);
}

.price {
    font-size: 36px;
    font-weight: 800;
    margin: 12px 0 6px;
    color: #fff;
}

.price span {
    font-size: 16px;
    font-weight: 600;
    color: var(--text-muted);
    margin-right: 2px;
}

.days {
    display: inline-block;
    background: rgba(255, 255, 255, 0.06);
    color: #cbd5e1;
    font-size: 13px;
    font-weight: 600;
    padding: 4px 12px;
    border-radius: 8px;
}

.features {
    list-style: none;
    margin: 24px 0 28px;
    flex-grow: 1;
}

.features li {
    font-size: 14px;
    color: #cbd5e1;
    margin-bottom: 13px;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    line-height: 1.45;
}

.features li::before {
    content: "✓";
    color: #34d399;
    font-weight: 800;
    flex-shrink: 0;
}

.payment-info {
    text-align: center;
    font-size: 12px;
    color: var(--text-muted);
    margin-bottom: 12px;
}

button {
    width: 100%;
    padding: 14px;
    border: 0;
    border-radius: 12px;
    background: var(--primary);
    color: #fff;
    font-family: inherit;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.2s ease, transform 0.1s ease;
}

button:hover {
    background: var(--primary-hover);
}

button:active {
    transform: scale(0.98);
}

.card.popular button {
    background: linear-gradient(90deg, #7c3aed, #9333ea);
}

.card.popular button:hover {
    background: linear-gradient(90deg, #6d28d9, #7e22ce);
}

.footer-nav {
    display: flex;
    justify-content: center;
    gap: 24px;
    margin-top: 38px;
    flex-wrap: wrap;
}

.nav-link {
    color: var(--text-muted);
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    transition: color 0.2s ease;
}

.nav-link:hover {
    color: #fff;
}
</style>
</head>
<body>
<div class="container">
    <div class="header">
        <span class="badge-top">✨ PicterAnime Membership</span>
        <h1>Upgrade ke Akun Premium</h1>
        <p class="subtitle">Nikmati akses tanpa batas ke seluruh koleksi anime resolusi tinggi tanpa iklan. Aktivasi otomatis setelah pembayaran.</p>
    </div>

    <div class="packages">
        <?php foreach ($packages as $packageId => $package): ?>
        <div class="card <?= $package['popular'] ? 'popular' : '' ?>">
            <div class="card-badge"><?= htmlspecialchars($package['badge']) ?></div>

            <div class="card-header">
                <h2><?= htmlspecialchars($package['name']) ?></h2>
                <div class="price">
                    <span>Rp</span><?= number_format($package['price'], 0, ',', '.') ?>
                </div>
                <div class="days">Masa aktif <?= $package['days'] ?> Hari</div>
            </div>

            <ul class="features">
                <?php foreach ($package['features'] as $feature): ?>
                    <li><?= htmlspecialchars($feature) ?></li>
                <?php endforeach; ?>
            </ul>

            <form action="co.php" method="POST">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['premium_csrf']) ?>">
                <input type="hidden" name="package_id" value="<?= htmlspecialchars($packageId) ?>">

                <div class="payment-info">Mendukung QRIS, GoPay, DANA, ShopeePay & VA</div>
                <button type="submit">Beli Paket Sekarang</button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="footer-nav">
        <a href="../index.php" class="nav-link">← Kembali ke Beranda</a>
        <a href="history.php" class="nav-link">📜 Riwayat Transaksi</a>
        <a href="status.php" class="nav-link">⭐ Status Premium</a>
    </div>
</div>
</body>
</html>