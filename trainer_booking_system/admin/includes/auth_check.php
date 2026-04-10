<?php
// เริ่มต้น session เพื่อเข้าถึงข้อมูลการล็อกอิน
session_start();

// ตรวจสอบว่า 1. มี session user_id อยู่หรือไม่ (ได้ล็อกอินเข้ามาหรือยัง)
// และ 2. session role มีค่าเป็น 'admin' หรือไม่
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    // หากเงื่อนไขไม่เป็นจริง (ไม่ใช่ admin หรือยังไม่ได้ล็อกอิน)
    // ให้ส่งผู้ใช้กลับไปยังหน้า login.php ที่อยู่โฟลเดอร์นอก
    header('Location: ../login.php?error=admin_required');
    exit(); // หยุดการทำงานของสคริปต์ทันทีเพื่อความปลอดภัย
}
?>