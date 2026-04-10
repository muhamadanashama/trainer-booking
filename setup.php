<?php
/**
 * สคริปต์สำหรับติดตั้งและซ่อมแซมฐานข้อมูล (เวอร์ชันสมบูรณ์)
 * - ใช้ PHP Array ในการจัดการ Schema ของตาราง
 * - ชื่อไฟล์ที่แนะนำ: install.php หรือ setup.php
 * - คำเตือน: รันเสร็จแล้วต้องลบทิ้งทันที!
 */
ini_set('display_errors', 1);
error_reporting(E_ALL);
set_time_limit(300); // เพิ่มเวลาในการรันสคริปต์

// --- 1. ดึงข้อมูลเชื่อมต่อฐานข้อมูลจากไฟล์ config.php ---
if (!file_exists('config.php')) {
    die("<h2 style='color:red;'>ข้อผิดพลาด: ไม่พบไฟล์ config.php โปรดสร้างไฟล์นี้ก่อน</h2>");
}
require_once 'config.php';

header('Content-Type: text/html; charset=utf-8');
echo "<style>body { font-family: monospace; line-height: 1.6; padding: 20px; } .ok { color: green; } .error { color: red; } .warn { color: orange; } .info { color: #007bff; } .button { display: inline-block; padding: 12px 25px; background-color: #007bff; color: white; text-decoration: none; border-radius: 5px; font-size: 1.1em; margin-top: 20px; font-family: sans-serif; } .button:hover { background-color: #0056b3; }</style>";
echo "<h1>🚀 เริ่มต้นการติดตั้ง/ซ่อมแซมฐานข้อมูล...</h1>";

/**
 * ===================================================================
 * PHP ARRAY สำหรับเก็บ SCHEMA ของตารางทั้งหมด
 * ===================================================================
 */
$tableSchemas = [

    'users' => "
    CREATE TABLE IF NOT EXISTS `users` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `email` varchar(255) NOT NULL,
      `password` varchar(255) NOT NULL,
      `full_name` varchar(255) NOT NULL,
      `phone_number` varchar(20) DEFAULT NULL,
      `profile_image_url` VARCHAR(255) DEFAULT 'assets/images/default.png',
      `role` enum('customer','trainer','admin') NOT NULL DEFAULT 'customer',
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`),
      UNIQUE KEY `email` (`email`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    'trainers_profiles' => "
    CREATE TABLE IF NOT EXISTS `trainers_profiles` (
      `id` INT(11) NOT NULL AUTO_INCREMENT,
      `user_id` INT(11) NOT NULL,
      `location` VARCHAR(255) DEFAULT NULL,
      `specialty` VARCHAR(255) DEFAULT NULL,
      `bio` TEXT DEFAULT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `user_id` (`user_id`),
      CONSTRAINT `trainers_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    'courses' => "
    CREATE TABLE IF NOT EXISTS `courses` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `trainer_id` INT(11) NOT NULL,
      `course_name` varchar(255) NOT NULL,
      `description` text DEFAULT NULL,
      `duration_minutes` INT(11) NOT NULL,
      `price` decimal(10,2) NOT NULL,
      `image_url` varchar(255) DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `trainer_id` (`trainer_id`),
      CONSTRAINT `courses_ibfk_1` FOREIGN KEY (`trainer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    'schedules' => "
    CREATE TABLE IF NOT EXISTS `schedules` (
      `id` INT(11) NOT NULL AUTO_INCREMENT,
      `trainer_id` INT(11) NOT NULL,
      `start_time` DATETIME NOT NULL,
      `end_time` DATETIME NOT NULL,
      `is_booked` TINYINT(1) NOT NULL DEFAULT 0,
      `booked_by_customer_id` INT(11) DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `trainer_id` (`trainer_id`),
      CONSTRAINT `schedules_ibfk_1` FOREIGN KEY (`trainer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
      CONSTRAINT `schedules_ibfk_2` FOREIGN KEY (`booked_by_customer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    'bookings' => "
    CREATE TABLE IF NOT EXISTS `bookings` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `customer_id` int(11) NOT NULL,
      `trainer_id` int(11) NOT NULL,
      `course_id` int(11) NOT NULL,
      `schedule_id` int(11) DEFAULT NULL,
      `booking_date` datetime NOT NULL DEFAULT current_timestamp(),
      `status` varchar(20) NOT NULL DEFAULT 'pending',
      `payment_method` varchar(50) DEFAULT NULL,
      `payment_slip_url` varchar(255) DEFAULT NULL,
      `payment_status` varchar(20) DEFAULT 'unpaid',
      `total_price` decimal(10,2) NOT NULL,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      PRIMARY KEY (`id`),
      KEY `customer_id` (`customer_id`),
      KEY `trainer_id` (`trainer_id`),
      KEY `course_id` (`course_id`),
      KEY `schedule_id` (`schedule_id`),
      CONSTRAINT `bookings_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
      CONSTRAINT `bookings_ibfk_2` FOREIGN KEY (`trainer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
      CONSTRAINT `bookings_ibfk_3` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
      CONSTRAINT `bookings_ibfk_4` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
];


try {
    // --- 2. เชื่อมต่อกับ MySQL Server ---
    $pdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8", DB_USERNAME, DB_PASSWORD);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // --- 3. สร้างฐานข้อมูลถ้ายังไม่มี ---
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
    echo "<p class='ok'>✅ ฐานข้อมูล '" . DB_NAME . "' ถูกตรวจสอบ/สร้างแล้ว</p>";
    
    $pdo->exec("USE `" . DB_NAME . "`;");
    echo "<p class='ok'>✅ กำลังใช้งานฐานข้อมูล '" . DB_NAME . "'</p>";
    echo "<hr>";

    // --- 4. วนลูปสร้างตารางจาก Array ---
    echo "<h3>กำลังสร้างตาราง...</h3>";
    foreach ($tableSchemas as $tableName => $createQuery) {
        $pdo->exec($createQuery);
        echo "<p class='ok'>✅ ตาราง '{$tableName}' ถูกตรวจสอบ/สร้างแล้ว</p>";
    }
    echo "<hr>";

    // --- 5. เพิ่ม Admin user ถ้ายังไม่มี ---
    echo "<h3>กำลังตรวจสอบผู้ใช้เริ่มต้น...</h3>";
    $admin_email = 'admin@admin.com';
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$admin_email]);
    if ($stmt->rowCount() == 0) {
        $admin_pass = '12345678';
        $admin_pass_hash = password_hash($admin_pass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (email, password, full_name, role) VALUES (?, ?, ?, ?)");
        $stmt->execute([$admin_email, $admin_pass_hash, 'Admin FitConnect', 'admin']);
        echo "<p class='ok'>✅ เพิ่มผู้ใช้ Admin เริ่มต้น (email: {$admin_email}, pass: {$admin_pass}) เรียบร้อยแล้ว</p>";
    } else {
        echo "<p class='info'>ℹ️ ผู้ใช้ Admin '{$admin_email}' มีอยู่ในระบบแล้ว</p>";
    }

    echo "<hr>";
    echo "<h2 class='ok'>🎉🎉 การติดตั้ง/ซ่อมแซมฐานข้อมูลเสร็จสมบูรณ์!</h2>";
    echo "<p>ตอนนี้ฐานข้อมูลของคุณมีโครงสร้างที่ถูกต้องและครบถ้วนแล้ว</p>";
    echo "<strong><p class='warn'>คำเตือน: โปรดลบไฟล์นี้ออกจากเซิร์ฟเวอร์ทันทีเพื่อความปลอดภัย!</p></strong>";
    echo "<a href='index.php' class='button'>🏠 กลับไปหน้าหลัก</a>";

} catch (PDOException $e) {
    die("<h2 class='error'>❌ เกิดข้อผิดพลาดร้ายแรง: " . $e->getMessage() . "</h2>");
}
?>