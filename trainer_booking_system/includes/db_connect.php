<?php
// ตั้งค่าการเชื่อมต่อฐานข้อมูล
$host = 'localhost';
$dbname = 'trainer_db';     // ชื่อฐานข้อมูลที่คุณสร้าง
$username = 'root';         // ชื่อผู้ใช้ของ MySQL (ค่าเริ่มต้นของ XAMPP)
$password = '';             // รหัสผ่านของ MySQL (ค่าเริ่มต้นของ XAMPP คือค่าว่าง)

try {
    // สร้างการเชื่อมต่อ PDO
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    
    // ตั้งค่าให้ PDO แสดงข้อผิดพลาดแบบ exceptions เพื่อการดีบักที่ง่ายขึ้น
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // ตั้งค่าโหมดการดึงข้อมูลเริ่มต้นเป็น associative array
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // หากเชื่อมต่อล้มเหลว ให้หยุดการทำงานและแสดงข้อความผิดพลาด
    die("ไม่สามารถเชื่อมต่อฐานข้อมูลได้: " . $e->getMessage());
}
?>