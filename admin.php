<?php
session_start();

// 🔒 Admin kontrol
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

try {
    $db = new PDO("sqlite:" . __DIR__ . "/database/database.sqlite");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec("PRAGMA foreign_keys = ON;");
} catch (PDOException $e) {
    die("❌ Veritabanı bağlantı hatası: " . $e->getMessage());
}

$msg = "";

// ======================================================
// 🏢 FİRMA CRUD
// ======================================================
if (isset($_POST['add_company'])) {
    $name = trim($_POST['company_name']);
    $logoPath = null;

    if (!empty($_FILES['company_logo']['name'])) {
        $ext = pathinfo($_FILES['company_logo']['name'], PATHINFO_EXTENSION);
        $logoName = uniqid('logo_') . '.' . $ext;
        $uploadDir = __DIR__ . '/uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $uploadFile = $uploadDir . $logoName;
        if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $uploadFile)) {
            $logoPath = 'uploads/' . $logoName;
        }
    }

    if ($name) {
        $stmt = $db->prepare("INSERT INTO Bus_Company (name, logo_path) VALUES (:name, :logo)");
        $stmt->execute([':name' => $name, ':logo' => $logoPath]);
        $msg = "✅ Firma eklendi!";
    } else {
        $msg = "⚠ Firma adı boş olamaz.";
    }
}

if (isset($_POST['edit_company'])) {
    $id = (int)$_POST['edit_company'];
    $name = trim($_POST['edit_company_name']);
    $logoPath = null;

    if (!empty($_FILES['edit_company_logo']['name'])) {
        $ext = pathinfo($_FILES['edit_company_logo']['name'], PATHINFO_EXTENSION);
        $logoName = uniqid('logo_') . '.' . $ext;
        $uploadDir = __DIR__ . '/uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $uploadFile = $uploadDir . $logoName;
        if (move_uploaded_file($_FILES['edit_company_logo']['tmp_name'], $uploadFile)) {
            $logoPath = 'uploads/' . $logoName;
        }
    }

    if ($name) {
        if ($logoPath) {
            $stmt = $db->prepare("UPDATE Bus_Company SET name = :name, logo_path = :logo WHERE rowid = :id");
            $stmt->execute([':name' => $name, ':logo' => $logoPath, ':id' => $id]);
        } else {
            $stmt = $db->prepare("UPDATE Bus_Company SET name = :name WHERE rowid = :id");
            $stmt->execute([':name' => $name, ':id' => $id]);
        }
        $msg = "✅ Firma güncellendi!";
    } else {
        $msg = "⚠ Firma adı boş olamaz!";
    }
}

if (isset($_POST['delete_company'])) {
    $id = (int)$_POST['delete_company'];

    // 💡 Önce bu firmaya bağlı kullanıcıların bağlantısını kaldır
    $stmt = $db->prepare("UPDATE User SET company_id = NULL, role = 'user' WHERE company_id = :cid");
    $stmt->execute([':cid' => $id]);

    // 💡 Ardından firmayı sil
    $stmt = $db->prepare("DELETE FROM Bus_Company WHERE rowid = :id");
    $stmt->execute([':id' => $id]);

    $msg = "🗑 Firma ve bağlı kullanıcı ilişkileri kaldırıldı!";
}

// ======================================================
// 👤 FİRMA ADMİN CRUD
// ======================================================
if (isset($_POST['assign_admin'])) {
    $user_id = (int)$_POST['user_id'];
    $company_id = (int)$_POST['company_id'];
    $stmt = $db->prepare("SELECT * FROM User WHERE rowid = :id AND role != 'admin'");
    $stmt->execute([':id' => $user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $stmt_update = $db->prepare("UPDATE User SET role = 'company', company_id = :cid WHERE rowid = :uid");
        $stmt_update->execute([':cid' => $company_id, ':uid' => $user_id]);
        $msg = "✅ {$user['full_name']} firmaya admin olarak atandı!";
    } else {
        $msg = "⚠ Kullanıcı bulunamadı veya zaten admin!";
    }
}

if (isset($_POST['delete_company_admin'])) {
    $id = (int)$_POST['delete_company_admin'];
    $stmt = $db->prepare("UPDATE User SET role = 'user', company_id = NULL WHERE rowid = :id");
    $stmt->execute([':id' => $id]);
    $msg = "👤 Firma adminliği kaldırıldı!";
}

// ======================================================
// 🎟 KUPON CRUD
// ======================================================
if (isset($_POST['add_coupon'])) {
    $code = trim($_POST['coupon_code']);
    $discount = (float)$_POST['coupon_discount'];
    $limit = (int)$_POST['coupon_limit'];
    $expire = $_POST['coupon_expiry'];

    if ($code && $discount && $limit && $expire) {
        $stmt = $db->prepare("INSERT INTO Coupons (code, discount, usage_limit, expire_date) 
                              VALUES (:code, :dis, :lim, :exp)");
        $stmt->execute([
            ':code' => $code,
            ':dis' => $discount,
            ':lim' => $limit,
            ':exp' => $expire
        ]);
        $msg = "🎟 Kupon eklendi!";
    } else { 
        $msg = "⚠ Tüm alanları doldurun."; 
    }
}

if (isset($_POST['delete_coupon'])) {
    $id = (int)$_POST['delete_coupon'];
    $stmt = $db->prepare("DELETE FROM Coupons WHERE rowid = :id");
    $stmt->execute([':id' => $id]);
    $msg = "🗑 Kupon silindi!";
}

// ======================================================
// 📋 Verileri çek
// ======================================================
$companies = $db->query("SELECT rowid AS display_id, * FROM Bus_Company ORDER BY rowid DESC")->fetchAll(PDO::FETCH_ASSOC);
$company_admins = $db->query("SELECT u.rowid AS display_id, u.*, c.name AS company_name 
                              FROM User u 
                              LEFT JOIN Bus_Company c ON u.company_id = c.rowid 
                              WHERE u.role = 'company'
                              ORDER BY u.rowid DESC")->fetchAll(PDO::FETCH_ASSOC);
$coupons = $db->query("SELECT rowid AS display_id, * FROM Coupons ORDER BY rowid DESC")->fetchAll(PDO::FETCH_ASSOC);
$users = $db->query("SELECT rowid AS id, full_name, email, role 
                     FROM User 
                     WHERE role IN ('user', 'company')
                     ORDER BY rowid DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Admin Paneli</title>
<style>
body {font-family: Arial, sans-serif; background:white; margin:0; padding:0; color:#333;}
header {background:purple; color:white; padding:15px; text-align:center; position:relative;}
header h2 {margin:0;}
.logout-btn {position:absolute; right:20px; top:15px; background:#fff; color:purple; border:none; padding:8px 12px; border-radius:8px; cursor:pointer; font-weight:bold;}
.logout-btn:hover {background:#1a1a4b; color:white;}
.container {width:90%; margin:20px auto; background:#fff; border-radius:12px; padding:20px; box-shadow:0 0 10px #ccc;}
h1, h3 {color:purple; margin-top:20px;}
.form-box {background:#f3e6ff; padding:15px; border-radius:10px; margin-bottom:20px;}
input, select, button {padding:7px; margin:3px; border-radius:6px; border:1px solid #ccc;}
button {background:purple; color:white; cursor:pointer; transition:0.3s;}
button:hover {background:#1a1a4b;}
table {width:100%; border-collapse:collapse; margin-top:10px;}
th, td {border:1px solid #ccc; padding:8px; text-align:center;}
th {background:#f3e6ff;}
.msg {text-align:center; font-weight:bold; color:green; margin-bottom:15px;}
img.logo {width:50px; height:auto;}
</style>
</head>
<body>
<header>
<h2>BİLETLEN Admin Paneli</h2>
<form method="POST" action="logout.php"><button class="logout-btn">Çıkış Yap</button></form>
</header>

<div class="container">
<?php if($msg) echo "<div class='msg'>" . htmlspecialchars($msg) . "</div>"; ?>

<h1>Firma Ekle</h1>
<div class="form-box">
<form method="POST" enctype="multipart/form-data">
<input type="text" name="company_name" placeholder="Firma Adı" required>
<input type="file" name="company_logo" accept="image/*">
<button type="submit" name="add_company">Ekle</button>
</form>
</div>

<h1>Firmalar</h1>
<table>
<tr><th>ID</th><th>Logo</th><th>Ad</th><th>İşlemler</th></tr>
<?php foreach($companies as $c): ?>
<tr>
<td><?= (int)$c['display_id'] ?></td>
<td><?php if(!empty($c['logo_path'])): ?><img src="<?= htmlspecialchars($c['logo_path']) ?>" class="logo"><?php endif; ?></td>
<td><?= htmlspecialchars($c['name']) ?></td>
<td>
<form method="POST" style="display:inline;" enctype="multipart/form-data">
<input type="hidden" name="edit_company" value="<?= (int)$c['display_id'] ?>">
<input type="text" name="edit_company_name" value="<?= htmlspecialchars($c['name']) ?>" required>
<input type="file" name="edit_company_logo" accept="image/*">
<button type="submit">Güncelle</button>
</form>
<form method="POST" style="display:inline;" onsubmit="return confirm('Firma silinsin mi?');">
<input type="hidden" name="delete_company" value="<?= (int)$c['display_id'] ?>">
<button type="submit">Sil</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

<h1>Firma Admini Ata</h1>
<div class="form-box">
<form method="POST">
<select name="user_id" required>
<option value="">Kullanıcı Seç</option>
<?php foreach ($users as $u): ?>
<option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['full_name'].' ('.$u['email'].')') ?></option>
<?php endforeach; ?>
</select>
<select name="company_id" required>
<option value="">Firma Seç</option>
<?php foreach($companies as $c): ?>
<option value="<?= (int)$c['display_id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
<?php endforeach; ?>
</select>
<button type="submit" name="assign_admin">Ata</button>
</form>
</div>

<h1>Firma Adminleri</h1>
<table>
<tr><th>ID</th><th>Ad Soyad</th><th>Email</th><th>Firma</th><th>İşlemler</th></tr>
<?php foreach($company_admins as $a): ?>
<tr>
<td><?= (int)$a['display_id'] ?></td>
<td><?= htmlspecialchars($a['full_name']) ?></td>
<td><?= htmlspecialchars($a['email']) ?></td>
<td><?= htmlspecialchars($a['company_name']) ?></td>
<td>
<form method="POST" style="display:inline;" onsubmit="return confirm('Adminliği kaldırılsın mı?');">
<input type="hidden" name="delete_company_admin" value="<?= (int)$a['display_id'] ?>">
<button type="submit">Kaldır</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

<h1>Kupon Ekle</h1>
<div class="form-box">
<form method="POST">
<input type="text" name="coupon_code" placeholder="Kupon Kodu" required>
<input type="number" name="coupon_discount" placeholder="İndirim (%)" required>
<input type="number" name="coupon_limit" placeholder="Kullanım Limiti" required>
<input type="date" name="coupon_expiry" required>
<button type="submit" name="add_coupon">Ekle</button>
</form>
</div>

<h1>Kuponlar</h1>
<table>
<tr><th>ID</th><th>Kod</th><th>Oran</th><th>Limit</th><th>Son Kullanma</th><th>İşlemler</th></tr>
<?php foreach($coupons as $c): ?>
<tr>
<td><?= (int)$c['display_id'] ?></td>
<td><?= htmlspecialchars($c['code']) ?></td>
<td>%<?= (int)$c['discount'] ?></td>
<td><?= (int)$c['usage_limit'] ?></td>
<td><?= htmlspecialchars($c['expire_date']) ?></td>
<td>
<form method="POST" style="display:inline;" onsubmit="return confirm('Kupon silinsin mi?');">
<input type="hidden" name="delete_coupon" value="<?= (int)$c['display_id'] ?>">
<button type="submit">Sil</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

</div>
</body>
</html>
