<?php
require_once(__DIR__ . '/vendor/autoload.php'); // Dompdf yolu
use Dompdf\Dompdf;
use Dompdf\Options;

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ✅ Veritabanı bağlantısı
$db_path = __DIR__ . '/database/database.sqlite';
if (!file_exists($db_path)) die("❌ Veritabanı bulunamadı: $db_path");

try {
    $db = new PDO("sqlite:$db_path");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Veritabanı hatası: " . $e->getMessage());
}

// ✅ Bilet ID kontrolü
if (!isset($_GET['ticket_id']) || empty($_GET['ticket_id'])) {
    die("❌ Bilet ID eksik!");
}
$ticket_id = (int)$_GET['ticket_id'];

// 🎟 Bilet bilgilerini çek
$stmt = $db->prepare("
    SELECT 
        t.id AS ticket_id, 
        t.total_price, 
        t.created_at,
        tr.departure_city AS kalkis,
        tr.destination_city AS varis,
        tr.departure_time AS kalkis_saati,
        bs.seat_number, 
        u.full_name
    FROM Tickets t
    JOIN Trips tr ON t.trip_id = tr.id
    JOIN Booked_Seats bs ON bs.ticket_id = t.id
    JOIN User u ON t.user_id = u.id
    WHERE t.id = :ticket_id
");
$stmt->execute([':ticket_id' => $ticket_id]);
$ticket = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$ticket) die("❌ Bilet bulunamadı!");

// 🧾 HTML içeriği
$html = "
<!DOCTYPE html>
<html lang='tr'>
<head>
<meta charset='UTF-8'>
<style>
    body {
        font-family: DejaVu Sans, sans-serif;
        color: #4B0082;
        font-size: 14px;
        padding: 30px;
        line-height: 1.6;
    }
    h1 {
        text-align: center;
        color: white;
        background-color: #4B0082;
        padding: 10px;
        border-radius: 10px;
    }
    .ticket-box {
        border: 2px solid #4B0082;
        border-radius: 12px;
        padding: 20px;
        margin-top: 20px;
        background-color: #f8f3ff;
    }
    p strong {
        width: 160px;
        display: inline-block;
    }
    footer {
        text-align: center;
        margin-top: 25px;
        font-weight: bold;
        color: #4B0082;
    }
</style>
</head>
<body>
    <h1>🚌 Bilet Bilgileri</h1>
    <div class='ticket-box'>
        <p><strong>Yolcu:</strong> {$ticket['full_name']}</p>
        <p><strong>Kalkış:</strong> {$ticket['kalkis']}</p>
        <p><strong>Varış:</strong> {$ticket['varis']}</p>
        <p><strong>Koltuk No:</strong> {$ticket['seat_number']}</p>
        <p><strong>Ücret:</strong> {$ticket['total_price']} ₺</p>
        <p><strong>Kalkış Saati:</strong> {$ticket['kalkis_saati']}</p>
        <p><strong>Satın Alım Tarihi:</strong> {$ticket['created_at']}</p>
    </div>
    <footer>
        Teşekkür ederiz! İyi yolculuklar 🚍
    </footer>
</body>
</html>
";

// 🖨 PDF oluşturma (Türkçe karakter desteği)
$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// 🎯 PDF çıktısı (indir)
$dompdf->stream("bilet_{$ticket_id}.pdf", ["Attachment" => true]);
exit;
?>
