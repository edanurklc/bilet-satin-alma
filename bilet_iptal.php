<?php
session_start();
date_default_timezone_set('Europe/Istanbul'); // 🇹🇷 Türkiye saati ayarı

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

try {
    $db = new PDO("sqlite:" . __DIR__ . "/database/database.sqlite");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Veritabanı bağlantı hatası: " . $e->getMessage());
}

$user_id = $_SESSION['user']['id'];
$ticket_id = $_POST['ticket_id'] ?? null; // ✅ POST olarak al

if (!$ticket_id) {
    die("❌ Bilet ID belirtilmedi!");
}

// 🧾 Bilet bilgisi
$stmt = $db->prepare("
    SELECT t.*, tr.departure_time 
    FROM Tickets t
    JOIN Trips tr ON t.trip_id = tr.id
    WHERE t.id = ? AND t.user_id = ?
");
$stmt->execute([$ticket_id, $user_id]);
$bilet = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$bilet) {
    die("❌ Geçersiz bilet!");
}

// 🕐 Kalkış zamanı
$departure_time_str = str_replace('T', ' ', $bilet['departure_time']);
$kalkis_zamani = strtotime($departure_time_str);
$suan = time();

// ⏰ Kalkışa 1 saatten az kalmışsa iptal edilemez
if ($kalkis_zamani - $suan < 3600) {
    die("<div style='
        font-size:20px;
        color:red;
        font-family:sans-serif;
        text-align:center;
        margin-top:40px;
    '>
        ❌ Kalkış saatine 1 saatten az kaldığı için bilet iptal edilemez!<br>
        <small>Kalkış: " . date('Y-m-d H:i', $kalkis_zamani) . "</small>
        <br><a href='biletlerim.php' style='color:#1a237e;'>← Geri dön</a>
    </div>");
}

// 💰 İptal işlemi
$db->beginTransaction();

try {
    $update = $db->prepare("UPDATE Tickets SET status = 'canceled' WHERE id = ?");
    $update->execute([$ticket_id]);

    $refund = $db->prepare("UPDATE User SET balance = balance + ? WHERE id = ?");
    $refund->execute([$bilet['total_price'], $user_id]);

    $db->commit();

    echo "<div style='
        font-size: 26px;
        color: #2e8b57;
        text-align: center;
        font-family: Arial, sans-serif;
        margin-top: 80px;
    '>
        ✅ Bilet başarıyla iptal edildi. Ücret iade edildi.<br><br>
        <a href='biletlerim.php' style='
            font-size: 22px;
            color: #1a237e;
            text-decoration: none;
            font-weight: bold;
        '>← Biletlerime Dön</a>
    </div>";

} catch (Exception $e) {
    $db->rollBack();
    die("<div style='font-size:20px; color:red; text-align:center; margin-top:40px;'>
        ❌ İptal işlemi başarısız: " . htmlspecialchars($e->getMessage()) . "
    </div>");
}
?>
