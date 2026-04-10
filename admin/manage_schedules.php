<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$message = '';
$message_type = '';

// --- ดึงข้อความแจ้งเตือนจาก Session (สำหรับ PRG Pattern) ---
if (isset($_SESSION['form_message'])) {
    $message = $_SESSION['form_message'];
    $message_type = $_SESSION['form_message_type'];
    unset($_SESSION['form_message'], $_SESSION['form_message_type']);
}

// --- ส่วนจัดการการเพิ่มตารางเวลา (จาก Modal) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_schedule') {
    $new_trainer_id = $_POST['new_trainer_id'];
    $new_start_time = $_POST['new_start_time'];
    $new_end_time = $_POST['new_end_time'];

    if (!empty($new_trainer_id) && !empty($new_start_time) && !empty($new_end_time) && $new_start_time < $new_end_time) {
        try {
            $sql = "INSERT INTO schedules (trainer_id, start_time, end_time) VALUES (?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$new_trainer_id, $new_start_time, $new_end_time]);
            $_SESSION['form_message'] = "เพิ่มตารางเวลาใหม่เรียบร้อยแล้ว";
            $_SESSION['form_message_type'] = "success";
        } catch (PDOException $e) {
            $_SESSION['form_message'] = "เกิดข้อผิดพลาดฐานข้อมูล: " . $e->getMessage();
            $_SESSION['form_message_type'] = "error";
        }
    } else {
        $_SESSION['form_message'] = "ข้อมูลไม่ถูกต้อง กรุณาเลือกเทรนเนอร์และตรวจสอบว่าเวลาสิ้นสุดต้องอยู่หลังเวลาเริ่มต้น";
        $_SESSION['form_message_type'] = "error";
    }
    // Redirect เพื่อป้องกันการส่งฟอร์มซ้ำเมื่อรีเฟรช
    header('Location: manage_schedules.php');
    exit();
}

// --- ส่วนจัดการการลบตารางเวลา ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_schedule') {
    $schedule_id_to_delete = $_POST['schedule_id'];

    try {
        // ลบเฉพาะตารางเวลาที่ยังไม่ถูกจอง เพื่อความปลอดภัย
        $sql = "DELETE FROM schedules WHERE id = ? AND is_booked = 0";
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute([$schedule_id_to_delete]) && $stmt->rowCount() > 0) {
            $_SESSION['form_message'] = "ลบตารางเวลา ID: " . htmlspecialchars($schedule_id_to_delete) . " เรียบร้อยแล้ว";
            $_SESSION['form_message_type'] = "success";
        } else {
            $_SESSION['form_message'] = "ไม่สามารถลบตารางเวลาได้ อาจเนื่องจากถูกจองไปแล้วหรือไม่มีอยู่";
            $_SESSION['form_message_type'] = "error";
        }
    } catch (PDOException $e) {
        $_SESSION['form_message'] = "เกิดข้อผิดพลาดฐานข้อมูล: " . $e->getMessage();
        $_SESSION['form_message_type'] = "error";
    }
    // Redirect เพื่อป้องกันการส่งฟอร์มซ้ำเมื่อรีเฟรช
    header('Location: manage_schedules.php');
    exit();
}

// --- ดึงข้อมูลสำหรับ Filter ---
$trainers_stmt = $pdo->query("SELECT id, full_name FROM users WHERE role = 'trainer' ORDER BY full_name ASC");
$all_trainers = $trainers_stmt->fetchAll();

// --- ส่วนจัดการการค้นหาและกรองข้อมูล ---
$trainer_filter = isset($_GET['trainer_id']) && is_numeric($_GET['trainer_id']) ? (int)$_GET['trainer_id'] : '';
$status_filter = isset($_GET['status']) && $_GET['status'] !== '' ? $_GET['status'] : '';
$start_date_filter = $_GET['start_date'] ?? '';
$end_date_filter = $_GET['end_date'] ?? '';

$where_conditions = [];
$params = [];

if (!empty($trainer_filter)) {
    $where_conditions[] = "s.trainer_id = ?";
    $params[] = $trainer_filter;
}
if ($status_filter !== '') {
    $where_conditions[] = "s.is_booked = ?";
    $params[] = $status_filter;
}
if (!empty($start_date_filter)) {
    $where_conditions[] = "DATE(s.start_time) >= ?";
    $params[] = $start_date_filter;
}
if (!empty($end_date_filter)) {
    $where_conditions[] = "DATE(s.start_time) <= ?";
    $params[] = $end_date_filter;
}

$where_sql = '';
if (!empty($where_conditions)) {
    $where_sql = " WHERE " . implode(' AND ', $where_conditions);
}

// --- ส่วนจัดการ Pagination ---
$count_sql = "SELECT COUNT(s.id) FROM schedules s" . $where_sql;
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();

$items_per_page = 20;
$total_pages = ceil($total_items / $items_per_page);
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $items_per_page;

// --- ดึงข้อมูลตารางเวลาสำหรับหน้าปัจจุบัน ---
$schedules_sql = "
    SELECT 
        s.id, s.start_time, s.end_time, s.is_booked,
        t.full_name AS trainer_name,
        c.full_name AS customer_name
    FROM schedules s
    JOIN users t ON s.trainer_id = t.id
    LEFT JOIN users c ON s.booked_by_customer_id = c.id
    " . $where_sql . "
    ORDER BY s.start_time DESC LIMIT ? OFFSET ?
";

$stmt_schedules = $pdo->prepare($schedules_sql);

$param_index = 1;
foreach ($params as $param) {
    $stmt_schedules->bindValue($param_index++, $param);
}
$stmt_schedules->bindValue($param_index++, $items_per_page, PDO::PARAM_INT);
$stmt_schedules->bindValue($param_index++, $offset, PDO::PARAM_INT);

$stmt_schedules->execute();
$schedules = $stmt_schedules->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>จัดการตารางเวลาทั้งหมด</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* --- Admin Layout --- */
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
        h1 { color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em; border-bottom: 2px solid #eee; padding-bottom: 10px; display: flex; align-items: center; }
        h1 .fas { margin-right: 15px; color: var(--primary-color); font-size: 0.9em; }
        .filter-container { background-color: #fff; padding: 20px; border-radius: 12px; margin-bottom: 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .filter-form { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
        .filter-form .form-group { display: flex; flex-direction: column; }
        .filter-form label { font-weight: 500; margin-bottom: 5px; font-size: 0.9em; color: var(--text-light); }
        .filter-form input, .filter-form select { padding: 8px 12px; border: 1px solid #ccc; border-radius: 8px; font-family: 'Kanit', sans-serif; font-size: 1em; }
        .filter-form .btn { padding: 10px 20px; }
        .filter-form .btn-secondary { background-color: #6c757d; color: #fff; }
        .filter-form .btn-secondary:hover { background-color: #5a6268; }
        .table-container { background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #ddd; font-size: 0.95em; }
        th { background-color: #f8f9fa; font-weight: 600; font-size: 0.9em; }
        tbody tr:hover { background-color: #f8f9fa; }
        .status-tag { padding: 5px 10px; border-radius: 12px; font-weight: 600; font-size: 0.85em; }
        .status-available { background-color: #c8e6c9; color: #4caf50; }
        .status-booked { background-color: #ffcdd2; color: #f44336; }
        .pagination { display: flex; justify-content: center; align-items: center; margin-top: 30px; gap: 5px; }
        .pagination a, .pagination span { text-decoration: none; padding: 8px 15px; border: 1px solid #ddd; color: var(--primary-color); background-color: #fff; border-radius: 5px; }
        .pagination .current { background-color: var(--primary-color); color: #fff; border-color: var(--primary-color); }
        .pagination .disabled { color: #aaa; background-color: #f8f9fa; cursor: not-allowed; }
        .message-box { padding: 15px; margin-bottom: 20px; border-radius: 8px; }
        .message-box.success { background-color: #d4edda; color: #155724; border-left: 5px solid #28a745; }
        .message-box.error { background-color: #f8d7da; color: #721c24; border-left: 5px solid #dc3545; }
        .action-cell { min-width: 100px; text-align: center; }
        .delete-btn {
            background-color: #e74c3c; color: #fff; padding: 6px 12px;
            border: none; border-radius: 6px; cursor: pointer;
            font-size: 0.9em; transition: background-color 0.2s;
        }
        .delete-btn:hover { background-color: #c0392b; }
        .delete-btn i { margin-right: 5px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .add-schedule-btn {
            background-color: var(--primary-color);
            color: white; padding: 10px 20px; border-radius: 8px;
            text-decoration: none; border: none; cursor: pointer;
            transition: all 0.2s ease;
        }
        .add-schedule-btn:hover { background-color: var(--primary-hover); transform: translateY(-1px); }

        /* --- Modal Styles --- */
        .modal {
            display: none; position: fixed; z-index: 1050; left: 0; top: 0;
            width: 100%; height: 100%; overflow: auto;
            background-color: rgba(0,0,0,0.5);
            justify-content: center; align-items: center;
        }
        .modal-content {
            background-color: #fff; margin: auto; padding: 30px;
            border-radius: 15px; box-shadow: 0 5px 25px rgba(0,0,0,0.2);
            max-width: 500px; width: 90%;
            position: relative; animation: slide-down 0.3s ease-out;
        }
        @keyframes slide-down { from { transform: translateY(-50px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .modal-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 20px; }
        .modal-header h2 { margin: 0; font-size: 1.5em; }
        .modal-body .form-group { margin-bottom: 20px; }
        .modal-body .form-group label { display: block; font-weight: 600; margin-bottom: 8px; }
        .modal-body .form-group input, .modal-body .form-group select { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px; font-size: 1em; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 15px; margin-top: 30px; border-top: 1px solid #eee; padding-top: 20px; }
        .btn { padding: 10px 24px; border-radius: 8px; text-decoration: none; font-weight: 600; cursor: pointer; border: none; }
        .btn-primary { background-color: var(--primary-color); color: #fff; }
        .btn-primary:hover { background-color: var(--primary-hover); }
        .btn-secondary { background-color: #6c757d; color: #fff; }
        .btn-secondary:hover { background-color: #5a6268; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="header-actions">
                <h1><i class="fas fa-calendar-alt"></i> จัดการตารางเวลาทั้งหมด</h1>
                <button id="addScheduleBtn" class="add-schedule-btn"><i class="fas fa-plus"></i> เพิ่มตารางเวลา</button>
            </div>

            <?php if ($message): ?>
                <div class="message-box <?= $message_type ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="filter-container">
                <form action="manage_schedules.php" method="GET" class="filter-form">
                    <div class="form-group">
                        <label for="trainer_id">เทรนเนอร์</label>
                        <select id="trainer_id" name="trainer_id">
                            <option value="">ทั้งหมด</option>
                            <?php foreach ($all_trainers as $trainer): ?>
                                <option value="<?= $trainer['id'] ?>" <?= ($trainer_filter == $trainer['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($trainer['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="status">สถานะ</label>
                        <select id="status" name="status">
                            <option value="">ทั้งหมด</option>
                            <option value="0" <?= ($status_filter === '0') ? 'selected' : '' ?>>ว่าง</option>
                            <option value="1" <?= ($status_filter === '1') ? 'selected' : '' ?>>ถูกจองแล้ว</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="start_date">จากวันที่</label>
                        <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($start_date_filter) ?>">
                    </div>
                    <div class="form-group">
                        <label for="end_date">ถึงวันที่</label>
                        <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date_filter) ?>">
                    </div>
                    <div style="align-self: flex-end;">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> กรอง</button>
                        <a href="manage_schedules.php" class="btn btn-secondary"><i class="fas fa-undo"></i> ล้าง</a>
                    </div>
                </form>
            </div>

            <p style="color: var(--text-light); margin-bottom: 20px;">พบทั้งหมด <?= $total_items ?> รายการ</p>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>เทรนเนอร์</th>
                            <th>เวลาเริ่มต้น</th>
                            <th>เวลาสิ้นสุด</th>
                            <th>สถานะ</th>
                            <th>จองโดย</th>
                            <th style="text-align: center;">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($schedules) > 0): ?>
                            <?php foreach ($schedules as $schedule): ?>
                                <tr>
                                    <td><?= htmlspecialchars($schedule['id']) ?></td>
                                    <td><?= htmlspecialchars($schedule['trainer_name']) ?></td>
                                    <td><?= date('d M Y, H:i', strtotime($schedule['start_time'])) ?></td>
                                    <td><?= date('d M Y, H:i', strtotime($schedule['end_time'])) ?></td>
                                    <td>
                                        <?php if ($schedule['is_booked']): ?>
                                            <span class="status-tag status-booked">ถูกจองแล้ว</span>
                                        <?php else: ?>
                                            <span class="status-tag status-available">ว่าง</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($schedule['customer_name'] ?? 'N/A') ?></td>
                                    <td class="action-cell">
                                        <?php if (!$schedule['is_booked']): ?>
                                            <form action="manage_schedules.php" method="POST" onsubmit="return confirm('คุณแน่ใจหรือไม่ว่าต้องการลบตารางเวลานี้?');" style="display: inline;">
                                                <input type="hidden" name="action" value="delete_schedule">
                                                <input type="hidden" name="schedule_id" value="<?= $schedule['id'] ?>">
                                                <button type="submit" class="delete-btn"><i class="fas fa-trash-alt"></i> ลบ</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" style="text-align: center; padding: 20px;">ไม่พบตารางเวลาที่ตรงกับเงื่อนไข</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Links -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php
                $url_params = http_build_query(['trainer_id' => $trainer_filter, 'status' => $status_filter, 'start_date' => $start_date_filter, 'end_date' => $end_date_filter]);
                ?>
                <?php if ($current_page > 1): ?>
                    <a href="?page=<?= $current_page - 1 ?>&<?= $url_params ?>">&laquo; ก่อนหน้า</a>
                <?php else: ?>
                    <span class="disabled">&laquo; ก่อนหน้า</span>
                <?php endif; ?>

                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <?php if ($i == $current_page): ?>
                        <span class="current"><?= $i ?></span>
                    <?php else: ?>
                        <a href="?page=<?= $i ?>&<?= $url_params ?>"><?= $i ?></a>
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

    <!-- Add Schedule Modal -->
    <div id="addScheduleModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-plus-circle" style="color: var(--primary-color); margin-right: 10px;"></i>เพิ่มตารางเวลาใหม่</h2>
            </div>
            <form action="manage_schedules.php" method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_schedule">
                    <div class="form-group">
                        <label for="new_trainer_id">เลือกเทรนเนอร์</label>
                        <select id="new_trainer_id" name="new_trainer_id" required>
                            <option value="">-- กรุณาเลือก --</option>
                            <?php foreach ($all_trainers as $trainer): ?>
                                <option value="<?= $trainer['id'] ?>"><?= htmlspecialchars($trainer['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="new_start_time">เวลาเริ่มต้น</label>
                        <input type="datetime-local" id="new_start_time" name="new_start_time" required>
                    </div>
                    <div class="form-group">
                        <label for="new_end_time">เวลาสิ้นสุด</label>
                        <input type="datetime-local" id="new_end_time" name="new_end_time" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" id="cancelAddBtn" class="btn btn-secondary">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึก</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('addScheduleModal');
            const openBtn = document.getElementById('addScheduleBtn');
            const cancelBtn = document.getElementById('cancelAddBtn');

            if (openBtn) { openBtn.onclick = function() { modal.style.display = 'flex'; } }
            if (cancelBtn) { cancelBtn.onclick = function() { modal.style.display = 'none'; } }

            window.onclick = function(event) {
                if (event.target == modal) {
                    modal.style.display = 'none';
                }
            }
        });
    </script>
</body>
</html>