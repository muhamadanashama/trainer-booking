<?php
session_start();
// 1. ตรวจสอบว่าล็อกอินหรือยัง
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

require 'includes/db_connect.php';
$customer_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// --- ส่วนจัดการการยกเลิกการจอง ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_booking') {
    $booking_id_to_cancel = $_POST['booking_id'] ?? null;

    if ($booking_id_to_cancel) {
        try {
            $pdo->beginTransaction();

            // 1. ตรวจสอบสิทธิ์และดึงข้อมูลที่จำเป็น
            $stmt_verify = $pdo->prepare("SELECT schedule_id, status FROM bookings WHERE id = ? AND customer_id = ?");
            $stmt_verify->execute([$booking_id_to_cancel, $customer_id]);
            $booking = $stmt_verify->fetch();

            if ($booking && in_array($booking['status'], ['pending', 'confirmed'])) {
                // 2. อัปเดตสถานะการจองเป็น 'cancelled'
                $stmt_cancel = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?");
                $stmt_cancel->execute([$booking_id_to_cancel]);

                // 3. คืนตารางเวลาให้ว่าง (ถ้าเวลายังไม่ผ่านไป)
                if ($booking['schedule_id']) {
                    $stmt_free_schedule = $pdo->prepare(
                        "UPDATE schedules SET is_booked = 0, booked_by_customer_id = NULL 
                         WHERE id = ? AND start_time > NOW()"
                    );
                    $stmt_free_schedule->execute([$booking['schedule_id']]);
                }
                
                $pdo->commit();
                $_SESSION['booking_message'] = 'การจอง #' . htmlspecialchars($booking_id_to_cancel) . ' ถูกยกเลิกเรียบร้อยแล้ว';
                $_SESSION['booking_message_type'] = 'success';

            } else {
                throw new Exception('ไม่สามารถยกเลิกการจองนี้ได้ (อาจถูกยกเลิกไปแล้วหรือเลยเวลาที่กำหนด)');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['booking_message'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
            $_SESSION['booking_message_type'] = 'error';
        }
        
        // Redirect เพื่อป้องกันการส่งฟอร์มซ้ำ
        header('Location: my_bookings.php');
        exit();
    }
}

// --- ส่วนจัดการการกรองข้อมูล ---
$status_filter = $_GET['status'] ?? 'all';

// --- ดึงข้อมูลสรุป ---
$all_bookings_stmt = $pdo->prepare("
    SELECT b.status, s.start_time 
    FROM bookings b 
    LEFT JOIN schedules s ON b.schedule_id = s.id 
    WHERE b.customer_id = ?");
$all_bookings_stmt->execute([$customer_id]);
$all_bookings_data = $all_bookings_stmt->fetchAll();

$total_bookings_count = count($all_bookings_data);
$upcoming_bookings_count = 0;
foreach ($all_bookings_data as $booking) {
    if ($booking['status'] === 'confirmed' && !empty($booking['start_time']) && strtotime($booking['start_time']) > time()) {
        $upcoming_bookings_count++;
    }
}

// --- ดึงข้อมูลการจองตาม Filter ---
$sql = "
    SELECT 
        b.id,
        b.status,
        b.total_price,
        c.course_name,
        t.full_name AS trainer_name,
        s.start_time
    FROM bookings AS b
    JOIN courses AS c ON b.course_id = c.id
    JOIN users AS t ON b.trainer_id = t.id
    LEFT JOIN schedules AS s ON b.schedule_id = s.id
    WHERE b.customer_id = ?
";

$params = [$customer_id];
if ($status_filter !== 'all' && !empty($status_filter)) {
    $sql .= " AND b.status = ? ";
    $params[] = $status_filter;
}
$sql .= " ORDER BY b.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

// --- ดึงข้อความแจ้งเตือนจาก Session ---
if (isset($_SESSION['booking_message'])) {
    $message = $_SESSION['booking_message'];
    $message_type = $_SESSION['booking_message_type'];
    unset($_SESSION['booking_message'], $_SESSION['booking_message_type']);
}

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ประวัติการจองของฉัน - FitConnect</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .message-box { padding: 15px; margin-bottom: 20px; border-radius: 8px; }
        .message-box.success { background-color: #d4edda; color: #155724; border-left: 5px solid #28a745; }
        .message-box.error { background-color: #f8d7da; color: #721c24; border-left: 5px solid #dc3545; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background-color: #fff; padding: 25px; border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05); text-align: center;
        }
        .stat-card .stat-number { font-size: 2.5em; font-weight: 700; color: var(--primary-color); margin: 0; }
        .stat-card .stat-label { margin: 5px 0 0 0; color: var(--text-light); }

        .filter-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
        }
        .filter-tabs a {
            padding: 10px 20px;
            text-decoration: none;
            color: var(--text-light);
            font-weight: 500;
            border-bottom: 3px solid transparent;
            transition: all 0.2s ease;
        }
        .filter-tabs a.active, .filter-tabs a:hover {
            color: var(--primary-color);
            border-bottom-color: var(--primary-color);
        }

        .booking-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background-color: #fff;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .booking-table th, .booking-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        .booking-table th { background-color: #f8f9fa; font-weight: 600; font-size: 0.9em; }
        .booking-table tbody tr:hover {
            background-color: #f8f9fa;
        }
        .no-bookings-placeholder {
            text-align: center;
            padding: 50px;
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .no-bookings-placeholder i { font-size: 4em; color: #e0e0e0; margin-bottom: 20px; }
        .no-bookings-placeholder p { font-size: 1.2em; color: var(--text-light); margin: 0; }
    </style>
</head>
<body class="page-background">

    <header class="main-header scrolled">
        <div class="container">
            <nav class="navbar">
                <a href="index.php" class="brand">FitConnect</a>
                <div class="nav-right">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <span>สวัสดี, <?= htmlspecialchars($_SESSION['full_name']) ?>!</span>
                        <a href="my_bookings.php">การจองของฉัน</a>
                        <a href="edit_profile.php">แก้ไขโปรไฟล์</a>
                        <a href="logout.php" class="nav-button-secondary" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?');">ออกจากระบบ</a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    </header>

    <div class="page-container">
        <h1><i class="fas fa-history"></i> ประวัติการจองของฉัน</h1>

        <?php if ($message): ?>
            <div class="message-box <?= $message_type ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <p class="stat-number"><?= $total_bookings_count ?></p>
                <p class="stat-label">การจองทั้งหมด</p>
            </div>
            <div class="stat-card">
                <p class="stat-number"><?= $upcoming_bookings_count ?></p>
                <p class="stat-label">การจองที่กำลังจะมาถึง</p>
            </div>
        </div>

        <div class="filter-tabs">
            <a href="?status=all" class="<?= $status_filter === 'all' ? 'active' : '' ?>">ทั้งหมด</a>
            <a href="?status=pending" class="<?= $status_filter === 'pending' ? 'active' : '' ?>">รอดำเนินการ</a>
            <a href="?status=confirmed" class="<?= $status_filter === 'confirmed' ? 'active' : '' ?>">ยืนยันแล้ว</a>
            <a href="?status=cancelled" class="<?= $status_filter === 'cancelled' ? 'active' : '' ?>">ยกเลิกแล้ว</a>
        </div>

        <?php if (count($bookings) > 0): ?>
            <table class="booking-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>คอร์ส</th>
                        <th>เทรนเนอร์</th>
                        <th>วัน/เวลา</th>
                        <th>ราคา</th>
                        <th>สถานะ</th>
                        <th>จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td>#<?= htmlspecialchars($booking['id']) ?></td>
                            <td><?= htmlspecialchars($booking['course_name']) ?></td>
                            <td><?= htmlspecialchars($booking['trainer_name']) ?></td>
                            <td><?= $booking['start_time'] ? date('d M Y, H:i', strtotime($booking['start_time'])) : 'N/A' ?></td>
                            <td><?= number_format($booking['total_price'], 2) ?></td>
                            <td>
                                <span class="status-tag status-<?= htmlspecialchars($booking['status']) ?>">
                                    <?= htmlspecialchars(ucfirst($booking['status'])) ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                // เงื่อนไข: แสดงปุ่มยกเลิกถ้าสถานะเป็น pending หรือ confirmed และเวลายังไม่ผ่านไป
                                $can_cancel = in_array($booking['status'], ['pending', 'confirmed']) && strtotime($booking['start_time']) > time();
                                if ($can_cancel):
                                ?>
                                    <form method="POST" onsubmit="return confirm('คุณแน่ใจหรือไม่ว่าต้องการยกเลิกการจองนี้?');">
                                        <input type="hidden" name="action" value="cancel_booking">
                                        <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                        <button type="submit" class="cancel-button">ยกเลิก</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="no-bookings-placeholder">
                <i class="fas fa-calendar-times"></i>
                <p>ไม่พบรายการจองที่ตรงกับเงื่อนไข</p>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>
