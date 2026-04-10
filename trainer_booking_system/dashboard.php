<?php
session_start();

// ตรวจสอบว่าผู้ใช้ล็อกอินเข้ามาแล้วหรือยัง ถ้ายัง ให้ส่งกลับไปหน้า login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}


// 1. รับค่า Role และชื่อผู้ใช้จาก Session
$user_role = $_SESSION['role'];
$user_name = $_SESSION['full_name'];

// 2. กำหนดข้อความต้อนรับและหน้าที่จะส่งต่อไปตาม Role
$welcome_message = '';
$redirect_url = '';

switch ($user_role) {
    case 'admin':
        $welcome_message = "ยินดีต้อนรับ ผู้ดูแลระบบ";
        $redirect_url = 'admin/dashboard.php';
        break;
    case 'trainer':
        $welcome_message = "ยินดีต้อนรับ เทรนเนอร์";
        $redirect_url = 'trainer/dashboard.php'; // (ต้องสร้างหน้านี้สำหรับเทรนเนอร์)
        break;
    default: // 'customer'
        $welcome_message = "ยินดีต้อนรับ";
        $redirect_url = 'index.php';
        break;
}

// 3. ใช้ Meta Refresh Tag เพื่อหน่วงเวลาก่อนส่งต่อไปยังหน้าถัดไป
// ทำให้ผู้ใช้มีเวลาอ่านข้อความต้อนรับก่อน (เช่น 2 วินาที)
header("refresh:2;url=$redirect_url");

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>กำลังเข้าสู่ระบบ...</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .redirect-container {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            text-align: center;
            flex-direction: column;
        }
        .loader {
            border: 8px solid #f3f3f3;
            border-top: 8px solid var(--primary-color);
            border-radius: 50%;
            width: 60px;
            height: 60px;
            animation: spin 1s linear infinite;
            margin-top: 20px;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="redirect-container">
        <h1><?= htmlspecialchars($welcome_message) ?>, <?= htmlspecialchars($user_name) ?>!</h1>
        <p>กำลังนำคุณเข้าสู่ระบบ กรุณารอสักครู่...</p>
        <div class="loader"></div>
    </div>
</body>
</html>