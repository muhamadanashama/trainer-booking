<?php
// หาชื่อไฟล์ปัจจุบันเพื่อใช้กำหนด active class
$current_page = basename($_SERVER['PHP_SELF']);
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <h2>FitConnect</h2>
        <small>Trainer Panel</small>
    </div>
    <nav class="sidebar-nav">
        <a href="dashboard.php" class="<?= ($current_page == 'dashboard.php') ? 'active' : '' ?>">
            <i class="fas fa-tachometer-alt"></i> แดชบอร์ด
        </a>
        <a href="bookings.php" class="<?= ($current_page == 'bookings.php') ? 'active' : '' ?>">
            <i class="fas fa-history"></i> รายการจอง
        </a>
        <a href="manage_schedule.php" class="<?= ($current_page == 'manage_schedule.php') ? 'active' : '' ?>">
            <i class="fas fa-calendar-alt"></i> จัดการตารางเวลา
        </a>
        <a href="manage_courses.php" class="<?= ($current_page == 'manage_courses.php') ? 'active' : '' ?>">
            <i class="fas fa-book-open"></i> จัดการคอร์ส
        </a>
        <a href="../index.php" target="_blank"><i class="fas fa-globe"></i> ดูหน้าเว็บไซต์</a>
    </nav>
    <div class="sidebar-footer">
        <a href="../logout.php" class="logout-link" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?')">
            <i class="fas fa-sign-out-alt"></i> ออกจากระบบ
        </a>
    </div>
</aside>