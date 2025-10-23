<?php
// ================================================
// 🔐 GÜVENLİ GİRİŞ SİSTEMİ - login.php
// ================================================

// 1️⃣ GÜVENLİ SESSION AYARLARI (session_start'tan önce olmalı)
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
ini_set('session.cookie_samesite', 'Strict');

// 2️⃣ SESSION BAŞLAT
session_start();

// 3️⃣ HATA RAPORLAMA (geliştirme aşamasında açık, canlıda kapat)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 4️⃣ VERİTABANI BAĞLANTISI (PDO - SQLite)
try {
    $db = new PDO("sqlite:" . __DIR__ . "/database/database.sqlite");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false); // SQL injection önleme
} catch (PDOException $e) {
    die("Veritabanı bağlantı hatası: " . htmlspecialchars($e->getMessage()));
}

$error = '';

// 5️⃣ FORM POST İŞLEME
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // 📌 Temel veri temizleme
    $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
    $password = trim($_POST['password']);

    // ⚠️ Boş alan kontrolü
    if (empty($email) || empty($password)) {
        $error = "Lütfen tüm alanları doldurun.";
    } else {
        // 👤 Kullanıcı sorgusu
        $stmt = $db->prepare("SELECT id, full_name, email, password, role, company_id, balance 
                              FROM User 
                              WHERE email = :email 
                              LIMIT 1");
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // 🔑 Parola doğrulama
        if ($user && password_verify($password, $user['password'])) {

            // 🧱 Zorunlu session yenileme (Session Fixation engelleme)
            session_regenerate_id(true);

            // 🔒 Session içeriği
            $_SESSION['user'] = [
                'id' => (int)$user['id'],
                'full_name' => htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'),
                'email' => htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'),
                'role' => $user['role'],
                'company_id' => $user['company_id'],
                'balance' => $user['balance']
            ];

            // 🧩 Session hijacking önlemi (User-Agent ve IP eşleştirme)
            $_SESSION['fingerprint'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] . ($_SERVER['REMOTE_ADDR'] ?? ''));

            // 🔁 Role bazlı yönlendirme
            switch ($user['role']) {
                case 'admin':
                    header("Location: admin.php");
                    exit;
                case 'company':
                    header("Location: company_admin.php");
                    exit;
                default:
                    header("Location: index.php");
                    exit;
            }

        } else {
            // ❌ Hatalı girişte dummy hash çalıştır (brute force koruması)
            password_verify($password, password_hash('dummy_pass', PASSWORD_DEFAULT));
            $error = "❌ Geçersiz e-posta veya şifre!";
        }
    }
}

// 6️⃣ BRUTE FORCE KORUMASI (isteğe bağlı)
// İstersen giriş denemelerini IP bazlı sayarak limit koyabiliriz.

?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Giriş Yap</title>
<style>
body {
    background-color: white;
    font-family: 'Segoe UI', sans-serif;
    display: flex;
    justify-content: center;
    align-items: center;
    height: 100vh;
    color: purple;
}
form {
    background: #fff;
    border: 2px solid purple;
    border-radius: 12px;
    padding: 40px;
    box-shadow: 0 4px 20px rgba(128,0,128,0.2);
    text-align: center;
    width: 350px;
}
h2 {
    margin-bottom: 20px;
    color: purple;
}
input, button {
    width: 100%;
    padding: 10px;
    margin: 8px 0;
    border-radius: 6px;
    border: 1px solid purple;
    font-size: 15px;
}
button {
    background-color: purple;
    color: white;
    border: none;
    cursor: pointer;
    transition: background-color 0.3s;
}
button:hover {
    background-color: #1a1a4b;
}
a {
    color: purple;
    text-decoration: none;
}
a:hover {
    text-decoration: underline;
}
.error {
    color: red;
    font-weight: bold;
    margin-bottom: 10px;
}
</style>
</head>
<body>
<form method="POST" autocomplete="off">
    <h2>🔐 GİRİŞ YAP</h2>
    <?php if (!empty($error)): ?>
        <div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <input type="email" name="email" placeholder="E-posta" required>
    <input type="password" name="password" placeholder="Şifre" required>
    <button type="submit">Giriş Yap</button>
    <p>Hesabın yok mu? <a href="register.php">Kayıt Ol</a></p>
</form>
</body>
</html>
