<?php
// ===== ส่วนที่ 1: แก้ไข Session Start ให้เหลือครั้งเดียว =====
session_start(); 
require 'includes/db_connect.php';

// --- ดึงข้อมูลสำหรับหน้า Home ---
$specialties_stmt = $pdo->query("SELECT DISTINCT specialty FROM trainers_profiles WHERE specialty IS NOT NULL AND specialty != 'N/A' ORDER BY specialty ASC");
$specialties = $specialties_stmt->fetchAll(PDO::FETCH_COLUMN);
$featured_trainers_stmt = $pdo->query("
    SELECT u.id, u.full_name, u.profile_image_url, p.specialty 
    FROM users u 
    JOIN trainers_profiles p ON u.id = p.user_id 
    WHERE u.role = 'trainer' 
    ORDER BY u.id DESC LIMIT 3
");
$featured_trainers = $featured_trainers_stmt->fetchAll();

// --- ดึงข้อมูลคอร์สแนะนำ (3 คอร์สล่าสุด) ---
$recommended_courses_stmt = $pdo->query("
    SELECT c.id, c.course_name, c.price, c.duration_minutes, u.full_name as trainer_name, c.trainer_id
    FROM courses c
    JOIN users u ON c.trainer_id = u.id
    ORDER BY c.id DESC LIMIT 3
");
$recommended_courses = $recommended_courses_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FitConnect - แพลตฟอร์มค้นหาเทรนเนอร์ส่วนตัวมืออาชีพ</title>
    <meta name="description" content="ค้นหาและจองเทรนเนอร์ส่วนตัวมืออาชีพที่เหมาะกับเป้าหมายสุขภาพของคุณ - FitConnect แพลตฟอร์มอันดับหนึ่งสำหรับการออกกำลังกาย">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/aos@next/dist/aos.css" />

    <!-- ===== ส่วนที่ 2: เพิ่ม CSS สำหรับกล่องข้อความแจ้งเตือน ===== -->
    <style>
        .success-alert {
            background-color: #d4edda;
            color: #155724;
            padding: 15px 20px;
            border: 1px solid #c3e6cb;
            border-radius: 8px;
            margin-bottom: 30px;
            text-align: center;
            font-size: 1.1em;
            font-weight: 500;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
        
        .error-alert {
            background-color: #f8d7da;
            color: #721c24;
            padding: 15px 20px;
            border: 1px solid #f5c6cb;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        /* เพิ่มสไตล์สำหรับการแสดงผลบนมือถือ */
        @media (max-width: 768px) {
            .success-alert {
                margin: 15px;
                font-size: 1em;
            }
        }
    </style>
    <!-- ===== จบส่วนเพิ่ม CSS ===== -->

</head>
<body>

    <header class="main-header scrolled">
        <div class="container">
            <nav class="navbar">
                <a href="index.php" class="brand">
                    <i class="fas fa-dumbbell" style="margin-right: 8px;"></i>FitConnect
                </a>
                <div class="nav-right">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <span class="welcome-text">สวัสดี, <?= htmlspecialchars($_SESSION['full_name']) ?>!</span>
                        <?php 
                        if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
                             echo '<a href="admin/dashboard.php" class="nav-button-primary"><i class="fas fa-tachometer-alt" style="margin-right: 5px;"></i>แดชบอร์ด</a>';
                        } elseif (isset($_SESSION['role']) && $_SESSION['role'] === 'trainer') {
                             echo '<a href="trainer/dashboard.php" class="nav-button-primary"><i class="fas fa-tachometer-alt" style="margin-right: 5px;"></i>แดชบอร์ด</a>';
                        }
                        if (isset($_SESSION['role']) && $_SESSION['role'] === 'customer') {
                            echo '<a href="my_bookings.php"><i class="fas fa-calendar-check" style="margin-right: 5px;"></i>การจองของฉัน</a>';
                        }
                        ?>
                        <a href="edit_profile.php"><i class="fas fa-user-edit" style="margin-right: 5px;"></i>แก้ไขโปรไฟล์</a>
                        <a href="logout.php" class="nav-button-secondary" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?');">
                            <i class="fas fa-sign-out-alt" style="margin-right: 5px;"></i>ออกจากระบบ
                        </a>
                    <?php else: ?>
                        <a href="login.php" class="nav-button-secondary"><i class="fas fa-sign-in-alt" style="margin-right: 5px;"></i>เข้าสู่ระบบ</a>
                        <a href="register.php" class="nav-button-primary"><i class="fas fa-user-plus" style="margin-right: 5px;"></i>สมัครสมาชิก</a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    </header>

    <main>

        <!-- ===== ส่วนที่ 3: เพิ่มโค้ด HTML/PHP สำหรับแสดงข้อความ ===== -->
        <div class="container">
            <?php
            if (isset($_SESSION['success_message'])) {
                // ถ้ามีข้อความแจ้งเตือน ให้แสดงผลในกล่องสีเขียว
                echo '<div class="success-alert" data-aos="fade-down">' . 
                     '<i class="fas fa-check-circle" style="margin-right: 8px;"></i>' . 
                     htmlspecialchars($_SESSION['success_message']) . 
                     '</div>';
                
                // หลังจากแสดงผลแล้ว ให้ลบข้อความออกจาก Session
                unset($_SESSION['success_message']);
            }
            if (isset($_SESSION['error_message'])) {
                // ถ้ามีข้อความแจ้งเตือนข้อผิดพลาด
                echo '<div class="error-alert" data-aos="fade-down">' . 
                     '<i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i>' . 
                     htmlspecialchars($_SESSION['error_message']) . 
                     '</div>';
                
                // หลังจากแสดงผลแล้ว ให้ลบข้อความออกจาก Session
                unset($_SESSION['error_message']);
            }
            ?>
        </div>
        <!-- ===== จบส่วนแสดงข้อความ ===== -->

        <section class="hero-section">
             <div class="container hero-container">
                 <div class="hero-content">
                     <h1 class="hero-title" data-aos="fade-up">ค้นหาเทรนเนอร์ที่ใช่<br>เริ่มต้นเป้าหมายสุขภาพของคุณ</h1>
                     <p class="hero-subtitle" data-aos="fade-up" data-aos-delay="200">แพลตฟอร์มอันดับหนึ่งสำหรับเชื่อมต่อคุณกับเทรนเนอร์มืออาชีพทั่วประเทศ</p>
                     <form action="search.php" method="GET" class="hero-search-form" data-aos="fade-up" data-aos-delay="400">
                         <div class="form-group">
                             <i class="fas fa-search"></i>
                             <input type="text" name="query" placeholder="ค้นหาด้วยชื่อหรือสถานที่...">
                         </div>
                         <div class="form-group">
                             <i class="fas fa-dumbbell"></i>
                             <select name="specialty">
                                 <option value="">ทุกประเภทการฝึก</option>
                                 <?php foreach ($specialties as $specialty): ?>
                                     <option value="<?= htmlspecialchars($specialty) ?>"><?= htmlspecialchars($specialty) ?></option>
                                 <?php endforeach; ?>
                             </select>
                         </div>
                         <button type="submit" class="hero-button">
                             <i class="fas fa-search" style="margin-right: 8px;"></i>ค้นหาเทรนเนอร์
                         </button>
                     </form>
                 </div>
                 <div class="hero-image-container" data-aos="fade-left" data-aos-delay="200"></div>
             </div>
         </section>

        <section class="features-section-alt">
             <div class="container">
                 <h2 class="section-title" data-aos="fade-up">เริ่มต้นกับ FitConnect</h2>
                 <div class="features-grid-alt">
                     <div class="feature-card-alt" data-aos="fade-up" data-aos-delay="100">
                         <div class="feature-icon"><i class="fas fa-search"></i></div>
                         <h3>ค้นหาเทรนเนอร์</h3>
                         <p>ค้นหาเทรนเนอร์ที่เหมาะกับคุณจากความเชี่ยวชาญและรีวิวจากผู้ใช้จริง</p>
                     </div>
                     <div class="feature-card-alt" data-aos="fade-up" data-aos-delay="200">
                         <div class="feature-icon"><i class="fas fa-calendar-check"></i></div>
                         <h3>จองคิวออนไลน์</h3>
                         <p>เลือกคอร์สและวันเวลาที่สะดวกผ่านระบบจองออนไลน์ที่ง่ายดาย</p>
                     </div>
                     <div class="feature-card-alt" data-aos="fade-up" data-aos-delay="300">
                         <div class="feature-icon"><i class="fas fa-dumbbell"></i></div>
                         <h3>เริ่มต้นเทรน</h3>
                         <p>เริ่มต้นเส้นทางสุขภาพที่ดีกว่ากับเทรนเนอร์มืออาชีพที่คุณเลือก</p>
                     </div>
                 </div>
             </div>
         </section>

        <section class="featured-trainers-section">
            <div class="container">
                <h2 class="section-title" data-aos="fade-up">พบกับเทรนเนอร์มืออาชีพ</h2>
                <div class="trainer-grid">
                    <?php foreach ($featured_trainers as $trainer): ?>
                        <div class="trainer-card" data-aos="fade-up">
                            <img src="<?= htmlspecialchars($trainer['profile_image_url'] ?? 'assets/images/default.png') ?>" 
                                 alt="รูปโปรไฟล์เทรนเนอร์ <?= htmlspecialchars($trainer['full_name']) ?>" 
                                 class="trainer-card-image"
                                 onerror="this.onerror=null;this.src='assets/images/default.png';">
                            <div class="trainer-card-content">
                                <h3 class="trainer-card-name"><?= htmlspecialchars($trainer['full_name']) ?></h3>
                                <p class="trainer-card-specialty"><?= htmlspecialchars($trainer['specialty']) ?></p>
                                <a href="trainer_profile.php?id=<?= $trainer['id'] ?>" class="trainer-card-button">ดูโปรไฟล์</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="view-all-link" data-aos="fade-up">
                    <a href="search.php">ดูเทรนเนอร์ทั้งหมด <i class="fas fa-arrow-right"></i></a>
                </div>
            </div>
        </section>

        <section class="recommended-courses-section">
            <div class="container">
                <h2 class="section-title" data-aos="fade-up">คอร์สแนะนำ</h2>
                <div class="course-grid">
                    <?php foreach ($recommended_courses as $course): ?>
                        <div class="rec-course-card" data-aos="fade-up">
                            <div class="rec-course-card-header">
                                <h3><?= htmlspecialchars($course['course_name']) ?></h3>
                                <div class="rec-course-price">฿<?= number_format($course['price'], 2) ?></div>
                            </div>
                            <div class="rec-course-card-body">
                                <p><i class="fas fa-user-tie"></i> โดย: <?= htmlspecialchars($course['trainer_name']) ?></p>
                                <p><i class="fas fa-clock"></i> ระยะเวลา: <?= $course['duration_minutes'] ?> นาที</p>
                            </div>
                            <div class="rec-course-card-footer">
                                <a href="trainer_profile.php?id=<?= $course['trainer_id'] ?>" class="rec-course-card-button">ดูรายละเอียด</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="view-all-link" data-aos="fade-up">
                    <a href="search_courses.php">ดูคอร์สทั้งหมด <i class="fas fa-arrow-right"></i></a>
                </div>
            </div>
        </section>

    </main>

    <footer class="main-footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-brand">
                    <i class="fas fa-dumbbell" style="margin-right: 8px;"></i>FitConnect
                </div>
                <p>&copy; <?= date('Y') ?> FitConnect. All Rights Reserved.</p>
                <div class="footer-links">
                    <a href="about.php">เกี่ยวกับเรา</a>
                    <a href="contact.php">ติดต่อเรา</a>
                    <a href="privacy.php">นโยบายความเป็นส่วนตัว</a>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://unpkg.com/aos@next/dist/aos.js"></script>
    <script>
        AOS.init({ 
            duration: 800, 
            once: true,
            offset: 100
        });
        
        window.addEventListener('scroll', function() {
            const header = document.querySelector('.main-header');
            if (window.scrollY > 50) { 
                header.classList.add('scrolled'); 
            } else { 
                header.classList.remove('scrolled'); 
            }
        });
    </script>
</body>
</html>