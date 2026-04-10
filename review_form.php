<?php
session_start();
require 'includes/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit();
}

$booking_id = $_GET['booking_id'] ?? null;
if (!$booking_id || !is_numeric($booking_id)) {
    die("ไม่พบรหัสการจอง");
}

// ดึงข้อมูลการจองเพื่อยืนยันว่าคอร์สนี้จบแล้วและยังไม่เคยรีวิว
$stmt = $pdo->prepare("
    SELECT 
        b.trainer_id, b.status, u.full_name as trainer_name
    FROM bookings b
    JOIN users u ON b.trainer_id = u.id
    WHERE b.id = ? AND b.customer_id = ? AND b.status = 'completed'
");
$stmt->execute([$booking_id, $_SESSION['user_id']]);
$booking = $stmt->fetch();

if (!$booking) {
    die("คุณไม่สามารถรีวิวรายการนี้ได้ (อาจยังไม่เสร็จสิ้น หรือคุณไม่ใช่เจ้าของ)");
}

// ตรวจสอบว่าเคยรีวิวแล้วหรือยัง
$stmt_check = $pdo->prepare("SELECT id FROM reviews WHERE booking_id = ?");
$stmt_check->execute([$booking_id]);
if ($stmt_check->fetch()) {
    die("คุณได้รีวิวการจองนี้ไปแล้ว");
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>รีวิวเทรนเนอร์</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .container { max-width: 600px; padding-top: 50px; }
        .review-box { background: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .rating-stars { font-size: 2em; color: #ccc; cursor: pointer; display: flex; justify-content: center; gap: 5px; margin-bottom: 20px;}
        .rating-stars .star { transition: color 0.1s; }
        .rating-stars .star.checked { color: gold; }
        textarea { height: 120px; resize: vertical; }
    </style>
</head>
<body>
    <div class="container">
        <div class="review-box">
            <h1>ให้คะแนนเทรนเนอร์</h1>
            <p>คุณกำลังรีวิวเทรนเนอร์: <strong><?= htmlspecialchars($booking['trainer_name']) ?></strong></p>
            <hr>
            
            <form action="submit_review.php" method="POST">
                <input type="hidden" name="booking_id" value="<?= $booking_id ?>">
                <input type="hidden" name="trainer_id" value="<?= $booking['trainer_id'] ?>">
                <input type="hidden" name="rating" id="rating_input" required>
                
                <div class="form-group" style="text-align: center;">
                    <label>คะแนนความพึงพอใจ (1-5)</label>
                    <div class="rating-stars" id="rating_stars">
                        <span class="star" data-rating="1"><i class="fas fa-star"></i></span>
                        <span class="star" data-rating="2"><i class="fas fa-star"></i></span>
                        <span class="star" data-rating="3"><i class="fas fa-star"></i></span>
                        <span class="star" data-rating="4"><i class="fas fa-star"></i></span>
                        <span class="star" data-rating="5"><i class="fas fa-star"></i></span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="comment">ความคิดเห็นเพิ่มเติม:</label>
                    <textarea id="comment" name="comment" class="input-field" placeholder="แบ่งปันประสบการณ์ของคุณกับเทรนเนอร์..."></textarea>
                </div>

                <button type="submit" class="button final-button" style="width: 100%; margin-top: 20px;">ส่งรีวิว</button>
            </form>
        </div>
    </div>
    
    <script>
        const stars = document.querySelectorAll('.star');
        const ratingInput = document.getElementById('rating_input');

        stars.forEach(star => {
            star.addEventListener('click', function() {
                const ratingValue = this.getAttribute('data-rating');
                ratingInput.value = ratingValue;
                
                // Set color for selected stars
                stars.forEach(s => {
                    if (s.getAttribute('data-rating') <= ratingValue) {
                        s.classList.add('checked');
                    } else {
                        s.classList.remove('checked');
                    }
                });
            });
            // Add hover effect
            star.addEventListener('mouseover', function() {
                const ratingValue = this.getAttribute('data-rating');
                stars.forEach(s => {
                    if (s.getAttribute('data-rating') <= ratingValue) {
                        s.style.color = 'orange'; // Highlight on hover
                    } else {
                        s.style.color = '#ccc';
                    }
                });
            });
            star.addEventListener('mouseout', function() {
                stars.forEach(s => {
                    if (!s.classList.contains('checked')) {
                        s.style.color = '#ccc';
                    } else {
                         s.style.color = 'gold';
                    }
                });
            });
        });
    </script>
</body>
</html>