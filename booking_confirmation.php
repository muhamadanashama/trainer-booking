<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit();
}
require 'includes/db_connect.php';

// ------------------------------------------------------------------
// 1. รับและตรวจสอบข้อมูลการจอง (ใช้ POST จากหน้าก่อน หรือ SESSION)
// ------------------------------------------------------------------

// ตัวอย่าง: จำลองค่าที่ควรมาจากหน้า trainer_profile.php (คุณควรเปลี่ยนเป็นรับค่าจริง)
$trainer_id = $_POST['trainer_id'] ?? 1; // สมมติ Trainer ID 1
$course_id = $_POST['course_id'] ?? 1;   // สมมติ Course ID 1
$schedule_id = $_POST['schedule_id'] ?? 1; // สมมติ Schedule ID 1

if (!$trainer_id || !$course_id || !$schedule_id) {
     die("ข้อมูลการจองไม่สมบูรณ์ กรุณาลองใหม่อีกครั้ง");
}

// ------------------------------------------------------------------
// 2. ดึงข้อมูลยืนยันการจองจากฐานข้อมูล
// ------------------------------------------------------------------
$stmt_data = $pdo->prepare(
    "SELECT 
        u.full_name AS trainer_name, 
        c.course_name, c.price, c.duration_minutes, 
        s.start_time
    FROM courses c
    JOIN users u ON c.trainer_id = u.id
    JOIN schedules s ON c.trainer_id = s.trainer_id
    WHERE c.id = ? AND s.id = ? AND c.trainer_id = ?"
);
$stmt_data->execute([$course_id, $schedule_id, $trainer_id]);
$booking_data = $stmt_data->fetch();

if (!$booking_data) {
    die("ไม่พบข้อมูลการจองสำหรับรายการนี้");
}

$amount_due = $booking_data['price']; // ยอดเงินที่ต้องชำระ

// ------------------------------------------------------------------
// 3. จัดการการเลือกช่องทางการชำระเงิน (PHP ONLY Logic)
// ------------------------------------------------------------------

// 🎯 กำหนดค่าเริ่มต้นเป็น 'credit_card'
$selected_method = 'credit_card'; 

// ตรวจสอบว่าผู้ใช้เลือกช่องทางอื่นหรือไม่ (ผ่านการ Submit ฟอร์มตัวเอง)
if (isset($_POST['payment_method'])) {
    $selected_method = $_POST['payment_method'];
}

// ------------------------------------------------------------------
// 4. บันทึกข้อมูลการจองชั่วคราวลงใน Session
// ------------------------------------------------------------------
$_SESSION['temp_booking'] = [
    'trainer_id' => $trainer_id,
    'course_id' => $course_id,
    'schedule_id' => $schedule_id,
    'amount' => $amount_due
];

// ------------------------------------------------------------------
// 5. หากผู้ใช้กด 'ยืนยันและชำระเงิน' หลังจากเลือกรายละเอียด
// ------------------------------------------------------------------
if (isset($_POST['final_submit']) && $_POST['final_submit'] === 'confirm_payment') {
    
    $final_method = $_POST['payment_method']; // ช่องทางสุดท้ายที่เลือก
    
    // ** ในระบบจริง: ต้องดำเนินการประมวลผลการชำระเงินตาม $final_method ที่นี่ **
    
    // สมมติว่าการชำระเงินสำเร็จแล้ว
    // นำทางไปยังหน้าสำเร็จ
    header('Location: booking_success.php?id=' . uniqid()); // ใช้ uniqid() จำลอง booking ID
    exit();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>ยืนยันการจองและชำระเงิน</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .container { max-width: 760px; padding: 60px 20px; }
        h1 { text-align: center; margin-bottom: 40px; font-size: 2em; }
        .booking-content { background: #fff; padding: 40px; border-radius: 12px; box-shadow: 0 4px 25px rgba(0,0,0,0.07); }
        .summary-card {
            background-color: #f7f7f7; 
            padding: 20px; 
            border-radius: 8px; 
            margin-bottom: 30px;
            border-left: 5px solid var(--primary-color);
        }
        .summary-card h2 { font-size: 1.5em; margin-top: 0; color: var(--primary-color); border: none; }
        .summary-card p { margin: 8px 0; }
        .summary-card strong { display: inline-block; min-width: 80px; }
        .payment-options h3 { font-size: 1.4em; margin-bottom: 25px; display: flex; align-items: center; }
        .payment-options h3 i { margin-right: 10px; color: var(--primary-color); }
        .payment-option-group { display: flex; flex-direction: column; gap: 15px; }

        .payment-option { 
            background: var(--background-grey); 
            border: 1px solid var(--border-color); 
            padding: 15px 20px; 
            border-radius: 8px; 
            cursor: pointer; 
            transition: all 0.2s ease;
        }
        /* Highlight option based on PHP selection */
        .payment-option input[type="radio"]:checked + label { font-weight: bold; border-color: var(--primary-color); background-color: #eff6ff; box-shadow: 0 0 0 2px var(--primary-color); }
        .payment-option input[type="radio"] { display: none; }
        .payment-option label { display: block; }
        .payment-option label::before { content: "⦿"; font-size: 1.2em; color: #ccc; margin-right: 10px; }
        .payment-option input[type="radio"]:checked + label::before { content: "●"; color: var(--primary-color); }

        .payment-details-area {
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 30px;
            margin-top: 20px;
            background-color: #fcfcfc;
        }
        .qr-display { text-align: center; margin-top: 15px; }
        .qr-display img { max-width: 200px; height: auto; border: 1px solid #eee; padding: 5px; background: #fff; }
        .final-button { 
            width: 100%; 
            padding: 18px; 
            font-size: 1.3em; 
            margin-top: 30px; 
            border-radius: 8px;
        }
    </style>
</head>
<body style="background-color: var(--background-grey);">
    <div class="container">
        <h1 style="margin-bottom: 20px;">ยืนยันและชำระเงิน</h1>

        <div class="booking-content">
            
            <div class="summary-card">
                <h2><i class="fas fa-receipt"></i> สรุปรายการจอง</h2>
                <p><strong>เทรนเนอร์:</strong> <?= htmlspecialchars($booking_data['trainer_name']) ?></p>
                <p><strong>คอร์ส:</strong> <?= htmlspecialchars($booking_data['course_name']) ?> (<?= $booking_data['duration_minutes'] ?> นาที)</p>
                <p><strong>วัน/เวลา:</strong> <?= date('d F Y, H:i น.', strtotime($booking_data['start_time'])) ?></p>
                <hr style="border-top: 1px dashed #ccc;">
                <p style="font-size: 1.5em; font-weight: bold; color: #ff3300;">ยอดที่ต้องชำระ: <?= number_format($amount_due, 2) ?> บาท</p>
            </div>

            <form action="booking_confirmation.php" method="POST" id="payment_form">
                <input type="hidden" name="trainer_id" value="<?= $trainer_id ?>">
                <input type="hidden" name="course_id" value="<?= $course_id ?>">
                <input type="hidden" name="schedule_id" value="<?= $schedule_id ?>">
                <input type="hidden" name="amount" value="<?= $amount_due ?>">

                <div class="payment-options">
                    <h3><i class="fas fa-hand-holding-dollar"></i> เลือกช่องทางการชำระเงิน</h3>
                    
                    <div class="payment-option-group">
                        
                        <div class="payment-option">
                            <input type="radio" id="credit_card" name="payment_method" value="credit_card" 
                                <?= ($selected_method === 'credit_card') ? 'checked' : '' ?> onchange="this.form.submit()">
                            <label for="credit_card">บัตรเครดิต / เดบิต</label>
                        </div>
                        
                        <div class="payment-option">
                            <input type="radio" id="qr_payment" name="payment_method" value="qr_payment" 
                                <?= ($selected_method === 'qr_payment') ? 'checked' : '' ?> onchange="this.form.submit()">
                            <label for="qr_payment">QR Payment</label>
                        </div>
                    </div>
                </div>

                <div class="payment-details-area">
                    
                    <?php if ($selected_method === 'credit_card'): ?>
                        <div id="card_details">
                            <h4>กรอกข้อมูลบัตร</h4>
                            <p><strong>หมายเหตุ:</strong> ระบบนี้เป็นหน้าจำลองเท่านั้น หากเป็นระบบจริงต้องเชื่อมต่อ Payment Gateway</p>
                            <div style="margin-top: 15px;">
                                <label>หมายเลขบัตร:</label>
                                <input type="text" name="card_number" placeholder="XXXX XXXX XXXX XXXX" class="input-field" style="width: 100%;" required>
                            </div>
                            <div style="display: flex; gap: 20px; margin-top: 10px;">
                                <div style="flex: 1;">
                                    <label>วันหมดอายุ:</label>
                                    <input type="text" name="expiry_date" placeholder="MM/YY" class="input-field" style="width: 100%;" required>
                                </div>
                                <div style="flex: 1;">
                                    <label>CVV:</label>
                                    <input type="text" name="cvv" placeholder="XXX" class="input-field" style="width: 100%;" required>
                                </div>
                            </div>
                        </div>
                    <?php elseif ($selected_method === 'qr_payment'): ?>
                        <div id="qr_details">
                            <h4>สแกนเพื่อชำระเงิน (PromptPay)</h4>
                            <p>กรุณาใช้แอปธนาคารของท่านสแกน QR Code ด้านล่างนี้เพื่อชำระเงิน **<?= number_format($amount_due, 2) ?> บาท**</p>
                            
                            <div class="qr-display">
                                <img src="https://i.pinimg.com/1200x/4f/40/71/4f40710ec3410193f38dac3de9a96f02.jpg<?= urlencode(number_format($amount_due, 2)) ?>THB" alt="QR Code Payment">
                                <p style="margin-top: 15px;">**ยอดเงิน: <span style="color: #ff3300; font-weight: bold;"><?= number_format($amount_due, 2) ?> บาท</span>**</p>
                                <p style="font-size: 0.9em; color: #666;">**คำแนะนำ:** เมื่อชำระเงินสำเร็จแล้ว กรุณากดยืนยันด้านล่าง</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <input type="hidden" name="final_submit" value="confirm_payment"> 
                <button type="submit" class="button final-button">ยืนยันและชำระเงิน</button>
            </form>
        </div>
    </div>
</body>
</html>