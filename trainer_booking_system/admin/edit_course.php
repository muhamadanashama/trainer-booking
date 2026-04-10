<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$message = '';
$message_type = '';

$course_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($course_id === 0) {
    header("Location: manage_courses.php");
    exit();
}

// --- ดึงข้อมูลคอร์สปัจจุบันเพื่อแสดงในฟอร์ม ---
$stmt = $pdo->prepare("SELECT c.*, u.full_name AS trainer_name FROM courses c JOIN users u ON c.trainer_id = u.id WHERE c.id = ?");
$stmt->execute([$course_id]);
$course = $stmt->fetch();

if (!$course) {
    $_SESSION['error_message'] = "ไม่พบคอร์สที่ต้องการแก้ไข (ID: $course_id)";
    header("Location: manage_courses.php");
    exit();
}

// --- ดึงข้อมูลเทรนเนอร์ทั้งหมดสำหรับ Dropdown ---
$trainers_stmt = $pdo->query("SELECT id, full_name FROM users WHERE role = 'trainer' ORDER BY full_name ASC");
$all_trainers = $trainers_stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_name = trim($_POST['course_name']);
    $description = trim($_POST['description']);
    $duration = filter_var($_POST['duration_minutes'], FILTER_SANITIZE_NUMBER_INT);
    $price = $_POST['price'];
    $trainer_id = $_POST['trainer_id'];
    $current_image_path = $_POST['current_image_path'];
    $image_path = $current_image_path; // ใช้รูปเดิมเป็นค่าเริ่มต้น

    // --- จัดการการอัปโหลดรูปภาพใหม่ (ถ้ามี) ---
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $target_dir = "../uploads/courses/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0755, true);
            }

            $file_extension = strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION));
            $unique_filename = uniqid('course_', true) . '.' . $file_extension;
            $target_file = $target_dir . $unique_filename;

            $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
            if (in_array($file_extension, $allowed_types)) {
                if (move_uploaded_file($_FILES["image"]["tmp_name"], $target_file)) {
                    // ลบรูปเก่า (ถ้ามี)
                    if (!empty($current_image_path) && file_exists('../' . $current_image_path)) {
                        unlink('../' . $current_image_path);
                    }
                    $image_path = 'uploads/courses/' . $unique_filename; // อัปเดตเป็น path รูปใหม่
                } else {
                    $message = "เกิดข้อผิดพลาดในการอัปโหลดไฟล์ใหม่";
                    $message_type = "error";
                }
            } else {
                $message = "อนุญาตเฉพาะไฟล์รูปภาพ (JPG, JPEG, PNG, GIF) เท่านั้น";
                $message_type = "error";
            }
        }
    // --- อัปเดตข้อมูลลงฐานข้อมูล (ถ้าไม่มีข้อผิดพลาด) ---
    if ($message_type !== 'error') {
        try {
            $sql = "UPDATE courses SET course_name = ?, description = ?, duration_minutes = ?, price = ?, image_url = ?, trainer_id = ? WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute([$course_name, $description, $duration, $price, $image_path, $trainer_id, $course_id])) {
                $_SESSION['success_message'] = "แก้ไขคอร์ส '" . htmlspecialchars($course_name) . "' เรียบร้อยแล้ว";
                header("Location: manage_courses.php");
                exit();
            } else {
                $message = "ไม่สามารถแก้ไขคอร์สได้";
                $message_type = "error";
            }
        } catch (PDOException $e) {
            $message = "เกิดข้อผิดพลาดฐานข้อมูล: " . $e->getMessage();
            $message_type = "error";
        }
    }

    // อัปเดตข้อมูลในตัวแปร $course เพื่อให้ฟอร์มแสดงข้อมูลที่เพิ่งกรอกไป แม้จะเกิด error
    $course['course_name'] = $course_name;
    $course['description'] = $description;
    $course['price'] = $price;
    $course['image_url'] = $image_path;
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
        .form-container { background-color: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: var(--text-dark); }
        .form-group input[type="text"], .form-group input[type="number"], .form-group textarea, .form-group select {
            width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px;
            font-size: 1em; font-family: 'Kanit', sans-serif;
        }
        .form-group textarea { min-height: 120px; resize: vertical; }
        .form-actions { display: flex; gap: 15px; margin-top: 30px; }
        .btn { padding: 12px 25px; border-radius: 8px; text-decoration: none; font-weight: 600; cursor: pointer; border: none; }
        .btn-primary { background-color: var(--primary-color); color: #fff; }
        .btn-secondary { background-color: #6c757d; color: #fff; }
        .message-box { padding: 15px; margin-bottom: 20px; border-radius: 8px; }
        .message-box.error { background-color: #ffe6e6; color: #dc3545; border: 1px solid #dc3545; }
        .current-image-preview { display: block; max-width: 200px; max-height: 150px; border-radius: 8px; margin-top: 10px; border: 1px solid #ddd; }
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

                <form action="edit_course.php?id=<?= $course_id ?>" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="current_image_path" value="<?= htmlspecialchars($course['image_url']) ?>">

                    <div class="form-group">
                        <label for="trainer_id">เทรนเนอร์ (เจ้าของคอร์ส)</label>
                        <select id="trainer_id" name="trainer_id" required>
                            <?php foreach ($all_trainers as $trainer): ?>
                                <option value="<?= $trainer['id'] ?>" <?= ($course['trainer_id'] == $trainer['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($trainer['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="course_name">ชื่อคอร์ส</label>
                        <input type="text" id="course_name" name="course_name" value="<?= htmlspecialchars($course['course_name']) ?>">
                    </div>

                    <div class="form-group">
                        <label for="description">คำอธิบายคอร์ส</label>
                        <textarea id="description" name="description"><?= htmlspecialchars($course['description']) ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="duration_minutes">ระยะเวลา (นาที)</label>
                        <input type="number" id="duration_minutes" name="duration_minutes" value="<?= htmlspecialchars($course['duration_minutes']) ?>" placeholder="เช่น: 60">
                    </div>

                    <div class="form-group">
                        <label for="price">ราคา (บาท)</label>
                        <input type="number" id="price" name="price" value="<?= htmlspecialchars($course['price']) ?>" step="0.01" min="0">
                    </div>

                    <div class="form-group">
                        <label for="image">เปลี่ยนรูปภาพประกอบ</label>
                        <?php if ($course['image_url']): ?>
                            <p>รูปภาพปัจจุบัน:</p>
                            <img src="../<?= htmlspecialchars($course['image_url']) ?>" alt="Current Image" class="current-image-preview">
                        <?php else: ?>
                            <p>ไม่มีรูปภาพปัจจุบัน</p>
                        <?php endif; ?>
                        <input type="file" id="image" name="image" accept="image/*" style="margin-top: 15px;">
                        <small style="color: var(--text-light); display: block; margin-top: 5px;">
                            (เลือกไฟล์ใหม่เพื่อแทนที่รูปเดิม)
                        </small>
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