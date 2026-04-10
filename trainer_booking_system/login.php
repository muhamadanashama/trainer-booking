<?php
session_start();
require 'includes/db_connect.php';

$error_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error_message = 'กรุณากรอกอีเมลและรหัสผ่าน';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // บันทึกข้อมูลที่จำเป็นทั้งหมดลง Session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            
            // ตรวจสอบ role แล้วส่งไปหน้า dashboard ที่ถูกต้อง
            if ($user['role'] === 'admin') {
                header('Location: admin/dashboard.php');
            } elseif ($user['role'] === 'trainer') {
                header('Location: trainer/dashboard.php');
            } else {
                // สำหรับ customer หรือ role อื่นๆ ให้กลับไปหน้าหลัก
                $_SESSION['success_message'] = 'เข้าสู่ระบบสำเร็จ!';
                header('Location: index.php');
            }
            exit();
        } else {
            $error_message = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ - FitConnect</title>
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
            background-image: url('https://images.pexels.com/photos/841130/pexels-photo-841130.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1');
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
        .login-form-container .input-group input {
            padding: 15px 20px 15px 50px;
        }
        .login-form-container .input-icon {
            left: 20px;
            pointer-events: none; /* ทำให้ไอคอนไม่ขวางการคลิก */
        }
        .login-form-container .login-button {
            background-color: var(--primary-color);
            padding: 15px;
            font-size: 1.1em;
        }
        .login-form-container .login-button:hover {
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
                <h1><i class="fas fa-dumbbell" style="color: var(--primary-color);"></i> FitConnect</h1>
                <p class="subtitle">เข้าสู่ระบบเพื่อเริ่มต้นเส้นทางสุขภาพของคุณ</p>

                <?php if ($error_message): ?>
                    <p class="error"><?= htmlspecialchars($error_message) ?></p>
                <?php endif; ?>

                <?php if (isset($_GET['registered'])): ?>
                    <p class="success">สมัครสมาชิกสำเร็จ! กรุณาเข้าสู่ระบบ</p>
                <?php endif; ?>

                <form action="login.php" method="POST">
                    <div class="input-group">
                        <i class="fas fa-envelope input-icon"></i>
                        <input type="email" name="email" placeholder="อีเมล" required>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" name="password" placeholder="รหัสผ่าน" required>
                    </div>
                    <div class="form-options" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; font-size: 0.9em;">
                        <label><input type="checkbox" name="remember"> จำฉันไว้ในระบบ</label>
                        <a href="#">ลืมรหัสผ่าน?</a>
                    </div>
                    <button type="submit" class="login-button"><i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบ</button>
                </form>

                <div class="separator">หรือ</div>

                <div class="extra-links">
                    <p style="text-align: center; color: var(--text-light);">ยังไม่มีบัญชี? <a href="register.php">สมัครสมาชิกที่นี่</a></p>
                    <a href="index.php" style="display: block; text-align: center; margin-top: 15px; color: var(--text-light);"><i class="fas fa-home"></i> กลับสู่หน้าหลัก</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>