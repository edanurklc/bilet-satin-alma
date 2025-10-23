<?php
// Veritabanı bağlantısı
try {
    $db = new PDO('sqlite:' . __DIR__ . '/database/database.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    die("Veritabanı bağlantısı başarısız: " . $e->getMessage());
}
?>
