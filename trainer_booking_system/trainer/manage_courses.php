<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';
$trainer_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// --- ส่วนจัดการคำขอ POST (เพิ่ม หรือ ลบ) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 1. กรณีเพิ่มคอร์สใหม่
    if (isset($_POST['action']) && $_POST['action'] === 'add_course') {
        $course_name = trim($_POST['course_name']);
        $description = trim($_POST['description']);
        $duration = filter_var($_POST['duration_minutes'], FILTER_SANITIZE_NUMBER_INT);
        $price = filter_var($_POST['price'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

        if (!empty($course_name) && !empty($duration) && !empty($price)) {
            $sql = "INSERT INTO courses (trainer_id, course_name, description, duration_minutes, price) VALUES (?, ?, ?, ?, ?)";
            $pdo->prepare($sql)->execute([$trainer_id, $course_name, $description, $duration, $price]);
            // ใช้ Session เพื่อส่งข้อความแจ้งเตือนหลัง Redirect
            $_SESSION['success_message'] = "เพิ่มคอร์ส '" . htmlspecialchars($course_name) . "' เรียบร้อยแล้ว";
            header("Location: manage_courses.php"); // สั่ง Redirect
            exit(); // หยุดการทำงานทันที
        } else {
            $message = "กรุณากรอกข้อมูลให้ครบถ้วน";
            $message_type = "error";
        }
    }

    // 2. กรณีลบคอร์ส
    if (isset($_POST['action']) && $_POST['action'] === 'delete_course') {
        $course_id_to_delete = $_POST['course_id'];
        
        // ตรวจสอบให้แน่ใจว่ากำลังลบคอร์สของตัวเองเท่านั้น
        $sql = "DELETE FROM courses WHERE id = ? AND trainer_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$course_id_to_delete, $trainer_id]);
        
        if ($stmt->rowCount() > 0) {
            $_SESSION['success_message'] = "ลบคอร์สเรียบร้อยแล้ว";
            header("Location: manage_courses.php");
            exit();
        } else {
            $message = "เกิดข้อผิดพลาดในการลบ (อาจไม่ใช่คอร์สของคุณ)";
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

// --- ดึงข้อมูลคอร์สทั้งหมดของเทรนเนอร์คนนี้มาแสดง ---
$stmt = $pdo->prepare("SELECT * FROM courses WHERE trainer_id = ? ORDER BY id DESC");
$stmt->execute([$trainer_id]);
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
        .form-group input, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px; }
        .table-container { background-color: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .course-table { width: 100%; border-collapse: collapse; }
        .course-table th, .course-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; }
        .course-table th { background-color: #f8f9fa; font-weight: 600; font-size: 0.9em; }
        .course-table tbody tr:hover { background-color: #f8f9fa; }
        .action-links a, .action-links button { text-decoration: none; padding: 6px 12px; border-radius: 6px; margin-right: 5px; font-size: 0.9em; transition: all 0.2s ease; border: none; cursor: pointer; }
        .action-links a { background-color: var(--secondary-color); color: #fff; }
        .action-links a:hover { background-color: var(--secondary-hover); }
        .action-links button.delete-btn { background-color: #dc3545; color: #fff; }
        .action-links button.delete-btn:hover { background-color: #c82333; }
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
        <h1><i class="fas fa-book-open"></i> จัดการคอร์สของคุณ</h1>

        <?php if ($message): ?>
            <div class="message-box <?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="content-grid">
            <div class="form-container">
                <h2><i class="fas fa-plus-circle"></i> เพิ่มคอร์สใหม่</h2>
                <form action="manage_courses.php" method="POST">
                    <input type="hidden" name="action" value="add_course">
                    <div class="form-group">
                        <label for="course_name">ชื่อคอร์ส</label>
                        <input type="text" id="course_name" name="course_name" placeholder="เช่น: เวทเทรนนิ่ง 1 ชั่วโมง" required>
                    </div>
                    <div class="form-group">
                        <label for="description">คำอธิบายคอร์ส</label>
                        <textarea id="description" name="description" placeholder="คำอธิบายสั้นๆ" rows="3"></textarea>
                    </div>
                    <div class="form-group">
                        <label for="duration_minutes">ระยะเวลา (นาที)</label>
                        <input type="number" id="duration_minutes" name="duration_minutes" placeholder="เช่น: 60" required>
                    </div>
                    <div class="form-group">
                        <label for="price">ราคา (บาท)</label>
                        <input type="number" id="price" step="0.01" name="price" placeholder="เช่น: 800" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width: 100%;"><i class="fas fa-plus"></i> เพิ่มคอร์ส</button>
                </form>
            </div>

            <div class="table-container">
                <h2><i class="fas fa-list-ul"></i> คอร์สทั้งหมดของคุณ</h2>
                <table class="course-table">
                    <thead>
                        <tr>
                            <th>ชื่อคอร์ส</th>
                            <th>ราคา (บาท)</th>
                            <th>ระยะเวลา (นาที)</th>
                            <th>จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($courses) > 0): ?>
                            <?php foreach($courses as $course): ?>
                            <tr>
                                <td><?= htmlspecialchars($course['course_name']) ?></td>
                                <td><?= number_format($course['price'], 2) ?></td>
                                <td><?= $course['duration_minutes'] ?></td>
                                <td class="action-links">
                                    <a href="edit_course.php?id=<?= $course['id'] ?>"><i class="fas fa-edit"></i> แก้ไข</a>
                                    <form action="manage_courses.php" method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="delete_course">
                                        <input type="hidden" name="course_id" value="<?= $course['id'] ?>">
                                        <button type="submit" class="delete-btn" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการลบคอร์สนี้?')"><i class="fas fa-trash-alt"></i> ลบ</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" style="text-align: center; padding: 20px;">คุณยังไม่มีคอร์สที่เปิดสอน</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
</body>
</html>