<?php
session_start();

// ตรวจสอบว่า 1. ได้ล็อกอินเข้ามาหรือยัง และ 2. มี role เป็น 'trainer' หรือไม่
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'trainer') {
    // ถ้าไม่ใช่ trainer ให้ส่งกลับไปหน้า login
    header('Location: ../login.php?error=trainer_required');
    exit(); // หยุดการทำงานของสคริปต์ทันที
}
?>