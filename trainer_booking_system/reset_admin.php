<?php
require 'includes/db_connect.php';

// --- ข้อมูลแอดมินที่ต้องการรีเซ็ต ---
$admin_email = 'admin@fitconnect.com';
$new_password = 'password123'; // นี่คือรหัสผ่านใหม่ที่จะใช้
// ------------------------------------

echo "<h1>Admin Password Reset Script</h1>";

try {
    // 1. เข้ารหัสผ่านใหม่เพื่อความปลอดภัย
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

    // 2. ตรวจสอบว่ามีผู้ใช้แอดมินอีเมลนี้อยู่หรือไม่
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$admin_email]);
    $user = $stmt->fetch();

    if ($user) {
        // 3. ถ้ามีอยู่แล้ว ให้อัปเดตรหัสผ่าน
        $update_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE email = ?");
        $update_stmt->execute([$hashed_password, $admin_email]);
        echo "<p style='color:blue; font-weight:bold;'>✅ Password for admin '$admin_email' has been reset successfully.</p>";
    } else {
        // 4. ถ้ายังไม่มี ให้สร้างผู้ใช้แอดมินขึ้นมาใหม่
        $insert_stmt = $pdo->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'admin')");
        $insert_stmt->execute(['Admin FitConnect', $admin_email, $hashed_password]);
        echo "<p style='color:green; font-weight:bold;'>✅ Admin user '$admin_email' has been created successfully.</p>";
    }

    echo "<hr><h2>Login with these credentials:</h2>";
    echo "<p><strong>Email:</strong> " . $admin_email . "</p>";
    echo "<p><strong>Password:</strong> " . $new_password . "</p>";
    echo "<p style='color:red; font-weight:bold;'>Please delete this file (reset_admin.php) immediately!</p>";

} catch (PDOException $e) {
    die("<h2 style='color:red;'>❌ ERROR: " . $e->getMessage() . "</h2>");
}
?>