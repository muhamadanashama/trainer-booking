<?php
require 'includes/auth_check.php'; // ตรวจสอบสิทธิ์แอดมิน
require '../includes/db_connect.php'; // เชื่อมต่อฐานข้อมูล

// --- ดึงข้อมูลสรุป ---
$total_users = $pdo->query("SELECT COUNT(id) FROM users")->fetchColumn();
$total_trainers = $pdo->query("SELECT COUNT(id) FROM users WHERE role = 'trainer'")->fetchColumn();
$total_customers = $pdo->query("SELECT COUNT(id) FROM users WHERE role = 'customer'")->fetchColumn();
$total_bookings = $pdo->query("SELECT COUNT(id) FROM bookings")->fetchColumn();

// --- ดึงข้อมูลสำหรับรายงานสรุป (จาก reports.php) ---
$total_revenue = $pdo->query("SELECT SUM(total_price) FROM bookings WHERE payment_status = 'paid'")->fetchColumn();
$avg_revenue_per_booking = ($total_bookings > 0) ? ($total_revenue / $total_bookings) : 0;

// ดึงข้อมูลการจองล่าสุด 5 รายการ
$recent_bookings_stmt = $pdo->query("SELECT b.*, u.full_name FROM bookings b JOIN users u ON b.customer_id = u.id ORDER BY b.created_at DESC LIMIT 5");
$recent_bookings = $recent_bookings_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - FitConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* --- Fix Layout Stretch Issue --- */
        *, *::before, *::after {
            box-sizing: border-box;
        }

        /* --- New Layout Styles --- */
        body { background-color: var(--background-grey); margin: 0; }
        .dashboard-wrapper { display: flex; min-height: 100vh; }
        .sidebar {
            width: 260px;
            background-color: #fff;
            box-shadow: 2px 0 10px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
            padding: 20px;
            position: fixed;
            height: 100%;
        }
        .sidebar-header { text-align: center; padding-bottom: 20px; border-bottom: 1px solid #eee; margin-bottom: 20px; }
        .sidebar-header h2 { font-size: 1.5em; color: var(--primary-color); margin: 0; }
        .sidebar-nav { flex-grow: 1; }
        .sidebar-nav a {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: var(--text-dark);
            text-decoration: none;
            border-radius: 8px;
            margin-bottom: 8px;
            transition: background-color 0.2s, color 0.2s;
        }
        .sidebar-nav a:hover, .sidebar-nav a.active {
            background-color: var(--primary-color);
            color: #fff;
        }
        .sidebar-nav a i { width: 30px; text-align: center; font-size: 1.1em; }
        .sidebar-footer { text-align: center; }
        .logout-link { color: var(--text-light); text-decoration: none; }

        .main-content {
            margin-left: 260px; /* Same as sidebar width */
            flex-grow: 1;
            padding: 40px;
        }
        /* --- End New Layout Styles --- */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        .stat-card {
            background-color: #fff;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            text-align: center;
        }
        .stat-card .stat-number {
            font-size: 2.5em;
            font-weight: 700;
            color: var(--primary-color);
            margin: 0;
        }
        .stat-card .stat-label { margin: 5px 0 0 0; color: var(--text-light); }
        .welcome-header { margin-bottom: 30px; }
        .welcome-header h1 { margin: 0 0 5px 0; }
        .welcome-header p { margin: 0; color: var(--text-light); }

        .section-title { font-size: 1.5em; margin-bottom: 20px; color: var(--text-dark); border-bottom: 2px solid #eee; padding-bottom: 10px; }
        .recent-bookings-table { width: 100%; border-collapse: collapse; background-color: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 30px; }
        .recent-bookings-table th, .recent-bookings-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; }
        .recent-bookings-table th { background-color: #f8f9fa; }
        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8em;
            font-weight: 600;
            color: #fff;
        }
        .status-pending { background-color: #ffc107; color: #333; }
        .status-confirmed { background-color: #28a745; }
        .status-cancelled { background-color: #dc3545; }

        /* Responsive */
        @media (max-width: 992px) {
            .sidebar { position: static; width: 100%; height: auto; box-shadow: none; }
            .main-content { margin-left: 0; }
            .dashboard-wrapper { flex-direction: column; }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <!-- Sidebar -->
        <?php require 'includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <div class="welcome-header">
                <h1>Admin Dashboard</h1>
                <p>ยินดีต้อนรับ, <?= htmlspecialchars($_SESSION['full_name']) ?>!</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <p class="stat-number"><?= $total_users ?></p>
                    <p class="stat-label">ผู้ใช้ทั้งหมด</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number"><?= $total_trainers ?></p>
                    <p class="stat-label">เทรนเนอร์</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number"><?= $total_customers ?></p>
                    <p class="stat-label">ลูกค้า</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number"><?= $total_bookings ?></p>
                    <p class="stat-label">การจองทั้งหมด</p>
                </div>
            </div>

            <h2 class="section-title"><i class="fas fa-chart-bar"></i> รายงานสรุปภาพรวม</h2>
            <div class="stats-grid">
                <div class="stat-card">
                    <p class="stat-number">฿<?= number_format($total_revenue ?? 0, 2) ?></p>
                    <p class="stat-label">รายได้รวมทั้งหมด</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number"><?= number_format($total_bookings ?? 0) ?></p>
                    <p class="stat-label">จำนวนการจองทั้งหมด</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number">฿<?= number_format($avg_revenue_per_booking ?? 0, 2) ?></p>
                    <p class="stat-label">รายได้เฉลี่ยต่อการจอง</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number"><?= number_format($total_customers ?? 0) ?> / <?= number_format($total_trainers ?? 0) ?></p>
                    <p class="stat-label">ลูกค้า / เทรนเนอร์</p>
                </div>
            </div>

            <h2 class="section-title"><i class="fas fa-history"></i> การจองล่าสุด</h2>
            <table class="recent-bookings-table">
                <thead>
                    <tr><th>ID</th><th>ลูกค้า</th><th>วันที่จอง</th><th>สถานะ</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_bookings as $booking): ?>
                    <tr>
                        <td><?= $booking['id'] ?></td>
                        <td><?= htmlspecialchars($booking['full_name']) ?></td>
                        <td><?= date('d M Y', strtotime($booking['created_at'])) ?></td>
                        <td><span class="status-badge status-<?= htmlspecialchars($booking['status']) ?>"><?= ucfirst($booking['status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </main>
    </div>
</body>
</html> 