<?php
session_start();
require 'includes/db_connect.php';

// ตรวจสอบว่ามีการส่ง ID มาใน URL และเป็นตัวเลขหรือไม่
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: index.php');
    exit();
}
$trainer_id = $_GET['id'];

// 1. ดึงข้อมูลโปรไฟล์หลัก (จากตาราง users และ trainers_profiles)
$stmt_profile = $pdo->prepare(
    "SELECT 
        u.full_name, 
        u.profile_image_url, 
        p.specialty, 
        p.location, 
        p.bio 
     FROM users u 
     LEFT JOIN trainers_profiles p ON u.id = p.user_id 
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
// แก้ไข: สร้างเวลาปัจจุบันใน PHP เพื่อป้องกันปัญหา Timezone
$current_time_utc = new DateTime('now', new DateTimeZone('UTC'));
$current_time_formatted = $current_time_utc->format('Y-m-d H:i:s');

$stmt_schedule = $pdo->prepare("SELECT * FROM schedules WHERE trainer_id = ? AND is_booked = 0 AND start_time > ? ORDER BY start_time ASC");
$stmt_schedule->execute([$trainer_id, $current_time_formatted]);
$schedules = $stmt_schedule->fetchAll();

// 5. กำหนดเงื่อนไขบทบาท
$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$is_customer = (isset($_SESSION['role']) && $_SESSION['role'] === 'customer');
$is_owner = (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $trainer_id && $_SESSION['role'] === 'trainer');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>โปรไฟล์: <?= htmlspecialchars($profile['full_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* --- Professional Profile Layout --- */
        .profile-grid { 
            display: grid; 
            grid-template-columns: 320px 1fr; 
            gap: 40px; 
            margin-top: 40px; 
            align-items: start;
        }
        .profile-sidebar { 
            background: #fff; 
            padding: 30px; 
            border-radius: 12px; 
            box-shadow: 0 4px 25px rgba(0,0,0,0.07);
            position: sticky;
            top: 120px; /* ระยะห่างจาก top เมื่อ scroll */
        }
        .profile-main {
            background: #fff; 
            padding: 30px; 
            border-radius: 12px; 
            box-shadow: 0 4px 25px rgba(0,0,0,0.07);
        }
        .profile-sidebar img { 
            width: 150px; height: 150px; border-radius: 50%; 
            object-fit: cover; display: block; margin: 0 auto 20px auto; 
            border: 5px solid var(--background-light);
            box-shadow: 0 0 15px rgba(0,0,0,0.2);
        }
        .profile-sidebar h1 {
            text-align: center;
            font-size: 1.8em;
            margin-bottom: 10px;
        }
        .profile-sidebar .specialty {
            text-align: center;
            color: var(--primary-color);
            font-weight: 500;
            margin-bottom: 20px;
        }
        .profile-info p {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            color: var(--text-dark);
        }
        .profile-info i {
            color: var(--text-light);
            width: 20px;
            text-align: center;
        }
        .profile-main h2 { 
            font-size: 1.8em; 
            border-bottom: 2px solid var(--primary-color); 
            padding-bottom: 10px; 
            margin-top: 0; 
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        /* Course Card Styles */
        .course-card {
            background: #fdfdfd;
            border: 1px solid #eee;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            transition: box-shadow 0.3s ease;
        }
        .course-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        .course-card h3 {
            margin: 0 0 15px 0;
            font-size: 1.4em;
        }
        .course-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .course-info .price {
            font-size: 1.5em;
            font-weight: 700;
            color: var(--secondary-color);
        }

        /* Booking Form Styles */
        .booking-form h4 { font-size: 1.3em; margin-top: 25px; margin-bottom: 15px; font-weight: 700; display: flex; align-items: center; }
        .booking-form h4 i { margin-right: 10px; color: var(--primary-color); }
        .booking-form .radio-group { display: grid; grid-template-columns: 1fr; gap: 12px; }
        .booking-form label {
            background-color: var(--background-grey); padding: 15px; border-radius: 8px; cursor: pointer; transition: all 0.2s ease;
            border: 2px solid var(--border-color);
            display: block;
        }
        .booking-form input[type="radio"] { display: none; }
        .booking-form input[type="radio"]:checked + label {
            background-color: #f0f8ff;
            border-color: var(--primary-color);
            box-shadow: 0 0 10px rgba(0, 123, 255, 0.2);
        }
        .owner-view { background: #fffaf0; border-left: 4px solid #ffc107; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .owner-view p { margin: 0; color: #856404; }
        @media (max-width: 992px) { 
            .profile-grid { grid-template-columns: 1fr; } 
            .profile-sidebar { position: static; }
        }
    </style>
</head>
<body style="background-color: var(--background-grey);">
    <header class="main-header scrolled">
        <div class="container">
            <nav class="navbar">
                <a href="index.php" class="brand">FitConnect</a>
                <div class="nav-right">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <span>สวัสดี, <?= htmlspecialchars($_SESSION['full_name']) ?>!</span>
                        <a href="edit_profile.php">แก้ไขโปรไฟล์</a>
                        <a href="logout.php" class="nav-button-secondary" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?');">ออกจากระบบ</a>
                    <?php else: ?>
                        <a href="login.php" class="nav-button-secondary">เข้าสู่ระบบ</a>
                        <a href="register.php" class="nav-button-primary">สมัครสมาชิก</a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    </header>

    <div class="container" style="padding-top: 40px;">
        <div class="profile-grid">
            <aside class="profile-sidebar">
                <img src="<?= htmlspecialchars($profile['profile_image_url'] ?? 'assets/images/default.png') ?>" alt="รูปโปรไฟล์">
                <h1><?= htmlspecialchars($profile['full_name']) ?></h1>
                <p class="specialty"><?= htmlspecialchars($profile['specialty']) ?></p>
                <div class="profile-info">
                    <p><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($profile['location']) ?></p>
                </div>
                <hr>
                <h3><i class="fas fa-info-circle"></i> เกี่ยวกับเทรนเนอร์</h3>
                <p><?= nl2br(htmlspecialchars($profile['bio'] ?: 'ยังไม่มีข้อมูลประวัติ')) ?></p>

                <?php if ($is_owner): ?>
                    <a href="edit_profile.php" class="button" style="width: 100%; margin-top: 20px; text-align:center;">
                        <i class="fas fa-edit"></i> แก้ไขโปรไฟล์
                    </a>
                <?php endif; ?>
            </aside>

            <div class="profile-main">
                
                <h2><i class="fas fa-dumbbell"></i> คอร์สที่เปิดสอน</h2>

                <?php if (count($courses) > 0): ?>
                    <?php foreach($courses as $course): ?>
                        <div class="course-card">
                            <h3><?= htmlspecialchars($course['course_name']) ?></h3>
                            <p><?= nl2br(htmlspecialchars($course['description'] ?? 'ไม่มีรายละเอียด')) ?></p>
                            <div class="course-info">
                                <span><i class="fas fa-clock"></i> <?= $course['duration_minutes'] ?> นาที</span>
                                <span class="price"><?= number_format($course['price'], 2) ?> บาท</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align: center; color: #999;">เทรนเนอร์ยังไม่เปิดคอร์สสอน</p>
                <?php endif; ?>
                
                <hr style="margin: 30px 0;">

                <?php if ($is_customer): ?>
                    <h2><i class="fas fa-calendar-check"></i> จองคิวเทรนเนอร์</h2>
                    <div>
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
                                <h4 style="margin-top: 30px;"><i class="fas fa-clock"></i> 2. เลือกเวลาที่ว่าง</h4>
                                <div class="radio-group">
                                    <?php foreach($schedules as $schedule): ?>
                                        <div>
                                            <input type="radio" id="schedule_<?= $schedule['id'] ?>" name="schedule_id" value="<?= $schedule['id'] ?>" required>
                                            <label for="schedule_<?= $schedule['id'] ?>"><?= date('วัน l ที่ d F Y, เวลา H:i', strtotime($schedule['start_time'])) ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                
                                <input type="hidden" name="trainer_id" value="<?= $trainer_id ?>">
                                <div class="form-actions" style="margin-top: 30px;">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-calendar-check"></i> ดำเนินการจอง</button>
                                    <a href="index.php" class="btn btn-secondary">กลับสู่หน้าหลัก</a>
                                </div>
                            </form>
                        <?php else: ?>
                            <div style="background-color: #fffbe6; padding: 20px; border-radius: 8px; text-align: center;">
                                <p style="margin: 0;">ขออภัย, ขณะนี้เทรนเนอร์ยังไม่เปิดคอร์สสอนหรือยังไม่ได้กำหนดตารางเวลาที่ว่าง</p>
                            </div>
                            <a href="index.php" class="button-cancel" style="margin-top: 20px;">กลับสู่หน้าหลัก</a>
                        <?php endif; ?>
                        
                    </div>
                <?php elseif ($is_owner || $is_admin): ?>
                    <div class="owner-view">
                        <p><i class="fas fa-eye"></i> คุณกำลังดูโปรไฟล์นี้ในฐานะเจ้าของ/แอดมิน</p>
                    </div>
                    <a href="trainer/manage_schedule.php" class="button" style="width: 100%; text-align:center;">ไปที่หน้าจัดการตารางเวลา</a>
                <?php else: // Not logged in ?>
                    <div style="background-color: #f0f0f0; padding: 20px; border-radius: 8px; text-align: center;">
                        <p style="margin: 0;">กรุณา <a href="login.php">เข้าสู่ระบบ</a> หรือ <a href="register.php">สมัครสมาชิก</a> เพื่อทำการจอง</p>
                    </div>
                    <div class="form-actions" style="margin-top: 20px;">
                         <a href="index.php" class="btn btn-secondary" style="width: 100%;">กลับสู่หน้าหลัก</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</body>
</html>