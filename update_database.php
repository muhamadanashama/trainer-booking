<?php
/**
 * สคริปต์สำหรับเพิ่มคอลัมน์ 'schedule_id' ในตาราง 'bookings' (เวอร์ชันเต็ม)
 * - เปิดการแสดงผล Error เพื่อป้องกันหน้าขาว
 * - รวมการเชื่อมต่อฐานข้อมูลไว้ในไฟล์เดียว
 * - รันเสร็จแล้วต้องลบทิ้งทันทีเพื่อความปลอดภัย
 */

// 1. เปิดการแสดงผลข้อผิดพลาด (สำคัญมาก! สำหรับแก้ปัญหาหน้าขาว)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// 2. ข้อมูลสำหรับเชื่อมต่อฐานข้อมูล (แก้ไขตามการตั้งค่าของคุณ)
$host       = 'localhost';
$username   = 'root';
$password   = '';
$dbname     = 'trainer_db'; // <-- ตรวจสอบให้แน่ใจว่าเป็นชื่อฐานข้อมูลที่ถูกต้อง

echo "<h1>กำลังเริ่มอัปเดตโครงสร้างตาราง 'bookings'...</h1>";

// 3. ใช้ try-catch เพื่อดักจับข้อผิดพลาดที่อาจเกิดขึ้น
try {
    // 4. เชื่อมต่อฐานข้อมูลด้วย PDO
    // สังเกตว่าเราใส่ dbname เข้าไปในส่วนนี้เลย
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    
    // ตั้งค่าให้ PDO รายงานข้อผิดพลาดเป็น Exception
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p style='color: green;'>✅ เชื่อมต่อฐานข้อมูล '$dbname' สำเร็จ</p>";

    // 5. เตรียมคำสั่ง SQL สำหรับเพิ่มคอลัมน์
    $sql = "ALTER TABLE bookings 
            ADD COLUMN schedule_id INT(11) NOT NULL 
            COMMENT 'เชื่อมโยงไปยัง ID ของตารางเวลา' 
            AFTER course_id";
    
    // 6. สั่งให้ PDO ทำงาน (execute)
    $pdo->exec($sql);

    // 7. แสดงผลเมื่อการทำงานสำเร็จ
    echo "<h2 style='color: green; font-weight: bold;'>
          🎉 เพิ่มคอลัมน์ 'schedule_id' ในตาราง 'bookings' สำเร็จแล้ว!
          </h2>";
    echo "<p>ตอนนี้คุณสามารถกลับไปทำรายการจองได้ตามปกติ</p>";
    echo "<hr>";
    echo "<p style='color: red; font-weight: bold; font-size: 1.2em;'>
          ‼️ คำเตือน: กรุณาลบไฟล์ update_database.php นี้ทิ้งทันทีเพื่อความปลอดภัย!
          </p>";

} catch (PDOException $e) {
    // 8. แสดงผลเมื่อเกิดข้อผิดพลาด
    echo "<h2 style='color: red; font-weight: bold;'>
          ❌ เกิดข้อผิดพลาด!
          </h2>";
    
    // ตรวจสอบว่าเป็น Error ที่พบบ่อยหรือไม่ (คอลัมน์ซ้ำ)
    if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
        echo "<p>ข้อความ Error: " . $e->getMessage() . "</p>";
        echo "<p style='color: blue; font-weight: bold;'>
              ข่าวดี: ข้อผิดพลาดนี้หมายความว่าคอลัมน์ 'schedule_id' มีอยู่ในตารางแล้ว ไม่จำเป็นต้องทำอะไรเพิ่ม
              </p>";
        echo "<p>ตอนนี้คุณสามารถกลับไปทำรายการจองได้เลย และอย่าลืมลบไฟล์นี้ทิ้ง</p>";
    } else {
        // แสดง Error ทั่วไปอื่นๆ
        echo "<p>ข้อความ Error: " . $e->getMessage() . "</p>";
    }
}

echo "<h3>-- การทำงานสิ้นสุด --</h3>";
?>
