<?php
session_start();
// 1. ตรวจสอบว่าล็อกอินหรือยัง
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

require 'includes/db_connect.php';
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$success_message = '';
$error_message = '';

// 2. ส่วนของการอัปเดตข้อมูล (เมื่อมีการกด "บันทึก")
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    
    // ตรวจสอบว่าอีเมลใหม่ซ้ำกับของคนอื่นหรือไม่ (ยกเว้นของตัวเอง)
    $stmt_check_email = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $stmt_check_email->execute([$email, $user_id]);
    if ($stmt_check_email->fetch()) {
        $error_message = "อีเมลนี้มีผู้ใช้งานอื่นในระบบแล้ว";
    } else {
        $sql_user = "UPDATE users SET full_name = ?, email = ? WHERE id = ?";
        $stmt_user = $pdo->prepare($sql_user);
        $stmt_user->execute([$full_name, $email, $user_id]);

        $_SESSION['full_name'] = $full_name;

        // อัปเดตรหัสผ่าน (ถ้ามีการกรอกรหัสใหม่)
        if (!empty($_POST['new_password'])) {
            if ($_POST['new_password'] === $_POST['confirm_password']) {
                $hashed_password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                $sql_pass = "UPDATE users SET password = ? WHERE id = ?";
                $pdo->prepare($sql_pass)->execute([$hashed_password, $user_id]);
            } else {
                $error_message = "รหัสผ่านใหม่และการยืนยันไม่ตรงกัน!";
            }
        }
        
        // อัปเดตข้อมูลโปรไฟล์และรูปภาพ (เฉพาะเทรนเนอร์)
        if ($user_role === 'trainer') {
            $specialty = trim($_POST['specialty'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $bio = trim($_POST['bio'] ?? '');
            $sql_profile = "UPDATE trainers_profiles SET specialty = ?, location = ?, bio = ? WHERE user_id = ?";
            $pdo->prepare($sql_profile)->execute([$specialty, $location, $bio, $user_id]);

            // จัดการการอัปโหลดรูปภาพ
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
                $file = $_FILES['profile_image'];
                if ($file['size'] > 2097152) { // 2MB limit
                    $error_message = "ขออภัย, ขนาดไฟล์ต้องไม่เกิน 2MB";
                } else {
                    $allowed_types = ['image/jpeg', 'image/png'];
                    if (in_array($file['type'], $allowed_types)) {
                        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                        $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $extension;
                        $upload_path = 'assets/images/profiles/' . $new_filename;
                        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                            $pdo->prepare("UPDATE trainers_profiles SET profile_image_url = ? WHERE user_id = ?")->execute([$upload_path, $user_id]);
                        }
                    } else {
                        $error_message = "อนุญาตเฉพาะไฟล์ JPG และ PNG เท่านั้น";
                    }
                }
            }
        }

        if (empty($error_message)) {
            $_SESSION['success_message'] = "บันทึกข้อมูลของคุณเรียบร้อยแล้ว!";
            header('Location: edit_profile.php');
            exit();
        }
    }
}

// 3. ดึงข้อมูลปัจจุบันมาแสดงในฟอร์ม
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user_data = $stmt->fetch();

if (!$user_data) {
    session_destroy();
    header('Location: login.php?error=invalid_session');
    exit();
}

$trainer_profile = null;
if ($user_role === 'trainer') {
    $stmt_trainer = $pdo->prepare("SELECT * FROM trainers_profiles WHERE user_id = ?");
    $stmt_trainer->execute([$user_id]);
    $trainer_profile = $stmt_trainer->fetch();
}

// รับข้อความแจ้งเตือนจาก Session
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แก้ไขโปรไฟล์ - FitConnect</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* --- Layout Styles (for Admin/Trainer) --- */
        *, *::before, *::after { box-sizing: border-box; }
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
        .main-content h1 { color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em; border-bottom: 2px solid #eee; padding-bottom: 10px; }
        .main-content h1 .fas { margin-right: 15px; color: var(--primary-color); }
    </style>
</head>
<body style="background-color: var(--background-grey);">

    <?php if ($user_role === 'trainer'): // เฉพาะเทรนเนอร์เท่านั้นที่จะมี Sidebar ?>
        <div class="dashboard-wrapper">
            <?php require 'trainer/includes/sidebar.php'; ?>
            <main class="main-content">
                <h1><i class="fas fa-user-edit"></i> แก้ไขโปรไฟล์</h1>
                <div class="form-container" style="padding: 30px;">
    <?php else: // Layout สำหรับ Admin และ Customer (ไม่มี Sidebar) ?>
        <header class="main-header scrolled">
            <div class="container">
                <nav class="navbar">
                    <a href="index.php" class="brand">FitConnect</a>
                    <div class="nav-right">
                        <span>สวัสดี, <?= htmlspecialchars($_SESSION['full_name']) ?>!</span>
                        <?php if ($user_role === 'admin'): ?>
                            <a href="admin/dashboard.php">
                                <i class="fas fa-tachometer-alt"></i> กลับสู่แดชบอร์ด
                            </a>
                        <?php else: // Customer ?>
                            <a href="my_bookings.php">
                                <i class="fas fa-calendar-check"></i> การจองของฉัน
                            </a>
                        <?php endif; ?>
                        <a href="logout.php" class="nav-button-secondary" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?');">
                            <i class="fas fa-sign-out-alt"></i> ออกจากระบบ
                        </a>
                    </div>
                </nav>
            </div>
        </header>
        <div class="page-container">
            <div class="form-container centered">
                <h1 style="text-align: center;">แก้ไขโปรไฟล์</h1>
    <?php endif; ?>

                <?php if ($success_message): ?><p class="success"><?= $success_message ?></p><?php endif; ?>
                <?php if ($error_message): ?><p class="error"><?= $error_message ?></p><?php endif; ?>

                <form action="edit_profile.php" method="POST" enctype="multipart/form-data" class="edit-profile-form">
                    
                    <?php if ($user_role === 'trainer'): ?>
                        <h3>รูปโปรไฟล์</h3>
                        <div class="profile-upload-container">
                            <img src="<?= htmlspecialchars($trainer_profile['profile_image_url'] ?? 'assets/images/default.png') ?>" alt="Profile Picture" class="profile-pic-preview">
                            <div>
                                <label for="profile_image">เลือกรูปภาพใหม่</label>
                                <input type="file" id="profile_image" name="profile_image" accept="image/png, image/jpeg">
                                <small>ขนาดไม่เกิน 2MB (JPG, PNG)</small>
                            </div>
                        </div>
                    <?php endif; ?>

                    <h3>ข้อมูลบัญชี</h3>
                    <label for="full_name">ชื่อ-นามสกุล</label>
                    <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($user_data['full_name']) ?>" required>
                    
                    <label for="email">อีเมล</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($user_data['email']) ?>" required>
                    
                    <h3>เปลี่ยนรหัสผ่าน (กรอกเฉพาะเมื่อต้องการเปลี่ยน)</h3>
                    <label for="new_password">รหัสผ่านใหม่</label>
                    <input type="password" id="new_password" name="new_password" placeholder="กรอกรหัสผ่านใหม่">
                    
                    <label for="confirm_password">ยืนยันรหัสผ่านใหม่</label>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="ยืนยันรหัสผ่านใหม่อีกครั้ง">

                    <?php if ($user_role === 'trainer'): ?>
                        <h3>ข้อมูลโปรไฟล์เทรนเนอร์</h3>
                        <label for="specialty">ความเชี่ยวชาญ</label>
                        <input type="text" id="specialty" name="specialty" placeholder="เช่น: Weight Training, Yoga" value="<?= htmlspecialchars($trainer_profile['specialty'] ?? '') ?>">
                        
                        <label for="location">สถานที่</label>
                        <input type="text" id="location" name="location" placeholder="เช่น: กรุงเทพ, เชียงใหม่" value="<?= htmlspecialchars($trainer_profile['location'] ?? '') ?>">
                        
                        <label for="bio">เกี่ยวกับเทรนเนอร์ (ประวัติ)</label>
                        <textarea id="bio" name="bio" rows="6" placeholder="เล่าประวัติ, ประสบการณ์, และสไตล์การสอนของคุณ..."><?= htmlspecialchars($trainer_profile['bio'] ?? '') ?></textarea>
                    <?php endif; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">บันทึกการเปลี่ยนแปลง</button>
                        <a href="javascript:history.back()" class="btn btn-secondary">ยกเลิก</a>
                    </div>
                </form>

    <?php if ($user_role === 'admin' || $user_role === 'trainer'): ?>
            </div> <?php /* ปิด .form-container ของ trainer */ ?>
        </main>
    </div>
    <?php else: // Customer Layout ?>
        </div>
    </div>
    <?php endif; ?>
</body>
</html>