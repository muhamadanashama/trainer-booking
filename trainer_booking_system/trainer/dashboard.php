<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$trainer_id = $_SESSION['user_id'];

// ดึงข้อมูลสรุปสำหรับเทรนเนอร์
$total_bookings = $pdo->prepare("SELECT COUNT(id) FROM bookings WHERE trainer_id = ?");
$total_bookings->execute([$trainer_id]);
$total_bookings_count = $total_bookings->fetchColumn();

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แดชบอร์ดเทรนเนอร์ - FitConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* --- Admin/Trainer Layout --- */
        *, *::before, *::after { box-sizing: border-box; }
        body { background-color: var(--background-grey); }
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
        .welcome-header { margin-bottom: 30px; }
        .welcome-header h1 { margin: 0 0 5px 0; font-size: 2em; }
        .welcome-header p { margin: 0; color: var(--text-light); }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        .stat-card {
            background-color: #fff; padding: 25px; border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05); text-align: center;
        }
        .stat-card .stat-number { font-size: 2.5em; font-weight: 700; color: var(--primary-color); margin: 0; }
        .stat-card .stat-label { margin: 5px 0 0 0; color: var(--text-light); }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="welcome-header">
                <h1>แดชบอร์ดเทรนเนอร์</h1>
                <p>ยินดีต้อนรับ, <?= htmlspecialchars($_SESSION['full_name']) ?>!</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <p class="stat-number"><?= $total_bookings_count ?></p>
                    <p class="stat-label">การจองทั้งหมด</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number">0</p>
                    <p class="stat-label">การจองที่รอยืนยัน</p>
                </div>
                <div class="stat-card">
                    <p class="stat-number">0</p>
                    <p class="stat-label">รายได้เดือนนี้</p>
                </div>
            </div>

            <!-- สามารถเพิ่มส่วนอื่นๆ ได้ที่นี่ เช่น ตารางการจองล่าสุด -->

        </main>
    </div>
</body>
</html> 