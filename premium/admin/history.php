
<?php
session_start();
require_once __DIR__ . '/../database.php';

premiumRequireLogin();

$adminId = (int)$_SESSION['user_id'];
$stmt = $conn->prepare("SELECT role FROM users WHERE id=?");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();

if (!$admin || $admin['role'] !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

$logs = $conn->query("
    SELECT l.*, a.username AS admin_name, u.username AS target_name
    FROM premium_admin_logs l
    LEFT JOIN users a ON a.id=l.admin_id
    LEFT JOIN users u ON u.id=l.user_id
    ORDER BY l.id DESC
");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Riwayat Admin Premium</title>
<style>
body{background:#0b0c14;color:white;font-family:Arial;padding:20px}
.box{max-width:1000px;margin:auto;background:#171a29;padding:20px;border-radius:12px;overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:650px}
td,th{padding:13px;border-bottom:1px solid #303449;text-align:left}
th{color:#a78bfa}
a{color:#c4b5fd}
</style>
</head>
<body>
<div class="box">
<a href="index.php">← Dashboard</a>
<h2>Riwayat Admin Premium</h2>
<table>
<thead>
<tr>
<th>Admin</th>
<th>Pengguna</th>
<th>Aksi</th>
<th>Durasi</th>
<th>Keterangan</th>
<th>Tanggal</th>
</tr>
</thead>
<tbody>
<?php while($l=$logs->fetch_assoc()): ?>
<tr>
<td><?= htmlspecialchars($l['admin_name'] ?? '-') ?></td>
<td><?= htmlspecialchars($l['target_name'] ?? '-') ?></td>
<td><?= htmlspecialchars($l['action']) ?></td>
<td><?= (int)$l['duration_days'] ?> hari</td>
<td><?= htmlspecialchars($l['description'] ?? '') ?></td>
<td><?= htmlspecialchars($l['created_at']) ?></td>
</tr>
<?php endwhile; ?>
</tbody>
</table>
</div>
</body>
</html>
