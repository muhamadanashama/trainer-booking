<?php
session_start();
require 'includes/db_connect.php'; 

// 1. ตรวจสอบสิทธิ์การเข้าถึง
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit();
}

$customer_id = $_SESSION['user_id'];
$success = false;

// ------------------------------------------------------------------
// ส่วนที่ 1: ตรวจสอบและแสดง Error จาก Session (ทำงานเมื่อถูก Redirect กลับมาด้วย GET)
// ------------------------------------------------------------------
if (isset($_SESSION['booking_error'])) {
    $error_message = $_SESSION['booking_error'];
    unset($_SESSION['booking_error']); 
    goto display_error;
}


// 2. รับข้อมูลที่จำเป็นจากการ Submit ฟอร์มล่าสุด (เฉพาะเมื่อเป็น POST)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
     $_SESSION['error_message'] = "การเข้าถึงไม่ถูกต้อง กรุณาเริ่มทำรายการใหม่";
     header('Location: index.php');
     exit();
}

$trainer_id = $_POST['trainer_id'] ?? null;
$course_id = $_POST['course_id'] ?? null;
$schedule_id = $_POST['schedule_id'] ?? null; // ยังต้องรับค่านี้เพื่อใช้ตรวจสอบ schedule
$amount = $_POST['amount'] ?? null;
$payment_method = $_POST['payment_method'] ?? 'credit_card'; // รับค่านี้เพื่อใช้กำหนดสถานะ

// ------------------------------------------------------------------
// 3. ตรวจสอบความสมบูรณ์ของข้อมูลเบื้องต้น
// ------------------------------------------------------------------
if (!$trainer_id || !$course_id || !$schedule_id || !$amount) {
    $_SESSION['booking_error'] = "ข้อมูลการจองไม่สมบูรณ์ กรุณา <a href='index.php'>กลับหน้าหลัก</a>";
    header('Location: process_booking.php'); 
    exit();
}

try {
    // ------------------------------------------------------------------
    // 4. จัดการการอัปโหลดสลิป (ต้องทำ แต่ไม่สามารถบันทึก URL ลงในตารางได้)
    // ------------------------------------------------------------------
    // NOTE: โค้ดส่วนนี้ยังจำเป็นต้องรันเพื่อให้ไฟล์สลิปถูกอัปโหลด (แม้จะไม่ได้บันทึกลง DB)
    if ($payment_method === 'qr_payment') {
        if (!isset($_FILES['payment_slip']) || $_FILES['payment_slip']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['booking_error'] = "กรุณาอัปโหลดสลิปเพื่อยืนยันการชำระเงิน QR Payment";
            header('Location: process_booking.php'); 
            exit();
        }

        $upload_dir = 'uploads/slips/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $file_ext = strtolower(pathinfo($_FILES['payment_slip']['name'], PATHINFO_EXTENSION));
        $file_name = $customer_id . '_' . $schedule_id . '_' . time() . '.' . $file_ext;
        $destination = $upload_dir . $file_name;

        // พยายามย้ายไฟล์ แต่จะไม่บันทึกพาธลง DB
        if (!move_uploaded_file($_FILES['payment_slip']['tmp_name'], $destination)) {
             // ถ้าอัปโหลดไฟล์ล้มเหลว
             $_SESSION['booking_error'] = "เกิดข้อผิดพลาดในการบันทึกไฟล์สลิป";
             header('Location: process_booking.php'); 
             exit();
        }
    }
    
    // ------------------------------------------------------------------
    // 5. ตรวจสอบความพร้อมของตารางเวลา (ใช้ schedule_id ในตาราง schedules)
    // ------------------------------------------------------------------
    $stmt_check = $pdo->prepare("SELECT is_booked FROM schedules WHERE id = ? AND trainer_id = ?");
    $stmt_check->execute([$schedule_id, $trainer_id]);
    $schedule_status = $stmt_check->fetchColumn();

    if ($schedule_status !== '0') {
        $_SESSION['booking_error'] = "ขออภัย, ช่วงเวลานี้ถูกจองไปแล้ว กรุณาเลือกเวลาอื่น";
        header('Location: process_booking.php'); 
        exit();
    }

    // ------------------------------------------------------------------
    // 6. บันทึกการจองในฐานข้อมูล (ปรับให้ตรงกับโครงสร้างเดิม)
    // ------------------------------------------------------------------
    
    $pdo->beginTransaction();

    // กำหนดสถานะตามวิธีการชำระเงิน (ใช้คอลัมน์ status และ payment_status เดิม)
    if ($payment_method === 'qr_payment') {
        $booking_status = 'pending'; 
        $payment_status = 'unpaid'; 
    } else { // credit_card
        $booking_status = 'confirmed'; 
        $payment_status = 'paid'; 
    }

    $stmt_booking = $pdo->prepare(
        "INSERT INTO bookings (customer_id, trainer_id, course_id, schedule_id, status, payment_method, payment_slip_url, payment_status, total_price, booking_date)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
    );
    $stmt_booking->execute([
        $customer_id, 
        $trainer_id, 
        $course_id, 
        $schedule_id,
        $booking_status,
        $payment_method,
        $destination ?? null, // ใช้ $destination ที่ได้จากการอัปโหลดไฟล์
        $payment_status, 
        $amount
    ]);
    $booking_id = $pdo->lastInsertId();
    
    // 🎯 อัปเดตตาราง schedules
    // แก้ไข: แยกคำสั่ง UPDATE เพื่อให้ทำงานได้แม้จะไม่มีคอลัมน์ booked_by_customer_id
    $stmt_update_schedule = $pdo->prepare("UPDATE schedules SET is_booked = 1 WHERE id = ?");
    $stmt_update_schedule->execute([$schedule_id]);
    
    // อัปเดต customer id ที่จอง (คำสั่งนี้จะทำงานได้ถ้าคอลัมน์ booked_by_customer_id มีอยู่แล้ว)
    $pdo->prepare("UPDATE schedules SET booked_by_customer_id = ? WHERE id = ?")->execute([$customer_id, $schedule_id]);
    
    $pdo->commit();
    $success = true;

} catch (Exception $e) {
    // ตรวจสอบก่อนว่ามี Transaction ที่กำลังทำงานอยู่หรือไม่ ก่อนที่จะสั่ง rollback
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // 🎯 ใช้โค้ดนี้เมื่อ Debug เสร็จแล้ว 🎯
    // แสดง Error จริงเพื่อการดีบัก: $e->getMessage()
    $_SESSION['booking_error'] = "เกิดข้อผิดพลาดทางเทคนิคในการทำรายการ กรุณาลองใหม่อีกครั้ง<br><small>Debug: " . $e->getMessage() . "</small>";
    header('Location: process_booking.php'); 
    exit();
}

// ------------------------------------------------------------------
// 7. นำทางไปยังหน้าสำเร็จ (PRG: Redirect)
// ------------------------------------------------------------------
if ($success) {
    unset($_SESSION['temp_booking']);
    header('Location: booking_success.php?id=' . $booking_id);
    exit();
}

// ------------------------------------------------------------------
// 8. ส่วนแสดงข้อผิดพลาด (Display Area - เข้าถึงด้วย Redirect/GET เท่านั้น)
// ------------------------------------------------------------------
display_error:
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>เกิดข้อผิดพลาด</title>
    <link rel="stylesheet" href="assets/css/style.css"> 
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body { 
            background-color: #f4f4f4; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            margin: 0; 
            font-family: Tahoma, sans-serif;
        }
        .error-box { 
            background: #fff; 
            padding: 20px 30px; 
            border-radius: 8px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.1); 
            max-width: 400px; 
            width: 90%;
            font-size: 1.1em;
            text-align: center;
        }
        .error-box a {
            color: #007bff; 
            text-decoration: none;
            font-weight: bold;
            transition: color 0.2s;
        }
        .error-content-wrapper {
             display: flex;
             align-items: center;
             justify-content: center;
             line-height: 1.6;
        }
    </style>
</head>
<body>
    <div class="error-box">
        <div class="error-content-wrapper">
            <?= $error_message ?>
        </div>
        
        <?php 
        if (strpos($error_message, 'ช่วงเวลานี้ถูกจองไปแล้ว') !== false): ?>
            <p style="margin-top: 25px;">
                <a href="trainers.php" class="button">ค้นหาเทรนเนอร์ใหม่</a>
            </p>
        <?php endif; ?>
    </div>
</body>
</html>