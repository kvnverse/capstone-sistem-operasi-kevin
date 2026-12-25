<?php
// admin.php - Panel Admin Tahap 8 UAS - A11.2025.16178 Kevin Adijaya
// Deploy di: /var/www/admin.kevin16178.local/admin.php
// Memakai koneksi DB milik aplikasi utama (1 level di atas DocumentRoot utama)
require_once '/var/www/kevin16178.local/config.php';

session_start();

// Kredensial login sederhana panel (GANTI password ini sebelum demo)
define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'CHANGE_ME_ADMIN_PASSWORD'); // password asli tidak diunggah ke repositori

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit;
}

$loginErr = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username'])) {
    $u = trim($_POST['username'] ?? '');
    $p = trim($_POST['password'] ?? '');
    if ($u === ADMIN_USER && $p === ADMIN_PASS) {
        $_SESSION['admin_login'] = true;
        header("Location: admin.php");
        exit;
    }
    $loginErr = "Username atau password salah.";
}

if (empty($_SESSION['admin_login'])) {
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login Panel Admin - admin.kevin16178.local</title>
<style>*{box-sizing:border-box;font-family:Segoe UI,Arial,sans-serif}
body{margin:0;background:#0B0E11;color:#C9D1D9;display:flex;min-height:100vh;align-items:center;justify-content:center}
.box{background:#0D1117;border:1px solid #21262D;border-radius:8px;padding:26px;width:340px}
h2{margin:0 0 4px;color:#3FB950;font-size:16px} p{font-size:12px;color:#8B949E}
label{font-size:11px;color:#8B949E;text-transform:uppercase} input{width:100%;background:#010409;border:1px solid #30363D;color:#C9D1D9;border-radius:4px;padding:9px;margin:4px 0 10px;font-family:inherit}
button{width:100%;background:#238636;border:1px solid #2EA043;color:#fff;font-weight:700;padding:10px;border-radius:4px;cursor:pointer;font-family:inherit}
.err{border:1px solid #F85149;color:#FF7B72;padding:8px;margin-bottom:10px;font-size:12px}</style></head>
<body><div class="box">
<h2>admin.kevin16178.local</h2>
<p>Panel Admin Buku Tamu — A11.2025.16178 Kevin Adijaya</p>
<?php if($loginErr): ?><div class="err">[ERR] <?= htmlspecialchars($loginErr) ?></div><?php endif; ?>
<form method="POST" action="">
<label>$ username</label><input name="username" required autocomplete="username">
<label>$ password</label><input name="password" type="password" required autocomplete="current-password">
<button type="submit">$ login</button>
</form></div></body></html>
<?php
exit;
}

try {
    $rows = $pdo->query("SELECT * FROM bukutamu ORDER BY id DESC")->fetchAll();
    $total = $pdo->query("SELECT COUNT(*) FROM bukutamu")->fetchColumn();
} catch (PDOException $e) {
    $rows = []; $total = 0;
}
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Panel Admin - admin.kevin16178.local</title>
<style>*{box-sizing:border-box} body{margin:0;background:#0B0E11;color:#C9D1D9;font-family:'JetBrains Mono',Consolas,monospace;font-size:13px}
.top{border-bottom:1px solid #21262D;padding:10px 18px;display:flex;justify-content:space-between;background:#010409;flex-wrap:wrap;gap:8px}
.top b{color:#3FB950} a{color:#58A6FF}
.wrap{max-width:1100px;margin:0 auto;padding:18px}
table{width:100%;border-collapse:collapse;font-size:12px} th{text-align:left;color:#8B949E;border-bottom:1px solid #21262D;padding:7px;text-transform:uppercase;font-size:11px}
td{border-bottom:1px solid #161B22;padding:7px;vertical-align:top}</style></head>
<body>
<div class="top"><div><b>admin</b>@srv-kevin16178: panel bukutamu — total: <?= (int)$total ?></div><div><a href="?logout=1">logout</a></div></div>
<div class="wrap">
<p>-- <?= (int)$total ?> rows in set | db_kevin16178.bukutamu | A11.2025.16178</p>
<?php if(empty($rows)): ?><p>-- empty set.</p><?php else: ?>
<table><tr><th>id</th><th>nama</th><th>email</th><th>keperluan</th><th>pesan</th><th>created_at</th></tr>
<?php foreach($rows as $r): ?><tr>
<td><?= (int)$r['id'] ?></td>
<td><?= htmlspecialchars((string)($r['nama'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($r['email'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($r['keperluan'] ?? '-')) ?></td>
<td><?= htmlspecialchars(substr((string)($r['pesan'] ?? ''),0,80)) ?></td>
<td><?= htmlspecialchars((string)($r['created_at'] ?? '-')) ?></td>
</tr><?php endforeach; ?></table><?php endif; ?>
</div></body></html>
