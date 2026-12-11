
<?php
session_start();

require_once __DIR__ . '/database.php';

// =====================================
// CEK LOGIN
// =====================================

if (empty($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// =====================================
// CEK CHECKOUT
// =====================================

$checkout = $_SESSION['premium_checkout'] ?? null;

if (!$checkout || empty($checkout['package']) || empty($checkout['method'])) {
    header("Location: paket.php");
    exit;
}

// =====================================
// DAFTAR PAKET
// HARUS SAMA DENGAN paket.php
// =====================================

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

$packageKey = $checkout['package'];
$method = $checkout['method'];

if (!isset($packages[$packageKey])) {
    exit('Paket tidak ditemukan.');
}

if (!in_array($method, ['QRIS', 'DANA', 'GOPAY'], true)) {
    exit('Metode pembayaran tidak valid.');
}

$package = $packages[$packageKey];

$userId = (int) $_SESSION['user_id'];

// =====================================
// AMBIL DATA USER
// =====================================

$stmt = $conn->prepare("
    SELECT username, email
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $userId);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    exit('Akun tidak ditemukan.');
}

// =====================================
// BUAT ORDER ID
// =====================================

$orderId = 'PA-' . date('YmdHis') . '-' .
    strtoupper(bin2hex(random_bytes(4)));

// =====================================
// SIMPAN TRANSAKSI
// =====================================

$stmt = $conn->prepare("
    INSERT INTO premium_transactions
    (
        user_id,
        order_id,
        package_id,
        package_name,
        amount,
        duration_days,
        payment_status
    )
    VALUES (?, ?, ?, ?, ?, ?, 'pending')
");

$stmt->bind_param(
    "isssii",
    $userId,
    $orderId,
    $packageKey,
    $package['name'],
    $package['price'],
    $package['days']
);

$stmt->execute();

// =====================================
// REQUEST MIDTRANS
// =====================================

$payload = [
    'transaction_details' => [
        'order_id' => $orderId,
        'gross_amount' => $package['price']
    ],

    'customer_details' => [
        'first_name' => $user['username'],
        'email' => $user['email'] ?? ''
    ],

    'item_details' => [
        [
            'id' => $packageKey,
            'price' => $package['price'],
            'quantity' => 1,
            'name' => $package['name'] . ' Premium'
        ]
    ],

    'enabled_payments' => [
        'qris',
        'gopay',
        'other_qris'
    ]
];

// =====================================
// KIRIM REQUEST
// =====================================

$ch = curl_init(MIDTRANS_SNAP_URL);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Basic ' .
            base64_encode(MIDTRANS_SERVER_KEY . ':')
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 30
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);

curl_close($ch);

// =====================================
// CEK RESPONSE
// =====================================

$result = json_decode($response ?: '', true);

if (
    $response === false ||
    $httpCode < 200 ||
    $httpCode >= 300 ||
    empty($result['token'])
) {
    error_log(
        'MIDTRANS ERROR: HTTP ' . $httpCode .
        ' | CURL: ' . $curlError .
        ' | RESPONSE: ' . $response
    );

    $stmt = $conn->prepare("
        UPDATE premium_transactions
        SET payment_status = 'request_failed'
        WHERE order_id = ?
    ");

    $stmt->bind_param("s", $orderId);
    $stmt->execute();

    http_response_code(502);

    exit(
        'Gagal membuat pembayaran. Periksa konfigurasi Midtrans, ' .
        'Server Key, dan koneksi internet.'
    );
}

$token = $result['token'];

?>
<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1">

<meta name="theme-color" content="#0b0c14">

<title>Pembayaran Premium - PicterAnime</title>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">

<script
    src="<?= htmlspecialchars(MIDTRANS_SNAP_JS) ?>"
    data-client-key="<?= htmlspecialchars(MIDTRANS_CLIENT_KEY) ?>">
</script>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    background: #0b0c14;
    color: #f8fafc;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.box {
    background: #151725;
    border: 1px solid #26293d;
    border-radius: 20px;
    padding: 36px 28px;
    max-width: 420px;
    width: 100%;
    text-align: center;
    box-shadow: 0 20px 40px rgba(0,0,0,.5);
}

.logo {
    font-size: 35px;
    margin-bottom: 15px;
}

.spinner {
    width: 44px;
    height: 44px;
    border: 4px solid rgba(167,139,250,.2);
    border-top-color: #7c3aed;
    border-radius: 50%;
    margin: 20px auto;
    animation: spin .8s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

h2 {
    font-size: 20px;
    margin: 0 0 8px;
}

.sub {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.7;
}

.order-id {
    display: inline-block;
    background: #1f2235;
    color: #a78bfa;
    padding: 9px 12px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    margin-top: 15px;
    overflow-wrap: anywhere;
}

.amount {
    font-size: 26px;
    font-weight: 800;
    color: #c4b5fd;
    margin: 20px 0 5px;
}

.btn {
    display: inline-block;
    margin-top: 20px;
    padding: 12px 20px;
    background: #7c3aed;
    color: white;
    text-decoration: none;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
}

</style>

</head>

<body>

<div class="box" id="statusBox">

    <div class="logo">🎬</div>

    <div class="spinner" id="spinner"></div>

    <h2 id="titleText">
        Menyiapkan Pembayaran...
    </h2>

    <p class="sub" id="subText">
        Menghubungkan PicterAnime dengan Midtrans.
    </p>

    <div class="amount">
        Rp<?= number_format($package['price'], 0, ',', '.') ?>
    </div>

    <p class="sub">
        <?= htmlspecialchars($package['name']) ?>
        · <?= (int)$package['days'] ?> Hari
    </p>

    <div class="order-id">
        Order ID: <?= htmlspecialchars($orderId) ?>
    </div>

    <div id="retryContainer"></div>

</div>

<script>

document.addEventListener('DOMContentLoaded', function() {

    const spinner = document.getElementById('spinner');
    const title = document.getElementById('titleText');
    const subtitle = document.getElementById('subText');
    const retry = document.getElementById('retryContainer');

    if (typeof window.snap === 'undefined') {

        spinner.style.display = 'none';

        title.textContent = 'Midtrans Tidak Ditemukan';

        subtitle.textContent =
            'Periksa Client Key, URL Snap.js, koneksi internet, atau AdBlocker.';

        retry.innerHTML =
            '<a href="paket.php" class="btn">Kembali ke Paket</a>';

        return;
    }

    window.snap.pay(
        <?= json_encode($token) ?>,
        {

            onSuccess: function(result) {

                title.textContent = 'Pembayaran Berhasil';

                subtitle.textContent =
                    'Menunggu konfirmasi pembayaran dari Midtrans.';

                window.location.href =
                    'history.php?order_id=' +
                    encodeURIComponent(<?= json_encode($orderId) ?>);

            },

            onPending: function(result) {

                window.location.href =
                    'history.php?order_id=' +
                    encodeURIComponent(<?= json_encode($orderId) ?>);

            },

            onError: function(result) {

                spinner.style.display = 'none';

                title.textContent = 'Pembayaran Gagal';

                subtitle.textContent =
                    'Silakan coba kembali.';

                retry.innerHTML =
                    '<a href="paket.php" class="btn">Coba Lagi</a>';

            },

            onClose: function() {

                window.location.href = 'history.php';

            }

        }
    );

});

</script>

</body>
</html>
