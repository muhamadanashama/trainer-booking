<?php
session_start();
require 'includes/db_connect.php';

// 1. ตรวจสอบว่าล็อกอินและมี booking id ส่งมาหรือไม่
if (!isset($_SESSION['user_id']) || !isset($_GET['id'])) {
    header('Location: login.php');
    exit();
}

$booking_id = $_GET['id'];
$customer_id = $_SESSION['user_id'];

// 2. ดึงข้อมูลการจองล่าสุดเพื่อแสดงผล
// แก้ไข: เปลี่ยน b.booking_time เป็น s.start_time
$sql = "
    SELECT 
        b.id,
        b.total_price,
        b.status,
        c.course_name,
        t.full_name AS trainer_name,
        s.start_time
    FROM bookings AS b
    JOIN courses AS c ON b.course_id = c.id
    JOIN users AS t ON b.trainer_id = t.id
    JOIN schedules AS s ON b.schedule_id = s.id
    WHERE b.id = ? AND b.user_id = ?
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$booking_id, $customer_id]);
$booking = $stmt->fetch();

if (!$booking) {
    // หากไม่พบการจอง หรือไม่ใช่ของลูกค้ารายนี้
    die("ไม่พบข้อมูลการจองของคุณ");
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>การจองสำเร็จ - FitConnect</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body {
            background-color: var(--background-grey);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }
        .success-container {
            background: #fff;
            padding: 40px 50px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            max-width: 600px;
            width: 90%;
            text-align: center;
        }
        .success-icon {
            font-size: 5em;
            color: #28a745;
            margin-bottom: 20px;
            animation: pop-in 0.5s ease-out;
        }
        @keyframes pop-in {
            0% { transform: scale(0.5); opacity: 0; }
            100% { transform: scale(1); opacity: 1; }
        }
        .success-container h1 {
            font-size: 2.2em;
            margin-bottom: 15px;
        }
        .success-container p {
            color: var(--text-light);
            font-size: 1.1em;
            line-height: 1.6;
        }
        .booking-summary {
            background-color: #f8f9fa;
            border: 1px solid #eee;
            border-radius: 8px;
            padding: 20px;
            margin: 30px 0;
            text-align: left;
        }
        .booking-summary p {
            margin: 10px 0;
            color: var(--text-dark);
        }
    </style>
</head>
<body>
    <div class="success-container">
        <div class="success-icon"><i class="fas fa-check-circle"></i></div>
        <h1>การจองของคุณสำเร็จ!</h1>
        <p>
            <?php if ($booking['status'] === 'pending'): ?>
                เราได้รับการจองของคุณแล้ว และจะทำการตรวจสอบการชำระเงินโดยเร็วที่สุด
            <?php else: ?>
                การจองของคุณได้รับการยืนยันเรียบร้อยแล้ว
            <?php endif; ?>
        </p>

        <div class="booking-summary">
            <p><strong>รหัสการจอง:</strong> #<?= htmlspecialchars($booking['id']) ?></p>
            <p><strong>เทรนเนอร์:</strong> <?= htmlspecialchars($booking['trainer_name']) ?></p>
            <p><strong>คอร์ส:</strong> <?= htmlspecialchars($booking['course_name']) ?></p>
            <p><strong>วัน/เวลา:</strong> <?= date('d F Y, H:i น.', strtotime($booking['start_time'])) ?></p>
            <p><strong>ยอดชำระ:</strong> <?= number_format($booking['total_price'], 2) ?> บาท</p>
        </div>

        <div class="form-actions">
            <a href="my_bookings.php" class="btn btn-primary">ดูประวัติการจอง</a>
            <a href="index.php" class="btn btn-secondary">กลับสู่หน้าหลัก</a>
        </div>
    </div>
</body>
</html>
