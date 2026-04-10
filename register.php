<?php
session_start();
require 'includes/db_connect.php';

$error_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = $_POST['role'] ?? '';

    if (empty($full_name) || empty($email) || empty($password) || empty($role)) {
        $error_message = 'กรุณากรอกข้อมูลให้ครบทุกช่อง';
    } elseif (strlen($password) < 8) {
        $error_message = 'รหัสผ่านต้องมีความยาวอย่างน้อย 8 ตัวอักษร';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $error_message = 'รหัสผ่านต้องมีตัวเลขอย่างน้อย 1 ตัว';
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            $error_message = 'อีเมลนี้มีผู้ใช้งานแล้ว';
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();
            try {
                $sql = "INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$full_name, $email, $hashed_password, $role]);
                $user_id = $pdo->lastInsertId();

                if ($role === 'trainer') {
                    $sql_profile = "INSERT INTO trainers_profiles (user_id) VALUES (?)";
                    $stmt_profile = $pdo->prepare($sql_profile);
                    $stmt_profile->execute([$user_id]);
                }
                
                $pdo->commit();
                header('Location: login.php?registered=success');
                exit();
            } catch (Exception $e) {
                $pdo->rollBack();
                $error_message = "เกิดข้อผิดพลาดในการสมัครสมาชิก: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>สมัครสมาชิก - FitConnect</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .login-page-wrapper {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }
        .login-image-section {
            flex: 1;
            background-image: url('https://images.pexels.com/photos/416778/pexels-photo-416778.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1');
            background-size: cover;
            background-position: center;
        }
        .login-form-section {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 40px;
            background-color: var(--background-light);
        }
        .login-form-container {
            max-width: 400px;
            width: 100%;
        }
        .login-form-container h1 {
            font-size: 2.2em;
            font-weight: 700;
            text-align: center;
            margin-bottom: 10px;
        }
        .login-form-container p.subtitle {
            text-align: center;
            color: var(--text-light);
            margin-bottom: 30px;
        }
        .login-form-container .input-group input,
        .login-form-container .input-group select {
            padding: 15px 20px 15px 50px;
        }
        .login-form-container .input-icon {
            left: 20px;
            pointer-events: none; /* ทำให้ไอคอนไม่ขวางการคลิก */
        }
        .login-form-container .register-button {
            background-color: var(--primary-color);
            padding: 15px;
            font-size: 1.1em;
        }
        .login-form-container .register-button:hover {
            background-color: var(--primary-hover);
        }
        .login-form-container .extra-links {
            margin-top: 20px;
        }
        @media (max-width: 992px) {
            .login-image-section { display: none; }
            .login-form-section { padding: 20px; }
        }
    </style>
</head>
<body class="form-page-body">
    <div class="login-page-wrapper">
        <div class="login-image-section"></div>
        <div class="login-form-section">
            <div class="login-form-container">
                <h1><i class="fas fa-user-plus" style="color: var(--primary-color);"></i> สร้างบัญชี</h1>
                <p class="subtitle">เริ่มต้นเส้นทางสุขภาพที่ดีกว่ากับเราวันนี้</p>
                
                <?php if ($error_message): ?>
                    <p class="error"><?= htmlspecialchars($error_message) ?></p>
                <?php endif; ?>

                <form action="register.php" method="POST">
                    <div class="input-group"><i class="fas fa-user input-icon"></i><input type="text" name="full_name" placeholder="ชื่อ-นามสกุล" required></div>
                    <div class="input-group"><i class="fas fa-envelope input-icon"></i><input type="email" name="email" placeholder="อีเมล" required></div>
                    <div class="input-group" style="margin-bottom: 5px;"><i class="fas fa-lock input-icon"></i><input type="password" name="password" placeholder="รหัสผ่าน" required></div>
                    <div style="text-align: left; font-size: 0.85em; color: var(--text-light); margin-bottom: 15px; padding-left: 5px;">
                        * ต้องมีความยาวอย่างน้อย 8 ตัวอักษร และมีตัวเลข
                    </div>
                    <div class="input-group"><i class="fas fa-briefcase input-icon"></i><select name="role" required><option value="" disabled selected>เลือกประเภทผู้ใช้งาน</option><option value="customer">ลูกค้า (ต้องการหาเทรนเนอร์)</option><option value="trainer">เทรนเนอร์ (ต้องการสอน)</option></select></div>
                    <button type="submit" class="register-button"><i class="fas fa-check-circle"></i> สมัครสมาชิก</button>
                </form>

                <div class="separator">หรือ</div>

                <div class="extra-links">
                    <p style="text-align: center; color: var(--text-light);">มีบัญชีอยู่แล้ว? <a href="login.php">เข้าสู่ระบบที่นี่</a></p>
                    <a href="index.php" style="display: block; text-align: center; margin-top: 15px; color: var(--text-light);"><i class="fas fa-home"></i> กลับสู่หน้าหลัก</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>