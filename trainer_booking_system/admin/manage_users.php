<?php
require 'includes/auth_check.php';
require '../includes/db_connect.php';

$message = '';
$message_type = ''; // เพิ่มตัวแปรเพื่อระบุประเภทข้อความ (success/error)

// --- ส่วนจัดการการอัปเดตผู้ใช้ (จาก Modal AJAX) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user') {
    header('Content-Type: application/json');
    $user_id_to_edit = $_POST['user_id'];
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    $new_password = $_POST['new_password'];
    $current_image_path = $_POST['current_image_path'];

    try {
        // ตรวจสอบอีเมลซ้ำ
        $stmt_check_email = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt_check_email->execute([$email, $user_id_to_edit]);
        if ($stmt_check_email->fetch()) {
            echo json_encode(['status' => 'error', 'message' => 'อีเมลนี้มีผู้ใช้อื่นในระบบแล้ว']);
            exit();
        }

        $image_path = $current_image_path; // ใช้รูปเดิมเป็นค่าเริ่มต้น

        // จัดการการอัปโหลดรูปภาพใหม่ (ถ้ามี)
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
            $target_dir = "../uploads/profiles/";
            if (!is_dir($target_dir)) { mkdir($target_dir, 0755, true); }

            $file_extension = strtolower(pathinfo($_FILES["profile_image"]["name"], PATHINFO_EXTENSION));
            $unique_filename = 'user_' . $user_id_to_edit . '_' . time() . '.' . $file_extension;
            $target_file = $target_dir . $unique_filename;

            if (move_uploaded_file($_FILES["profile_image"]["tmp_name"], $target_file)) {
                // ลบรูปเก่า (ถ้ามีและไม่ใช่ default)
                if (!empty($current_image_path) && strpos($current_image_path, 'default') === false && file_exists('../' . $current_image_path)) {
                    unlink('../' . $current_image_path);
                }
                $image_path = 'uploads/profiles/' . $unique_filename;
            } else {
                echo json_encode(['status' => 'error', 'message' => 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์']);
                exit();
            }
        }

        // อัปเดตข้อมูลพื้นฐาน
        $sql = "UPDATE users SET full_name = ?, email = ?, role = ?, profile_image_url = ? WHERE id = ?";
        $pdo->prepare($sql)->execute([$full_name, $email, $role, $image_path, $user_id_to_edit]);

        // อัปเดตรหัสผ่าน (ถ้ามีการกรอก)
        if (!empty($new_password)) {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $sql_pass = "UPDATE users SET password = ? WHERE id = ?";
            $pdo->prepare($sql_pass)->execute([$hashed_password, $user_id_to_edit]);
        }

        echo json_encode([
            'status' => 'success', 
            'message' => 'อัปเดตข้อมูลผู้ใช้เรียบร้อยแล้ว',
            'new_image_url' => $image_path // ส่ง URL รูปใหม่กลับไปด้วย
        ]);

    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'เกิดข้อผิดพลาดฐานข้อมูล: ' . $e->getMessage()]);
    }
    exit(); // หยุดการทำงานหลังจากส่ง JSON response
}


// --- ส่วนจัดการการลบผู้ใช้ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_user') {
    $user_id_to_delete = $_POST['user_id'];

    // ป้องกันไม่ให้แอดมินลบบัญชีตัวเอง
    if ($user_id_to_delete == $_SESSION['user_id']) {
        $message = "คุณไม่สามารถลบบัญชีของตัวเองได้";
        $message_type = "error";
    } else {
        try {
            // การตั้งค่า Foreign Key Constraint (ON DELETE CASCADE) ในฐานข้อมูล
            // จะจัดการลบข้อมูลที่เกี่ยวข้อง (bookings, trainers_profiles) โดยอัตโนมัติ
            // ทำให้โค้ดส่วนนี้กระชับและปลอดภัยขึ้น
            $sql = "DELETE FROM users WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute([$user_id_to_delete])) {
                $message = "ลบผู้ใช้เรียบร้อยแล้ว";
                $message_type = "success";
            } else {
                $message = "เกิดข้อผิดพลาดในการลบผู้ใช้";
                $message_type = "error";
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $message = "เกิดข้อผิดพลาดในการลบผู้ใช้: " . $e->getMessage();
            $message_type = "error";
        }
    }
}


// --- ส่วนจัดการการค้นหาและกรองข้อมูล ---
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$role_filter = isset($_GET['role']) ? trim($_GET['role']) : '';

$where_conditions = [];
$params = [];

if (!empty($search_query)) {
    $where_conditions[] = "(full_name LIKE ? OR email LIKE ?)";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
}
if (!empty($role_filter)) {
    $where_conditions[] = "role = ?";
    $params[] = $role_filter;
}

$where_sql = '';
if (!empty($where_conditions)) {
    $where_sql = " WHERE " . implode(' AND ', $where_conditions);
}

// --- ส่วนจัดการ Pagination ---
$count_sql = "SELECT COUNT(id) FROM users" . $where_sql;
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();

$items_per_page = 15;
$total_pages = ceil($total_items / $items_per_page);
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $items_per_page;

// --- ดึงข้อมูลผู้ใช้สำหรับหน้าปัจจุบัน ---
$users_sql = "SELECT id, full_name, email, role, profile_image_url, created_at FROM users" . $where_sql . " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($users_sql);

// Bind search/filter parameters
$param_index = 1;
foreach ($params as $param) {
    $stmt->bindValue($param_index++, $param);
}

// Bind LIMIT and OFFSET parameters
$stmt->bindValue($param_index++, $items_per_page, PDO::PARAM_INT);
$stmt->bindValue($param_index++, $offset, PDO::PARAM_INT);

$stmt->execute();
$users = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>จัดการผู้ใช้งาน</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <style>
        /* --- Admin Layout --- */
        *, *::before, *::after { box-sizing: border-box; }
        body { background-color: var(--background-grey); margin: 0; }
        .dashboard-wrapper { display: flex; min-height: 100vh; }
        .sidebar {
            width: 260px; background-color: #fff; box-shadow: 2px 0 10px rgba(0,0,0,0.05);
            display: flex; flex-direction: column; padding: 20px; position: fixed; height: 100%;
        }
        .sidebar-header { text-align: center; padding-bottom: 20px; border-bottom: 1px solid #eee; margin-bottom: 20px; }
        .sidebar-header h2 { font-size: 1.5em; color: var(--primary-color); margin: 0; }
        .sidebar-nav { flex-grow: 1; }
        .sidebar-nav a {
            display: flex; align-items: center; padding: 12px 15px; color: var(--text-dark);
            text-decoration: none; border-radius: 8px; margin-bottom: 8px; transition: background-color 0.2s, color 0.2s;
        }
        .sidebar-nav a:hover, .sidebar-nav a.active { background-color: var(--primary-color); color: #fff; }
        .sidebar-nav a i { width: 30px; text-align: center; font-size: 1.1em; }
        .sidebar-footer { text-align: center; }
        .logout-link { color: var(--text-dark); text-decoration: none; }
        .main-content { margin-left: 260px; flex-grow: 1; padding: 40px; }
        @media (max-width: 992px) {
            .sidebar { position: static; width: 100%; height: auto; box-shadow: none; }
            .main-content { margin-left: 0; padding: 20px; }
            .dashboard-wrapper { flex-direction: column; }
        }
        /* --- Page Specific Styles --- */
        h1 {
            color: var(--primary-color);
            margin-top: 0;
            margin-bottom: 20px;
            font-size: 2em;
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
        }
        h1 .fas {
            margin-right: 15px;
        }
        .header-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .filter-form { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .filter-form input, .filter-form select {
            padding: 10px 15px; border: 1px solid #ccc; border-radius: 8px;
            font-family: 'Kanit', sans-serif; font-size: 1em;
        }
        .filter-form button {
            padding: 10px 15px; border: none; background-color: var(--secondary-color);
            color: white; border-radius: 8px; cursor: pointer; transition: background-color 0.2s;
        }
        .filter-form button:hover { background-color: #5a6268; }
        .clear-filter-btn { color: var(--text-dark); text-decoration: none; font-size: 0.9em; margin-left: 10px; }
        .clear-filter-btn:hover { text-decoration: underline; }

        .add-user-btn {
            background-color: var(--primary-color);
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
        }
        .add-user-btn:hover { background-color: var(--primary-hover); transform: translateY(-1px); }
        .message-box {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 1em;
            text-align: left;
        }
        .message-box.success {
            background-color: #d4edda;
            color: #155724;
            border-left: 5px solid #28a745;
        }
        .message-box.error {
            background-color: #f8d7da;
            color: #721c24;
            border-left: 5px solid #dc3545;
        }
        .user-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background-color: #fff;
            border-radius: 10px;
            overflow: hidden; /* For rounded corners */
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .user-table th, .user-table td {
            vertical-align: middle;
            padding: 15px 20px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        .user-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            font-size: 0.9em;
            color: #666;
        }
        .user-table tbody tr:hover {
            background-color: #f5f5f5;
        }
        .profile-pic-thumb { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; }
        .user-table td {
            color: var(--text-dark);
            font-size: 1em;
        }
        .role-tag {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            color: #333;
            font-weight: 500;
            font-size: 0.85em;
            text-transform: capitalize;
            min-width: 80px; /* เพื่อให้ขนาดป้ายใกล้เคียงกัน */
            text-align: center;
        }
        .role-customer { background-color: #e0f7fa; color: #006064; }
        .role-trainer { background-color: #fff3e0; color: #e65100; }
        .role-admin { background-color: #e8eaf6; color: #3f51b5; }

        .action-links .edit-btn, .action-links .delete-btn {
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 6px;
            margin-right: 8px;
            font-size: 0.9em;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
            display: inline-block; /* เพื่อให้ button มี margin-right ได้ */
        }
        .action-links .edit-btn {
            background-color: #17a2b8; /* Info Blue */
            color: #fff;
        }
        .action-links .edit-btn:hover {
            background-color: #138496;
            transform: translateY(-2px);
        }
        .action-links button.delete-btn {
            background-color: #e74c3c; /* Red */
            color: #fff;
        }
        .action-links button.delete-btn:hover {
            background-color: #c0392b;
            transform: translateY(-2px);
        }
        
        /* Responsive Table */
        @media screen and (max-width: 768px) {
            .main-content { padding: 20px; }
            .user-table, .user-table tbody, .user-table tr, .user-table td, .user-table th {
                display: block;
            }
            .user-table thead {
                display: none;
            }
            .user-table tr {
                margin-bottom: 15px;
                border: 1px solid #ddd;
                border-radius: 8px;
                box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            }
            .user-table td {
                text-align: right;
                padding-left: 50%;
                position: relative;
                border-bottom: none;
            }
            .user-table td::before {
                content: attr(data-label);
                position: absolute;
                left: 10px;
                width: calc(50% - 20px);
                padding-right: 10px;
                white-space: nowrap;
                text-align: left;
                font-weight: bold;
                color: var(--primary-color);
            }
            .user-table td.action-links {
                text-align: center;
                padding-left: 10px;
                display: flex;
                justify-content: center;
                gap: 10px;
                border-top: 1px solid #eee;
                padding-top: 15px;
            }
            .action-links a, .action-links button {
                flex: 1; /* ทำให้ปุ่มขยายเต็มพื้นที่เท่ากัน */
                margin-right: 0; /* ลบ margin ระหว่างปุ่ม */
            }
        }
        .pagination { display: flex; justify-content: center; align-items: center; margin-top: 30px; gap: 5px; }
        .pagination a, .pagination span { text-decoration: none; padding: 8px 15px; border: 1px solid #ddd; color: var(--primary-color); background-color: #fff; border-radius: 5px; transition: background-color 0.2s, color 0.2s; }
        .pagination a:hover { background-color: #f0f0f0; }
        .pagination .current { background-color: var(--primary-color); color: #fff; border-color: var(--primary-color); font-weight: 600; }
        .pagination .disabled { color: #aaa; background-color: #f8f9fa; border-color: #ddd; cursor: not-allowed; }
        .pagination .dots { border: none; background: none; }

        /* --- Modal Styles --- */
        .modal {
            display: none; position: fixed; z-index: 1050; left: 0; top: 0;
            width: 100%; height: 100%; overflow: auto;
            background-color: rgba(0,0,0,0.5);
            justify-content: center; align-items: center;
        }
        .modal-content {
            background-color: #fff; margin: auto; padding: 30px;
            border-radius: 15px; box-shadow: 0 5px 25px rgba(0,0,0,0.2);
            max-width: 600px; width: 90%;
            position: relative; animation: slide-down 0.3s ease-out;
        }
        @keyframes slide-down { from { transform: translateY(-50px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .modal-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 20px; }
        .modal-header h2 { margin: 0; font-size: 1.5em; }
        .close-button { color: #aaa; font-size: 1.8em; font-weight: bold; cursor: pointer; }
        .close-button:hover { color: #000; }
        .modal-body .form-group { margin-bottom: 20px; }
        .modal-body .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: var(--text-dark); }
        .modal-body .form-group input, .modal-body .form-group select {
            width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px;
            font-size: 1em; font-family: 'Kanit', sans-serif;
        }
        .modal-footer { display: flex; justify-content: flex-end; gap: 15px; margin-top: 30px; border-top: 1px solid #eee; padding-top: 20px; }
        .password-fieldset {
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            margin-top: 25px;
        }
        .btn { padding: 10px 24px; border-radius: 8px; text-decoration: none; font-weight: 600; cursor: pointer; border: none; transition: background-color 0.2s; }
        .btn-primary { background-color: var(--primary-color); color: #fff; }
        .btn-primary:hover { background-color: var(--primary-hover); }
        .btn-secondary { background-color: #6c757d; color: #fff; }
        .btn-secondary:hover { background-color: #5a6268; }
        .password-fieldset legend { font-weight: 600; padding: 0 10px; color: var(--text-light); }
        #modal-error-message {
            display: none;
            background-color: #f8d7da; color: #721c24; border-left: 5px solid #dc3545;
            padding: 10px; border-radius: 8px; margin-bottom: 15px;
        }
        .profile-upload-group {
            display: flex;
            align-items: center;
            gap: 20px;
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
        }
        .profile-upload-group .profile-pic-thumb {
            width: 70px; height: 70px;
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php require 'includes/sidebar.php'; ?>

        <main class="main-content">
            <h1><i class="fas fa-users-cog"></i> จัดการผู้ใช้</h1>
    
            <div class="header-actions">
                <form action="manage_users.php" method="GET" class="filter-form">
                    <input type="text" name="search" placeholder="ค้นหาชื่อ, อีเมล..." value="<?= htmlspecialchars($search_query) ?>">
                    <select name="role">
                        <option value="">ทุกบทบาท</option>
                        <option value="customer" <?= ($role_filter === 'customer') ? 'selected' : '' ?>>Customer</option>
                        <option value="trainer" <?= ($role_filter === 'trainer') ? 'selected' : '' ?>>Trainer</option>
                        <option value="admin" <?= ($role_filter === 'admin') ? 'selected' : '' ?>>Admin</option>
                    </select>
                    <button type="submit"><i class="fas fa-filter"></i> กรอง</button>
                    <?php if (!empty($search_query) || !empty($role_filter)): ?>
                        <a href="manage_users.php" class="clear-filter-btn">ล้างตัวกรอง</a>
                    <?php endif; ?>
                </form>
                <a href="add_user.php" class="add-user-btn"><i class="fas fa-plus"></i> เพิ่มผู้ใช้ใหม่</a>
            </div>
    
            <?php if ($message): ?>
                <div class="message-box <?= $message_type ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>
    
            <p style="color: #6c757d; margin-bottom: 20px;">พบทั้งหมด <?= $total_items ?> รายการ</p>

            <div class="table-container">
                <table class="user-table">
                <thead>
                    <tr>
                        <th>รูปภาพ</th>
                        <th>ID</th>
                        <th>ชื่อ-สกุล</th>
                        <th>อีเมล</th>
                        <th>บทบาท (Role)</th>
                        <th>วันที่สมัคร</th>
                        <th>จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($users) > 0): ?>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td data-label="รูปภาพ">
                                <img src="../<?= htmlspecialchars($user['profile_image_url'] ?? 'assets/images/default.png') ?>" 
                                     alt="Profile" class="profile-pic-thumb"
                                     onerror="this.onerror=null;this.src='../assets/images/default.png';">
                            </td>
                            <td data-label="ID"><?= $user['id'] ?></td>
                            <td data-label="ชื่อ-สกุล"><?= htmlspecialchars($user['full_name']) ?></td>
                            <td data-label="อีเมล"><?= htmlspecialchars($user['email']) ?></td>
                            <td data-label="บทบาท (Role)"><span class="role-tag role-<?= strtolower($user['role']) ?>"><?= htmlspecialchars($user['role']) ?></span></td>
                            <td data-label="วันที่สมัคร"><?= date('d M Y, H:i', strtotime($user['created_at'])) ?></td>
                            <td class="action-links" data-label="จัดการ">
                                <button type="button" class="edit-btn"
                                        data-id="<?= $user['id'] ?>" 
                                        data-name="<?= htmlspecialchars($user['full_name']) ?>" 
                                        data-email="<?= htmlspecialchars($user['email']) ?>" 
                                        data-role="<?= $user['role'] ?>"
                                        data-image="<?= htmlspecialchars($user['profile_image_url'] ?? 'assets/images/default.png') ?>">
                                    <i class="fas fa-edit"></i> แก้ไข
                                </button>
                                <form action="manage_users.php" method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="delete_user">
                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                    <button type="submit" class="delete-btn" onclick="return confirm('คุณแน่ใจหรือไม่ว่าต้องการลบผู้ใช้นี้? การดำเนินการนี้ไม่สามารถย้อนกลับได้')"><i class="fas fa-trash-alt"></i> ลบ</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" style="text-align: center; padding: 40px; color: #777;">ไม่พบผู้ใช้งานที่ตรงกับเงื่อนไข</td></tr>
                    <?php endif; ?>
                </tbody>
                </table>
            </div>

            <!-- Pagination Links -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php
                $url_params = http_build_query(['search' => $search_query, 'role' => $role_filter]);
                ?>
                <?php if ($current_page > 1): ?>
                    <a href="?page=<?= $current_page - 1 ?>&<?= $url_params ?>">&laquo; ก่อนหน้า</a>
                <?php else: ?>
                    <span class="disabled">&laquo; ก่อนหน้า</span>
                <?php endif; ?>

                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <?php if ($i == 1 || $i == $total_pages || ($i >= $current_page - 2 && $i <= $current_page + 2)): ?>
                        <?php if ($i == $current_page): ?><span class="current"><?= $i ?></span>
                        <?php else: ?><a href="?page=<?= $i ?>&<?= $url_params ?>"><?= $i ?></a><?php endif; ?>
                    <?php elseif (($i == $current_page - 3) || ($i == $current_page + 3)): ?>
                        <span class="dots">...</span>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($current_page < $total_pages): ?>
                    <a href="?page=<?= $current_page + 1 ?>&<?= $url_params ?>">ต่อไป &raquo;</a>
                <?php else: ?>
                    <span class="disabled">ต่อไป &raquo;</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </main>
    </div>
    <!-- Edit User Modal -->
    <div id="editUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modal-title"><i class="fas fa-user-edit" style="margin-right: 10px; color: var(--primary-color);"></i>แก้ไขข้อมูลผู้ใช้</h2>
            </div>
            <div class="modal-body">
                <div id="modal-error-message"></div>
                <form id="editUserForm" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_user">
                    <input type="hidden" id="modal_user_id" name="user_id">
                    <input type="hidden" id="current_image_path" name="current_image_path">

                    <div class="form-group profile-upload-group">
                        <img id="modal_profile_preview" src="" alt="Profile Preview" class="profile-pic-thumb" onerror="this.onerror=null;this.src='../assets/images/default.png';">
                        <div>
                            <label for="modal_profile_image">เปลี่ยนรูปโปรไฟล์</label>
                            <input type="file" id="modal_profile_image" name="profile_image" accept="image/*">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="modal_full_name">ชื่อ-สกุล</label>
                        <input type="text" id="modal_full_name" name="full_name" required>
                    </div>
                    <div class="form-group">
                        <label for="modal_email">อีเมล</label>
                        <input type="email" id="modal_email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label for="modal_role">บทบาท (Role)</label>
                        <select id="modal_role" name="role" required>
                            <option value="customer">Customer</option>
                            <option value="trainer">Trainer</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <fieldset class="password-fieldset">
                        <legend>เปลี่ยนรหัสผ่าน</legend>
                        <div class="form-group">
                            <label for="modal_new_password">รหัสผ่านใหม่</label>
                            <input type="password" id="modal_new_password" name="new_password" placeholder="เว้นว่างไว้หากไม่ต้องการเปลี่ยน">
                        </div>
                    </fieldset>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="cancel-btn">ยกเลิก</button>
                <button type="submit" form="editUserForm" class="btn btn-primary"><i class="fas fa-save"></i> บันทึกการเปลี่ยนแปลง</button>
            </div>
        </div>
    </div>

    <script>
    $(document).ready(function() {
        const modal = $('#editUserModal');
        let currentRow = null; // ตัวแปรสำหรับเก็บแถวที่กำลังแก้ไข
        const closeModalBtn = $('.close-button, #cancel-btn');

        // Open Modal
        $('.edit-btn').on('click', function() {
            const userId = $(this).data('id');
            const name = $(this).data('name');
            const email = $(this).data('email');
            const role = $(this).data('role');
            const image = $(this).data('image');

            currentRow = $(this).closest('tr'); // เก็บแถวปัจจุบัน

            $('#modal-title').html('<i class="fas fa-user-edit" style="margin-right: 10px; color: var(--primary-color);"></i>แก้ไขข้อมูลผู้ใช้ #' + userId);
            $('#modal_user_id').val(userId);
            $('#modal_full_name').val(name);
            $('#modal_email').val(email);
            $('#modal_role').val(role);
            $('#modal_profile_preview').attr('src', '../' + image);
            $('#current_image_path').val(image);
            $('#modal_profile_image').val(''); // Clear file input
            $('#modal_new_password').val(''); // Clear password field
            $('#modal-error-message').hide();

            modal.css('display', 'flex');
        });

        // Close Modal
        closeModalBtn.on('click', function() {
            modal.hide();
        });
        $(window).on('click', function(e) {
            if ($(e.target).is(modal)) {
                modal.hide();
            }
        });

        // Form Submission (AJAX)
        $('#editUserForm').on('submit', function(e) {
            e.preventDefault();
            const form = $(this);
            const formData = new FormData(form[0]);
            const submitButton = form.closest('.modal-content').find('button[type="submit"]');
            const originalButtonHtml = submitButton.html();

            $.ajax({
                url: 'manage_users.php',
                type: 'POST',
                data: formData,
                processData: false, // Important!
                contentType: false, // Important!
                dataType: 'json',
                beforeSend: function() {
                    // แสดงสถานะกำลังโหลด
                    submitButton.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> กำลังบันทึก...');
                    $('#modal-error-message').hide();
                },
                success: function(response) {
                    if (response.status === 'success') {
                        modal.hide();

                        // อัปเดตข้อมูลในตารางแบบ Real-time
                        currentRow.find('td[data-label="ชื่อ-สกุล"]').text(formData.get('full_name'));
                        currentRow.find('td[data-label="อีเมล"]').text(formData.get('email'));
                        currentRow.find('.profile-pic-thumb').attr('src', '../' + response.new_image_url);
                        
                        const roleTag = currentRow.find('.role-tag');
                        roleTag.text(formData.get('role')).removeClass().addClass('role-tag role-' + formData.get('role').toLowerCase());
                        
                        // แสดงข้อความแจ้งเตือนแบบมืออาชีพ
                        const successBox = $('<div class="message-box success" style="display: none;">' + response.message + '</div>');
                        $('.header-actions').after(successBox);
                        successBox.fadeIn().delay(4000).fadeOut(function() {
                            $(this).remove(); // ลบ element ออกหลังจากจางหายไป
                        });

                    } else {
                        $('#modal-error-message').text(response.message).show();
                    }
                },
                error: function() {
                    $('#modal-error-message').text('เกิดข้อผิดพลาดในการสื่อสารกับเซิร์ฟเวอร์').show();
                },
                complete: function() {
                    // คืนค่าปุ่มให้เป็นเหมือนเดิม
                    submitButton.prop('disabled', false).html(originalButtonHtml);
                }
            });
        });

        // Image Preview
        $('#modal_profile_image').on('change', function() {
            const reader = new FileReader();
            reader.onload = function(e) {
                $('#modal_profile_preview').attr('src', e.target.result);
            }
            reader.readAsDataURL(this.files[0]);
        });
    });
    </script>
</body>
</html>