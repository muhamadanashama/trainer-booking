<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

// --- ส่วนจัดการการกรองข้อมูลตามช่วงเวลา ---
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');
$search_name = $_GET['search_name'] ?? '';

$where_conditions = ["b.payment_status = 'paid'", "b.created_at BETWEEN ? AND ?"];
$params = [$start_date . ' 00:00:00', $end_date . ' 23:59:59'];

if (!empty($search_name)) {
    $where_conditions[] = "u.full_name LIKE ?";
    $params[] = '%' . $search_name . '%';
}

$where_clause = " WHERE " . implode(' AND ', $where_conditions);

// --- คำนวณรายได้รวมทั้งหมดในระบบ (ในช่วงเวลาที่เลือก) ---
$total_revenue_sql = "SELECT SUM(b.total_price) FROM bookings b ";
if (!empty($search_name)) { $total_revenue_sql .= " JOIN users u ON b.trainer_id = u.id "; }
$total_revenue_sql .= $where_clause;
$total_revenue_stmt = $pdo->prepare($total_revenue_sql);
$total_revenue_stmt->execute($params);
$total_revenue_all = $total_revenue_stmt->fetchColumn();

// --- ดึงข้อมูลสรุปเพิ่มเติม ---
$total_bookings_sql = "SELECT COUNT(b.id) FROM bookings b ";
if (!empty($search_name)) { $total_bookings_sql .= " JOIN users u ON b.trainer_id = u.id "; }
$total_bookings_sql .= $where_clause;
$total_bookings_stmt = $pdo->prepare($total_bookings_sql);
$total_bookings_stmt->execute($params);
$total_bookings_count = $total_bookings_stmt->fetchColumn();

// คอร์สที่ขายดีที่สุด
$top_course_sql = "SELECT c.id as course_id, c.course_name, COUNT(b.id) as booking_count FROM bookings b JOIN courses c ON b.course_id = c.id ";
if (!empty($search_name)) { $top_course_sql .= " JOIN users u ON b.trainer_id = u.id "; }
$top_course_sql .= $where_clause . " GROUP BY c.id, c.course_name ORDER BY booking_count DESC LIMIT 1";
$top_course_stmt = $pdo->prepare($top_course_sql);
$top_course_stmt->execute($params);
$top_course = $top_course_stmt->fetch();

// --- ดึงข้อมูลรายละเอียดของคอร์สยอดนิยม (สำหรับ Modal) ---
$top_course_details = null;
if ($top_course) {
    $course_details_stmt = $pdo->prepare("SELECT c.*, u.full_name as trainer_name FROM courses c JOIN users u ON c.trainer_id = u.id WHERE c.id = ?");
    $course_details_stmt->execute([$top_course['course_id']]);
    $top_course_details = $course_details_stmt->fetch();
}

// เทรนเนอร์ยอดนิยม
$top_trainer_sql = "SELECT u.id as trainer_id, u.full_name, COUNT(b.id) as booking_count FROM bookings b JOIN users u ON b.trainer_id = u.id " . $where_clause . " GROUP BY u.id, u.full_name ORDER BY booking_count DESC LIMIT 1";
$top_trainer_stmt = $pdo->prepare($top_trainer_sql);
$top_trainer_stmt->execute($params);
$top_trainer = $top_trainer_stmt->fetch();

// --- ดึงข้อมูลโปรไฟล์ของเทรนเนอร์ยอดนิยม (สำหรับ Modal) ---
$top_trainer_profile = null;
if ($top_trainer) {
    $profile_stmt = $pdo->prepare("SELECT p.*, u.email FROM trainers_profiles p JOIN users u ON p.user_id = u.id WHERE p.user_id = ?");
    $profile_stmt->execute([$top_trainer['trainer_id']]); // สมมติว่า query top_trainer มี trainer_id
    $top_trainer_profile = $profile_stmt->fetch();
}


// --- คำนวณรายได้ของเทรนเนอร์แต่ละคน (ในช่วงเวลาที่เลือก) ---
$sql = "
    SELECT
        u.id AS trainer_id,
        u.full_name AS trainer_name,
        COUNT(b.id) AS total_bookings,
        SUM(b.total_price) AS total_revenue
    FROM bookings b
    JOIN users u ON b.trainer_id = u.id
    " . $where_clause . "
    GROUP BY b.trainer_id, u.full_name
    ORDER BY total_revenue DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$trainer_earnings = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>รายงานรายได้เทรนเนอร์</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <!-- 1. เพิ่ม Chart.js library -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        h1 { color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em; border-bottom: 2px solid #eee; padding-bottom: 10px; }
        h1 .fas { margin-right: 15px; color: var(--primary-color); }
        .filter-container {
            background-color: #fff; padding: 20px; border-radius: 12px;
            margin-bottom: 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .filter-form { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
        .filter-form .form-group { display: flex; flex-direction: column; }
        .filter-form label { font-weight: 500; margin-bottom: 5px; font-size: 0.9em; color: var(--text-light); }
        .filter-form input[type="date"], .filter-form input[type="text"] {
            padding: 8px 12px; border: 1px solid #ccc; border-radius: 8px;
            font-family: 'Kanit', sans-serif; font-size: 1em;
        }
        .filter-form .btn { padding: 10px 20px; }
        .filter-form .btn-secondary { background-color: #6c757d; color: #fff; }
        .filter-form .btn-secondary:hover { background-color: #5a6268; }


        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background-color: #fff; 
            padding: 20px; 
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .stat-card .stat-icon {
            font-size: 2.5em;
            color: var(--primary-color);
            background-color: #e8f4ff;
            width: 60px; height: 60px;
            border-radius: 50%;
            display: inline-flex; justify-content: center; align-items: center;
        }
        .stat-card .stat-info .stat-number { font-size: 1.8em; font-weight: 700; color: var(--text-dark); margin: 0; }
        .stat-card .stat-info .stat-label { margin: 2px 0 0 0; color: var(--text-light); font-size: 0.9em; }
        
        .chart-container {
            background-color: #fff; padding: 30px; border-radius: 12px;
            margin-bottom: 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            height: 400px; /* กำหนดความสูงของกราฟ */
        }

        .report-table {
            width: 100%; border-collapse: collapse; background-color: #fff;
            border-radius: 10px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .report-table th, .report-table td { padding: 15px; text-align: left; border-bottom: 1px solid #eee; }
        .report-table th { background-color: #f8f9fa; font-weight: 600; font-size: 0.9em; }
        .report-table tbody tr:hover { background-color: #f8f9fa; }
        .report-table td.revenue { font-weight: 700; color: var(--secondary-color); }
        .rank { font-weight: 700; text-align: center; }

        /* --- Modal (Pop-up) Styles --- */
        .modal {
            display: none; /* Hidden by default */
            position: fixed; z-index: 1050; left: 0; top: 0;
            width: 100%; height: 100%;
            overflow: auto; background-color: rgba(0,0,0,0.5);
            justify-content: center; align-items: center;
        }
        .modal-content {
            background-color: #fff; margin: auto; padding: 30px;
            border-radius: 15px; box-shadow: 0 5px 25px rgba(0,0,0,0.2);
            max-width: 500px; width: 90%;
            position: relative; animation: slide-down 0.3s ease-out;
        }
        @keyframes slide-down { from { top: -100px; opacity: 0; } to { top: 0; opacity: 1; } }
        .modal-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 20px; }
        .modal-header h2 { margin: 0; font-size: 1.5em; }
        .close-button { color: #aaa; font-size: 1.8em; font-weight: bold; cursor: pointer; }
        .close-button:hover { color: #000; }
        .profile-modal-body img {
            width: 120px; height: 120px; border-radius: 50%;
            object-fit: cover; display: block; margin: 0 auto 20px;
            border: 4px solid var(--background-grey);
        }
        .profile-modal-body p { margin: 8px 0; color: var(--text-dark); }
        .profile-modal-body p strong { color: var(--text-light); min-width: 100px; display: inline-block; }

        /* ทำให้การ์ดคลิกได้ */
        .stat-card.clickable {
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .stat-card.clickable:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <h1><i class="fas fa-chart-line"></i> รายงานรายได้</h1>

            <div class="filter-container">
                <form action="reports.php" method="GET" class="filter-form">
                    <div class="form-group">
                        <label for="start_date">จากวันที่:</label>
                        <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
                    </div>
                    <div class="form-group">
                        <label for="end_date">ถึงวันที่:</label>
                        <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
                    </div>
                    <div class="form-group">
                        <label for="search_name">ค้นหาชื่อเทรนเนอร์:</label>
                        <input type="text" id="search_name" name="search_name" placeholder="กรอกชื่อ..." value="<?= htmlspecialchars($search_name) ?>">
                    </div>
                    <div style="align-self: flex-end;">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> กรองข้อมูล</button>
                        <a href="reports.php" class="btn btn-secondary"><i class="fas fa-undo"></i> ล้าง</a>
                    </div>
                </form>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-coins"></i></div>
                    <div class="stat-info">
                        <p class="stat-number">฿<?= number_format($total_revenue_all ?? 0, 2) ?></p>
                        <p class="stat-label">รายได้รวม</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                    <div class="stat-info">
                        <p class="stat-number"><?= number_format($total_bookings_count ?? 0) ?></p>
                        <p class="stat-label">จำนวนการจอง</p>
                    </div>
                </div>
                <a href="#" id="topCourseCard" class="stat-card clickable" <?= !$top_course ? 'style="pointer-events: none; opacity: 0.7;"' : '' ?>>
                    <div class="stat-icon"><i class="fas fa-award"></i></div>
                    <div class="stat-info">
                        <p class="stat-number" style="font-size: 1.2em;"><?= htmlspecialchars($top_course['course_name'] ?? 'N/A') ?></p>
                        <p class="stat-label">คอร์สยอดนิยม</p>
                    </div>
                </a>
                <a href="#" id="topTrainerCard" class="stat-card clickable" <?= !$top_trainer ? 'style="pointer-events: none; opacity: 0.7;"' : '' ?>>
                    <div class="stat-icon"><i class="fas fa-user-tie"></i></div>
                    <div class="stat-info">
                        <p class="stat-number" style="font-size: 1.2em;"><?= htmlspecialchars($top_trainer['full_name'] ?? 'N/A') ?></p>
                        <p class="stat-label">เทรนเนอร์ยอดนิยม</p>
                    </div>
                </a>
            </div>

            <!-- 2. เพิ่ม Canvas สำหรับแสดงกราฟ -->
            <div class="chart-container">
                <canvas id="revenueChart"></canvas>
            </div>

            <table class="report-table">
                <thead>
                    <tr>
                        <th style="width: 80px; text-align: center;">อันดับ</th>
                        <th>ชื่อเทรนเนอร์</th>
                        <th style="text-align: center;">จำนวนการจอง (สำเร็จ)</th>
                        <th style="text-align: right;">รายได้รวม</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($trainer_earnings) > 0): ?>
                        <?php $rank = 1; ?>
                        <?php foreach ($trainer_earnings as $earning): ?>
                        <tr>
                            <td class="rank"><?= $rank++ ?></td>
                            <td>
                                <a href="trainer_report_details.php?id=<?= $earning['trainer_id'] ?>&start_date=<?= $start_date ?>&end_date=<?= $end_date ?>">
                                    <?= htmlspecialchars($earning['trainer_name']) ?>
                                </a>
                            </td>
                            <td style="text-align: center;"><?= number_format($earning['total_bookings']) ?></td>
                            <td class="revenue" style="text-align: right;">฿<?= number_format($earning['total_revenue'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="4" style="text-align: center; padding: 20px;">ยังไม่มีข้อมูลรายได้</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </main>
    </div>

    <!-- Modal for Top Course Details -->
    <div id="courseDetailModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-book-open"></i> รายละเอียดคอร์ส</h2>
                <span class="close-button">&times;</span>
            </div>
            <div class="profile-modal-body">
                <?php if ($top_course_details): ?>
                    <p><strong>ชื่อคอร์ส:</strong> <span><?= htmlspecialchars($top_course_details['course_name']) ?></span></p>
                    <p><strong>เทรนเนอร์:</strong> <span><?= htmlspecialchars($top_course_details['trainer_name']) ?></span></p>
                    <p><strong>ราคา:</strong> <span>฿<?= number_format($top_course_details['price'], 2) ?></span></p>
                    <p><strong>ระยะเวลา:</strong> <span><?= htmlspecialchars($top_course_details['duration_minutes']) ?> นาที</span></p>
                    <hr>
                    <p><strong>คำอธิบาย:</strong></p>
                    <p><?= nl2br(htmlspecialchars($top_course_details['description'] ?? 'ไม่มีข้อมูล')) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal for Top Trainer Profile -->
    <div id="trainerProfileModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-id-card"></i> โปรไฟล์เทรนเนอร์</h2>
                <span class="close-button">&times;</span>
            </div>
            <div class="profile-modal-body">
                <?php if ($top_trainer_profile): ?>
                    <img src="../<?= htmlspecialchars($top_trainer_profile['profile_image_url'] ?? 'assets/images/default.png') ?>" alt="Profile Image">
                    <p><strong>ชื่อ:</strong> <span id="modal_trainer_name"><?= htmlspecialchars($top_trainer['full_name']) ?></span></p>
                    <p><strong>อีเมล:</strong> <span id="modal_trainer_email"><?= htmlspecialchars($top_trainer_profile['email']) ?></span></p>
                    <p><strong>ความเชี่ยวชาญ:</strong> <span id="modal_trainer_specialty"><?= htmlspecialchars($top_trainer_profile['specialty'] ?? 'N/A') ?></span></p>
                    <p><strong>สถานที่:</strong> <span id="modal_trainer_location"><?= htmlspecialchars($top_trainer_profile['location'] ?? 'N/A') ?></span></p>
                    <hr>
                    <p><strong>ประวัติ:</strong></p>
                    <p id="modal_trainer_bio"><?= nl2br(htmlspecialchars($top_trainer_profile['bio'] ?? 'ไม่มีข้อมูล')) ?></p>
                <?php else: ?>
                    <p>ไม่พบข้อมูลโปรไฟล์</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 3. เพิ่ม JavaScript สำหรับสร้างกราฟ -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // เตรียมข้อมูลจาก PHP
            const trainerData = <?= json_encode($trainer_earnings) ?>;
            
            const labels = trainerData.map(item => item.trainer_name);
            const data = trainerData.map(item => item.total_revenue);

            const ctx = document.getElementById('revenueChart').getContext('2d');
            const revenueChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'รายได้ (บาท)',
                        data: data,
                        backgroundColor: 'rgba(0, 123, 255, 0.6)',
                        borderColor: 'rgba(0, 123, 255, 1)',
                        borderWidth: 1,
                        borderRadius: 5,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value, index, values) {
                                    return '฿' + new Intl.NumberFormat().format(value);
                                }
                            }
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        title: { display: true, text: 'กราฟแสดงรายได้ของเทรนเนอร์แต่ละคน', font: { size: 18 } }
                    }
                }
            });

            // --- Modal Logic ---
            const trainerModal = document.getElementById('trainerProfileModal');
            const trainerBtn = document.getElementById('topTrainerCard');
            const trainerCloseSpan = trainerModal.querySelector('.close-button');

            const courseModal = document.getElementById('courseDetailModal');
            const courseBtn = document.getElementById('topCourseCard');
            const courseCloseSpan = courseModal.querySelector('.close-button');

            // Trainer Modal Events
            if (trainerBtn && trainerModal) {
                trainerBtn.onclick = function(e) {
                    e.preventDefault();
                    trainerModal.style.display = "flex";
                }
            }
            if (trainerCloseSpan) {
                trainerCloseSpan.onclick = function() {
                    trainerModal.style.display = "none";
                }
            }

            // Course Modal Events
            if (courseBtn && courseModal) {
                courseBtn.onclick = function(e) {
                    e.preventDefault();
                    courseModal.style.display = "flex";
                }
            }
            if (courseCloseSpan) {
                courseCloseSpan.onclick = function() {
                    courseModal.style.display = "none";
                }
            }

            // Close modal when clicking outside
            window.onclick = function(event) {
                if (event.target == trainerModal) {
                    trainerModal.style.display = "none";
                }
                if (event.target == courseModal) {
                    courseModal.style.display = "none";
                }
            }
        });
    </script>
</body>
</html>
