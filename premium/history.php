<?php

require_once __DIR__ . '/database.php';

premiumRequireLogin();

$userId = (int) $_SESSION['user_id'];
$highlightOrderId = trim((string) ($_GET['order_id'] ?? ''));

$stmt = $conn->prepare("
    SELECT
        order_id,
        package_name,
        amount,
        duration_days,
        payment_status,
        payment_type,
        created_at,
        paid_at
    FROM premium_transactions
    WHERE user_id = ?
    ORDER BY id DESC
");

$stmt->bind_param("i", $userId);
$stmt->execute();

$transactions = $stmt->get_result();

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function getStatusBadge($rawStatus)
{
    $status = strtolower(trim((string) $rawStatus));
    if (in_array($status, ['paid', 'settlement', 'capture'], true)) {
        return [
            'label' => 'BERHASIL',
            'class' => 'badge-paid'
        ];
    }
    if ($status === 'pending') {
        return [
            'label' => 'MENUNGGU PEMBAYARAN',
            'class' => 'badge-pending'
        ];
    }
    return [
        'label' => strtoupper($status ?: 'GAGAL'),
        'class' => 'badge-failed'
    ];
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
<title>Riwayat Premium - PicterAnime</title>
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
        radial-gradient(circle at 15% 15%, rgba(124, 58, 237, 0.14) 0%, transparent 45%),
        radial-gradient(circle at 85% 85%, rgba(251, 191, 36, 0.08) 0%, transparent 45%);
    color: var(--text-main);
    min-height: 100vh;
    padding: 36px 16px 60px;
}

.container {
    max-width: 820px;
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

.back-btn {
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

.back-btn:hover {
    border-color: var(--accent);
    color: #fff;
    transform: translateX(-2px);
}

.header {
    margin-bottom: 28px;
}

.header h1 {
    font-size: clamp(24px, 4vw, 32px);
    font-weight: 800;
    background: linear-gradient(135deg, #ffffff 0%, #fde68a 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    margin-bottom: 6px;
}

.header p {
    color: var(--text-muted);
    font-size: 14px;
}

.empty-state {
    background: var(--card-bg);
    border: 1px dashed #333854;
    border-radius: 20px;
    padding: 56px 24px;
    text-align: center;
}

.empty-icon {
    font-size: 42px;
    margin-bottom: 14px;
}

.empty-state h3 {
    font-size: 18px;
    font-weight: 700;
    margin-bottom: 6px;
}

.empty-state p {
    color: var(--text-muted);
    font-size: 14px;
    margin-bottom: 22px;
}

.btn-primary {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 22px;
    border-radius: 12px;
    background: linear-gradient(90deg, #7c3aed, #9333ea);
    color: #fff;
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    transition: opacity 0.2s ease;
}

.btn-primary:hover {
    opacity: 0.92;
}

.tx-list {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.tx-card {
    background: var(--card-bg);
    border: 1px solid var(--card-border);
    border-radius: 18px;
    padding: 22px;
    transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
}

.tx-card:hover {
    transform: translateY(-2px);
    border-color: rgba(167, 139, 250, 0.45);
    box-shadow: 0 14px 30px -12px rgba(0, 0, 0, 0.55);
}

.tx-card.highlight {
    border: 1.5px solid var(--gold);
    background: linear-gradient(180deg, rgba(251, 191, 36, 0.07) 0%, var(--card-bg) 100%);
}

.tx-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--card-border);
    margin-bottom: 16px;
}

.tx-title {
    display: flex;
    align-items: center;
    gap: 10px;
}

.tx-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    background: rgba(251, 191, 36, 0.14);
    border: 1px solid rgba(251, 191, 36, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.tx-title h3 {
    font-size: 17px;
    font-weight: 800;
    color: #fff;
}

.tx-duration {
    font-size: 12px;
    color: var(--accent);
    font-weight: 600;
    margin-top: 2px;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 99px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.04em;
}

.status-badge::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
}

.badge-paid {
    background: rgba(16, 185, 129, 0.15);
    border: 1px solid rgba(52, 211, 153, 0.35);
    color: #34d399;
}
.badge-paid::before { background: #34d399; }

.badge-pending {
    background: rgba(251, 191, 36, 0.15);
    border: 1px solid rgba(251, 191, 36, 0.35);
    color: #fbbf24;
}
.badge-pending::before { background: #fbbf24; }

.badge-failed {
    background: rgba(248, 113, 113, 0.15);
    border: 1px solid rgba(248, 113, 113, 0.35);
    color: #f87171;
}
.badge-failed::before { background: #f87171; }

.tx-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
    gap: 14px;
}

.tx-item {
    background: #1a1d2e;
    border: 1px solid #252940;
    border-radius: 12px;
    padding: 11px 14px;
}

.tx-label {
    font-size: 11px;
    font-weight: 600;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin-bottom: 4px;
}

.tx-value {
    font-size: 13px;
    font-weight: 700;
    color: #f1f5f9;
    word-break: break-all;
}

.tx-value.price {
    color: var(--gold);
    font-size: 15px;
    font-weight: 800;
}

.copy-btn {
    background: rgba(167, 139, 250, 0.15);
    border: 1px solid rgba(167, 139, 250, 0.3);
    color: var(--accent);
    border-radius: 6px;
    padding: 2px 7px;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    margin-left: 6px;
    transition: all 0.15s ease;
}

.copy-btn:hover {
    background: var(--primary);
    color: #fff;
}

.paid-footer {
    margin-top: 14px;
    padding-top: 12px;
    border-top: 1px dashed #2b304a;
    font-size: 12px;
    color: #34d399;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
}
</style>
</head>
<body>

<div class="container">
    <div class="top-nav">
        <a href="paket.php" class="back-btn">← Kembali ke Paket Premium</a>
        <a href="../index.php" class="back-btn">Beranda</a>
    </div>

    <div class="header">
        <h1>Riwayat Transaksi Premium</h1>
        <p>Daftar seluruh pembelian dan status aktivasi paket VIP PicterAnime kamu.</p>
    </div>

    <?php if ($transactions->num_rows === 0): ?>
        <div class="empty-state">
            <div class="empty-icon">👑</div>
            <h3>Belum Ada Transaksi Premium</h3>
            <p>Upgrade akunmu sekarang untuk menikmati streaming anime resolusi tinggi tanpa iklan.</p>
            <a href="paket.php" class="btn-primary">Pilih Paket Premium</a>
        </div>
    <?php else: ?>
        <div class="tx-list">
            <?php while ($row = $transactions->fetch_assoc()):
                $statusInfo = getStatusBadge($row['payment_status']);
                $isHighlighted = ($highlightOrderId !== '' && $highlightOrderId === $row['order_id']);
            ?>
            <div class="tx-card <?= $isHighlighted ? 'highlight' : '' ?>">
                <div class="tx-top">
                    <div class="tx-title">
                        <div class="tx-icon">👑</div>
                        <div>
                            <h3><?= e($row['package_name']) ?></h3>
                            <div class="tx-duration">Masa aktif <?= (int) $row['duration_days'] ?> Hari</div>
                        </div>
                    </div>

                    <span class="status-badge <?= $statusInfo['class'] ?>">
                        <?= e($statusInfo['label']) ?>
                    </span>
                </div>

                <div class="tx-grid">
                    <div class="tx-item">
                        <div class="tx-label">Total Pembayaran</div>
                        <div class="tx-value price">Rp<?= number_format($row['amount'], 0, ',', '.') ?></div>
                    </div>

                    <div class="tx-item">
                        <div class="tx-label">Order ID</div>
                        <div class="tx-value">
                            <span id="order-<?= e($row['order_id']) ?>"><?= e($row['order_id']) ?></span>
                            <button type="button" class="copy-btn" onclick="copyOrderId('<?= e($row['order_id']) ?>', this)">Salin</button>
                        </div>
                    </div>

                    <div class="tx-item">
                        <div class="tx-label">Metode Pembayaran</div>
                        <div class="tx-value"><?= e(strtoupper($row['payment_type'] ?: '-')) ?></div>
                    </div>

                    <div class="tx-item">
                        <div class="tx-label">Tanggal Dibuat</div>
                        <div class="tx-value"><?= e(formatTanggalIndo($row['created_at'])) ?></div>
                    </div>
                </div>

                <?php if (!empty($row['paid_at'])): ?>
                    <div class="paid-footer">
                        ✓ Lunas dibayar pada <?= e(formatTanggalIndo($row['paid_at'])) ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endwhile; ?>
        </div>
    <?php endif; ?>
</div>

<script>
function copyOrderId(text, btn) {
    navigator.clipboard.writeText(text).then(() => {
        const original = btn.textContent;
        btn.textContent = 'Tersalin!';
        setTimeout(() => {
            btn.textContent = original;
        }, 1500);
    });
}
</script>

</body>
</html>