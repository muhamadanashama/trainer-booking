<?php
session_start();
require 'includes/db_connect.php';

// 1. ตรวจสอบสถานะการเข้าสู่ระบบ
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit();
}

// 2. รับข้อมูลการจอง
$trainer_id = $_POST['trainer_id'] ?? $_SESSION['temp_booking']['trainer_id'] ?? null; 
$course_id = $_POST['course_id'] ?? $_SESSION['temp_booking']['course_id'] ?? null;   
$schedule_id = $_POST['schedule_id'] ?? $_SESSION['temp_booking']['schedule_id'] ?? null; 

if (!$trainer_id || !$course_id || !$schedule_id) {
    die("ข้อมูลการจองไม่สมบูรณ์ กรุณา <a href='index.php'>กลับหน้าหลัก</a>");
}

$_SESSION['temp_booking'] = [
    'trainer_id' => $trainer_id,
    'course_id' => $course_id,
    'schedule_id' => $schedule_id,
];

// 3. ดึงข้อมูลยืนยันการจอง
$stmt_data = $pdo->prepare(
    "SELECT 
        u.full_name AS trainer_name, 
        c.course_name, c.price, c.duration_minutes, 
        s.start_time
    FROM courses c
    JOIN users u ON c.trainer_id = u.id
    JOIN schedules s ON c.trainer_id = s.trainer_id AND s.id = ?
    WHERE c.id = ? AND c.trainer_id = ?"
);
$stmt_data->execute([$schedule_id, $course_id, $trainer_id]);
$booking_data = $stmt_data->fetch();

if (!$booking_data) {
    die("ไม่พบข้อมูลการจองสำหรับรายการนี้");
}

$amount_due = $booking_data['price'] ?? 0;
$_SESSION['temp_booking']['amount'] = $amount_due;
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>ยืนยันและชำระเงิน</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body { background-color: var(--background-grey); }
        .page-container {
            max-width: 800px;
            margin: 40px auto;
            padding-top: 120px; /* เพิ่มระยะห่างจาก Header */
        }
        .page-container h1 { text-align: center; margin-bottom: 30px; font-size: 2.5em; color: var(--text-dark); }
        .booking-content { background: #fff; padding: 30px 40px; border-radius: 12px; box-shadow: 0 4px 25px rgba(0,0,0,0.07); }
        .summary-card { background-color: #f7f7f7; padding: 20px; border-radius: 8px; margin-bottom: 30px; border-left: 5px solid var(--primary-color); }
        .summary-card h2 { font-size: 1.5em; margin-top: 0; color: var(--primary-color); border-bottom: none; padding: 0;}
        .summary-card p { margin: 8px 0; }
        .payment-options h3 { font-size: 1.4em; margin-bottom: 20px; display: flex; align-items: center; color: var(--text-dark); }
        .payment-options h3 i { margin-right: 10px; color: var(--primary-color); }
        .payment-option-group { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-top: 20px;}
        .payment-option { background: var(--background-grey); border: 2px solid var(--border-color); padding: 20px; border-radius: 8px; cursor: pointer; transition: all 0.2s ease; text-align: center; }
        .payment-option input[type="radio"] { display: none; }
        .payment-option label { display: block; font-weight: 500; cursor: pointer; font-size: 1.1em; }
        .payment-option:has(input[type="radio"]:checked) {
            border-color: var(--primary-color);
            background-color: #f0f8ff;
            box-shadow: 0 0 10px rgba(0, 123, 255, 0.2);
        }
        .payment-option:has(input[type="radio"]:checked) label {
            font-weight: bold;
            color: var(--primary-color);
        }
        .payment-details-area { border: 1px solid #ddd; border-radius: 8px; padding: 25px; margin-top: 25px; background-color: #fdfdfd; }
        .qr-display { text-align: center; margin-top: 15px; }
        .qr-display img { max-width: 250px; height: auto; border: 1px solid #eee; padding: 5px; background: #fff; margin: 15px auto;}
        
    </style>
</head>
<body>
    <header class="main-header scrolled">
        <div class="container">
            <nav class="navbar">
                <a href="index.php" class="brand">FitConnect</a>
                <div class="nav-right">
                    <span>สวัสดี, <?= htmlspecialchars($_SESSION['full_name']) ?>!</span>
                    <a href="my_bookings.php">การจองของฉัน</a>
                    <a href="edit_profile.php">แก้ไขโปรไฟล์</a>
                    <a href="logout.php" class="nav-button-secondary" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการออกจากระบบ?');">ออกจากระบบ</a>
                </div>
            </nav>
        </div>
    </header>

    <div class="page-container">
        <h1><i class="fas fa-shield-alt"></i> ยืนยันและชำระเงิน</h1>

        <div class="booking-content">
            
            <div class="summary-card">
                <h2><i class="fas fa-receipt"></i> สรุปรายการจอง</h2>
                <p><strong>เทรนเนอร์:</strong> <?= htmlspecialchars($booking_data['trainer_name'] ?? 'N/A') ?></p>
                <p><strong>คอร์ส:</strong> <?= htmlspecialchars($booking_data['course_name'] ?? 'N/A') ?> (<?= $booking_data['duration_minutes'] ?? 'N/A' ?> นาที)</p>
                <p><strong>วัน/เวลา:</strong> <?= date('d F Y, H:i น.', strtotime($booking_data['start_time'] ?? 'now')) ?></p>
                <hr style="border-top: 1px dashed #ccc;">
                <p style="font-size: 1.5em; font-weight: bold; color: #ff3300;">ยอดที่ต้องชำระ: <?= number_format($amount_due, 2) ?> บาท</p>
            </div>

            <form action="process_booking.php" method="POST" id="payment_form" enctype="multipart/form-data">
                
                <input type="hidden" name="trainer_id" value="<?= $trainer_id ?>">
                <input type="hidden" name="course_id" value="<?= $course_id ?>">
                <input type="hidden" name="schedule_id" value="<?= $schedule_id ?>">
                <input type="hidden" name="amount" value="<?= $amount_due ?>">

                <div class="payment-options">
                    <h3><i class="fas fa-hand-holding-dollar"></i> เลือกช่องทางการชำระเงิน</h3>
                    
                    <div class="payment-option-group">
                        <div class="payment-option">
                            <input type="radio" id="credit_card" name="payment_method" value="credit_card" checked>
                            <label for="credit_card">บัตรเครดิต / เดบิต</label>
                        </div>
                        <div class="payment-option">
                            <input type="radio" id="qr_payment" name="payment_method" value="qr_payment">
                            <label for="qr_payment">QR Payment</label>
                        </div>
                    </div>
                </div>

                <div class="payment-details-area">
                    
                    <div id="credit_card_details">
                        <h4>กรอกข้อมูลบัตร</h4>
                        <p style="color: #666; font-size: 0.9em;">**หมายเหตุ:** ระบบนี้เป็นหน้าจำลองเท่านั้น หากเป็นระบบจริงต้องเชื่อมต่อ Payment Gateway</p>
                        <div style="margin-top: 15px;">
                            <label for="card_number">หมายเลขบัตร:</label>
                            <input type="text" id="card_number" name="card_number" placeholder="XXXX XXXX XXXX XXXX" class="input-field" style="width: 100%;">
                        </div>
                        <div style="display: flex; gap: 20px; margin-top: 10px;">
                            <div style="flex: 1;">
                                <label for="expiry_date">วันหมดอายุ:</label>
                                <input type="text" id="expiry_date" name="expiry_date" placeholder="MM/YY" class="input-field" style="width: 100%;">
                            </div>
                            <div style="flex: 1;">
                                <label for="cvv">CVV:</label>
                                <input type="text" id="cvv" name="cvv" placeholder="XXX" class="input-field" style="width: 100%;">
                            </div>
                        </div>
                    </div>

                    <div id="qr_payment_details" style="display: none;">
                        <h4>สแกนเพื่อชำระเงิน (PromptPay)</h4>
                        <p>กรุณาใช้แอปธนาคารสแกน QR Code ด้านล่างนี้เพื่อชำระเงิน</p>
                        
                        <div class="qr-display">
                            <img src="https://media.discordapp.net/attachments/1359931811345469570/1425593489961254962/e2b406b8-5f16-4c29-afe7-dbdb8386ee13.png?ex=68e826e6&is=68e6d566&hm=eda6b8a6fc4209d94fb8b043ed0bb315ec0c3db9c1db4ee5018297144fc475a5&=&format=webp&quality=lossless&width=651&height=883" alt="QR Code Payment"> 
                            <p style="margin-top: 15px;">**ยอดเงิน: <span style="color: #ff3300; font-weight: bold;"><?= number_format($amount_due, 2) ?> บาท</span>**</p>
                            <p style="font-size: 0.9em; color: #666;">**บัญชี:** Trainer Co., Ltd. (เลขบัญชีจำลอง: 123-4-56789-0)</p>
                        </div>

                        <hr style="margin: 20px 0;">
                        
                        <div class="form-group">
                            <label for="payment_slip">อัปโหลดสลิปโอนเงิน <span style="color: red;">*</span></label>
                            <input type="file" id="payment_slip" name="payment_slip" 
                                   accept="image/jpeg, image/png, application/pdf" 
                                   class="input-field" 
                                   style="width: 100%;">
                            <small style="color: #999;">รองรับไฟล์ JPG, PNG หรือ PDF</small>
                        </div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-lock"></i> ยืนยันและชำระเงิน</button>
                    <a href="trainer_profile.php?id=<?= $trainer_id ?>" class="btn btn-secondary">ยกเลิก</a>
                </div>

            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const paymentRadios = document.querySelectorAll('input[name="payment_method"]');
            const creditCardSection = document.getElementById('credit_card_details');
            const qrPaymentSection = document.getElementById('qr_payment_details');
            
            function updatePaymentForm() {
                if (document.getElementById('credit_card').checked) {
                    creditCardSection.style.display = 'block';
                    qrPaymentSection.style.display = 'none';
                    // ตั้งค่า required สำหรับฟอร์มบัตรเครดิต
                    document.getElementById('card_number').required = true;
                    document.getElementById('expiry_date').required = true;
                    document.getElementById('cvv').required = true;
                    // ลบ required สำหรับฟอร์มอัปโหลดสลิป
                    document.getElementById('payment_slip').required = false;
                } else {
                    creditCardSection.style.display = 'none';
                    qrPaymentSection.style.display = 'block';
                    // ลบ required สำหรับฟอร์มบัตรเครดิต
                    document.getElementById('card_number').required = false;
                    document.getElementById('expiry_date').required = false;
                    document.getElementById('cvv').required = false;
                    // ตั้งค่า required สำหรับฟอร์มอัปโหลดสลิป
                    document.getElementById('payment_slip').required = true;
                }
            }

            paymentRadios.forEach(radio => {
                radio.addEventListener('change', updatePaymentForm);
            });

            // เรียกใช้ฟังก์ชันครั้งแรกเพื่อให้แน่ใจว่าสถานะเริ่มต้นถูกต้อง
            updatePaymentForm();
        });
    </script>
</body>
</html>
