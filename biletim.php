<?php
// ======================================================
// 🎟️ Biletlerim - Güvenli ve PDF Uyumlu Sürüm
// ======================================================

// 1️⃣ Session güvenliği
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', 1);
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
    ini_set('session.use_only_cookies', 1);
    session_start();
}

// 2️⃣ Veritabanı bağlantısı
try {
    $db = new PDO("sqlite:" . __DIR__ . "/database/database.sqlite");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch (PDOException $e) {
    die("❌ Veritabanı bağlantı hatası.");
}

// 3️⃣ Kullanıcı doğrulama
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}
$user = $_SESSION['user'];

// 4️⃣ CSRF token oluştur
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// 5️⃣ Kullanıcının biletlerini güvenli şekilde çek
$stmt = $db->prepare("
    SELECT 
        t.id,
        tr.departure_city AS kalkis,
        tr.destination_city AS varis,
        tr.departure_time AS kalkis_saati,
        tr.arrival_time AS varis_saati,
        t.total_price AS fiyat,
        t.status AS durum
    FROM Tickets t
    JOIN Trips tr ON t.trip_id = tr.id
    WHERE t.user_id = :uid
");
$stmt->execute([':uid' => $user['id']]);
$biletler = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 6️⃣ Durum çevirici
function durumCevir($status) {
    switch (strtolower($status)) {
        case 'active': return 'Aktif';
        case 'canceled':
        case 'cancelled': return 'İptal Edildi';
        case 'pending': return 'Beklemede';
        default: return ucfirst($status);
    }
}

// 7️⃣ Güvenli işlem formu (İptal için)
function actionForm($action, $ticket_id, $label) {
    $token = $_SESSION['csrf_token'];
    return '<form method="POST" style="display:inline;">
        <input type="hidden" name="csrf_token" value="'.htmlspecialchars($token).'">
        <input type="hidden" name="ticket_id" value="'.intval($ticket_id).'">
        <button type="submit" formaction="'.htmlspecialchars($action).'" style="background:none;border:none;color:purple;cursor:pointer;text-decoration:underline;">'.htmlspecialchars($label).'</button>
    </form>';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Biletlerim</title>
<style>
body {
    background:#fff;
    font-family:'Segoe UI',sans-serif;
    color:purple;
    margin:40px;
}
.flash {
    background:#e6d6ff;
    border:2px solid purple;
    color:purple;
    padding:15px 20px;
    margin-bottom:20px;
    font-size:22px;
    font-weight:bold;
    border-radius:10px;
    text-align:center;
}
table {
    width:100%;
    border-collapse:collapse;
    margin-top:20px;
}
th, td {
    border:1px solid purple;
    padding:10px;
    text-align:center;
}
th {
    background:purple;
    color:#fff;
}
tr:nth-child(even){
    background:#f2e5ff;
}
button {
    font-weight:600;
    color:purple;
    background:none;
    border:none;
    cursor:pointer;
}
button:hover {
    color:#000080;
    text-decoration:underline;
}
a {
    color:purple;
    font-weight:bold;
    text-decoration:none;
}
a:hover {
    color:#000080;
    text-decoration:underline;
}
</style>
</head>
<body>

<h2>🎟️ Biletlerim</h2>

<?php if(isset($_SESSION['flash_message'])): ?>
    <div class="flash"><?= htmlspecialchars($_SESSION['flash_message']) ?></div>
    <?php unset($_SESSION['flash_message']); ?>
<?php endif; ?>

<table>
<tr>
    <th>Kalkış</th>
    <th>Varış</th>
    <th>Kalkış Saati</th>
    <th>Varış Saati</th>
    <th>Fiyat</th>
    <th>Durum</th>
    <th>İşlem</th>
</tr>

<?php if(empty($biletler)): ?>
<tr><td colspan="7">Henüz biletiniz yok.</td></tr>
<?php else: ?>
<?php foreach($biletler as $b): ?>
<tr>
    <td><?= htmlspecialchars($b['kalkis']) ?></td>
    <td><?= htmlspecialchars($b['varis']) ?></td>
    <td><?= htmlspecialchars($b['kalkis_saati']) ?></td>
    <td><?= htmlspecialchars($b['varis_saati']) ?></td>
    <td><?= htmlspecialchars($b['fiyat']) ?> ₺</td>
    <td><?= htmlspecialchars(durumCevir($b['durum'])) ?></td>
    <td>
        <?php if(strtolower($b['durum'])==='active'): ?>
            <a href="bilet_pdf.php?ticket_id=<?= urlencode($b['id']) ?>">📄 PDF</a> |
            <?= actionForm('bilet_iptal.php', $b['id'], '❌ İptal') ?>
        <?php else: ?>
            <span style="color:gray;font-weight:bold;">—</span>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</table>

</body>
</html>
