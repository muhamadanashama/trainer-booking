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
    WHERE b.id = ? AND b.customer_id = ?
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
    <link rel="stylesheet" href="https://unpkg.com/aos@next/dist/aos.css" />
    <style>
        body { background-color: var(--background-grey); }
        .success-container {
            background: #fff;
            padding: 40px 50px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            max-width: 650px;
            width: 100%;
            text-align: center;
            margin: 40px auto;
        }
        .success-icon {
            font-size: 5em;
            color: #28a745;
            margin-bottom: 20px;
            animation: pop-in 0.6s cubic-bezier(0.25, 0.46, 0.45, 0.94) both;
        }
        @keyframes pop-in {
            0% { transform: scale(0.5); opacity: 0; }
            100% { transform: scale(1); opacity: 1; }
        }
        .success-container h1 {
            font-size: 2.5em;
            margin-bottom: 15px;
            color: var(--text-dark);
        }
        .success-container p {
            color: var(--text-light);
            font-size: 1.1em;
            line-height: 1.6;
            margin-bottom: 30px;
        }
        .booking-summary {
            background-color: #f8f9fa;
            border: 1px solid #eee;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 30px;
            text-align: left;
        }
        .booking-summary .summary-item {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px dashed #ddd;
        }
        .booking-summary .summary-item:last-child {
            border-bottom: none;
        }
        .booking-summary .summary-item .label {
            color: var(--text-light);
        }
        .booking-summary .summary-item .value {
            font-weight: 600;
            color: var(--text-dark);
        }
        .booking-summary .summary-item.total .value {
            font-size: 1.2em;
            color: var(--secondary-color);
        }
    </style>
</head>
<body>
    <header class="main-header scrolled">
        <div class="container">
            <nav class="navbar">
                <a href="index.php" class="brand">FitConnect</a>
                <div class="nav-right">
                    <span>สวัสดี, <?= htmlspecialchars($_SESSION['full_name']) ?>!</span>
                    <a href="my_bookings.php">การจองของฉัน</a>
                    <a href="edit_profile.php">แก้ไขโปรไฟล์</a>
                    <a href="logout.php" class="nav-button-secondary" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?');">ออกจากระบบ</a>
                </div>
            </nav>
        </div>
    </header>

    <div class="container page-container" style="padding-top: 40px;">
        <div class="success-container" data-aos="fade-up">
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
            <div class="summary-item">
                <span class="label">รหัสการจอง:</span>
                <span class="value">#<?= htmlspecialchars($booking['id']) ?></span>
            </div>
            <div class="summary-item">
                <span class="label">เทรนเนอร์:</span>
                <span class="value"><?= htmlspecialchars($booking['trainer_name']) ?></span>
            </div>
            <div class="summary-item">
                <span class="label">คอร์ส:</span>
                <span class="value"><?= htmlspecialchars($booking['course_name']) ?></span>
            </div>
            <div class="summary-item">
                <span class="label">วัน/เวลา:</span>
                <span class="value"><?= date('d F Y, H:i น.', strtotime($booking['start_time'])) ?></span>
            </div>
            <div class="summary-item total">
                <span class="label">ยอดชำระ:</span>
                <span class="value">฿<?= number_format($booking['total_price'], 2) ?></span>
            </div>
        </div>

        <div class="form-actions">
            <a href="my_bookings.php" class="btn btn-primary"><i class="fas fa-history"></i> ดูประวัติการจอง</a>
            <a href="index.php" class="btn btn-secondary"><i class="fas fa-home"></i> กลับสู่หน้าหลัก</a>
        </div>
    </div>
    </div>
    <script src="https://unpkg.com/aos@next/dist/aos.js"></script>
    <script> AOS.init({ duration: 800, once: true }); </script>
</body>
</html>
