<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ตรวจสอบว่าผู้ใช้ล็อกอินในฐานะ 'trainer' หรือไม่
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'trainer') {
    // หากไม่ใช่ ให้ส่งกลับไปหน้า login
    header('Location: ../login.php');
    exit();
}