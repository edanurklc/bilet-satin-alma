<?php
// ================================================
// 🔐 GÜVENLİ KAYIT SİSTEMİ - register.php
// ================================================

// 1️⃣ Session güvenlik ayarları (start'tan önce)
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
ini_set('session.cookie_samesite', 'Strict');

// 2️⃣ Session başlat
session_start();

// 3️⃣ Hata raporlama (geliştirme aşamasında açık)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 4️⃣ Veritabanı bağlantısı
$db_path = __DIR__ . '/database/database.sqlite';
if (!file_exists($db_path)) {
    die("❌ Veritabanı bulunamadı: $db_path");
}

try {
    $db = new PDO("sqlite:$db_path");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false); // SQL injection önleme
} catch (PDOException $e) {
    die("❌ Veritabanı bağlantı hatası: " . htmlspecialchars($e->getMessage()));
}

// 5️⃣ CSRF Token oluşturma
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 🔒 CSRF token doğrulaması
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("<div class='error'>❌ Geçersiz CSRF token! Güvenlik nedeniyle işlem reddedildi.</div>");
    }

    // 📦 Girdi temizleme
    $full_name = trim($_POST['fullname'] ?? '');
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';

    $role = 'user';
    $balance = 800;

    // 📋 Alan doğrulama
    if (empty($full_name) || empty($email) || empty($password)) {
        $message = "<div class='error'>❌ Lütfen tüm alanları doldurun!</div>";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "<div class='error'>❌ Geçerli bir e-posta adresi girin!</div>";
    } elseif (strlen($password) < 8) {
        $message = "<div class='error'>❌ Şifre en az 8 karakter olmalıdır!</div>";
    } else {
        try {
            // 🔎 Aynı e-posta var mı kontrol et
            $check = $db->prepare("SELECT id FROM User WHERE email = :email LIMIT 1");
            $check->execute([':email' => $email]);
            if ($check->fetch()) {
                $message = "<div class='error'>❌ Bu e-posta adresi zaten kayıtlı!</div>";
            } else {
                // 🧂 Güçlü parola hash
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                // 💾 Kullanıcı ekle
                $stmt = $db->prepare("
                    INSERT INTO User (full_name, email, password, role, balance, created_at)
                    VALUES (:full_name, :email, :password, :role, :balance, :created_at)
                ");
                $stmt->execute([
                    ':full_name' => htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8'),
                    ':email' => $email,
                    ':password' => $hashed_password,
                    ':role' => $role,
                    ':balance' => $balance,
                    ':created_at' => date('Y-m-d H:i:s')
                ]);

                // 🧱 Session yenile (Session Fixation koruması)
                session_regenerate_id(true);

                $message = "<div class='success'>✅ Kayıt başarılı! <a href='login.php'>Giriş Yap</a></div>";

                // ⚙️ CSRF token yenile
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
        } catch (PDOException $e) {
            // 🔥 Hata mesajını kullanıcıya güvenli biçimde göster
            $error_msg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            $message = "<div class='error'>❌ Kayıt hatası: $error_msg</div>";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Kayıt Ol</title>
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
.success, .error {
    margin-bottom: 15px;
    padding: 10px;
    border-radius: 6px;
    font-size: 14px;
    text-align: center;
}
.success {
    background-color: #e6ffe6;
    color: #008000;
    border: 1px solid #00b300;
}
.error {
    background-color: #ffe6e6;
    color: #b30000;
    border: 1px solid #ff3333;
}
</style>
</head>
<body>

<form method="POST" autocomplete="off">
    <h2>📝 KAYIT OL</h2>
    <?= $message ?>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
    <input type="text" name="fullname" placeholder="Ad Soyad" required>
    <input type="email" name="email" placeholder="E-posta" required>
    <input type="password" name="password" placeholder="Şifre (en az 8 karakter)" minlength="8" required>
    <button type="submit">Kayıt Ol</button>
    <p>Zaten hesabın var mı? <a href="login.php">Giriş Yap</a></p>
</form>

</body>
</html>
