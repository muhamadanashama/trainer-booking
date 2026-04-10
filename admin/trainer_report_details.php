<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

// --- รับค่าจาก URL ---
$trainer_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

if ($trainer_id === 0) {
    header("Location: reports.php");
    exit();
}

// --- ดึงข้อมูลเทรนเนอร์ ---
$trainer_stmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ? AND role = 'trainer'");
$trainer_stmt->execute([$trainer_id]);
$trainer = $trainer_stmt->fetch();

if (!$trainer) {
    die("ไม่พบข้อมูลเทรนเนอร์");
}

// --- ดึงข้อมูลการจองทั้งหมดของเทรนเนอร์คนนี้ในช่วงเวลาที่กำหนด ---
$where_clause = " WHERE b.trainer_id = ? AND b.payment_status = 'paid' AND b.created_at BETWEEN ? AND ? ";
$params = [$trainer_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59'];

$sql = "
    SELECT 
        b.id,
        b.created_at,
        b.total_price,
        c.course_name,
        u.full_name AS customer_name
    FROM bookings b
    JOIN users u ON b.customer_id = u.id
    JOIN courses c ON b.course_id = c.id
    " . $where_clause . "
    ORDER BY b.created_at DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

// คำนวณยอดรวม
$total_revenue = array_sum(array_column($bookings, 'total_price'));
$total_bookings_count = count($bookings);
$avg_revenue = ($total_bookings_count > 0) ? $total_revenue / $total_bookings_count : 0;

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>รายละเอียดรายได้ - <?= htmlspecialchars($trainer['full_name']) ?></title>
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
        h1 { color: var(--text-dark); margin-top: 0; margin-bottom: 10px; font-size: 2em; }
        h1 .fas { margin-right: 15px; color: var(--primary-color); }
        .report-subtitle { color: var(--text-light); margin-top: 0; margin-bottom: 30px; font-size: 1.1em; }
        .back-link { display: inline-block; margin-bottom: 20px; }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background-color: #fff; padding: 20px; border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05); text-align: center;
            border-left: 4px solid var(--secondary-color);
        }
        .stat-card .stat-number { font-size: 2em; font-weight: 700; color: var(--text-dark); margin: 0; }
        .stat-card .stat-label { margin: 5px 0 0 0; color: var(--text-light); font-size: 0.9em; }

        .report-table {
            width: 100%; border-collapse: collapse; background-color: #fff;
            border-radius: 10px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .report-table th, .report-table td { padding: 15px; text-align: left; border-bottom: 1px solid #eee; }
        .report-table th { background-color: #f8f9fa; font-weight: 600; font-size: 0.9em; }
        .report-table tbody tr:hover { background-color: #f8f9fa; }
        .report-table tfoot td { font-weight: 700; background-color: #f8f9fa; font-size: 1.1em; }
        .report-table td.revenue { font-weight: 700; color: var(--secondary-color); }

        .header-actions {
            display: flex; justify-content: space-between; align-items: flex-start;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="header-actions">
                <div>
                    <a href="reports.php?start_date=<?= $start_date ?>&end_date=<?= $end_date ?>" class="back-link">&larr; กลับไปหน้ารายงานรวม</a>
                    <h1><i class="fas fa-user-chart"></i> รายละเอียดรายได้</h1>
                    <p class="report-subtitle">
                        <strong>เทรนเนอร์:</strong> <?= htmlspecialchars($trainer['full_name']) ?> | 
                        <strong>ช่วงเวลา:</strong> <?= date('d/m/Y', strtotime($start_date)) ?> - <?= date('d/m/Y', strtotime($end_date)) ?>
                    </p>
                </div>
                <div>
                    <a href="export_trainer_report.php?id=<?= $trainer_id ?>&start_date=<?= $start_date ?>&end_date=<?= $end_date ?>" 
                       class="btn btn-secondary" target="_blank">
                       <i class="fas fa-file-csv"></i> ส่งออกเป็น CSV</a>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <p class="stat-number">฿<?= number_format($total_revenue, 2) ?></p>
                    <p class="stat-label">รายได้รวมในช่วงเวลานี้</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number"><?= number_format($total_bookings_count) ?></p>
                    <p class="stat-label">จำนวนการจอง</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number">฿<?= number_format($avg_revenue, 2) ?></p>
                    <p class="stat-label">รายได้เฉลี่ยต่อการจอง</p>
                </div>
            </div>
            
            <table class="report-table">
                <thead>
                    <tr>
                        <th>ID การจอง</th>
                        <th>วันที่ทำรายการ</th>
                        <th>ลูกค้า</th>
                        <th>คอร์ส</th>
                        <th style="text-align: right;">รายได้</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($bookings) > 0): ?>
                        <?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td>#<?= $booking['id'] ?></td>
                            <td><?= date('d M Y, H:i', strtotime($booking['created_at'])) ?></td>
                            <td><?= htmlspecialchars($booking['customer_name']) ?></td>
                            <td><?= htmlspecialchars($booking['course_name']) ?></td>
                            <td class="revenue" style="text-align: right;">฿<?= number_format($booking['total_price'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" style="text-align: center; padding: 20px;">ไม่พบข้อมูลการจองในช่วงเวลานี้</td></tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" style="text-align: right;"><strong>ยอดรวมทั้งหมด:</strong></td>
                        <td style="text-align: right; color: var(--primary-color);"><strong>฿<?= number_format($total_revenue, 2) ?></strong></td>
                    </tr>
                </tfoot>
            </table>
        </main>
    </div>
</body>
</html>
