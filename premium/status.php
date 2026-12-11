<?php

require_once __DIR__ . '/database.php';

premiumRequireLogin();

$userId = (int) $_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT username, email, premium_until
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $userId);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();

// Cek apakah request meminta JSON (AJAX / API)
$wantsJson = (
    (isset($_GET['format']) && strtolower($_GET['format']) === 'json') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

if (!$user) {
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'User tidak ditemukan'
        ], JSON_PRETTY_PRINT);
        exit;
    }
    header('Location: ../login.php');
    exit;
}

$premiumUntil = $user['premium_until'];
$expireTimestamp = !empty($premiumUntil) ? strtotime($premiumUntil) : 0;
$active = ($expireTimestamp > time());
$remainingSeconds = $active ? ($expireTimestamp - time()) : 0;
$remainingDays = $active ? (int) ceil($remainingSeconds / 86400) : 0;

if ($wantsJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'premium' => $active,
        'premium_until' => $premiumUntil,
        'remaining_days' => $remainingDays,
        'username' => $user['username'] ?? ($_SESSION['username'] ?? null)
    ], JSON_PRETTY_PRINT);
    exit;
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatTanggalIndo($datetime)
{
    if (empty($datetime)) return '-';
    $ts = strtotime($datetime);
    return $ts ? date('d M Y, H:i', $ts) . ' WIB' : $datetime;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Status Premium - PicterAnime</title>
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
    --gold: #fbbf24;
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
        radial-gradient(circle at 20% 20%, rgba(124, 58, 237, 0.16) 0%, transparent 45%),
        radial-gradient(circle at 80% 80%, rgba(251, 191, 36, 0.1) 0%, transparent 45%);
    color: var(--text-main);
    min-height: 100vh;
    padding: 36px 16px 60px;
}

.container {
    max-width: 640px;
    margin: 0 auto;
}

.top-nav {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 28px;
}

.nav-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    border-radius: 12px;
    background: var(--card-bg);
    border: 1px solid var(--card-border);
    color: #e2e8f0;
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
    transition: all 0.2s ease;
}

.nav-btn:hover {
    border-color: var(--accent);
    color: #fff;
}

.status-card {
    background: var(--card-bg);
    border: 1px solid var(--card-border);
    border-radius: 24px;
    padding: 34px 28px;
    box-shadow: 0 25px 45px -15px rgba(0, 0, 0, 0.65);
    position: relative;
    overflow: hidden;
}

.status-card.is-vip {
    border: 1.5px solid rgba(251, 191, 36, 0.55);
    background: linear-gradient(180deg, rgba(251, 191, 36, 0.08) 0%, var(--card-bg) 45%);
}

.hero-status {
    text-align: center;
    padding-bottom: 26px;
    border-bottom: 1px solid var(--card-border);
    margin-bottom: 24px;
}

.crown-circle {
    width: 72px;
    height: 72px;
    border-radius: 22px;
    margin: 0 auto 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 34px;
    background: rgba(148, 163, 184, 0.12);
    border: 1px solid rgba(148, 163, 184, 0.25);
}

.is-vip .crown-circle {
    background: linear-gradient(135deg, rgba(251, 191, 36, 0.25), rgba(245, 158, 11, 0.15));
    border: 1px solid rgba(251, 191, 36, 0.5);
    box-shadow: 0 0 28px rgba(251, 191, 36, 0.22);
}

.pill-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 14px;
    border-radius: 99px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    margin-bottom: 12px;
}

.pill-active {
    background: rgba(16, 185, 129, 0.15);
    border: 1px solid rgba(52, 211, 153, 0.4);
    color: #34d399;
}

.pill-active::before {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #34d399;
    box-shadow: 0 0 8px #34d399;
}

.pill-inactive {
    background: rgba(148, 163, 184, 0.14);
    border: 1px solid rgba(148, 163, 184, 0.3);
    color: #cbd5e1;
}

.hero-status h1 {
    font-size: 24px;
    font-weight: 800;
    margin-bottom: 6px;
}

.hero-status p {
    color: var(--text-muted);
    font-size: 14px;
}

.countdown-box {
    background: #1b1e30;
    border: 1px solid #2d314d;
    border-radius: 16px;
    padding: 18px;
    margin-bottom: 24px;
    text-align: center;
}

.countdown-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--text-muted);
    margin-bottom: 12px;
}

.countdown-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
}

.time-unit {
    background: #131524;
    border: 1px solid #262a42;
    border-radius: 12px;
    padding: 10px 6px;
}

.time-unit strong {
    display: block;
    font-size: 20px;
    font-weight: 800;
    color: var(--gold);
}

.time-unit span {
    font-size: 11px;
    color: var(--text-muted);
    font-weight: 600;
}

.info-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-bottom: 26px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #191c2d;
    border: 1px solid #252940;
    border-radius: 12px;
    padding: 13px 16px;
    font-size: 13px;
}

.info-row span {
    color: var(--text-muted);
    font-weight: 600;
}

.info-row strong {
    color: #f8fafc;
    font-weight: 700;
}

.benefits {
    margin-bottom: 26px;
}

.benefits h3 {
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--accent);
    margin-bottom: 12px;
}

.benefits ul {
    list-style: none;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 10px;
}

.benefits li {
    font-size: 13px;
    color: #cbd5e1;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid #24283e;
    padding: 10px 12px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.benefits li::before {
    content: "✓";
    color: #34d399;
    font-weight: 800;
}

.benefits.locked li {
    opacity: 0.55;
}

.benefits.locked li::before {
    content: "🔒";
    font-size: 11px;
}

.actions {
    display: grid;
    grid-template-columns: 1fr;
    gap: 12px;
}

.btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 14px;
    border-radius: 14px;
    font-size: 14px;
    font-weight: 800;
    text-decoration: none;
    transition: transform 0.15s ease, opacity 0.2s ease;
}

.btn:active {
    transform: scale(0.98);
}

.btn-vip {
    background: linear-gradient(90deg, #fbbf24, #f59e0b);
    color: #1e1200;
    box-shadow: 0 10px 25px -8px rgba(245, 158, 11, 0.45);
}

.btn-primary {
    background: linear-gradient(90deg, #7c3aed, #9333ea);
    color: #fff;
}

.btn-secondary {
    background: #1f2235;
    border: 1px solid #313552;
    color: #e2e8f0;
}

.btn:hover {
    opacity: 0.93;
}
</style>
</head>
<body>

<div class="container">
    <div class="top-nav">
        <a href="../index.php" class="nav-btn">← Kembali ke Beranda</a>
        <a href="history.php" class="nav-btn">Riwayat Transaksi</a>
    </div>

    <div class="status-card <?= $active ? 'is-vip' : '' ?>">
        <div class="hero-status">
            <div class="crown-circle"><?= $active ? '👑' : '⭐' ?></div>

            <?php if ($active): ?>
                <span class="pill-status pill-active">Membership VIP Aktif</span>
                <h1>Halo, <?= e($user['username']) ?>!</h1>
                <p>Akun Premium kamu aktif. Nikmati seluruh fitur eksklusif PicterAnime.</p>
            <?php else: ?>
                <span class="pill-status pill-inactive"><?= !empty($premiumUntil) ? 'Masa Aktif Berakhir' : 'Akun Reguler (Gratis)' ?></span>
                <h1>Halo, <?= e($user['username']) ?>!</h1>
                <p>Upgrade ke Premium untuk membuka kualitas Ultra HD, 2x EXP, dan tanpa iklan.</p>
            <?php endif; ?>
        </div>

        <?php if ($active): ?>
            <div class="countdown-box">
                <div class="countdown-label">Sisa Waktu Aktif Premium</div>
                <div class="countdown-grid" id="countdownGrid" data-expire="<?= (int) $expireTimestamp ?>">
                    <div class="time-unit"><strong id="cd-days"><?= $remainingDays ?></strong><span>Hari</span></div>
                    <div class="time-unit"><strong id="cd-hours">00</strong><span>Jam</span></div>
                    <div class="time-unit"><strong id="cd-mins">00</strong><span>Menit</span></div>
                    <div class="time-unit"><strong id="cd-secs">00</strong><span>Detik</span></div>
                </div>
            </div>
        <?php endif; ?>

        <div class="info-list">
            <div class="info-row">
                <span>Status Keanggotaan</span>
                <strong style="color: <?= $active ? '#fbbf24' : '#94a3b8' ?>;">
                    <?= $active ? '✨ PREMIUM VIP' : 'Member Biasa' ?>
                </strong>
            </div>
            <div class="info-row">
                <span>Berlaku Hingga</span>
                <strong><?= $active ? e(formatTanggalIndo($premiumUntil)) : (!empty($premiumUntil) ? 'Berakhir pada ' . e(formatTanggalIndo($premiumUntil)) : 'Belum berlangganan') ?></strong>
            </div>
            <?php if ($active): ?>
            <div class="info-row">
                <span>Estimasi Sisa Hari</span>
                <strong style="color: #34d399;"><?= $remainingDays ?> Hari lagi</strong>
            </div>
            <?php endif; ?>
        </div>

        <div class="benefits <?= $active ? '' : 'locked' ?>">
            <h3><?= $active ? 'Keuntungan VIP yang Aktif' : 'Keuntungan Jika Upgrade VIP' ?></h3>
            <ul>
                <li>Streaming Kualitas Ultra HD</li>
                <li>2x Lebih Cepat Naik Rank (+50 EXP)</li>
                <li>Badge Mahkota VIP di Profil & Chat</li>
                <li>Akses Server Prioritas Tanpa Iklan</li>
            </ul>
        </div>

        <div class="actions">
            <?php if ($active): ?>
                <a href="paket.php" class="btn btn-vip">Perpanjang Masa Aktif Premium</a>
            <?php else: ?>
                <a href="paket.php" class="btn btn-primary">Upgrade ke Premium Sekarang</a>
            <?php endif; ?>
            <a href="history.php" class="btn btn-secondary">Lihat Riwayat Pembayaran</a>
        </div>
    </div>
</div>

<?php if ($active): ?>
<script>
(function() {
    const grid = document.getElementById('countdownGrid');
    if (!grid) return;

    const expireMs = parseInt(grid.dataset.expire, 10) * 1000;

    function updateCountdown() {
        const diff = expireMs - Date.now();
        if (diff <= 0) {
            document.getElementById('cd-days').textContent = '0';
            document.getElementById('cd-hours').textContent = '00';
            document.getElementById('cd-mins').textContent = '00';
            document.getElementById('cd-secs').textContent = '00';
            return;
        }

        const days  = Math.floor(diff / (1000 * 60 * 60 * 24));
        const hours = Math.floor((diff / (1000 * 60 * 60)) % 24);
        const mins  = Math.floor((diff / 1000 / 60) % 60);
        const secs  = Math.floor((diff / 1000) % 60);

        document.getElementById('cd-days').textContent  = days;
        document.getElementById('cd-hours').textContent = String(hours).padStart(2, '0');
        document.getElementById('cd-mins').textContent  = String(mins).padStart(2, '0');
        document.getElementById('cd-secs').textContent  = String(secs).padStart(2, '0');
    }

    updateCountdown();
    setInterval(updateCountdown, 1000);
})();
</script>
<?php endif; ?>

</body>
</html>