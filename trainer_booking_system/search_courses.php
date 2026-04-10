<?php
session_start();
require 'includes/db_connect.php';

// --- 1. ดึงข้อมูลสำหรับใช้ใน Filter ---
$trainers_stmt = $pdo->query("SELECT id, full_name FROM users WHERE role = 'trainer' ORDER BY full_name ASC");
$all_trainers = $trainers_stmt->fetchAll();

// --- 2. รับค่าจากฟอร์มค้นหา ---
$search_query = $_GET['query'] ?? '';
$trainer_filter = isset($_GET['trainer_id']) && is_numeric($_GET['trainer_id']) ? (int)$_GET['trainer_id'] : '';

// --- 3. สร้าง SQL Query ตามเงื่อนไข ---
$where_conditions = [];
$sql_params = [];

if (!empty($search_query)) {
    $where_conditions[] = "c.course_name LIKE ?";
    $sql_params[] = '%' . $search_query . '%';
}
if (!empty($trainer_filter)) {
    $where_conditions[] = "c.trainer_id = ?";
    $sql_params[] = $trainer_filter;
}

$where_sql = '';
if (!empty($where_conditions)) {
    $where_sql = " WHERE " . implode(' AND ', $where_conditions);
}

// --- 4. ส่วนจัดการ Pagination ---
$total_items_sql = "SELECT COUNT(c.id) FROM courses c" . $where_sql;
$total_stmt = $pdo->prepare($total_items_sql);
$total_stmt->execute($sql_params);
$total_items = $total_stmt->fetchColumn();

$items_per_page = 9;
$total_pages = ceil($total_items / $items_per_page);
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $items_per_page;

// --- 5. ดึงข้อมูลคอร์สสำหรับหน้าปัจจุบัน ---
$sql = "
    SELECT c.id, c.course_name, c.price, c.duration_minutes, u.full_name as trainer_name, c.trainer_id
    FROM courses c
    JOIN users u ON c.trainer_id = u.id
    " . $where_sql . " 
    ORDER BY c.id DESC LIMIT ? OFFSET ?
";
$stmt = $pdo->prepare($sql);

$param_index = 1;
foreach ($sql_params as $param) {
    $stmt->bindValue($param_index++, $param);
}
$stmt->bindValue($param_index++, $items_per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$courses = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ค้นหาคอร์ส - FitConnect</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/aos@next/dist/aos.css" />
</head>
<body>

    <header class="main-header scrolled">
        <div class="container">
            <nav class="navbar">
                <a href="index.php" class="brand">FitConnect</a>
                <div class="nav-right">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <span>สวัสดี, <?= htmlspecialchars($_SESSION['full_name']) ?>!</span>
                        <a href="edit_profile.php">แก้ไขโปรไฟล์</a>
                        <a href="logout.php" class="nav-button-secondary" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?');">ออกจากระบบ</a>
                    <?php else: ?>
                        <a href="login.php" class="nav-button-secondary">เข้าสู่ระบบ</a>
                        <a href="register.php" class="nav-button-primary">สมัครสมาชิก</a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    </header>

    <main>
        <section class="search-form-container">
            <h1 class="search-title">ค้นหาคอร์สที่เหมาะกับคุณ</h1>
            <form action="search_courses.php" method="GET" class="advanced-search-form">
                <div class="form-group">
                    <i class="fas fa-search"></i>
                    <input type="text" name="query" placeholder="ค้นหาชื่อคอร์ส..." value="<?= htmlspecialchars($search_query) ?>">
                </div>
                <div class="form-group">
                    <i class="fas fa-user-tie"></i>
                    <select name="trainer_id">
                        <option value="">เทรนเนอร์ทั้งหมด</option>
                        <?php foreach ($all_trainers as $trainer): ?>
                            <option value="<?= $trainer['id'] ?>" <?= ($trainer_filter == $trainer['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($trainer['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="search-button">
                    <i class="fas fa-filter" style="margin-right: 8px;"></i>กรองข้อมูล
                </button>
            </form>
        </section>

        <section class="recommended-courses-section" style="background-color: var(--background-grey); padding-top: 40px;">
            <div class="container">
                <h2 class="section-title" style="text-align: left; margin-bottom: 20px;">
                    ผลการค้นหา (พบ <?= $total_items ?> คอร์ส)
                </h2>
                <div class="course-grid">
                    <?php if (count($courses) > 0): ?>
                        <?php foreach ($courses as $course): ?>
                            <div class="rec-course-card" data-aos="fade-up">
                                <div class="rec-course-card-header">
                                    <h3><?= htmlspecialchars($course['course_name']) ?></h3>
                                    <div class="rec-course-price">฿<?= number_format($course['price'], 2) ?></div>
                                </div>
                                <div class="rec-course-card-body">
                                    <p><i class="fas fa-user-tie"></i> โดย: <?= htmlspecialchars($course['trainer_name']) ?></p>
                                    <p><i class="fas fa-clock"></i> ระยะเวลา: <?= $course['duration_minutes'] ?> นาที</p>
                                </div>
                                <div class="rec-course-card-footer">
                                    <a href="trainer_profile.php?id=<?= $course['trainer_id'] ?>" class="rec-course-card-button">ดูรายละเอียดและจอง</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="text-align: center; grid-column: 1 / -1; background: #fff; padding: 30px; border-radius: 8px;">ไม่พบคอร์สที่ตรงกับเงื่อนไขการค้นหาของคุณ</p>
                    <?php endif; ?>
                </div>

                <!-- Pagination Links -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination" style="margin-top: 40px;">
                    <?php
                    $url_params = http_build_query(['query' => $search_query, 'trainer_id' => $trainer_filter]);
                    if ($current_page > 1): ?>
                        <a href="?page=<?= $current_page - 1 ?>&<?= $url_params ?>">&laquo; ก่อนหน้า</a>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?page=<?= $i ?>&<?= $url_params ?>" class="<?= ($i == $current_page) ? 'current' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>

                    <?php if ($current_page < $total_pages): ?>
                        <a href="?page=<?= $current_page + 1 ?>&<?= $url_params ?>">ต่อไป &raquo;</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <script src="https://unpkg.com/aos@next/dist/aos.js"></script>
    <script>
        AOS.init({ 
            duration: 800, 
            once: true,
            offset: 50
        });
    </script>
</body>
</html>
