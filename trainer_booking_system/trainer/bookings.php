<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$trainer_id = $_SESSION['user_id'];

// 2. ดึงข้อมูลการจองทั้งหมดที่เกี่ยวกับเทรนเนอร์คนนี้
$sql = "
    SELECT 
        b.id,
        b.booking_date,
        b.status,
        c.course_name,
        u.full_name AS customer_name,
        s.start_time,
        s.end_time
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN courses c ON b.course_id = c.id
    LEFT JOIN schedules s ON b.schedule_id = s.id
    WHERE b.trainer_id = ?
    ORDER BY b.booking_date DESC, s.start_time ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$trainer_id]);
$bookings = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายการจองของฉัน - FitConnect</title>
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
        h1 {
            color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em;
            border-bottom: 2px solid #eee; padding-bottom: 10px;
        }
        h1 .fas { margin-right: 15px; color: var(--primary-color); }
        .booking-table {
            width: 100%;
            border-collapse: collapse;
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
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <h1><i class="fas fa-history"></i> รายการจอง</h1>

            <table class="booking-table">
                <thead>
                    <tr>
                        <th>ID การจอง</th>
                        <th>ชื่อลูกค้า</th>
                        <th>คอร์ส</th>
                        <th>วันที่เทรน</th>
                        <th>เวลา</th>
                        <th>สถานะ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($bookings) > 0): ?>
                        <?php foreach ($bookings as $booking): ?>
                            <tr>
                                <td>#<?= htmlspecialchars($booking['id']) ?></td>
                                <td><?= htmlspecialchars($booking['customer_name']) ?></td>
                                <td><?= htmlspecialchars($booking['course_name']) ?></td>
                                <td><?= date('d M Y', strtotime($booking['booking_date'])) ?></td>
                                <td><?= $booking['start_time'] ? date('H:i', strtotime($booking['start_time'])) . ' - ' . date('H:i', strtotime($booking['end_time'])) : 'N/A' ?></td>
                                <td>
                                    <span class="status-tag status-<?= htmlspecialchars($booking['status']) ?>">
                                        <?= htmlspecialchars(ucfirst($booking['status'])) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 30px; color: var(--text-light);">ยังไม่มีรายการจองเข้ามา</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </main>
    </div>
</body>
</html>
```

### วิธีการใช้งาน

1.  **สร้างไฟล์:** ให้คุณสร้างไฟล์ใหม่ชื่อ `bookings.php` ในโฟลเดอร์ `trainer` แล้วนำโค้ดด้านบนไปวาง
2.  **เข้าใช้งาน:** หลังจากนี้ เมื่อเทรนเนอร์ล็อกอินและไปที่หน้าแดชบอร์ดของตัวเอง (`trainer/dashboard.php`) แล้วคลิกที่เมนู "ประวัติการจอง" ก็จะเข้ามาที่หน้านี้และเห็นรายการจองทั้งหมดที่ลูกค้าจองกับตนเองได้ทันทีครับ

<!--
[PROMPT_SUGGESTION]เพิ่มระบบกรองข้อมูลในหน้าประวัติการจองของเทรนเนอร์[/PROMPT_SUGGESTION]
[PROMPT_SUGGESTION]ช่วยสร้างหน้าสำหรับให้เทรนเนอร์จัดการตารางเวลาของตัวเอง[/PROMPT_SUGGESTION]
-->