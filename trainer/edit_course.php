<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';
$trainer_id = $_SESSION['user_id'];
$course_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$message = '';
$message_type = '';

if ($course_id === 0) {
    header('Location: manage_courses.php');
    exit();
}

// ส่วนของการอัปเดตข้อมูล
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_name = trim($_POST['course_name']);
    $description = trim($_POST['description']);
    $duration = filter_var($_POST['duration_minutes'], FILTER_SANITIZE_NUMBER_INT);
    $price = filter_var($_POST['price'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

    if (!empty($course_name) && !empty($duration) && !empty($price)) {
        try {
            // อัปเดตข้อมูลคอร์ส โดยต้องแน่ใจว่าเป็นคอร์สของเทรนเนอร์คนนี้จริงๆ
            $sql = "UPDATE courses SET course_name = ?, description = ?, duration_minutes = ?, price = ? WHERE id = ? AND trainer_id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$course_name, $description, $duration, $price, $course_id, $trainer_id]);
            
            $_SESSION['success_message'] = "อัปเดตข้อมูลคอร์ส '" . htmlspecialchars($course_name) . "' เรียบร้อยแล้ว";
            header("Location: manage_courses.php");
            exit();

        } catch (PDOException $e) {
            $message = "เกิดข้อผิดพลาดฐานข้อมูล: " . $e->getMessage();
            $message_type = "error";
        }
    } else {
        $message = "กรุณากรอกข้อมูลให้ครบถ้วน";
        $message_type = "error";
    }
}

// ดึงข้อมูลคอร์สปัจจุบันมาแสดงในฟอร์ม
$stmt = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND trainer_id = ?");
$stmt->execute([$course_id, $trainer_id]);
$course = $stmt->fetch();

if (!$course) {
    // หากไม่พบคอร์ส หรือไม่ใช่เจ้าของ ให้ส่งกลับไปหน้าหลักของเทรนเนอร์
    header('Location: manage_courses.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>แก้ไขคอร์ส</title>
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
        .form-container { background-color: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: var(--text-dark); }
        .form-group input, .form-group textarea {
            width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px;
            font-size: 1em; font-family: 'Kanit', sans-serif;
        }
        .form-actions { display: flex; gap: 15px; margin-top: 30px; }
        .btn { padding: 12px 25px; border-radius: 8px; text-decoration: none; font-weight: 600; cursor: pointer; border: none; }
        .btn-primary { background-color: var(--primary-color); color: #fff; }
        .btn-secondary { background-color: #6c757d; color: #fff; }
        .message-box { padding: 15px; margin-bottom: 20px; border-radius: 8px; }
        .message-box.error { background-color: #ffe6e6; color: #dc3545; border: 1px solid #dc3545; }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php require 'includes/sidebar.php'; ?>

    <main class="main-content">
        <h1><i class="fas fa-edit"></i> แก้ไขคอร์ส</h1>

        <div class="form-container">
            <?php if ($message): ?>
                <div class="message-box <?= $message_type ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form action="edit_course.php?id=<?= $course_id ?>" method="POST">
                <div class="form-group">
                    <label for="course_name">ชื่อคอร์ส</label>
                    <input type="text" id="course_name" name="course_name" value="<?= htmlspecialchars($course['course_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="description">คำอธิบายคอร์ส</label>
                    <textarea id="description" name="description" rows="3"><?= htmlspecialchars($course['description']) ?></textarea>
                </div>
                <div class="form-group">
                    <label for="duration_minutes">ระยะเวลา (นาที)</label>
                    <input type="number" id="duration_minutes" name="duration_minutes" value="<?= htmlspecialchars($course['duration_minutes']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="price">ราคา (บาท)</label>
                    <input type="number" id="price" step="0.01" name="price" value="<?= htmlspecialchars($course['price']) ?>" required>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึกการเปลี่ยนแปลง</button>
                    <a href="manage_courses.php" class="btn btn-secondary">ยกเลิก</a>
                </div>
            </form>
        </div>
    </main>
</div>
</body>
</html>