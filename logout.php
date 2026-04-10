<?php
session_start();    // เริ่ม session เพื่อเข้าถึงข้อมูล
session_unset();    // ลบตัวแปร session ทั้งหมด
session_destroy();  // ทำลาย session
header('Location: login.php'); // ส่งกลับไปที่หน้า login
exit();
?>