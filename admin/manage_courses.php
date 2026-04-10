<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$message = '';
$message_type = '';

// --- ส่วนจัดการการลบข้อมูล ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_course') {
    $course_id_to_delete = $_POST['course_id'];

    try {
        // การตั้งค่า Foreign Key (ON DELETE CASCADE) ในตาราง schedules และ bookings
        // จะช่วยลบข้อมูลที่เกี่ยวข้องโดยอัตโนมัติเมื่อคอร์สถูกลบ
        $sql = "DELETE FROM courses WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([$course_id_to_delete])) {
            $message = "ลบคอร์สเรียบร้อยแล้ว";
            $message_type = "success";
        } else {
            $message = "เกิดข้อผิดพลาดในการลบคอร์ส";
            $message_type = "error";
        }
    } catch (PDOException $e) {
        $message = "เกิดข้อผิดพลาด: " . $e->getMessage();
        $message_type = "error";
    }
}

// --- ดึงข้อมูลเทรนเนอร์ทั้งหมดสำหรับใช้ใน Filter ---
$trainers_stmt = $pdo->query("SELECT id, full_name FROM users WHERE role = 'trainer' ORDER BY full_name ASC");
$all_trainers = $trainers_stmt->fetchAll();

// --- ส่วนจัดการการค้นหาและกรองข้อมูล ---
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$trainer_filter = isset($_GET['trainer_id']) && is_numeric($_GET['trainer_id']) ? (int)$_GET['trainer_id'] : '';

$where_clause = '';
$sql_params = [];

if (!empty($search_query)) {
    // ค้นหาได้ทั้งชื่อคอร์สและชื่อเทรนเนอร์
    $where_conditions[] = "(c.course_name LIKE ? OR u.full_name LIKE ?)";
    $sql_params[] = '%' . $search_query . '%';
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

// --- ส่วนจัดการ Pagination ---
// 1. นับจำนวนรายการทั้งหมดที่ตรงกับเงื่อนไข
$total_items_sql = "SELECT COUNT(c.id) FROM courses c JOIN users u ON c.trainer_id = u.id" . $where_sql;
$total_stmt = $pdo->prepare($total_items_sql);
$total_stmt->execute($sql_params);
$total_items = $total_stmt->fetchColumn();

// 2. กำหนดค่าและคำนวณ
$items_per_page = 10;
$total_pages = ceil($total_items / $items_per_page);
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) $current_page = 1;
if ($current_page > $total_pages && $total_pages > 0) $current_page = $total_pages;
$offset = ($current_page - 1) * $items_per_page;

// --- ดึงข้อมูลคอร์สสำหรับหน้าปัจจุบัน ---
$sql = "
    SELECT c.id, c.course_name, c.price, c.image_url, u.full_name AS trainer_name 
    FROM courses c
    JOIN users u ON c.trainer_id = u.id
    " . $where_sql . " 
    ORDER BY c.id DESC LIMIT ? OFFSET ?
";
$stmt = $pdo->prepare($sql);

// Bind search parameters first (if any)
$param_index = 1;
foreach ($sql_params as $param) {
    $stmt->bindValue($param_index++, $param);
}
// Bind LIMIT and OFFSET parameters
$stmt->bindValue($param_index++, $items_per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);
$stmt->execute();
$courses = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>จัดการคอร์ส</title>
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
        h1 {
            color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em;
            border-bottom: 2px solid #eee; padding-bottom: 10px;
        }
        h1 .fas { margin-right: 15px; color: var(--primary-color); }
        .header-actions {
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;
        }
        .filter-form { display: flex; align-items: center; gap: 10px; }
        .filter-form input, .filter-form select {
            padding: 10px 15px; border: 1px solid #ccc; border-radius: 8px;
            font-family: 'Kanit', sans-serif;
        }
        .filter-form input {
            min-width: 250px;
        }

        .filter-form button {
            padding: 10px 15px; border: none; background-color: var(--secondary-color);
            color: white; border-radius: 8px; cursor: pointer;
        }
        .clear-search-btn {
            color: var(--text-light); text-decoration: none; font-size: 0.9em;
        }
        .add-btn {
            background-color: var(--primary-color); color: white; padding: 10px 20px;
            border-radius: 8px; text-decoration: none; transition: background-color 0.2s;
        }
        .add-btn:hover { background-color: var(--primary-hover); }
        .message-box {
            padding: 15px; margin-bottom: 20px; border-radius: 8px; font-size: 1em;
        }
        .message-box.success { background-color: #e6ffed; color: #28a745; border: 1px solid #28a745; }
        .message-box.error { background-color: #ffe6e6; color: #dc3545; border: 1px solid #dc3545; }
        
        .content-table {
            width: 100%; border-collapse: collapse; background-color: #fff;
            border-radius: 10px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .content-table th, .content-table td { padding: 15px; text-align: left; border-bottom: 1px solid #eee; }
        .content-table th { background-color: #f8f9fa; font-weight: 600; font-size: 0.9em; }
        .content-table tbody tr:hover { background-color: #f8f9fa; }
        .course-image { width: 80px; height: 60px; object-fit: cover; border-radius: 6px; }
        .action-links a, .action-links button {
            text-decoration: none; padding: 6px 12px; border-radius: 6px; margin-right: 5px;
            font-size: 0.9em; transition: all 0.2s ease; border: none; cursor: pointer;
        }
        .action-links a { background-color: var(--secondary-color); color: #fff; }
        .action-links a:hover { background-color: var(--secondary-hover); }
        .action-links button.delete-btn { background-color: #dc3545; color: #fff; }
        .action-links button.delete-btn:hover { background-color: #c82333; }

        /* --- Pagination Styles --- */
        .pagination { display: flex; justify-content: center; align-items: center; margin-top: 30px; gap: 5px; }
        .pagination a, .pagination span {
            text-decoration: none; padding: 8px 15px; border: 1px solid #ddd;
            color: var(--primary-color); background-color: #fff; border-radius: 5px;
            transition: background-color 0.2s, color 0.2s;
        }
        .pagination a:hover { background-color: #f0f0f0; }
        .pagination .current {
            background-color: var(--primary-color); color: #fff; border-color: var(--primary-color);
            font-weight: 600;
        }
        .pagination .disabled { color: #aaa; background-color: #f8f9fa; cursor: not-allowed; }
        .pagination .dots { border: none; background: none; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <h1><i class="fas fa-book-open"></i> จัดการคอร์ส</h1>
    
            <div class="header-actions">
                <form action="manage_courses.php" method="GET" class="filter-form">
                    <input type="text" name="search" placeholder="ค้นหาชื่อคอร์ส, ชื่อเทรนเนอร์..." value="<?= htmlspecialchars($search_query) ?>">
                    <select name="trainer_id">
                        <option value="">เทรนเนอร์ทั้งหมด</option>
                        <?php foreach ($all_trainers as $trainer): ?>
                            <option value="<?= $trainer['id'] ?>" <?= ($trainer_filter == $trainer['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($trainer['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit"><i class="fas fa-filter"></i> กรอง</button>
                    <?php if (!empty($search_query) || !empty($trainer_filter)): ?>
                        <a href="manage_courses.php" class="clear-search-btn">ล้างตัวกรอง</a>
                    <?php endif; ?>
                </form>
                <a href="add_course.php" class="add-btn"><i class="fas fa-plus"></i> เพิ่มคอร์สใหม่</a>
            </div>
    
            <?php if ($message): ?>
                <div class="message-box <?= $message_type ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>
    
            <p style="color: var(--text-light); margin-bottom: 20px;">พบทั้งหมด <?= $total_items ?> รายการ</p>

            <table class="content-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>รูปภาพ</th>
                        <th>ชื่อคอร์ส</th>
                        <th>เทรนเนอร์</th>
                        <th>ราคา (บาท)</th>
                        <th>จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($courses) > 0): ?>
                        <?php foreach ($courses as $course): ?>
                        <tr>
                            <td><?= $course['id'] ?></td>
                            <td>
                                <img src="../<?= htmlspecialchars($course['image_url'] ?: 'assets/images/default-course.jpg') ?>" 
                                     alt="Course Image" class="course-image"
                                     onerror="this.onerror=null;this.src='../assets/images/default-course.jpg';">
                            </td>
                            <td><?= htmlspecialchars($course['course_name']) ?></td>
                            <td><?= htmlspecialchars($course['trainer_name']) ?></td>
                            <td><?= number_format($course['price'], 2) ?></td>
                            <td class="action-links">
                                <a href="edit_course.php?id=<?= $course['id'] ?>"><i class="fas fa-edit"></i> แก้ไข</a>
                                <form action="manage_courses.php" method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="delete_course">
                                    <input type="hidden" name="course_id" value="<?= $course['id'] ?>">
                                    <button type="submit" class="delete-btn" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการลบคอร์สนี้? ข้อมูลตารางเวลาและการจองที่เกี่ยวข้องจะถูกลบไปด้วย')">
                                        <i class="fas fa-trash-alt"></i> ลบ
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" style="text-align: center; padding: 20px;">ไม่พบคอร์สที่ตรงกับเงื่อนไข</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Pagination Links -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php
                $url_params = http_build_query(['search' => $search_query, 'trainer_id' => $trainer_filter]);
                ?>
                <!-- Previous Page -->
                <?php if ($current_page > 1): ?>
                    <a href="?page=<?= $current_page - 1 ?><?= $url_params ?>">&laquo; ก่อนหน้า</a>
                <?php else: ?>
                    <span class="disabled">&laquo; ก่อนหน้า</span>
                <?php endif; ?>

                <!-- Page Numbers -->
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <?php
                    // Logic to show limited page numbers (e.g., first, last, and around current)
                    if ($i == 1 || $i == $total_pages || ($i >= $current_page - 2 && $i <= $current_page + 2)) {
                        if ($i == $current_page) {
                            echo '<span class="current">' . $i . '</span>';
                        } else {
                            echo '<a href="?page=' . $i . $url_params . '">' . $i . '</a>';
                        }
                    } elseif (
                        ($i == $current_page - 3 && $current_page > 4) || 
                        ($i == $current_page + 3 && $current_page < $total_pages - 3)
                    ) {
                        echo '<span class="dots">...</span>';
                    }
                    ?>
                <?php endfor; ?>

                <!-- Next Page -->
                <?php if ($current_page < $total_pages): ?>
                    <a href="?page=<?= $current_page + 1 ?><?= $url_params ?>">ต่อไป &raquo;</a>
                <?php else: ?>
                    <span class="disabled">ต่อไป &raquo;</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>