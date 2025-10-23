<?php
// ================================================
// 🚀 BİLETLEN - Güvenli Bilet Satın Alma Sayfası
// ================================================

// 1️⃣ — Session güvenlik ayarları (önce gelir)
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
ini_set('session.use_strict_mode', 1);

// 2️⃣ — Session başlat
session_start();
session_regenerate_id(true);

// 3️⃣ — Rol kontrolü (Admin kullanıcı yanlış sayfadaysa yönlendirilir)
if (isset($_SESSION['user'])) {
    $role = $_SESSION['user']['role'] ?? '';
    if ($role === 'admin') {
        header("Location: admin.php");
        exit;
    }
}

// 4️⃣ — Veritabanı bağlantısı
$db_path = __DIR__ . '/database/database.sqlite';
if (!file_exists($db_path)) {
    die("❌ Veritabanı bulunamadı: $db_path");
}

try {
    $db = new SQLite3($db_path);
} catch (Exception $e) {
    die("Veritabanı bağlantı hatası: " . htmlspecialchars($e->getMessage()));
}

// 5️⃣ — Kullanıcı bakiyesi (eğer giriş yapılmışsa)
$balance = null;
if (isset($_SESSION['user'])) {
    $stmt = $db->prepare("SELECT * FROM User WHERE email = :email LIMIT 1");
    $stmt->bindValue(':email', $_SESSION['user']['email'], SQLITE3_TEXT);
    $result = $stmt->execute();
    $user_data = $result->fetchArray(SQLITE3_ASSOC);
    $balance = $user_data['balance'] ?? 0;
}

// 6️⃣ — Türkiye illeri listesi
$iller = ["Adana","Adıyaman","Afyonkarahisar","Ağrı","Amasya","Ankara","Antalya","Artvin","Aydın","Balıkesir","Bilecik","Bingöl","Bitlis","Bolu","Burdur","Bursa","Çanakkale","Çankırı","Çorum","Denizli","Diyarbakır","Edirne","Elazığ","Erzincan","Erzurum","Eskişehir","Gaziantep","Giresun","Gümüşhane","Hakkari","Hatay","Isparta","Mersin","İstanbul","İzmir","Kars","Kastamonu","Kayseri","Kırklareli","Kırşehir","Kocaeli","Konya","Kütahya","Malatya","Manisa","Kahramanmaraş","Mardin","Muğla","Muş","Nevşehir","Niğde","Ordu","Rize","Sakarya","Samsun","Siirt","Sinop","Sivas","Tekirdağ","Tokat","Trabzon","Tunceli","Şanlıurfa","Uşak","Van","Yozgat","Zonguldak","Aksaray","Bayburt","Karaman","Kırıkkale","Batman","Şırnak","Bartın","Ardahan","Iğdır","Yalova","Karabük","Kilis","Osmaniye","Düzce"];

// 7️⃣ — Sefer arama işlemi
$seferler = [];
if (isset($_GET['kalkis'], $_GET['varis'], $_GET['gidis_tarih'])) {
    $kalkis = trim($_GET['kalkis']);
    $varis = trim($_GET['varis']);
    $gidis_tarih = trim($_GET['gidis_tarih']);
    $donus_tarih = trim($_GET['donus_tarih'] ?? '');
    $yolculuk_tipi = $_GET['yolculuk_tipi'] ?? 'tek_yon';

    $stmt = $db->prepare("
        SELECT * FROM Trips 
        WHERE departure_city = :kalkis 
        AND destination_city = :varis 
        AND DATE(departure_time) = :tarih
    ");
    $stmt->bindValue(':kalkis', $kalkis, SQLITE3_TEXT);
    $stmt->bindValue(':varis', $varis, SQLITE3_TEXT);
    $stmt->bindValue(':tarih', $gidis_tarih, SQLITE3_TEXT);
    $result = $stmt->execute();
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) $seferler[] = $row;

    // Eğer gidiş-dönüş seçildiyse dönüş seferini de ekle
    if ($yolculuk_tipi === 'gidis_donus' && !empty($donus_tarih)) {
        $stmt2 = $db->prepare("
            SELECT * FROM Trips 
            WHERE departure_city = :varis 
            AND destination_city = :kalkis 
            AND DATE(departure_time) = :donus_tarih
        ");
        $stmt2->bindValue(':varis', $varis, SQLITE3_TEXT);
        $stmt2->bindValue(':kalkis', $kalkis, SQLITE3_TEXT);
        $stmt2->bindValue(':donus_tarih', $donus_tarih, SQLITE3_TEXT);
        $result2 = $stmt2->execute();
        while ($row = $result2->fetchArray(SQLITE3_ASSOC)) $seferler[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Bilet Satın Alma Platformu</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body { background-color: #f4f4f4; }
.navbar-custom { background-color: #783bcf !important; }
.btn-custom { background-color: #783bcf; color: #fff; border: none; transition: background 0.3s; }
.btn-custom:hover { background-color: #1a1a4b; }
.search-card { background: #fff; padding: 25px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.2); }
.balance-box { background: #fff; padding: 10px 15px; border-radius: 10px; box-shadow: 0 3px 8px rgba(0,0,0,0.1); margin-left: 15px; font-weight: bold; }
</style>
<script>
function toggleDonusTarihi() {
    const radio = document.querySelector('input[name="yolculuk_tipi"]:checked').value;
    const donusDiv = document.getElementById('donusTarihiDiv');
    donusDiv.style.display = radio === 'gidis_donus' ? 'block' : 'none';
}
</script>
</head>

<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
  <div class="container">
    <a class="navbar-brand fw-bold" href="index.php">🚌 BİLETLEN</a>
    <div class="d-flex align-items-center">
      <?php if (isset($_SESSION['user'])): ?>
        <span class="text-white me-3">HOŞGELDİN <b><?= htmlspecialchars($_SESSION['user']['full_name'] ?? '') ?></b></span>
        <div class="balance-box text-dark">💰 Bakiye: <?= number_format($balance, 2) ?> TL</div>
        <a href="biletim.php" class="btn btn-outline-light ms-3">Biletlerim</a>
        <a href="logout.php" class="btn btn-outline-light ms-3">Çıkış Yap</a>
      <?php else: ?>
        <a href="login.php" class="btn btn-outline-light me-2">Giriş Yap</a>
        <a href="register.php" class="btn btn-outline-light">Kayıt Ol</a>
      <?php endif; ?>
    </div>
  </div>
</nav>

<div class="container mt-5">
    <div class="search-card mx-auto" style="max-width: 900px;">
        <h4 class="text-center mb-4" style="color:#000;">🚌 Sefer Ara</h4>

        <!-- 🔍 Sefer Arama -->
        <form method="GET">
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <select name="kalkis" class="form-select" required>
                        <option value="">Kalkış Noktası</option>
                        <?php foreach ($iller as $il): ?>
                            <option value="<?= $il ?>" <?= ($_GET['kalkis'] ?? '') == $il ? 'selected' : '' ?>><?= $il ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <select name="varis" class="form-select" required>
                        <option value="">Varış Noktası</option>
                        <?php foreach ($iller as $il): ?>
                            <option value="<?= $il ?>" <?= ($_GET['varis'] ?? '') == $il ? 'selected' : '' ?>><?= $il ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row g-3 align-items-center">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Gidiş Tarihi</label>
                    <input type="date" name="gidis_tarih" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3" id="donusTarihiDiv" style="display:none;">
                    <label class="form-label fw-semibold">Dönüş Tarihi</label>
                    <input type="date" name="donus_tarih" id="donus_tarih" class="form-control" value="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                </div>
                <div class="col-md-4 text-center">
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="yolculuk_tipi" value="tek_yon" id="tekYon" checked onchange="toggleDonusTarihi()">
                        <label class="form-check-label" for="tekYon">Tek Yön</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="yolculuk_tipi" value="gidis_donus" id="gidisDonus" onchange="toggleDonusTarihi()">
                        <label class="form-check-label" for="gidisDonus">Gidiş – Dönüş</label>
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-custom w-100 fw-semibold">Sefer Ara</button>
                </div>
            </div>
        </form>
    </div>

    <!-- 🚍 Sefer Sonuçları -->
    <div class="mt-5">
        <?php if (!empty($seferler)): ?>
            <h5 class="mb-3">Bulunan Seferler:</h5>
            <table class="table table-bordered table-striped align-middle text-center">
                <thead style="background-color:#783bcf; color:white;">
                    <tr>
                        <th>Firma</th><th>Kalkış</th><th>Varış</th><th>Tarih</th><th>Saat</th><th>Fiyat</th><th>Koltuk</th><th>Kupon</th><th>İşlem</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($seferler as $sefer): ?>
                        <tr>
                            <td><?= htmlspecialchars($sefer['company_id']) ?></td>
                            <td><?= htmlspecialchars($sefer['departure_city']) ?></td>
                            <td><?= htmlspecialchars($sefer['destination_city']) ?></td>
                            <td><?= substr($sefer['departure_time'], 0, 10) ?></td>
                            <td><?= substr($sefer['departure_time'], 11, 5) ?></td>
                            <td><?= htmlspecialchars($sefer['price']) ?> ₺</td>
                            <td><?= htmlspecialchars($sefer['capacity']) ?></td>
                            <td>
                                <form action="bilet_al.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="trip_id" value="<?= $sefer['id'] ?>">
                                    <select name="seat_number" required class="form-select form-select-sm" style="width:auto; display:inline;">
                                        <option value="">Koltuk No Seç</option>
                                        <?php for ($i = 1; $i <= $sefer['capacity']; $i++): ?>
                                            <option value="<?= $i ?>"><?= $i ?></option>
                                        <?php endfor; ?>
                                    </select>
                                    <input type="text" name="coupon_code" placeholder="Kupon Kodu" class="form-control form-control-sm mt-2" style="width:auto; display:inline-block;">
                                    <button type="submit" class="btn btn-success btn-sm mt-2">Satın Al</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php elseif (isset($_GET['kalkis'])): ?>
            <div class="alert alert-warning text-center">Seçilen kriterlere uygun sefer bulunamadı.</div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
