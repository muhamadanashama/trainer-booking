<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

// --- 1. รับค่าจาก URL ---
$trainer_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

if ($trainer_id === 0) {
    // หากไม่มี ID เทรนเนอร์ ให้หยุดทำงาน
    die("Invalid Trainer ID.");
}

// --- 2. ดึงข้อมูลเทรนเนอร์ ---
$trainer_stmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ? AND role = 'trainer'");
$trainer_stmt->execute([$trainer_id]);
$trainer = $trainer_stmt->fetch();

if (!$trainer) {
    die("ไม่พบข้อมูลเทรนเนอร์");
}

// --- 3. ดึงข้อมูลการจองทั้งหมดของเทรนเนอร์ในช่วงเวลาที่กำหนด (เหมือนหน้า details) ---
$where_clause = " WHERE b.trainer_id = ? AND b.payment_status = 'paid' AND b.created_at BETWEEN ? AND ? ";
$params = [$trainer_id, $start_date . ' 00:00:00', $end_date . ' 23:59:59'];

$sql = "
    SELECT 
        b.id,
        b.created_at,
        b.total_price,
        c.course_name,
        u.full_name AS customer_name
    FROM bookings b
    JOIN users u ON b.customer_id = u.id
    JOIN courses c ON b.course_id = c.id
    " . $where_clause . "
    ORDER BY b.created_at ASC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- 4. สร้างและส่งออกไฟล์ CSV ---
$filename = "report_" . str_replace(' ', '_', strtolower($trainer['full_name'])) . "_" . date('Ymd') . ".csv";

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// ใช้ `fopen` กับ `php://output` เพื่อเขียนไฟล์โดยตรง
$output = fopen('php://output', 'w');

// เพิ่ม BOM (Byte Order Mark) เพื่อให้ Excel เปิดไฟล์ UTF-8 ได้ถูกต้อง
fputs($output, "\xEF\xBB\xBF");

// เขียน Header ของ CSV
fputcsv($output, ['ID การจอง', 'วันที่ทำรายการ', 'ลูกค้า', 'คอร์ส', 'รายได้ (บาท)']);

// เขียนข้อมูลแต่ละแถว
$total_revenue = 0;
foreach ($bookings as $booking) {
    fputcsv($output, [
        $booking['id'],
        date('d/m/Y H:i', strtotime($booking['created_at'])),
        $booking['customer_name'],
        $booking['course_name'],
        $booking['total_price']
    ]);
    $total_revenue += $booking['total_price'];
}

// เขียนแถวสรุปยอดรวม
fputcsv($output, ['', '', '', 'ยอดรวม', $total_revenue]);

fclose($output);
exit();
?>