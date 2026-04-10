<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$trainer_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// ส่วนจัดการคำขอ POST (เพิ่ม หรือ ลบ)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // กรณีเพิ่มตารางเวลาใหม่
    if (isset($_POST['action']) && $_POST['action'] === 'add_slot') {
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        if (!empty($start_time) && !empty($end_time) && $start_time < $end_time) {
            $sql = "INSERT INTO schedules (trainer_id, start_time, end_time, is_booked) VALUES (?, ?, ?, 0)";
            $pdo->prepare($sql)->execute([$trainer_id, $start_time, $end_time]);
            $_SESSION['success_message'] = "เพิ่มช่วงเวลาเรียบร้อยแล้ว";
            header("Location: manage_schedule.php");
            exit();
        } else {
            $message = "ข้อมูลไม่ถูกต้อง กรุณาตรวจสอบว่าเวลาสิ้นสุดต้องอยู่หลังเวลาเริ่มต้น";
            $message_type = "error";
        }
    }
    
    // กรณีลบตารางเวลา
    if (isset($_POST['action']) && $_POST['action'] === 'delete_slot') {
        $schedule_id = $_POST['schedule_id'];
        // ลบเฉพาะ slot ที่เป็นของตัวเองและยังไม่ถูกจองเท่านั้น
        $sql = "DELETE FROM schedules WHERE id = ? AND trainer_id = ? AND is_booked = 0";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([$schedule_id, $trainer_id]) && $stmt->rowCount() > 0) {
            $_SESSION['success_message'] = "ลบช่วงเวลาเรียบร้อยแล้ว";
            header("Location: manage_schedule.php");
            exit();
        } else {
            $message = "ไม่สามารถลบช่วงเวลานี้ได้ (อาจถูกจองไปแล้ว)";
            $message_type = "error";
        }
    }
}

// --- ดึงข้อความแจ้งเตือนจาก Session (ถ้ามี) ---
if (isset($_SESSION['success_message'])) {
    $message = $_SESSION['success_message'];
    $message_type = 'success';
    unset($_SESSION['success_message']); // ลบข้อความออกหลังจากแสดงผล
}

// ดึงข้อมูลตารางเวลาทั้งหมดของเทรนเนอร์คนนี้
$stmt = $pdo->prepare("SELECT * FROM schedules WHERE trainer_id = ? ORDER BY start_time DESC");
$stmt->execute([$trainer_id]);
$schedules = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>จัดการตารางเวลา</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* --- Trainer Layout --- */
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
        h1 { color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em; border-bottom: 2px solid #eee; padding-bottom: 10px; }
        h1 .fas { margin-right: 15px; color: var(--primary-color); }
        .content-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 30px; }
        .form-container { background-color: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .form-container h2 { margin-top: 0; font-size: 1.3em; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; }
        .form-group input { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px; }
        .table-container { background-color: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .schedule-table { width: 100%; border-collapse: collapse; }
        .schedule-table th, .schedule-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; }
        .schedule-table th { background-color: #f8f9fa; font-weight: 600; font-size: 0.9em; }
        .schedule-table tbody tr:hover { background-color: #f8f9fa; }
        .status-tag { display: inline-block; padding: 5px 12px; border-radius: 20px; font-weight: bold; font-size: 0.85em; }
        .status-available { background-color: #d4edda; color: #155724; } /* Green */
        .status-booked { background-color: #f8d7da; color: #721c24; } /* Red */
        .delete-btn { background:none; border:none; color:#dc3545; cursor:pointer; font-size:1.1em; }
        .message-box { padding: 15px; margin-bottom: 20px; border-radius: 8px; }
        .message-box.success { background-color: #e6ffed; color: #28a745; border: 1px solid #28a745; }
        .message-box.error { background-color: #ffe6e6; color: #dc3545; border: 1px solid #dc3545; }
        @media (max-width: 1024px) { .content-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php require 'includes/sidebar.php'; ?>

    <main class="main-content">
        <h1><i class="fas fa-calendar-alt"></i> จัดการตารางเวลา</h1>

        <?php if ($message): ?>
            <div class="message-box <?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="content-grid">
            <div class="form-container">
                <h2><i class="fas fa-plus-circle"></i> เพิ่มช่วงเวลาที่ว่าง</h2>
                <form action="manage_schedule.php" method="POST">
                    <input type="hidden" name="action" value="add_slot">
                    <div class="form-group">
                        <label for="start_time">เวลาเริ่มต้น</label>
                        <input type="datetime-local" name="start_time" required>
                    </div>
                    <div class="form-group">
                        <label for="end_time">เวลาสิ้นสุด</label>
                        <input type="datetime-local" name="end_time" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width: 100%;"><i class="fas fa-plus"></i> เพิ่มเวลา</button>
                </form>
            </div>

            <div class="table-container">
                <h2><i class="fas fa-list-ul"></i> ตารางเวลาทั้งหมดของคุณ</h2>
                <table class="schedule-table">
                    <thead>
                        <tr>
                            <th>เวลาเริ่มต้น</th>
                            <th>เวลาสิ้นสุด</th>
                            <th>สถานะ</th>
                            <th>จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($schedules) > 0): ?>
                            <?php foreach($schedules as $slot): ?>
                            <tr>
                                <td><?= date('d M Y, H:i', strtotime($slot['start_time'])) ?></td>
                                <td><?= date('d M Y, H:i', strtotime($slot['end_time'])) ?></td>
                                <td>
                                    <?php if($slot['is_booked']): ?>
                                        <span class="status-tag status-booked">ถูกจองแล้ว</span>
                                    <?php else: ?>
                                        <span class="status-tag status-available">ว่าง</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!$slot['is_booked']): ?>
                                        <form action="manage_schedule.php" method="POST" onsubmit="return confirm('คุณแน่ใจหรือไม่ว่าต้องการลบช่วงเวลานี้?')">
                                            <input type="hidden" name="action" value="delete_slot">
                                            <input type="hidden" name="schedule_id" value="<?= $slot['id'] ?>">
                                            <button type="submit" class="delete-btn"><i class="fas fa-trash-alt"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" style="text-align: center; padding: 20px;">คุณยังไม่ได้กำหนดตารางเวลาที่ว่าง</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
</body>
</html>