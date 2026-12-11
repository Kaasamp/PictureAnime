<?php

require_once __DIR__ . '/database.php';

header('Content-Type: application/json');

function callbackResponse($code, $message)
{
    http_response_code($code);

    echo json_encode([
        'success' => $code === 200,
        'message' => $message
    ]);

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    callbackResponse(405, 'Method not allowed');
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
    callbackResponse(400, 'Invalid JSON');
}

// ==================================
// VALIDASI DATA NOTIFIKASI
// ==================================

$orderId = $data['order_id'] ?? '';
$statusCode = $data['status_code'] ?? '';
$grossAmount = $data['gross_amount'] ?? '';
$signature = $data['signature_key'] ?? '';

if (
    !$orderId ||
    !$statusCode ||
    !$grossAmount ||
    !$signature
) {
    callbackResponse(400, 'Incomplete notification');
}

// ==================================
// VERIFIKASI SIGNATURE
// ==================================

$expectedSignature = hash(
    'sha512',
    $orderId .
    $statusCode .
    $grossAmount .
    MIDTRANS_SIGNATURE_KEY
);

if (!hash_equals($expectedSignature, $signature)) {
    callbackResponse(403, 'Invalid signature');
}

// ==================================
// AMBIL TRANSAKSI
// ==================================

try {

    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT *
        FROM premium_transactions
        WHERE order_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param("s", $orderId);
    $stmt->execute();

    $transaction = $stmt->get_result()->fetch_assoc();

    if (!$transaction) {
        $conn->rollback();
        callbackResponse(404, 'Transaction not found');
    }

    // Pastikan nominal sesuai database.
    $expectedAmount = number_format(
        (int) $transaction['amount'],
        2,
        '.',
        ''
    );

    if ($grossAmount !== $expectedAmount) {
        $conn->rollback();
        callbackResponse(400, 'Amount mismatch');
    }

    // ==================================
    // CEK STATUS PEMBAYARAN
    // ==================================

    $transactionStatus = $data['transaction_status'] ?? '';
    $fraudStatus = $data['fraud_status'] ?? '';

    $isPaid = (
        $transactionStatus === 'settlement' ||
        (
            $transactionStatus === 'capture' &&
            $fraudStatus === 'accept'
        )
    );

    // ==================================
    // AKTIVASI PREMIUM
    // ==================================

    if ($isPaid) {

        // Jika sudah diproses, jangan aktifkan ulang.
        if ($transaction['payment_status'] !== 'paid') {

            $userId = (int) $transaction['user_id'];
            $days = (int) $transaction['duration_days'];

            $stmt = $conn->prepare("
                UPDATE users
                SET premium_until = DATE_ADD(
                    GREATEST(
                        COALESCE(premium_until, NOW()),
                        NOW()
                    ),
                    INTERVAL ? DAY
                )
                WHERE id = ?
            ");

            $stmt->bind_param("ii", $days, $userId);
            $stmt->execute();

            $paymentType = $data['payment_type'] ?? null;

            $transactionTime = !empty($data['transaction_time'])
                ? date(
                    'Y-m-d H:i:s',
                    strtotime($data['transaction_time'])
                )
                : null;

            $stmt = $conn->prepare("
                UPDATE premium_transactions
                SET
                    payment_status = 'paid',
                    payment_type = ?,
                    transaction_time = ?,
                    paid_at = NOW()
                WHERE order_id = ?
            ");

            $stmt->bind_param(
                "sss",
                $paymentType,
                $transactionTime,
                $orderId
            );

            $stmt->execute();
        }

    } else {

        // Jangan menurunkan status paid.
        if ($transaction['payment_status'] !== 'paid') {

            $statusMap = [
                'pending' => 'pending',
                'expire' => 'expired',
                'cancel' => 'cancelled',
                'deny' => 'denied',
                'failure' => 'failed'
            ];

            $newStatus = $statusMap[$transactionStatus]
                ?? 'pending';

            $stmt = $conn->prepare("
                UPDATE premium_transactions
                SET payment_status = ?
                WHERE order_id = ?
            ");

            $stmt->bind_param(
                "ss",
                $newStatus,
                $orderId
            );

            $stmt->execute();
        }
    }

    $conn->commit();

    callbackResponse(200, 'Notification processed');

} catch (Throwable $e) {

    $conn->rollback();

    error_log('Premium callback: ' . $e->getMessage());

    callbackResponse(500, 'Internal server error');
}