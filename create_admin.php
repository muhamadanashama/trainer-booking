<?php
require 'includes/db_connect.php';

// --- ตั้งค่าข้อมูลสำหรับ Admin ที่จะสร้าง ---
$admin_email = 'admin@fitconnect.com';
$admin_password = 'password123'; // ตั้งรหัสผ่านที่คาดเดายาก
$admin_fullname = 'Admin FitConnect';
// -----------------------------------------

echo "<h1>Admin User Creation Script</h1>";

try {
    // 1. ตรวจสอบก่อนว่ามีอีเมลนี้ในระบบแล้วหรือยัง
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$admin_email]);
    
    if ($stmt->fetch()) {
        echo "<p style='color:orange;'>⚠️ Admin user with email '$admin_email' already exists.</p>";
    } else {
        // 2. ถ้ายังไม่มี ให้สร้างผู้ใช้ใหม่
        // เข้ารหัสผ่านเพื่อความปลอดภัยสูงสุด
        $hashed_password = password_hash($admin_password, PASSWORD_DEFAULT);
        
        // 3. เพิ่มข้อมูลลงในตาราง users โดยกำหนด role เป็น 'admin'
        $sql = "INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'admin')";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$admin_fullname, $admin_email, $hashed_password]);
        
        echo "<p style='color:green;'>✅ Admin user '$admin_email' created successfully.</p>";
        echo "<p>You can now log in with this email and the password you set in this script.</p>";
    }

} catch (PDOException $e) {
    die("<p style='color:red;'>❌ Database Error: " . $e->getMessage() . "</p>");
}

echo "<h3>Important Security Notice:</h3>";
echo "<p style='color:red; font-weight:bold;'>Please delete this file (create_admin.php) immediately after use!</p>";
?>