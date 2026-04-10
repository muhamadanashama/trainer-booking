<?php
session_start();
require 'includes/db_connect.php';

// ตรวจสอบว่ามีการส่ง ID มาใน URL และเป็นตัวเลขหรือไม่
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: index.php');
    exit();
}
$trainer_id = $_GET['id'];

// --- ดึงข้อมูลทั้งหมดที่เกี่ยวกับเทรนเนอร์คนนี้ ---

// 1. ดึงข้อมูลโปรไฟล์หลัก (จากตาราง users และ trainers_profiles)
$stmt_profile = $pdo->prepare(
    "SELECT u.full_name, u.profile_image_url, p.* FROM users u 
     JOIN trainers_profiles p ON u.id = p.user_id 
     WHERE u.id = ? AND u.role = 'trainer'"
);
$stmt_profile->execute([$trainer_id]);
$profile = $stmt_profile->fetch();

// หากไม่พบโปรไฟล์ของเทรนเนอร์ ให้หยุดการทำงาน
if (!$profile) {
    die("ไม่พบโปรไฟล์ของเทรนเนอร์ที่คุณต้องการ");
}

// 2. ดึงข้อมูลคอร์สที่เทรนเนอร์เปิดสอน (จากตาราง courses)
$stmt_courses = $pdo->prepare("SELECT * FROM courses WHERE trainer_id = ? ORDER BY price ASC");
$stmt_courses->execute([$trainer_id]);
$courses = $stmt_courses->fetchAll();

// 3. ดึงตารางเวลาที่ว่าง (จากตาราง schedules)
// เงื่อนไข: ยังไม่ถูกจอง (is_booked = 0) และเป็นเวลาในอนาคต (start_time > NOW())
$stmt_schedule = $pdo->prepare("SELECT * FROM schedules WHERE trainer_id = ? AND is_booked = 0 AND start_time > NOW() ORDER BY start_time ASC");
$stmt_schedule->execute([$trainer_id]);
$schedules = $stmt_schedule->fetchAll();

// ตรวจสอบว่าผู้ใช้ที่กำลังดูหน้านี้คือ Admin หรือไม่
$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$is_customer = (isset($_SESSION['role']) && $_SESSION['role'] === 'customer');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>โปรไฟล์: <?= htmlspecialchars($profile['full_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .profile-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 40px; margin-top: 40px; }
        .profile-sidebar, .profile-main { background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 25px rgba(0,0,0,0.07); }
        .profile-sidebar img { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; display: block; margin: 0 auto 20px auto; border: 4px solid var(--primary-color); }
        .profile-main h2 { font-size: 1.8em; border-bottom: 2px solid var(--primary-color); padding-bottom: 10px; margin-top: 0; margin-bottom: 25px;}
        
        /* CSS สำหรับแสดงคอร์ส */
        .course-details-box { 
            border: 1px solid #ddd; 
            padding: 20px; 
            border-radius: 8px; 
            margin-bottom: 20px; 
            background: #fafafa;
        }
        .course-details-box h3 { margin-top: 0; color: var(--primary-color); font-size: 1.4em; }
        .course-details-box p { margin: 5px 0; }
        .course-details-box strong { font-weight: 600; color: #333; }
        .admin-note { color: red; font-weight: bold; margin-top: 15px; }

        /* CSS สำหรับฟอร์มจอง */
        .booking-form h4 { font-size: 1.2em; margin-top: 25px; margin-bottom: 15px; font-weight: 700; display: flex; align-items: center; }
        .booking-form h4 i { margin-right: 10px; color: var(--primary-color); }
        .booking-form .radio-group { display: flex; flex-direction: column; gap: 12px; }
        .booking-form label {
            background-color: var(--background-grey); padding: 15px; border-radius: 8px; cursor: pointer;
            transition: all 0.2s ease; border: 1px solid var(--border-color); display: block;
        }
        .booking-form input[type="radio"] { display: none; }
        .booking-form input[type="radio"]:checked + label {
            background-color: #e0f2ff; border-color: var(--primary-color);
            font-weight: bold; box-shadow: 0 0 0 2px var(--primary-color);
        }
        .button-cancel {
            display: block; 
            width: 100%; 
            padding: 15px; 
            font-size: 1.2em; 
            text-align: center; 
            margin-top: 10px;
            background-color: #f0f0f0;
            color: #333;
            border-radius: 8px;
            text-decoration: none;
            transition: background-color 0.2s;
        }
        .button-cancel:hover { background-color: #e0e0e0; }

        @media (max-width: 992px) { .profile-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body style="background-color: var(--background-grey);">
    <header class="main-header scrolled">
        </header>

    <div class="container" style="padding-top: 40px;">
        <div class="profile-grid">
            <aside class="profile-sidebar">
                <img src="<?= htmlspecialchars($profile['profile_image_url'] ?? 'assets/images/default_profile.png') ?>" alt="รูปโปรไฟล์">
                <h1 style="text-align: center;"><?= htmlspecialchars($profile['full_name']) ?></h1>
                <p><strong><i class="fas fa-star"></i> ความเชี่ยวชาญ:</strong> <?= htmlspecialchars($profile['specialty']) ?></p>
                <p><strong><i class="fas fa-map-marker-alt"></i> สถานที่:</strong> <?= htmlspecialchars($profile['location']) ?></p>
                <hr>
                <h3>เกี่ยวกับเทรนเนอร์</h3>
                <p><?= nl2br(htmlspecialchars($profile['bio'] ?: 'ยังไม่มีข้อมูลประวัติ')) ?></p>
            </aside>

            <div class="profile-main">
                
                <h2><i class="fas fa-book"></i> คอร์สที่เปิดสอน</h2>

                <?php if (count($courses) > 0): ?>
                    <?php foreach($courses as $course): ?>
                        <div class="course-details-box">
                            <h3><?= htmlspecialchars($course['course_name']) ?></h3>
                            <p><strong>ราคา:</strong> <span style="float: right; font-weight: bold; color: var(--secondary-color);"><?= number_format($course['price'], 2) ?> บาท</span></p>
                            <p><strong>ระยะเวลา:</strong> <?= $course['duration_minutes'] ?> นาที</p>
                            <p><strong>รายละเอียด:</strong> <?= nl2br(htmlspecialchars($course['description'] ?? 'ไม่มีรายละเอียด')) ?></p>
                            
                            <?php if ($is_admin): ?>
                                <p class="admin-note">รหัสคอร์ส: #<?= $course['id'] ?> (สำหรับ Admin)</p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align: center; color: #999;">เทรนเนอร์ยังไม่เปิดคอร์สสอน</p>
                <?php endif; ?>
                
                <hr style="margin: 40px 0;">
                
                <h2>จองคอร์สและเวลา</h2>

                <?php if ($is_customer): ?>
                    
                    <?php if (count($courses) > 0 && count($schedules) > 0): ?>
                        <form action="booking.php" method="POST" class="booking-form">
                            <h4><i class="fas fa-book-open"></i> 1. เลือกคอร์สที่ต้องการ</h4>
                            <div class="radio-group">
                                <?php foreach($courses as $course): ?>
                                    <div>
                                        <input type="radio" id="course_<?= $course['id'] ?>" name="course_id" value="<?= $course['id'] ?>" required>
                                        <label for="course_<?= $course['id'] ?>">
                                            <strong><?= htmlspecialchars($course['course_name']) ?></strong> (<?= $course['duration_minutes'] ?> นาที)
                                            <span style="float: right; font-weight: bold; color: var(--secondary-color);"><?= number_format($course['price'], 2) ?> บาท</span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <h4 style="margin-top: 30px;"><i class="fas fa-clock"></i> 2. เลือกวัน-เวลาที่สะดวก</h4>
                            <div class="radio-group">
                                <?php foreach($schedules as $schedule): ?>
                                    <div>
                                        <input type="radio" id="schedule_<?= $schedule['id'] ?>" name="schedule_id" value="<?= $schedule['id'] ?>" required>
                                        <label for="schedule_<?= $schedule['id'] ?>"><?= date('วัน l ที่ d F Y, เวลา H:i', strtotime($schedule['start_time'])) ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <input type="hidden" name="trainer_id" value="<?= $trainer_id ?>">
                            <button type="submit" class="button" style="width: 100%; padding: 15px; font-size: 1.2em; margin-top: 30px;">ดำเนินการจอง</button>
                            <a href="index.php" class="button-cancel">กลับสู่หน้าหลัก</a>
                        </form>
                    <?php else: ?>
                        <div style="background-color: #fffbe6; padding: 20px; border-radius: 8px; text-align: center;">
                            <p style="margin: 0;">ขออภัย, ขณะนี้เทรนเนอร์ยังไม่เปิดคอร์สสอนหรือยังไม่ได้กำหนดตารางเวลาที่ว่าง</p>
                        </div>
                        <a href="index.php" class="button-cancel" style="margin-top: 20px;">กลับสู่หน้าหลัก</a>
                    <?php endif; ?>

                <?php elseif ($is_admin): ?>
                    <p style="text-align: center; color: #17a2b8;">(โหมดผู้ดูแลระบบ: การจองถูกปิดใช้งาน)</p>
                <?php else: ?>
                    <p style="text-align: center;">กรุณา <a href="login.php">เข้าสู่ระบบ</a> ในฐานะลูกค้าเพื่อทำการจอง</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

</body>
</html>