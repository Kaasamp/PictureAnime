
<?php
session_start();
require_once __DIR__ . '/../database.php';

premiumRequireLogin();

$adminId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT role FROM users WHERE id=?");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();

if (!$admin || $admin['role'] !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

if (empty($_SESSION['premium_admin_csrf'])) {
    $_SESSION['premium_admin_csrf'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id === $adminId) {
    exit('ID pengguna tidak valid atau tidak dapat mengubah akun sendiri.');
}

$stmt = $conn->prepare("SELECT id, username, premium_until FROM users WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) exit('Pengguna tidak ditemukan.');

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['premium_admin_csrf'], $_POST['csrf'] ?? '')) {
        exit('Token keamanan tidak valid.');
    }

    $action = $_POST['action'] ?? '';

    $conn->begin_transaction();

    try {
        if ($action === 'grant') {
            $days = (int)($_POST['days'] ?? 0);

            if ($days < 1 || $days > 3650) {
                throw new Exception('Durasi tidak valid.');
            }

            $base = (!empty($user['premium_until']) && strtotime($user['premium_until']) > time())
                ? $user['premium_until']
                : date('Y-m-d H:i:s');

            $until = date('Y-m-d H:i:s', strtotime($base . " +$days days"));

            $stmt = $conn->prepare("UPDATE users SET premium_until=? WHERE id=?");
            $stmt->bind_param("si", $until, $id);
            $stmt->execute();

            $description = "Memberikan atau memperpanjang Premium hingga $until";
        } elseif ($action === 'revoke') {
            $days = 0;
            $until = null;

            $stmt = $conn->prepare("UPDATE users SET premium_until=NULL WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();

            $description = "Mencabut Premium pengguna";
        } else {
            throw new Exception('Aksi tidak valid.');
        }

        $stmt = $conn->prepare("
            INSERT INTO premium_admin_logs
            (admin_id,user_id,action,duration_days,description)
            VALUES (?,?,?,?,?)
        ");
        $stmt->bind_param("isiis", $adminId, $id, $action, $days, $description);
        $stmt->execute();

        $conn->commit();

        header("Location: action.php?id=$id&success=1");
        exit;

    } catch (Throwable $e) {
        $conn->rollback();
        $message = $e->getMessage();
    }
}

$stmt = $conn->prepare("SELECT premium_until FROM users WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$user['premium_until'] = $stmt->get_result()->fetch_assoc()['premium_until'];

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kelola Premium</title>
<style>
body{margin:0;background:#0b0c14;color:white;font-family:Arial;padding:25px}
.box{max-width:450px;margin:auto;background:#171a29;padding:25px;border-radius:15px}
input,select,button{width:100%;padding:13px;margin:9px 0;border:0;border-radius:8px}
button{background:#7c3aed;color:white;cursor:pointer}
.revoke{background:#dc2626}
a{color:#c4b5fd}
</style>
</head>
<body>
<div class="box">
<a href="users.php">← Kembali</a>
<h2>Kelola Premium</h2>
<p>Username: <b><?= htmlspecialchars($user['username']) ?></b></p>
<p>Premium sampai: <?= htmlspecialchars($user['premium_until'] ?? 'Tidak aktif') ?></p>

<?php if(isset($_GET['success'])): ?>
<p style="color:#4ade80">Perubahan berhasil disimpan.</p>
<?php endif; ?>

<?php if($message): ?>
<p style="color:#f87171"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['premium_admin_csrf']) ?>">
<input type="hidden" name="action" value="grant">
<label>Durasi Premium</label>
<select name="days">
<option value="7">7 Hari</option>
<option value="30">30 Hari</option>
<option value="60">60 Hari</option>
<option value="90">90 Hari</option>
<option value="365">365 Hari</option>
</select>
<button type="submit">Berikan / Perpanjang Premium</button>
</form>

<form method="POST" onsubmit="return confirm('Cabut Premium pengguna ini?')">
<input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['premium_admin_csrf']) ?>">
<input type="hidden" name="action" value="revoke">
<button class="revoke" type="submit">Cabut Premium</button>
</form>
</div>
</body>
</html>
