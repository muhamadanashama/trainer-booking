<?php
// สคริปต์ชั่วคราวสำหรับเพิ่มคอลัมน์ payment_method

ini_set('display_errors', 1);
error_reporting(E_ALL);

// --- ข้อมูลเชื่อมต่อฐานข้อมูล (แก้ไขให้ถูกต้อง) ---
$host       = 'localhost';
$username   = 'root';
$password   = '';
$dbname     = 'trainer_db';

echo "<h1>กำลังเพิ่มคอลัมน์ 'payment_method' ในตาราง 'bookings'...</h1>";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "<p style='color: green;'>✅ เชื่อมต่อฐานข้อมูลสำเร็จ</p>";

    // คำสั่ง SQL สำหรับเพิ่มคอลัมน์
    $sql = "ALTER TABLE bookings 
            ADD COLUMN payment_method VARCHAR(50) NOT NULL 
            AFTER status";
    
    $pdo->exec($sql);

    echo "<h2 style='color: green;'>🎉 เพิ่มคอลัมน์ 'payment_method' สำเร็จแล้ว!</h2>";
    echo "<p style='color: red; font-weight: bold;'>‼️ กรุณาลบไฟล์นี้ทิ้งทันที!</p>";

} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
        echo "<h2 style='color: blue;'>ข้อมูล: คอลัมน์ 'payment_method' มีอยู่ในตารางแล้ว ไม่ต้องทำอะไรเพิ่ม</h2>";
        echo "<p style='color: red; font-weight: bold;'>‼️ กรุณาลบไฟล์นี้ทิ้งทันที!</p>";
    } else {
        die("<h2 style='color: red;'>❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "</h2>");
    }
}
?>
