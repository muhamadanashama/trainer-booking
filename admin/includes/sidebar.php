<?php
// หาชื่อไฟล์ปัจจุบันเพื่อใช้กำหนด active class
$current_page = basename($_SERVER['PHP_SELF']);
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <h2>FitConnect</h2>
        <small>Admin Panel</small>
    </div>
    <nav class="sidebar-nav">
        <a href="dashboard.php" class="<?= ($current_page == 'dashboard.php') ? 'active' : '' ?>">
            <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>

        <hr style="border-color: #f0f0f0; margin: 10px 0;">

        <a href="manage_users.php" class="<?= in_array($current_page, ['manage_users.php', 'add_user.php', 'edit_user.php']) ? 'active' : '' ?>">
            <i class="fas fa-users-cog"></i> จัดการผู้ใช้งาน
        </a>
        <a href="manage_courses.php" class="<?= in_array($current_page, ['manage_courses.php', 'add_course.php', 'edit_course.php']) ? 'active' : '' ?>">
            <i class="fas fa-book-open"></i> จัดการคอร์ส
        </a>
        <a href="manage_schedules.php" class="<?= ($current_page == 'manage_schedules.php') ? 'active' : '' ?>">
            <i class="fas fa-calendar-alt"></i> จัดการตารางเวลา
        </a>
        <a href="manage_bookings.php" class="<?= ($current_page == 'manage_bookings.php') ? 'active' : '' ?>">
            <i class="fas fa-calendar-check"></i> จัดการการจอง
        </a>

        <hr style="border-color: #f0f0f0; margin: 10px 0;">

        <a href="reports.php" class="<?= in_array($current_page, ['reports.php', 'trainer_report_details.php']) ? 'active' : '' ?>">
            <i class="fas fa-chart-line"></i> รายงาน
        </a>

        <hr style="border-color: #f0f0f0; margin: 10px 0;">

        <a href="../index.php" target="_blank"><i class="fas fa-globe"></i> ดูหน้าเว็บไซต์</a>
    </nav>
    <div class="sidebar-footer">
        <a href="../logout.php" class="logout-link" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?')">
            <i class="fas fa-sign-out-alt"></i> ออกจากระบบ
        </a>
    </div>
</aside>