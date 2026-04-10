<?php
session_start();
require 'includes/db_connect.php';

// --- PHP QUERIES ---

// 1. ดึงข้อมูลประเภทการฝึกทั้งหมดสำหรับ Dropdown
$specialties_stmt = $pdo->query("SELECT DISTINCT specialty FROM trainers_profiles WHERE specialty IS NOT NULL AND specialty != 'N/A' ORDER BY specialty ASC");
$specialties = $specialties_stmt->fetchAll(PDO::FETCH_COLUMN);

// 2. รับค่าจากฟอร์มค้นหา
$search_query = $_GET['query'] ?? '';
$search_specialty = $_GET['specialty'] ?? '';

// 3. สร้างคำสั่ง SQL ตามเงื่อนไขการค้นหา
$sql = "SELECT u.id, u.full_name, u.profile_image_url, p.specialty, p.location
        FROM users u
        JOIN trainers_profiles p ON u.id = p.user_id
        WHERE u.role = 'trainer'";

$params = [];

if (!empty($search_query)) {
    $sql .= " AND (u.full_name LIKE ? OR p.location LIKE ?)";
    $params[] = '%' . $search_query . '%';
    $params[] = '%' . $search_query . '%';
}

if (!empty($search_specialty)) {
    $sql .= " AND p.specialty = ?";
    $params[] = $search_specialty;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$trainers = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ค้นหาเทรนเนอร์ - FitConnect</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/aos@next/dist/aos.css" />
</head>
<body>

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

    <main>
        <section class="search-form-container">
            <h1 class="search-title">ค้นหาเทรนเนอร์ที่ใช่สำหรับคุณ</h1>
            <form action="search.php" method="GET" class="advanced-search-form">
                <div class="form-group">
                    <i class="fas fa-keyboard"></i>
                    <input type="text" name="query" placeholder="ค้นหาด้วยชื่อหรือสถานที่..." value="<?= htmlspecialchars($search_query) ?>">
                </div>
                <div class="form-group">
                    <i class="fas fa-dumbbell"></i>
                    <select name="specialty">
                        <option value="">ทุกประเภทการฝึก</option>
                        <?php foreach ($specialties as $specialty): ?>
                            <option value="<?= htmlspecialchars($specialty) ?>" <?= ($search_specialty === $specialty) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($specialty) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="search-button">
                    <i class="fas fa-search" style="margin-right: 8px;"></i>ค้นหา
                </button>
            </form>
        </section>

        <section class="trainer-grid-section">
            <div class="container">
                <h2 class="section-title" style="text-align: left; margin-bottom: 20px;">
                    ผลการค้นหา (พบ <?= count($trainers) ?> คน)
                </h2>
                <div class="trainer-grid">
                    <?php if (count($trainers) > 0): ?>
                        <?php foreach ($trainers as $trainer): ?>
                            <div class="trainer-card" data-aos="fade-up">
                                <img src="<?= htmlspecialchars($trainer['profile_image_url'] ?? 'assets/images/default.png') ?>" 
                                     alt="รูปโปรไฟล์เทรนเนอร์ <?= htmlspecialchars($trainer['full_name']) ?>" 
                                     class="trainer-card-image"
                                     onerror="this.onerror=null;this.src='assets/images/default.png';">
                                <div class="trainer-card-content">
                                    <h3 class="trainer-card-name"><?= htmlspecialchars($trainer['full_name']) ?></h3>
                                    <p class="trainer-card-specialty"><?= htmlspecialchars($trainer['specialty']) ?> &bull; <?= htmlspecialchars($trainer['location']) ?></p>
                                    <a href="trainer_profile.php?id=<?= $trainer['id'] ?>" class="trainer-card-button">ดูโปรไฟล์</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="text-align: center; grid-column: 1 / -1; background: #fff; padding: 30px; border-radius: 8px;">ไม่พบเทรนเนอร์ที่ตรงกับเงื่อนไขการค้นหาของคุณ</p>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </main>

    <script src="https://unpkg.com/aos@next/dist/aos.js"></script>
    <script>
        AOS.init({ 
            duration: 800, 
            once: true,
            offset: 100
        });
    </script>
</body>
</html>