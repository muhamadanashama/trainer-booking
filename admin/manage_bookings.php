<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php'; 

$message = '';
$message_type = '';

// จัดการคำสั่งจาก Admin (ยืนยัน/ยกเลิก)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_id'], $_POST['action'])) {
    $booking_id = $_POST['booking_id'];
    $action = $_POST['action'];

    try {
        $pdo->beginTransaction();

        if ($action === 'confirm') {
            // A. ยืนยันการจอง: อัปเดตสถานะเป็น 'confirmed'
            $stmt = $pdo->prepare("UPDATE bookings SET status = 'confirmed', payment_status = 'paid' WHERE id = ? AND status = 'pending'");
            $stmt->execute([$booking_id]);
            $message = 'ยืนยันการจอง #' . htmlspecialchars($booking_id) . ' เรียบร้อยแล้ว';
            $message_type = 'success';
        
        } elseif ($action === 'cancel') {
            // B. ยกเลิกการจอง: อัปเดตสถานะเป็น 'cancelled' และคืนตารางเวลา
            $stmt_cancel = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ? AND status IN ('pending', 'confirmed')");
            $stmt_cancel->execute([$booking_id]);
            
            // ดึง schedule_id เพื่อคืนตารางเวลา
            $stmt_get_schedule = $pdo->prepare("SELECT schedule_id FROM bookings WHERE id = ?");
            $stmt_get_schedule->execute([$booking_id]);
            $schedule_id = $stmt_get_schedule->fetchColumn();

            // คืนตารางเวลาให้ว่าง (ถ้าเวลายังไม่ผ่านไป)
            if ($schedule_id) {
                $stmt_free_schedule = $pdo->prepare(
                    "UPDATE schedules SET is_booked = 0, booked_by_customer_id = NULL 
                     WHERE id = ? AND start_time > NOW()"
                );
                $stmt_free_schedule->execute([$schedule_id]);
            }

            $message = 'ยกเลิกการจอง #' . htmlspecialchars($booking_id) . ' เรียบร้อยแล้ว';
            $message_type = 'error';
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = 'เกิดข้อผิดพลาดทางเทคนิค: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// --- ส่วนจัดการการค้นหาและกรองข้อมูล ---
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';

$where_conditions = [];
$params = [];

if (!empty($search_query)) {
    $where_conditions[] = "(u_customer.full_name LIKE ? OR u_trainer.full_name LIKE ? OR c.name LIKE ?)";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
}

if (!empty($status_filter)) {
    $where_conditions[] = "b.status = ?";
    $params[] = $status_filter;
}

$where_sql = '';
if (!empty($where_conditions)) {
    $where_sql = " WHERE " . implode(' AND ', $where_conditions);
}

// --- ส่วนจัดการ Pagination ---
$count_sql = "SELECT COUNT(b.id) FROM bookings b JOIN users u_trainer ON b.trainer_id = u_trainer.id JOIN users u_customer ON b.customer_id = u_customer.id JOIN courses c ON b.course_id = c.id" . $where_sql;
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();

$items_per_page = 15;
$total_pages = ceil($total_items / $items_per_page);
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $items_per_page;

// --- ดึงข้อมูลการจองสำหรับหน้าปัจจุบัน ---
$bookings_sql = "
    SELECT 
        b.id, b.status, b.payment_method, b.payment_slip_url, b.total_price,
        u_trainer.full_name AS trainer_name,
        u_customer.full_name AS customer_name,
        c.course_name,
        s.start_time,
        s.end_time
    FROM bookings b
    JOIN users u_trainer ON b.trainer_id = u_trainer.id
    JOIN users u_customer ON b.customer_id = u_customer.id
    JOIN courses c ON b.course_id = c.id
    LEFT JOIN schedules s ON b.schedule_id = s.id /* LEFT JOIN เพื่อป้องกัน Error ถ้า schedule_id เป็น NULL */
    " . $where_sql . "
    ORDER BY b.created_at DESC LIMIT ? OFFSET ?
";

$stmt_bookings = $pdo->prepare($bookings_sql);

// Bind search/filter parameters
$param_index = 1;
foreach ($params as $param) {
    $stmt_bookings->bindValue($param_index++, $param);
}

// Bind LIMIT and OFFSET parameters
$stmt_bookings->bindValue($param_index++, $items_per_page, PDO::PARAM_INT);
$stmt_bookings->bindValue($param_index++, $offset, PDO::PARAM_INT);

$stmt_bookings->execute();
$bookings = $stmt_bookings->fetchAll();

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>Admin - จัดการการจอง</title>
    <link rel="stylesheet" href="../assets/css/style.css"> 
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* --- Admin Layout (เหมือนหน้าอื่น) --- */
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
            .main-content { margin-left: 0; padding: 20px; }
            .dashboard-wrapper { flex-direction: column; }
        }
        /* --- Page Specific Styles --- */
        h1 {
            color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em;
            border-bottom: 2px solid #eee; padding-bottom: 10px;
        }
        h1 .fas { margin-right: 15px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px; }
        .filter-form { display: flex; align-items: center; gap: 10px; }
        .filter-form input, .filter-form select {
            padding: 10px 15px; border: 1px solid #ccc; border-radius: 8px;
            font-family: 'Kanit', sans-serif;
        }
        .filter-form button {
            padding: 10px 15px; border: none; background-color: var(--secondary-color);
            color: white; border-radius: 8px; cursor: pointer;
        }
        .clear-filter-btn { color: var(--text-light); text-decoration: none; font-size: 0.9em; }

        .table-container { background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 900px; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #ddd; font-size: 0.95em; }
        th { background-color: #f8f9fa; font-weight: 600; font-size: 0.9em; }
        tbody tr:hover { background-color: #f8f9fa; }
        .status-tag { padding: 5px 10px; border-radius: 12px; font-weight: 600; font-size: 0.85em; color: #fff; }
        .status-pending { background-color: #ffe0b2; color: #ff9800; }
        .status-confirmed { background-color: #c8e6c9; color: #4caf50; }
        .status-cancelled { background-color: #ffcdd2; color: #f44336; }
        .action-button { padding: 6px 12px; border: none; border-radius: 6px; cursor: pointer; font-size: 0.9em; transition: all 0.2s; color: #fff; }
        .btn-confirm { background-color: #28a745; }
        .btn-confirm:hover { background-color: #218838; }
        .btn-cancel { background-color: #dc3545; margin-left: 5px; }
        .btn-cancel:hover { background-color: #c82333; }
        .action-link { color: var(--primary-color); text-decoration: none; }
        .action-link:hover { text-decoration: underline; }
        .message-box { padding: 15px; margin-bottom: 20px; border-radius: 8px; }
        .message-box.success { background-color: #e6ffed; color: #28a745; border: 1px solid #28a745; }
        .message-box.error { background-color: #ffe6e6; color: #dc3545; border: 1px solid #dc3545; }
        .pagination { display: flex; justify-content: center; align-items: center; margin-top: 30px; gap: 5px; }
        .pagination a, .pagination span { text-decoration: none; padding: 8px 15px; border: 1px solid #ddd; color: var(--primary-color); background-color: #fff; border-radius: 5px; transition: background-color 0.2s, color 0.2s; }
        .pagination a:hover { background-color: #f0f0f0; }
        .pagination .current { background-color: var(--primary-color); color: #fff; border-color: var(--primary-color); font-weight: 600; }
        .pagination .disabled { color: #aaa; background-color: #f8f9fa; cursor: not-allowed; }
        .pagination .dots { border: none; background: none; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <h1><i class="fas fa-calendar-check"></i> จัดการรายการจอง</h1>
            
            <div class="header-actions">
                <form action="manage_bookings.php" method="GET" class="filter-form">
                    <input type="text" name="search" placeholder="ค้นหาลูกค้า, เทรนเนอร์, คอร์ส..." value="<?= htmlspecialchars($search_query) ?>">
                    <select name="status">
                        <option value="">ทุกสถานะ</option>
                        <option value="pending" <?= ($status_filter === 'pending') ? 'selected' : '' ?>>รอดำเนินการ</option>
                        <option value="confirmed" <?= ($status_filter === 'confirmed') ? 'selected' : '' ?>>ยืนยันแล้ว</option>
                        <option value="cancelled" <?= ($status_filter === 'cancelled') ? 'selected' : '' ?>>ยกเลิกแล้ว</option>
                    </select>
                    <button type="submit"><i class="fas fa-filter"></i> กรอง</button>
                    <?php if (!empty($search_query) || !empty($status_filter)): ?>
                        <a href="manage_bookings.php" class="clear-filter-btn">ล้างตัวกรอง</a>
                    <?php endif; ?>
                </form>
            </div>

            <?php if ($message): ?>
                <div class="message-box <?= $message_type ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <p style="color: var(--text-light); margin-bottom: 20px;">พบทั้งหมด <?= $total_items ?> รายการ</p>
    
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>ลูกค้า</th>
                            <th>เทรนเนอร์</th>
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
                                    <td><?= htmlspecialchars($booking['id']) ?></td>
                                    <td><?= htmlspecialchars($booking['customer_name']) ?></td>
                                    <td><?= htmlspecialchars($booking['trainer_name']) ?></td>
                                    <td><?= htmlspecialchars($booking['course_name']) ?></td>
                                    <td><?= $booking['start_time'] ? date('H:i', strtotime($booking['start_time'])) . ' - ' . date('H:i', strtotime($booking['end_time'])) . ' น.' : 'N/A' ?></td>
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
                                            N/A
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" onsubmit="return confirm('คุณแน่ใจหรือไม่ที่จะดำเนินการนี้?');">
                                            <input type="hidden" name="booking_id" value="<?= htmlspecialchars($booking['id']) ?>">
                                            
                                            <?php if ($booking['status'] === 'pending'): ?>
                                                <button type="submit" name="action" value="confirm" class="action-button btn-confirm">ยืนยัน</button>
                                            <?php endif; ?>
                                            
                                            <?php if ($booking['status'] !== 'cancelled'): ?>
                                                <button type="submit" name="action" value="cancel" class="action-button btn-cancel">ยกเลิก</button>
                                            <?php endif; ?>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="9" style="text-align: center; padding: 20px;">ไม่พบรายการจองที่ตรงกับเงื่อนไข</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Links -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php
                $url_params = http_build_query(['search' => $search_query, 'status' => $status_filter]);
                ?>
                <?php if ($current_page > 1): ?>
                    <a href="?page=<?= $current_page - 1 ?>&<?= $url_params ?>">&laquo; ก่อนหน้า</a>
                <?php else: ?>
                    <span class="disabled">&laquo; ก่อนหน้า</span>
                <?php endif; ?>

                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <?php if ($i == 1 || $i == $total_pages || ($i >= $current_page - 2 && $i <= $current_page + 2)): ?>
                        <?php if ($i == $current_page): ?>
                            <span class="current"><?= $i ?></span>
                        <?php else: ?>
                            <a href="?page=<?= $i ?>&<?= $url_params ?>"><?= $i ?></a>
                        <?php endif; ?>
                    <?php elseif (($i == $current_page - 3) || ($i == $current_page + 3)): ?>
                        <span class="dots">...</span>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($current_page < $total_pages): ?>
                    <a href="?page=<?= $current_page + 1 ?>&<?= $url_params ?>">ต่อไป &raquo;</a>
                <?php else: ?>
                    <span class="disabled">ต่อไป &raquo;</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </main>
    </div>

</body>
</html>