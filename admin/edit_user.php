<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$user_id_to_edit = $_GET['id'] ?? null;
$message = '';
$message_type = '';

if (!$user_id_to_edit) {
    header('Location: manage_users.php'); exit();
}

// ส่วนจัดการการอัปเดตข้อมูล
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    try {
        // 1. อัปเดตข้อมูลพื้นฐาน (ชื่อ, อีเมล, บทบาท)
        $sql = "UPDATE users SET full_name = ?, email = ?, role = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$full_name, $email, $role, $user_id_to_edit]);

        // 2. ตรวจสอบและอัปเดตรหัสผ่าน (ถ้ามีการกรอก)
        if (!empty($new_password)) {
            if ($new_password === $confirm_password) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $sql_pass = "UPDATE users SET password = ? WHERE id = ?";
                $pdo->prepare($sql_pass)->execute([$hashed_password, $user_id_to_edit]);
                $message = "อัปเดตข้อมูลผู้ใช้และรหัสผ่านเรียบร้อยแล้ว";
                $message_type = "success";
            } else {
                $message = "การอัปเดตล้มเหลว: รหัสผ่านใหม่ไม่ตรงกัน";
                $message_type = "error";
            }
        } else {
            // กรณีไม่มีการเปลี่ยนรหัสผ่าน
            $message = "อัปเดตข้อมูลผู้ใช้เรียบร้อยแล้ว (ไม่มีการเปลี่ยนแปลงรหัสผ่าน)";
            $message_type = "success";
        }

    } catch (PDOException $e) {
        if ($e->getCode() == '23000') { // Integrity constraint violation (อีเมลซ้ำ)
            $message = "เกิดข้อผิดพลาด: อีเมล '" . htmlspecialchars($email) . "' นี้มีผู้ใช้อื่นในระบบแล้ว";
            $message_type = "error";
        } else {
            $message = "เกิดข้อผิดพลาดฐานข้อมูล: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

// ดึงข้อมูลผู้ใช้ปัจจุบันมาแสดง
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id_to_edit]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: manage_users.php'); exit();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>แก้ไขข้อมูลผู้ใช้</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* ใช้สไตล์จากไฟล์ add_user.php */
        *, *::before, *::after { box-sizing: border-box; }
        body { background-color: var(--background-grey); margin: 0; font-family: 'Kanit', sans-serif; }
        .dashboard-wrapper { display: flex; min-height: 100vh; }
        .sidebar { width: 260px; background-color: #fff; box-shadow: 2px 0 10px rgba(0,0,0,0.05); display: flex; flex-direction: column; padding: 20px; position: fixed; height: 100%; }
        .main-content { margin-left: 260px; flex-grow: 1; padding: 40px; }
        h1 { color: var(--text-dark); margin-top: 0; margin-bottom: 20px; font-size: 2em; border-bottom: 2px solid #eee; padding-bottom: 10px; }
        h1 .fas { margin-right: 15px; color: var(--primary-color); }
        .form-container { background-color: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: var(--text-dark); }
        .form-group input, .form-group select { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px; font-size: 1em; font-family: 'Kanit', sans-serif; }
        .form-actions { display: flex; gap: 15px; margin-top: 30px; }
        .message-box {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 1.1em;
            text-align: center;
        }
        .message-box.success {
            background-color: #e6ffed; /* Light green */
            color: #28a745; /* Dark green */
            border: 1px solid #28a745;
        }
        .message-box.error {
            background-color: #ffe6e6; /* Light red */
            color: #dc3545; /* Dark red */
            border: 1px solid #dc3545;
        }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php require 'includes/sidebar.php'; ?>

    <main class="main-content">
        <h1><i class="fas fa-user-edit"></i> แก้ไขข้อมูลผู้ใช้ #<?= $user['id'] ?></h1>

        <div class="form-container">
            <?php if ($message): ?>
                <div class="message-box <?= $message_type ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form action="edit_user.php?id=<?= $user_id_to_edit ?>" method="POST">
                <div class="form-group">
                    <label for="full_name">ชื่อ-นามสกุล</label>
                    <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($user['full_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="email">อีเมล</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="role">บทบาท (Role)</label>
                    <select id="role" name="role" required>
                        <option value="customer" <?= ($user['role'] === 'customer') ? 'selected' : '' ?>>Customer</option>
                        <option value="trainer" <?= ($user['role'] === 'trainer') ? 'selected' : '' ?>>Trainer</option>
                        <option value="admin" <?= ($user['role'] === 'admin') ? 'selected' : '' ?>>Admin</option>
                    </select>
                </div>
                <hr style="margin: 30px 0; border-color: #eee;">
                <h3 style="margin-bottom: 20px;">เปลี่ยนรหัสผ่าน (กรอกเฉพาะเมื่อต้องการเปลี่ยน)</h3>
                <div class="form-group">
                    <label for="new_password">รหัสผ่านใหม่</label>
                    <input type="password" id="new_password" name="new_password" placeholder="กรอกรหัสผ่านใหม่อย่างน้อย 6 ตัวอักษร">
                </div>
                <div class="form-group">
                    <label for="confirm_password">ยืนยันรหัสผ่านใหม่</label>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="กรอกรหัสผ่านใหม่อีกครั้ง">
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึกการเปลี่ยนแปลง</button>
                    <a href="manage_users.php" class="btn btn-secondary">ยกเลิก</a>
                </div>
            </form>
        </div>
    </main>
</div>
</body>
</html>