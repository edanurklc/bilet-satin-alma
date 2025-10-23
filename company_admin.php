<?php
// ======================================================
// 🔐 GÜVENLİ FİRMA PANELİ
// ======================================================

// 1️⃣ OTURUM GÜVENLİ BAŞLATMA
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', 1);
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
    ini_set('session.use_only_cookies', 1);
    session_start();
}

// 2️⃣ CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];
function verify_csrf($token) {
    return isset($token) && hash_equals($_SESSION['csrf_token'], $token);
}

// 3️⃣ VERİTABANI BAĞLANTISI
try {
    $db = new PDO("sqlite:" . __DIR__ . "/database/database.sqlite");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch (PDOException $e) {
    die("❌ Veritabanı bağlantı hatası.");
}

// 4️⃣ YETKİ KONTROLÜ
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'company') {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$msg = "";

// 5️⃣ Firma bilgisi
$stmt = $db->prepare("SELECT * FROM Bus_Company WHERE id=:id");
$stmt->execute([':id' => $user['company_id']]);
$company = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$company) die("❌ Firma bilgisi bulunamadı!");

// Firma prefix
$firm_prefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $company['name']));

// 6️⃣ 81 İl listesi
$cities = ["Adana","Adıyaman","Afyonkarahisar","Ağrı","Amasya","Ankara","Antalya","Artvin","Aydın","Balıkesir","Bilecik","Bingöl","Bitlis","Bolu","Burdur","Bursa","Çanakkale","Çankırı","Çorum","Denizli","Diyarbakır","Edirne","Elazığ","Erzincan","Erzurum","Eskişehir","Gaziantep","Giresun","Gümüşhane","Hakkari","Hatay","Isparta","Mersin","İstanbul","İzmir","Kars","Kastamonu","Kayseri","Kırklareli","Kırşehir","Kocaeli","Konya","Kütahya","Malatya","Manisa","Kahramanmaraş","Mardin","Muğla","Muş","Nevşehir","Niğde","Ordu","Rize","Sakarya","Samsun","Siirt","Sinop","Sivas","Tekirdağ","Tokat","Trabzon","Tunceli","Şanlıurfa","Uşak","Van","Yozgat","Zonguldak","Aksaray","Bayburt","Karaman","Kırıkkale","Batman","Şırnak","Bartın","Ardahan","Iğdır","Yalova","Karabük","Kilis","Osmaniye","Düzce"];

// 7️⃣ Girdi temizleme fonksiyonu
function clean($val) {
    return htmlspecialchars(trim($val), ENT_QUOTES, 'UTF-8');
}

// 8️⃣ POST işlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) die("⚠️ Güvenlik hatası: CSRF");

    // Sefer ekleme
    if (isset($_POST['add_trip'])) {
        $dep = clean($_POST['dep'] ?? '');
        $dest = clean($_POST['dest'] ?? '');
        $time = clean($_POST['time'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $capacity = (int)($_POST['capacity'] ?? 0);

        if ($dep && $dest && $time && $price > 0 && $capacity > 0) {
            $stmt = $db->prepare("INSERT INTO Trips (company_id, departure_city, destination_city, departure_time, arrival_time, price, capacity)
                                  VALUES (:cid,:dep,:dest,:time,:time,:price,:cap)");
            $stmt->execute([
                ':cid' => $user['company_id'],
                ':dep' => $dep,
                ':dest' => $dest,
                ':time' => $time,
                ':price' => $price,
                ':cap' => $capacity
            ]);
            $msg = "✅ Sefer eklendi!";
        } else $msg = "⚠️ Tüm alanları doldurun!";
    }

    // Sefer güncelleme
    if (isset($_POST['update_trip'])) {
        $id = (int)$_POST['trip_id'];
        $dep = clean($_POST['dep']);
        $dest = clean($_POST['dest']);
        $time = clean($_POST['time']);
        $price = (float)$_POST['price'];
        $capacity = (int)$_POST['capacity'];

        $stmt = $db->prepare("UPDATE Trips SET departure_city=:dep, destination_city=:dest, departure_time=:time, arrival_time=:time, price=:price, capacity=:cap
                              WHERE id=:id AND company_id=:cid");
        $stmt->execute([
            ':dep' => $dep,
            ':dest' => $dest,
            ':time' => $time,
            ':price' => $price,
            ':cap' => $capacity,
            ':id' => $id,
            ':cid' => $user['company_id']
        ]);
        $msg = "🔄 Sefer güncellendi!";
    }

    // Sefer silme
    if (isset($_POST['delete_trip'])) {
        $id = (int)$_POST['delete_trip'];
        $db->prepare("DELETE FROM Trips WHERE id=:id AND company_id=:cid")->execute([':id'=>$id, ':cid'=>$user['company_id']]);
        $msg = "🗑️ Sefer silindi!";
    }

    // Kupon ekleme
    if (isset($_POST['add_coupon'])) {
        $code = strtoupper(clean($_POST['code']));
        $discount = (int)($_POST['discount'] ?? 0);
        $limit = (int)($_POST['limit'] ?? 0);
        $exp = clean($_POST['expiry'] ?? '');

        if ($code && $discount > 0 && $limit > 0 && $exp) {
            $final_code = $firm_prefix."-".$code;
            $stmt = $db->prepare("INSERT INTO Coupons (code, discount, usage_limit, expire_date)
                                  VALUES (:code,:dis,:lim,:exp)");
            $stmt->execute([
                ':code'=>$final_code,
                ':dis'=>$discount,
                ':lim'=>$limit,
                ':exp'=>$exp
            ]);
            $msg = "✅ Kupon eklendi!";
        } else $msg = "⚠️ Kupon bilgileri eksik!";
    }

    // Kupon güncelleme
    if (isset($_POST['update_coupon'])) {
        $id = (int)$_POST['coupon_id'];
        $discount = (int)$_POST['discount'];
        $limit = (int)$_POST['limit'];
        $exp = clean($_POST['expiry']);

        $stmt = $db->prepare("UPDATE Coupons SET discount=:dis, usage_limit=:lim, expire_date=:exp WHERE id=:id");
        $stmt->execute([':dis'=>$discount, ':lim'=>$limit, ':exp'=>$exp, ':id'=>$id]);
        $msg = "🔄 Kupon güncellendi!";
    }

    // Kupon silme
    if (isset($_POST['delete_coupon'])) {
        $id = (int)$_POST['delete_coupon'];
        $db->prepare("DELETE FROM Coupons WHERE id=:id")->execute([':id'=>$id]);
        $msg = "🗑️ Kupon silindi!";
    }

    // Logout
    if (isset($_POST['logout'])) {
        session_unset();
        session_destroy();
        header("Location: index.php");
        exit;
    }
}

// 9️⃣ Verileri çek
$trips = $db->prepare("SELECT * FROM Trips WHERE company_id=:cid ORDER BY departure_time DESC");
$trips->execute([':cid'=>$user['company_id']]);
$trips = $trips->fetchAll(PDO::FETCH_ASSOC);

$all_coupons = $db->query("SELECT * FROM Coupons ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$coupons = array_filter($all_coupons, fn($c) => str_starts_with($c['code'], $firm_prefix."-"));
?>

<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Firma Paneli</title>
<style>
body {font-family: Arial, sans-serif;background:white;color:#333;margin:0;padding:0;}
header {background:purple;color:white;padding:15px;text-align:center;position:relative;}
.logout-btn {position:absolute;right:20px;top:15px;background:#fff;color:purple;border:none;padding:8px 12px;border-radius:8px;cursor:pointer;font-weight:bold;}
.logout-btn:hover {background:#1a1a4b;color:white;}
h2 {margin:0;}
.container {width:90%;margin:20px auto;background:#fff;border-radius:12px;padding:20px;box-shadow:0 0 10px #ccc;}
h3 {color:purple;}
.form-box {background:#f3e6ff;border-radius:10px;padding:15px;margin-bottom:20px;}
input,select,button {padding:6px;margin:3px;border-radius:6px;border:1px solid #ccc;}
button {background:purple;color:white;cursor:pointer;transition:0.3s;}
button:hover {background:#1a1a4b;}
table {width:100%;border-collapse:collapse;margin-top:10px;}
th,td {border:1px solid #ccc;padding:8px;text-align:center;}
th {background:#f3e6ff;}
.msg {text-align:center;font-weight:bold;color:green;margin-bottom:15px;}
.welcome {text-align:center;font-weight:bold;margin-bottom:15px;color:purple;}
</style>
</head>
<body>
<header>
<h2>BİLETLEN Firma Paneli</h2>
<form method="POST" style="display:inline;">
  <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
  <button class="logout-btn" name="logout">Çıkış Yap</button>
</form>
</header>

<div class="container">
<div class="welcome">👋 Hoş geldin, <?= clean($user['full_name']) ?>!</div>
<?php if($msg): ?><div class="msg"><?= clean($msg) ?></div><?php endif; ?>

<h3>🚌 Sefer Yönetimi</h3>
<div class="form-box">
<form method="POST">
<input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
<select name="dep"><option value="">Kalkış Şehri</option><?php foreach($cities as $c): ?><option><?= clean($c) ?></option><?php endforeach; ?></select>
<select name="dest"><option value="">Varış Şehri</option><?php foreach($cities as $c): ?><option><?= clean($c) ?></option><?php endforeach; ?></select>
<input type="datetime-local" name="time">
<input type="number" name="price" placeholder="Fiyat">
<input type="number" name="capacity" placeholder="Koltuk Sayısı">
<button name="add_trip">Ekle</button>
</form>
</div>

<table>
<tr><th>ID</th><th>Kalkış</th><th>Varış</th><th>Tarih</th><th>Fiyat</th><th>Koltuk</th><th>İşlem</th></tr>
<?php foreach($trips as $t): ?>
<tr>
<td><?= $t['id'] ?></td>
<td><?= clean($t['departure_city']) ?></td>
<td><?= clean($t['destination_city']) ?></td>
<td><?= clean($t['departure_time']) ?></td>
<td><?= clean($t['price']) ?></td>
<td><?= clean($t['capacity']) ?></td>
<td>
<form method="POST" style="display:inline;">
<input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
<input type="hidden" name="trip_id" value="<?= $t['id'] ?>">
<select name="dep"><option><?= clean($t['departure_city']) ?></option><?php foreach($cities as $c): ?><option><?= clean($c) ?></option><?php endforeach; ?></select>
<select name="dest"><option><?= clean($t['destination_city']) ?></option><?php foreach($cities as $c): ?><option><?= clean($c) ?></option><?php endforeach; ?></select>
<input type="datetime-local" name="time" value="<?= clean($t['departure_time']) ?>">
<input type="number" name="price" value="<?= clean($t['price']) ?>">
<input type="number" name="capacity" value="<?= clean($t['capacity']) ?>">
<button name="update_trip">Kaydet</button>
</form>
<form method="POST" style="display:inline;">
<input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
<button name="delete_trip" value="<?= $t['id'] ?>">Sil</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

<h3>Kupon Yönetimi</h3>
<div class="form-box">
<form method="POST">
<input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
<input type="text" name="code" placeholder="Kupon Kodu">
<input type="number" name="discount" placeholder="İndirim (%)">
<input type="number" name="limit" placeholder="Limit">
<input type="date" name="expiry">
<button name="add_coupon">Ekle</button>
</form>
</div>

<table>
<tr><th>Kod</th><th>İndirim</th><th>Limit</th><th>Son Tarih</th><th>İşlem</th></tr>
<?php foreach($coupons as $c): ?>
<tr>
<form method="POST">
<td><?= clean($c['code']) ?></td>
<td><input type="number" name="discount" value="<?= clean($c['discount']) ?>" size="3"></td>
<td><input type="number" name="limit" value="<?= clean($c['usage_limit']) ?>" size="3"></td>
<td><input type="date" name="expiry" value="<?= clean($c['expire_date']) ?>"></td>
<td>
<input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
<input type="hidden" name="coupon_id" value="<?= $c['id'] ?>">
<button name="update_coupon">Kaydet</button>
<button name="delete_coupon" value="<?= $c['id'] ?>">Sil</button>
</td>
</form>
</tr>
<?php endforeach; ?>
</table>
</div>
</body>
</html>
