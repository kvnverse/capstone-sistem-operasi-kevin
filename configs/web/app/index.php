<?php
require_once __DIR__ . '/config.php';
$errors = []; $success = "";
$nama = $email = $keperluan = $pesan = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama'] ?? ''); $email = trim($_POST['email'] ?? '');
    $keperluan = trim($_POST['keperluan'] ?? ''); $pesan = trim($_POST['pesan'] ?? '');
    if ($nama === '') $errors[] = "Nama wajib diisi.";
    elseif (strlen($nama) > 100) $errors[] = "Nama maksimal 100 karakter.";
    if ($email === '') $errors[] = "Email wajib diisi.";
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Format email tidak valid.";
    $allowed = ['Konsultasi','Teknis','Kunjungan','Lainnya'];
    if (!in_array($keperluan, $allowed)) $errors[] = "Keperluan tidak valid.";
    if ($pesan === '') $errors[] = "Pesan wajib diisi.";
    elseif (strlen($pesan) < 10) $errors[] = "Pesan minimal 10 karakter.";
    elseif (strlen($pesan) > 1000) $errors[] = "Pesan maksimal 1000 karakter.";
    if (empty($errors)) {
        try { $stmt = $pdo->prepare("INSERT INTO bukutamu (nama,email,keperluan,pesan) VALUES (?,?,?,?)"); $stmt->execute([$nama,$email,$keperluan,$pesan]); header("Location: ".$_SERVER['PHP_SELF']."?sukses=1"); exit; }
        catch (PDOException $e) { $errors[] = "Gagal simpan: ".htmlspecialchars($e->getMessage()); }
    }
}
if (isset($_GET['sukses'])) $success = "OK: data tersimpan (1 row affected).";
try { $rows = $pdo->query("SELECT * FROM bukutamu ORDER BY id DESC LIMIT 10")->fetchAll(); $total = $pdo->query("SELECT COUNT(*) FROM bukutamu")->fetchColumn(); }
catch (PDOException $e) { $rows = []; $total = 0; }
?><!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>srv-kevin16178: bukutamu</title>
<style>
@import url('https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600;700&display=swap');
*{box-sizing:border-box} body{margin:0;background:#0B0E11;color:#C9D1D9;font-family:'JetBrains Mono',Consolas,monospace;font-size:13px;line-height:1.5}
.top{border-bottom:1px solid #21262D;padding:10px 18px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;background:#010409}
.top b{color:#3FB950} .dot{color:#3FB950}
.wrap{max-width:1100px;margin:0 auto;padding:18px;display:grid;grid-template-columns:360px 1fr;gap:16px}
@media(max-width:860px){.wrap{grid-template-columns:1fr}}
.panel{border:1px solid #21262D;background:#0D1117;border-radius:6px}
.p-head{border-bottom:1px solid #21262D;padding:8px 12px;color:#8B949E;font-size:11px;letter-spacing:.08em;text-transform:uppercase;display:flex;justify-content:space-between}
.p-body{padding:14px}
.prompt{color:#3FB950} input,select,textarea{width:100%;background:#010409;border:1px solid #30363D;color:#C9D1D9;border-radius:4px;padding:9px 10px;font-family:inherit;font-size:13px;margin:4px 0 10px}
input:focus,select:focus,textarea:focus{outline:none;border-color:#3FB950} textarea{min-height:86px;resize:vertical}
label{color:#8B949E;font-size:11px;text-transform:uppercase;letter-spacing:.06em}
button{width:100%;background:#238636;border:1px solid #2EA043;color:#fff;font-family:inherit;font-weight:700;padding:10px;border-radius:4px;cursor:pointer}
button:hover{background:#2EA043}
.err{border:1px solid #F85149;color:#FF7B72;padding:8px 10px;margin-bottom:10px;background:#1a0b0b} .ok{border:1px solid #3FB950;color:#3FB950;padding:8px 10px;margin-bottom:10px;background:#0a1a0f}
table{width:100%;border-collapse:collapse;font-size:12px} th{text-align:left;color:#8B949E;font-weight:400;border-bottom:1px solid #21262D;padding:7px;text-transform:uppercase;font-size:11px} td{border-bottom:1px solid #161B22;padding:7px;vertical-align:top} tr:hover td{background:#161B22}
.foot{max-width:1100px;margin:0 auto;padding:10px 18px;color:#6E7681;font-size:11px;display:flex;justify-content:space-between;flex-wrap:wrap}
a{color:#58A6FF}
</style></head><body>
<div class="top"><div><b>kevin@srv-kevin16178</b>:~$ ./bukutamu --serve --host kevin16178.local</div><div><span class="dot">●</span> online &nbsp; 192.168.61.78 &nbsp; total: <?= (int)$total ?></div></div>
<div class="wrap">
<div class="panel"><div class="p-head"><span>[01] INPUT // form</span><span>POST /</span></div><div class="p-body">
<?php if($errors): ?><div class="err"><?php foreach($errors as $e) echo "[ERR] ".htmlspecialchars($e)."<br>"; ?></div><?php endif; ?>
<?php if($success): ?><div class="ok">[OK] <?= htmlspecialchars($success) ?></div><?php endif; ?>
<form method="POST" action="">
<label>$ nama_lengkap *</label><input name="nama" required maxlength="100" value="<?= htmlspecialchars($nama) ?>" placeholder="Kevin Adijaya">
<label>$ email *</label><input name="email" type="email" required value="<?= htmlspecialchars($email) ?>" placeholder="kevin@kevin16178.local">
<label>$ keperluan *</label><select name="keperluan" required><option value="">-- pilih --</option><?php foreach(['Konsultasi','Teknis','Kunjungan','Lainnya'] as $o): ?><option value="<?= $o ?>" <?= $keperluan===$o?'selected':'' ?>><?= $o ?></option><?php endforeach; ?></select>
<label>$ pesan * (min 10 char)</label><textarea name="pesan" required><?= htmlspecialchars($pesan) ?></textarea>
<button type="submit">$ submit --save</button>
</form>
<div style="margin-top:10px;color:#6E7681;font-size:11px"># validasi: server-side php, prepared statement (anti sql-inject)</div>
</div></div>
<div class="panel"><div class="p-head"><span>[02] SELECT * FROM bukutamu ORDER BY id DESC LIMIT 10</span><span>db_kevin16178</span></div><div class="p-body" style="overflow-x:auto">
<?php if(empty($rows)): ?><div style="color:#6E7681">-- empty set (0 rows). Jadilah row pertama.</div><?php else: ?>
<table><tr><th>id</th><th>nama</th><th>email</th><th>keperluan</th><th>pesan</th><th>created_at</th></tr>
<?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= htmlspecialchars((string)($r['nama'] ?? '-')) ?></td><td><?= htmlspecialchars((string)($r['email'] ?? '-')) ?></td><td><?= htmlspecialchars((string)($r['keperluan'] ?? '-')) ?></td><td><?= htmlspecialchars(substr((string)($r['pesan'] ?? ''),0,60)) ?><?php if(strlen((string)($r['pesan'] ?? ''))>60) echo '...'; ?></td><td><?= htmlspecialchars((string)($r['created_at'] ?? '-')) ?></td></tr><?php endforeach; ?>
</table><?php endif; ?>
<div style="margin-top:8px;color:#6E7681;font-size:11px">-- <?= (int)$total ?> rows in set | A11.2025.16178 Kevin Adijaya | kevin16178.local</div>
</div></div>
</div>
<div class="foot"><span>Apache/2.4 + PHP 8.3 + MariaDB 10.11 | Host-Only 192.168.61.0/24</span><span>UTS Sistem Operasi — srv-kevin16178</span></div>
</body></html>
