<?php
session_start();
require 'includes/db_connect.php';

// 1. ตรวจสอบสิทธิ์การเข้าถึง
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit();
}

$customer_id = $_SESSION['user_id'];
$booking_id = $_POST['booking_id'] ?? null;
$trainer_id = $_POST['trainer_id'] ?? null;
$rating = $_POST['rating'] ?? null;
$comment = $_POST['comment'] ?? '';

// 2. ตรวจสอบความสมบูรณ์ของข้อมูล
if (!$booking_id || !$trainer_id || !$rating || !is_numeric($rating) || $rating < 1 || $rating > 5) {
    die("ข้อมูลการรีวิวไม่สมบูรณ์ หรือคะแนนไม่ถูกต้อง");
}

try {
    // 3. ป้องกันการรีวิวซ้ำ
    $stmt_check = $pdo->prepare("SELECT id FROM reviews WHERE booking_id = ?");
    $stmt_check->execute([$booking_id]);
    if ($stmt_check->fetch()) {
        die("คุณได้รีวิวการจองนี้ไปแล้ว");
    }

    // 4. บันทึกรีวิวลงในฐานข้อมูล
    $stmt = $pdo->prepare(
        "INSERT INTO reviews (booking_id, customer_id, trainer_id, rating, comment)
         VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->execute([$booking_id, $customer_id, $trainer_id, $rating, $comment]);

    // 5. อัปเดตสถานะการจอง (เป็นทางเลือก)
    // $stmt_update = $pdo->prepare("UPDATE bookings SET status = 'reviewed' WHERE id = ?");
    // $stmt_update->execute([$booking_id]);

    // 6. Redirect ไปยังหน้าสำเร็จ
    header('Location: profile.php?review_success=true');
    exit();

} catch (PDOException $e) {
    // ในระบบจริงควร log error
    die("เกิดข้อผิดพลาดในการบันทึกรีวิว: " . $e->getMessage());
}
?>