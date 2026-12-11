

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

$search = trim($_GET['q'] ?? '');
$like = "%".$search."%";

$stmt = $conn->prepare("
    SELECT id, username, email, role, premium_until
    FROM users
    WHERE username LIKE ? OR email LIKE ?
    ORDER BY id DESC
");
$stmt->bind_param("ss", $like, $like);
$stmt->execute();
$users = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kelola Premium</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#0b0c14;color:white;font-family:Arial;padding:20px}
.container{max-width:1100px;margin:auto}
input,button{padding:11px;border-radius:8px;border:0}
input{background:#202338;color:white}
button{background:#7c3aed;color:white;cursor:pointer}
table{width:100%;border-collapse:collapse;margin-top:20px;min-width:750px}
th,td{padding:14px;border-bottom:1px solid #292d42;text-align:left}
th{color:#a78bfa}
.panel{background:#171a29;padding:18px;border-radius:12px;overflow-x:auto}
a{color:#c4b5fd}
.active{color:#4ade80}
.expired{color:#f87171}
</style>
</head>
<body>
<div class="container">
<h2>Kelola Pengguna Premium</h2>
<p><a href="index.php">← Dashboard</a></p>

<form method="GET">
<input name="q" placeholder="Cari username atau email..." value="<?= htmlspecialchars($search) ?>">
<button type="submit">Cari</button>
</form>

<div class="panel">
<table>
<thead>
<tr>
<th>ID</th>
<th>Username</th>
<th>Email</th>
<th>Role</th>
<th>Status</th>
<th>Premium Sampai</th>
<th>Aksi</th>
</tr>
</thead>
<tbody>
<?php while($u = $users->fetch_assoc()):
$active = !empty($u['premium_until']) && strtotime($u['premium_until']) > time();
?>
<tr>
<td><?= (int)$u['id'] ?></td>
<td><?= htmlspecialchars($u['username']) ?></td>
<td><?= htmlspecialchars($u['email'] ?? '-') ?></td>
<td><?= htmlspecialchars($u['role'] ?? 'user') ?></td>
<td class="<?= $active ? 'active':'expired' ?>">
<?= $active ? 'Aktif':'Tidak aktif' ?>
</td>
<td><?= htmlspecialchars($u['premium_until'] ?? '-') ?></td>
<td>
<a href="action.php?id=<?= (int)$u['id'] ?>">Kelola</a>
</td>
</tr>
<?php endwhile; ?>
</tbody>
</table>
</div>
</div>
</body>
</html>
