<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = $_POST['role'];

    // --- Validation ---
    if (empty($full_name) || empty($email) || empty($password) || empty($role)) {
        $message = "กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน (ชื่อ, อีเมล, รหัสผ่าน, บทบาท)";
        $message_type = "error";
    } elseif ($password !== $confirm_password) {
        $message = "รหัสผ่านและการยืนยันรหัสผ่านไม่ตรงกัน";
        $message_type = "error";
    } else {
        // Check for duplicate email
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $message = "อีเมลนี้มีผู้ใช้งานในระบบแล้ว";
            $message_type = "error";
        } else {
            // --- Insert data ---
            try {
                $pdo->beginTransaction();

                // 1. Insert into users table
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $sql_user = "INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, ?)";
                $stmt_user = $pdo->prepare($sql_user);
                $stmt_user->execute([$full_name, $email, $hashed_password, $role]);
                $user_id = $pdo->lastInsertId();

                // 2. If role is 'trainer', create a profile
                if ($role === 'trainer') {
                    $sql_profile = "INSERT INTO trainers_profiles (user_id, specialty, location, bio, profile_image_url) VALUES (?, 'N/A', 'N/A', 'ยังไม่มีข้อมูล', 'assets/images/default.png')";
                    $stmt_profile = $pdo->prepare($sql_profile);
                    $stmt_profile->execute([$user_id]);
                }

                $pdo->commit();
                $_SESSION['success_message'] = "เพิ่มผู้ใช้ '" . htmlspecialchars($full_name) . "' เรียบร้อยแล้ว";
                header("Location: manage_users.php");
                exit();

            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "เกิดข้อผิดพลาดในการบันทึกข้อมูล: " . $e->getMessage();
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
    <title>เพิ่มผู้ใช้ใหม่</title>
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
        h1 { color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em; border-bottom: 2px solid #eee; padding-bottom: 10px; }
        h1 .fas { margin-right: 15px; color: var(--primary-color); }
        .form-container { background-color: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: var(--text-dark); }
        .form-group input, .form-group select {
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
            <h1><i class="fas fa-user-plus"></i> เพิ่มผู้ใช้ใหม่</h1>

            <div class="form-container">
                <?php if ($message): ?>
                    <div class="message-box <?= $message_type ?>">
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <form action="add_user.php" method="POST">
                    <div class="form-group">
                        <label for="full_name">ชื่อ-นามสกุล</label>
                        <input type="text" id="full_name" name="full_name" required>
                    </div>

                    <div class="form-group">
                        <label for="email">อีเมล</label>
                        <input type="email" id="email" name="email" required>
                    </div>

                    <div class="form-group">
                        <label for="password">รหัสผ่าน</label>
                        <input type="password" id="password" name="password" required>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">ยืนยันรหัสผ่าน</label>
                        <input type="password" id="confirm_password" name="confirm_password" required>
                    </div>

                    <div class="form-group">
                        <label for="role">บทบาท (Role)</label>
                        <select id="role" name="role" required>
                            <option value="customer">Customer</option>
                            <option value="trainer">Trainer</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึกผู้ใช้</button>
                        <a href="manage_users.php" class="btn btn-secondary">ยกเลิก</a>
                    </div>
                </form>
            </div>
        </main>
    </div>
</body>
</html>