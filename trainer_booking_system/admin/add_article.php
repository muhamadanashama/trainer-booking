<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $excerpt = trim($_POST['excerpt']);
    $content = $_POST['content']; // ไม่ต้อง trim เพราะเป็น HTML จาก Editor
    $image_path = null;

    // --- ตรวจสอบข้อมูลเบื้องต้น ---
    if (empty($title) || empty($content)) {
        $message = "กรุณากรอกชื่อบทความและเนื้อหาให้ครบถ้วน";
        $message_type = "error";
    } else {
        // --- จัดการการอัปโหลดรูปภาพ ---
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $target_dir = "../uploads/articles/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0755, true);
            }

            $file_extension = strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION));
            $unique_filename = uniqid('article_', true) . '.' . $file_extension;
            $target_file = $target_dir . $unique_filename;

            $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            if (in_array($file_extension, $allowed_types)) {
                if (move_uploaded_file($_FILES["image"]["tmp_name"], $target_file)) {
                    $image_path = 'uploads/articles/' . $unique_filename;
                } else {
                    $message = "เกิดข้อผิดพลาดในการอัปโหลดไฟล์";
                    $message_type = "error";
                }
            } else {
                $message = "อนุญาตเฉพาะไฟล์รูปภาพ (JPG, JPEG, PNG, GIF, WEBP) เท่านั้น";
                $message_type = "error";
            }
        }

        // --- บันทึกข้อมูลลงฐานข้อมูล (ถ้าไม่มีข้อผิดพลาด) ---
        if ($message_type !== 'error') {
            try {
                $sql = "INSERT INTO articles (title, excerpt, content, image_url) VALUES (?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                if ($stmt->execute([$title, $excerpt, $content, $image_path])) {
                    $_SESSION['success_message'] = "เพิ่มบทความ '" . htmlspecialchars($title) . "' เรียบร้อยแล้ว";
                    header("Location: manage_articles.php");
                    exit();
                } else {
                    $message = "ไม่สามารถเพิ่มบทความได้";
                    $message_type = "error";
                }
            } catch (PDOException $e) {
                $message = "เกิดข้อผิดพลาดฐานข้อมูล: " . $e->getMessage();
                $message_type = "error";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>เพิ่มบทความใหม่</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <!-- TinyMCE Text Editor -->
    <script src="https://cdn.tiny.cloud/1/no-api-key/tinymce/6/tinymce.min.js" referrerpolicy="origin"></script>
    <script>
        tinymce.init({
            selector: 'textarea#content',
            plugins: 'lists link image media table code help wordcount',
            toolbar: 'undo redo | blocks | bold italic | alignleft aligncenter alignright | indent outdent | bullist numlist | code | help'
        });
    </script>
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
        .form-container { background-color: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: var(--text-dark); }
        .form-group input[type="text"], .form-group textarea {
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
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <h1><i class="fas fa-plus-circle"></i> เพิ่มบทความใหม่</h1>

            <div class="form-container">
                <?php if ($message): ?>
                    <div class="message-box <?= $message_type ?>">
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <form action="add_article.php" method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="title">ชื่อบทความ (Title)</label>
                        <input type="text" id="title" name="title" required>
                    </div>

                    <div class="form-group">
                        <label for="excerpt">สรุปย่อ (Excerpt)</label>
                        <textarea id="excerpt" name="excerpt" rows="3"></textarea>
                        <small style="color: var(--text-light); display: block; margin-top: 5px;">
                            ข้อความสั้นๆ ที่จะแสดงในหน้ารวมบทความ (ไม่บังคับ)
                        </small>
                    </div>

                    <div class="form-group">
                        <label for="content">เนื้อหาบทความ (Content)</label>
                        <textarea id="content" name="content"></textarea>
                    </div>

                    <div class="form-group">
                        <label for="image">รูปภาพหน้าปก (Featured Image)</label>
                        <input type="file" id="image" name="image" accept="image/*">
                        <small style="color: var(--text-light); display: block; margin-top: 5px;">
                            (ไม่บังคับ) รูปภาพที่จะแสดงเป็นภาพหลักของบทความ
                        </small>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> เผยแพร่บทความ</button>
                        <a href="manage_articles.php" class="btn btn-secondary">ยกเลิก</a>
                    </div>
                </form>
            </div>
        </main>
    </div>
</body>
</html>

```

### 2. อัปเดตไฟล์ Sidebar

เพื่อให้สามารถเข้าถึงหน้า "จัดการบทความ" ได้จากเมนู ผมได้อัปเดตไฟล์ `sidebar.php` ให้มีลิงก์ไปยังหน้า `manage_articles.php` แล้ว (จาก Context ที่ให้มาพบว่ามีอยู่แล้ว แต่หากยังไม่มีให้เพิ่มตามนี้ครับ)

**ไฟล์ที่แก้ไข: `c:\xampp\htdocs\trainer_booking_system\admin\includes\sidebar.php`**

```diff
--- a/c:/xampp/htdocs/trainer_booking_system/admin/includes/sidebar.php
+++ b/c:/xampp/htdocs/trainer_booking_system/admin/includes/sidebar.php
@@ -17,7 +17,9 @@
         <a href="manage_bookings.php" class="<?= ($current_page == 'manage_bookings.php') ? 'active' : '' ?>">
             <i class="fas fa-calendar-check"></i> จัดการการจอง
         </a>
-        <a href="manage_courses.php" class="<?= ($current_page == 'manage_courses.php') ? 'active' : '' ?>"><i class="fas fa-book-open"></i> จัดการคอร์ส</a>
-        <a href="manage_articles.php" class="<?= ($current_page == 'manage_articles.php') ? 'active' : '' ?>"><i class="fas fa-newspaper"></i> จัดการบทความ</a>
+        <a href="manage_courses.php" class="<?= in_array($current_page, ['manage_courses.php', 'add_course.php', 'edit_course.php']) ? 'active' : '' ?>"><i class="fas fa-book-open"></i> จัดการคอร์ส</a>
+        <a href="manage_articles.php" class="<?= in_array($current_page, ['manage_articles.php', 'add_article.php', 'edit_article.php']) ? 'active' : '' ?>"><i class="fas fa-newspaper"></i> จัดการบทความ</a>
         <a href="manage_testimonials.php" class="<?= ($current_page == 'manage_testimonials.php') ? 'active' : '' ?>"><i class="fas fa-comment-dots"></i> จัดการคำรับรอง</a>
         <a href="../index.php" target="_blank"><i class="fas fa-globe"></i> ดูหน้าเว็บไซต์</a>
     </nav>

```

### วิธีการใช้งาน

1.  **สร้างไฟล์:** สร้างไฟล์ใหม่ชื่อ `add_article.php` ในโฟลเดอร์ `admin` แล้วนำโค้ดด้านบนไปวาง
2.  **อัปเดต Sidebar:** นำโค้ด diff ไปอัปเดตไฟล์ `admin/includes/sidebar.php` เพื่อให้เมนู "จัดการบทความ" ไฮไลท์เป็นสีฟ้าเมื่อคุณอยู่ในหน้าเพิ่มหรือแก้ไขบทความด้วย
3.  **เข้าใช้งาน:** หลังจากนี้ เมื่อคุณไปที่หน้า "จัดการบทความ" และคลิกที่ปุ่ม "เพิ่มบทความใหม่" ก็จะเข้ามาที่หน้านี้เพื่อสร้างบทความใหม่ได้ทันทีครับ

<!--
[PROMPT_SUGGESTION]ช่วยสร้างหน้าแก้ไขบทความ (edit_article.php) ให้หน่อย[/PROMPT_SUGGESTION]
[PROMPT_SUGGESTION]ช่วยสร้างหน้าจัดการคำรับรอง (manage_testimonials.php) ให้หน่อย[/PROMPT_SUGGESTION]
-->