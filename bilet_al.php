<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
$db_path = __DIR__ . '/database/database.sqlite';


if (!file_exists($db_path)) die("<div style='color:red; font-size:26px; text-align:center; margin-top:60px;'>❌ Veritabanı bulunamadı: $db_path</div>");

try {
    $db = new PDO("sqlite:$db_path");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("<div style='color:red; font-size:26px; text-align:center; margin-top:60px;'>❌ Veritabanı bağlantı hatası: " . htmlspecialchars($e->getMessage()) . "</div>");
}

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$user_id = (int)$user['id'];

$trip_id = isset($_POST['trip_id']) ? (int)$_POST['trip_id'] : null;
$seat_number = isset($_POST['seat_number']) ? (int)$_POST['seat_number'] : null;
$coupon_code = trim($_POST['coupon_code'] ?? '');

function hata($mesaj) {
    die("<div style='color:red; font-size:26px; font-weight:bold; text-align:center; margin-top:60px;'>$mesaj</div>");
}

if (!$trip_id || !$seat_number) hata("❌ Sefer ve koltuk seçmelisiniz!");

// 🎯 Sefer bilgisi
$stmt = $db->prepare("SELECT * FROM Trips WHERE id = :id");
$stmt->execute([':id' => $trip_id]);
$trip = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$trip) hata("❌ Geçersiz sefer!");

$price = (float)$trip['price'];

// 💸 Kupon kontrolü
$discount_percent = 0;
$coupon_id = null;

if ($coupon_code !== '') {
    $coupon_stmt = $db->prepare("
        SELECT id, discount, usage_limit, expire_date 
        FROM Coupons 
        WHERE code = :code
    ");
    $coupon_stmt->execute([':code' => $coupon_code]);
    $coupon = $coupon_stmt->fetch(PDO::FETCH_ASSOC);

    if ($coupon) {
        $coupon_id = (int)$coupon['id'];

        // ⛔ Aynı kuponu daha önce kullanmış mı?
        $check_user_coupon = $db->prepare("
            SELECT 1 FROM User_Coupons 
            WHERE user_id = :uid AND coupon_id = :cid LIMIT 1
        ");
        $check_user_coupon->execute([':uid' => $user_id, ':cid' => $coupon_id]);
        if ($check_user_coupon->fetch()) {
            hata("❌ Bu kuponu daha önce kullandınız!");
        }

        // Süre kontrolü
        if (!empty($coupon['expire_date']) && strtotime($coupon['expire_date']) < time()) {
            hata("❌ Bu kuponun süresi dolmuş!");
        }

        // Kullanım hakkı kontrolü
        if (!empty($coupon['usage_limit']) && $coupon['usage_limit'] <= 0) {
            hata("❌ Bu kuponun kullanım hakkı bitmiş!");
        }

        // İndirim uygula
        $discount_percent = (int)$coupon['discount'];
        $discount_amount = $price * ($discount_percent / 100);
        $price = round($price - $discount_amount, 2);

        // Kullanım hakkını 1 azalt
        $update_usage = $db->prepare("UPDATE Coupons SET usage_limit = usage_limit - 1 WHERE id = :cid");
        $update_usage->execute([':cid' => $coupon_id]);

    } else {
        hata("❌ Geçersiz kupon kodu!");
    }
}

// 🪑 Koltuk kontrolü
$check = $db->prepare("
    SELECT bs.id 
    FROM Booked_Seats bs
    JOIN Tickets t ON t.id = bs.ticket_id
    WHERE t.trip_id = :trip_id AND bs.seat_number = :seat_number AND t.status = 'active'
");
$check->execute([':trip_id' => $trip_id, ':seat_number' => $seat_number]);
if ($check->fetch()) hata("❌ Bu koltuk zaten alınmış!");

// 💰 Kullanıcı bakiyesi
$stmt = $db->prepare("SELECT balance FROM User WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $user_id]);
$user_balance = (float)$stmt->fetchColumn();

if ($user_balance < $price) hata("❌ Yetersiz bakiye! (Bakiye: $user_balance ₺, Ücret: $price ₺)");

$db->beginTransaction();
try {
    // 🎫 Bilet ekle
    $insert_ticket = $db->prepare("
        INSERT INTO Tickets (trip_id, user_id, status, total_price, created_at)
        VALUES (:trip_id, :user_id, 'active', :price, datetime('now'))
    ");
    $insert_ticket->execute([
        ':trip_id' => $trip_id,
        ':user_id' => $user_id,
        ':price' => $price
    ]);
    $ticket_id = $db->lastInsertId();

    // 💺 Koltuk kaydet
    $insert_seat = $db->prepare("
        INSERT INTO Booked_Seats (ticket_id, seat_number, created_at)
        VALUES (:ticket_id, :seat_number, datetime('now'))
    ");
    $insert_seat->execute([
        ':ticket_id' => $ticket_id,
        ':seat_number' => $seat_number
    ]);

    // 💳 Bakiye güncelle
    $update_balance = $db->prepare("UPDATE User SET balance = balance - :price WHERE id = :id");
    $update_balance->execute([':price' => $price, ':id' => $user_id]);

    // 🎟 Kupon kaydı (sadece geçerli kupon varsa)
    if ($coupon_id) {
        $insert_coupon_use = $db->prepare("
            INSERT INTO User_Coupons (coupon_id, user_id, created_at)
            VALUES (:coupon_id, :user_id, datetime('now'))
        ");
        $insert_coupon_use->execute([
            ':coupon_id' => $coupon_id,
            ':user_id' => $user_id
        ]);
    }

    $db->commit();

    $_SESSION['flash_message'] = "✅ Bilet başarıyla alındı! Koltuk No: $seat_number, Ücret: $price ₺" .
        ($discount_percent > 0 ? " (Kupon indirimi: %$discount_percent)" : "");

    header("Location: biletim.php");
    exit;

} catch (Exception $e) {
    $db->rollBack();
    hata("❌ Bilet alma işlemi başarısız: " . htmlspecialchars($e->getMessage()));
}
?>