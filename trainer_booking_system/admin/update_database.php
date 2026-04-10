<?php
session_start();
require '../includes/db_connect.php'; 

// 1. ตรวจสอบสิทธิ์ (ต้องเป็น Admin เท่านั้น)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    die("Access Denied.");
}

echo "<h1>Database Patch Script</h1><hr>";

$db_name = 'trainer_db'; // ตรวจสอบชื่อ DB ให้ตรงกับ db_connect.php
$patches = [];

// ------------------------------------------------------------------
// 🎯 1. ตรวจสอบและเพิ่มคอลัมน์ที่ขาดหายไปในตาราง bookings
// ------------------------------------------------------------------

// 1.1: schedule_id
$patches[] = [
    'table' => 'bookings',
    'column' => 'schedule_id',
    'type' => 'INT(11) DEFAULT NULL',
    'after' => 'course_id'
];

// 1.2: payment_method
$patches[] = [
    'table' => 'bookings',
    'column' => 'payment_method',
    'type' => 'VARCHAR(50) DEFAULT NULL',
    'after' => 'total_price'
];

// 1.3: payment_slip_url
$patches[] = [
    'table' => 'bookings',
    'column' => 'payment_slip_url',
    'type' => 'VARCHAR(255) DEFAULT NULL',
    'after' => 'payment_method'
];

// ------------------------------------------------------------------
// 🎯 2. ตรวจสอบและเพิ่มคอลัมน์ที่ขาดหายไปในตาราง schedules (จำเป็นสำหรับการรีวิว)
// ------------------------------------------------------------------

// 2.1: booked_by_customer_id
$patches[] = [
    'table' => 'schedules',
    'column' => 'booked_by_customer_id',
    'type' => 'INT(11) DEFAULT NULL',
    'after' => 'is_booked'
];


try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    foreach ($patches as $patch) {
        $table = $patch['table'];
        $column = $patch['column'];
        $type = $patch['type'];
        $after = $patch['after'];
        
        // 1. ตรวจสอบว่าคอลัมน์มีอยู่แล้วหรือไม่
        $stmt_check = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt_check->execute([$db_name, $table, $column]);
        
        if ($stmt_check->rowCount() > 0) {
            echo "<p style='color:green;'>✅ ตาราง <b>{$table}</b> มีคอลัมน์ '{$column}' อยู่แล้ว (Skipping).</p>";
            continue; // ข้ามไปถ้าคอลัมน์มีอยู่แล้ว
        }

        // 2. รันคำสั่ง ALTER TABLE เพื่อเพิ่มคอลัมน์
        $sql = "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$type} AFTER `{$after}`;";
        $pdo->exec($sql);
        
        echo "<p style='color:blue;'>🎉 เพิ่มคอลัมน์ '{$column}' ในตาราง <b>{$table}</b> เรียบร้อยแล้ว!</p>";
        
        // NOTE: ในส่วนนี้คุณต้องรันคำสั่ง Foreign Key แยกต่างหากถ้าจำเป็น
        // สำหรับ schedule_id, payment_slip_url, และ payment_method ที่ถูกเพิ่มจะถูกจัดการ
    }

    echo "<hr><h2>🎉 Patching Database Completed!</h2>";

} catch (PDOException $e) {
    die("<h2 style='color:red;'>❌ FATAL PDO ERROR:</h2><p>{$e->getMessage()}</p>");
}
?>