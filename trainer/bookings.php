<?php
require 'includes/auth_check.php'; // ตรวจสอบสิทธิ์
require '../includes/db_connect.php'; 

$trainer_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// จัดการคำสั่งจากเทรนเนอร์ (ยืนยัน/ยกเลิก)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_id'], $_POST['action'])) {
    $booking_id = $_POST['booking_id'];
    $action = $_POST['action'];

    try {
        // ตรวจสอบก่อนว่าการจองนี้เป็นของเทรนเนอร์จริงหรือไม่
        $stmt_verify = $pdo->prepare("SELECT schedule_id FROM bookings WHERE id = ? AND trainer_id = ?");
        $stmt_verify->execute([$booking_id, $trainer_id]);
        $booking_data = $stmt_verify->fetch();

        if (!$booking_data) {
            throw new Exception("คุณไม่มีสิทธิ์จัดการการจองนี้");
        }

        $pdo->beginTransaction();

        if ($action === 'confirm') {
            // A. ยืนยันการจอง: อัปเดตสถานะเป็น 'confirmed' และ payment_status เป็น 'paid'
            $stmt = $pdo->prepare("UPDATE bookings SET status = 'confirmed', payment_status = 'paid' WHERE id = ? AND status = 'pending'");
            $stmt->execute([$booking_id]);
            $message = 'ยืนยันการจอง #' . htmlspecialchars($booking_id) . ' เรียบร้อยแล้ว';
            $message_type = 'success';
        
        } elseif ($action === 'cancel') {
            // B. ยกเลิกการจอง: อัปเดตสถานะเป็น 'cancelled' และคืนตารางเวลา
            $stmt_cancel = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ? AND status IN ('pending', 'confirmed')");
            $stmt_cancel->execute([$booking_id]);
            
            // คืนตารางเวลาให้ว่าง
            $schedule_id = $booking_data['schedule_id'];
            if ($schedule_id) {
                // คืนตารางเวลาให้ว่าง (ถ้าเวลายังไม่ผ่านไป)
                $stmt_free_schedule = $pdo->prepare(
                    "UPDATE schedules SET is_booked = 0, booked_by_customer_id = NULL 
                     WHERE id = ? AND start_time > NOW()"
                );
                $stmt_free_schedule->execute([$schedule_id]);
            }

            $message = 'ยกเลิกการจอง #' . htmlspecialchars($booking_id) . ' เรียบร้อยแล้ว';
            $message_type = 'success';
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// --- ส่วนจัดการการค้นหาและกรองข้อมูล ---
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';

$where_conditions = ["b.trainer_id = ?"];
$params = [$trainer_id];

if (!empty($status_filter)) {
    $where_conditions[] = "b.status = ?";
    $params[] = $status_filter;
}

$where_sql = " WHERE " . implode(' AND ', $where_conditions);

// --- ดึงข้อมูลการจอง ---
$bookings_sql = "
    SELECT 
        b.id, b.status, b.payment_method, b.payment_slip_url, b.total_price,
        u_customer.full_name AS customer_name,
        c.course_name,
        s.start_time
    FROM bookings b
    JOIN users u_customer ON b.customer_id = u_customer.id
    JOIN courses c ON b.course_id = c.id
    LEFT JOIN schedules s ON b.schedule_id = s.id
    " . $where_sql . "
    ORDER BY b.created_at DESC
";

$stmt_bookings = $pdo->prepare($bookings_sql);
$stmt_bookings->execute($params);
$bookings = $stmt_bookings->fetchAll();

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>จัดการการจองของฉัน</title>
    <link rel="stylesheet" href="../assets/css/style.css"> 
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* --- Admin/Trainer Layout --- */
        *, *::before, *::after { box-sizing: border-box; }
        body { background-color: var(--background-grey); margin: 0; font-family: 'Kanit', sans-serif; }
        .dashboard-wrapper { display: flex; min-height: 100vh; }
        .sidebar {
            width: 260px; background-color: #fff; box-shadow: 2px 0 10px rgba(0,0,0,0.05);
            display: flex; flex-direction: column; padding: 20px; position: fixed; height: 100%;
        }
        .sidebar-header { text-align: center; padding-bottom: 20px; border-bottom: 1px solid #eee; margin-bottom: 20px; }
        .sidebar-header h2 { font-size: 1.5em; color: var(--primary-color); margin: 0; }
        .sidebar-nav { flex-grow: 1; }
        .sidebar-nav a {
            display: flex; align-items: center; padding: 12px 15px; color: var(--text-dark);
            text-decoration: none; border-radius: 8px; margin-bottom: 8px; transition: background-color 0.2s, color 0.2s;
        }
        .sidebar-nav a:hover, .sidebar-nav a.active { background-color: var(--primary-color); color: #fff; }
        .sidebar-nav a i { width: 30px; text-align: center; font-size: 1.1em; }
        .sidebar-footer { text-align: center; }
        .logout-link { color: var(--text-light); text-decoration: none; }
        .main-content { margin-left: 260px; flex-grow: 1; padding: 40px; }
        @media (max-width: 992px) {
            .sidebar { position: static; width: 100%; height: auto; box-shadow: none; }
            .main-content { margin-left: 0; }
            .dashboard-wrapper { flex-direction: column; }
        }
        /* --- Page Specific Styles --- */
        h1 { 
            color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em; 
            border-bottom: 2px solid #eee; padding-bottom: 10px; 
        }
        h1 .fas { margin-right: 15px; }
        .filter-tabs { display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 1px solid var(--border-color); }
        .filter-tabs a { padding: 10px 20px; text-decoration: none; color: var(--text-light); font-weight: 500; border-bottom: 3px solid transparent; transition: all 0.2s ease; }
        .filter-tabs a.active, .filter-tabs a:hover { color: var(--primary-color); border-bottom-color: var(--primary-color); }
        .table-container { background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #ddd; font-size: 0.95em; }
        th { background-color: #f8f9fa; font-weight: 600; }
        tbody tr:hover { background-color: #f8f9fa; }
        .action-button { padding: 6px 12px; border: none; border-radius: 6px; cursor: pointer; font-size: 0.9em; color: #fff; }
        .btn-confirm { background-color: #28a745; }
        .btn-cancel { background-color: #dc3545; margin-left: 5px; }
        .action-link { color: var(--primary-color); text-decoration: none; }
        .action-link:hover { text-decoration: underline; }
        .message-box { padding: 15px; margin-bottom: 20px; border-radius: 8px; }
        .message-box.success { background-color: #e6ffed; color: #28a745; border: 1px solid #28a745; }
        .message-box.error { background-color: #ffe6e6; color: #dc3545; border: 1px solid #dc3545; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <h1><i class="fas fa-calendar-check"></i> จัดการรายการจอง</h1>
            
            <div class="filter-tabs">
                <a href="?status=" class="<?= empty($status_filter) ? 'active' : '' ?>">ทั้งหมด</a>
                <a href="?status=pending" class="<?= $status_filter === 'pending' ? 'active' : '' ?>">รอดำเนินการ</a>
                <a href="?status=confirmed" class="<?= $status_filter === 'confirmed' ? 'active' : '' ?>">ยืนยันแล้ว</a>
                <a href="?status=cancelled" class="<?= $status_filter === 'cancelled' ? 'active' : '' ?>">ยกเลิกแล้ว</a>
            </div>

            <?php if ($message): ?>
                <div class="message-box <?= $message_type ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <p style="color: var(--text-light); margin-bottom: 20px;">พบทั้งหมด <?= count($bookings) ?> รายการ</p>
    
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>ลูกค้า</th>
                            <th>คอร์ส</th>
                            <th>วัน/เวลาเทรน</th>
                            <th>ยอดรวม</th>
                            <th>สถานะ</th>
                            <th>สลิป</th>
                            <th>จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($bookings) > 0): ?>
                            <?php foreach ($bookings as $booking): ?>
                                <tr>
                                    <td>#<?= htmlspecialchars($booking['id']) ?></td>
                                    <td><?= htmlspecialchars($booking['customer_name']) ?></td>
                                    <td><?= htmlspecialchars($booking['course_name']) ?></td>
                                    <td><?= $booking['start_time'] ? date('d M Y, H:i', strtotime($booking['start_time'])) . ' น.' : 'N/A' ?></td>
                                    <td><?= number_format($booking['total_price'], 2) ?></td>
                                    <td>
                                        <span class="status-tag status-<?= htmlspecialchars($booking['status']) ?>">
                                            <?= htmlspecialchars(ucfirst($booking['status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($booking['payment_slip_url']): ?>
                                            <a href="../<?= htmlspecialchars($booking['payment_slip_url']) ?>" target="_blank" class="action-link">
                                                <i class="fas fa-receipt"></i> ดูสลิป
                                            </a>
                                        <?php elseif ($booking['payment_method'] === 'credit_card'): ?>
                                            <span style="color: #6c757d;">บัตรเครดิต</span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($booking['status'] === 'pending' || $booking['status'] === 'confirmed'): ?>
                                        <form method="POST" onsubmit="return confirm('คุณแน่ใจหรือไม่ที่จะดำเนินการนี้?');" style="display: inline-block;">
                                            <input type="hidden" name="booking_id" value="<?= htmlspecialchars($booking['id']) ?>">
                                            
                                            <?php if ($booking['status'] === 'pending'): ?>
                                                <button type="submit" name="action" value="confirm" class="action-button btn-confirm">ยืนยัน</button>
                                            <?php endif; ?>
                                            
                                            <?php if ($booking['status'] !== 'cancelled'): ?>
                                                <button type="submit" name="action" value="cancel" class="action-button btn-cancel">ยกเลิก</button>
                                            <?php endif; ?>
                                        </form>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align: center; padding: 20px;">ไม่พบรายการจอง</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </main>
    </div>

</body>
</html>