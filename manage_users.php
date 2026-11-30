<?php
require_once 'config.php';
requireAdmin(); // Hanya admin yang bisa mengakses halaman ini

// Get current user info
$current_user = getUserInfo($_SESSION['user_id']);

// Initialize variables
$success_message = '';
$error_message = '';
$edit_user = null;

// Handle delete user
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $user_id = $_GET['delete'];

    // Prevent deleting self
    if ($user_id == $_SESSION['user_id']) {
        $error_message = "Anda tidak dapat menghapus akun Anda sendiri.";
    } else {
        // Check if user exists
        $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();

        if ($user) {
            // Check if user has bookings
            $stmt = $pdo->prepare("SELECT COUNT(*) as booking_count FROM peminjaman_ruangan WHERE user_id = ? AND status IN ('approved', 'pending')");
            $stmt->execute([$user_id]);
            $booking_count = $stmt->fetch()['booking_count'];

            if ($booking_count > 0) {
                $error_message = "Tidak dapat menghapus pengguna karena masih memiliki peminjaman. Hapus peminjaman terlebih dahulu atau ubah status pengguna menjadi tidak aktif.";
            } else {
                // Delete user
                $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
                $result = $stmt->execute([$user_id]);

                if ($result) {
                    $success_message = "Pengguna berhasil dihapus!";
                } else {
                    $error_message = "Gagal menghapus pengguna. Silakan coba lagi.";
                }
            }
        } else {
            $error_message = "Pengguna tidak ditemukan.";
        }
    }
}

// Handle edit user - fetch data for form
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $user_id = $_GET['edit'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $edit_user = $stmt->fetch();

    if (!$edit_user) {
        $error_message = "Pengguna tidak ditemukan.";
    }
}

// Handle form submission for add/edit user
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_user']) || isset($_POST['update_user'])) {
        $id_card = trim($_POST['id_card'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $role = $_POST['role'] ?? 'user';
        $jenis_pengguna = trim($_POST['jenis_pengguna'] ?? '');
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');

        // Validate inputs
        if (empty($id_card) || empty($username) || empty($nama_lengkap) || empty($jenis_pengguna)) {
            $error_message = "Semua field harus diisi!";
        } elseif (isset($_POST['add_user']) && (empty($password) || empty($confirm_password))) {
            $error_message = "Password harus diisi untuk pengguna baru!";
        } elseif ((!empty($password) || !empty($confirm_password)) && $password !== $confirm_password) {
            $error_message = "Password dan konfirmasi password tidak cocok!";
        } else {
            if (isset($_POST['add_user'])) {
                // Check if username or ID card already exists
                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE username = ? OR id_card = ?");
                $stmt->execute([$username, $id_card]);
                $exists = $stmt->fetch()['count'] > 0;

                if ($exists) {
                    $error_message = "Username atau ID Card sudah digunakan. Silakan gunakan yang lain.";
                } else {
                    // Hash password
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                    // Insert new user
                    $stmt = $pdo->prepare("
                        INSERT INTO users (id_card, username, password, role, jenis_pengguna, nama_lengkap) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $result = $stmt->execute([
                        $id_card,
                        $username,
                        $hashed_password,
                        $role,
                        $jenis_pengguna,
                        $nama_lengkap
                    ]);

                    if ($result) {
                        $success_message = "Pengguna baru berhasil ditambahkan!";
                        // Reset form
                        $_POST = [];
                    } else {
                        $error_message = "Gagal menambahkan pengguna. Silakan coba lagi.";
                    }
                }
            } else {
                // Update existing user
                $user_id = $_POST['user_id'];

                // Check if username or ID card already exists (excluding current user)
                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE (username = ? OR id_card = ?) AND user_id != ?");
                $stmt->execute([$username, $id_card, $user_id]);
                $exists = $stmt->fetch()['count'] > 0;

                if ($exists) {
                    $error_message = "Username atau ID Card sudah digunakan. Silakan gunakan yang lain.";
                } else {
                    // Prepare update query
                    if (!empty($password)) {
                        // Update with new password
                        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                        $stmt = $pdo->prepare("
                            UPDATE users 
                            SET id_card = ?, username = ?, password = ?, role = ?, jenis_pengguna = ?, nama_lengkap = ? 
                            WHERE user_id = ?
                        ");
                        $result = $stmt->execute([
                            $id_card,
                            $username,
                            $hashed_password,
                            $role,
                            $jenis_pengguna,
                            $nama_lengkap,
                            $user_id
                        ]);
                    } else {
                        // Update without changing password
                        $stmt = $pdo->prepare("
                            UPDATE users 
                            SET id_card = ?, username = ?, role = ?, jenis_pengguna = ?, nama_lengkap = ? 
                            WHERE user_id = ?
                        ");
                        $result = $stmt->execute([
                            $id_card,
                            $username,
                            $role,
                            $jenis_pengguna,
                            $nama_lengkap,
                            $user_id
                        ]);
                    }

                    if ($result) {
                        $success_message = "Pengguna berhasil diperbarui!";
                        // Reset edit mode
                        $edit_user = null;
                    } else {
                        $error_message = "Gagal memperbarui pengguna. Silakan coba lagi.";
                    }
                }
            }
        }
    }

    // Handle bulk actions
    if (isset($_POST['bulk_action']) && isset($_POST['selected_users'])) {
        $action = $_POST['bulk_action'];
        $selected_users = $_POST['selected_users'];

        if (!empty($action) && !empty($selected_users)) {
            // Prevent actions on self
            if (in_array($_SESSION['user_id'], $selected_users)) {
                $error_message = "Anda tidak dapat melakukan tindakan pada akun Anda sendiri.";
            } else {
                $count = 0;

                if ($action === 'delete') {
                    // Check if any selected users have bookings
                    $placeholders = implode(',', array_fill(0, count($selected_users), '?'));
                    $stmt = $pdo->prepare("
                        SELECT u.user_id, u.username, COUNT(pr.peminjaman_id) as booking_count 
                        FROM users u 
                        LEFT JOIN peminjaman_ruangan pr ON u.user_id = pr.user_id 
                        WHERE u.user_id IN ($placeholders) 
                        GROUP BY u.user_id, u.username
                        HAVING booking_count > 0
                    ");
                    $stmt->execute($selected_users);
                    $users_with_bookings = $stmt->fetchAll();

                    if (count($users_with_bookings) > 0) {
                        $error_message = "Beberapa pengguna tidak dapat dihapus karena masih memiliki peminjaman: ";
                        foreach ($users_with_bookings as $user) {
                            $error_message .= $user['username'] . " (" . $user['booking_count'] . " peminjaman), ";
                        }
                        $error_message = rtrim($error_message, ", ");
                    } else {
                        // Delete selected users
                        $placeholders = implode(',', array_fill(0, count($selected_users), '?'));
                        $stmt = $pdo->prepare("DELETE FROM users WHERE user_id IN ($placeholders)");
                        $stmt->execute($selected_users);
                        $count = $stmt->rowCount();

                        $success_message = "$count pengguna berhasil dihapus!";
                    }
                } elseif ($action === 'change_role') {
                    $new_role = $_POST['new_role'] ?? '';

                    if (empty($new_role)) {
                        $error_message = "Silakan pilih role baru.";
                    } else {
                        // Update role for selected users
                        $placeholders = implode(',', array_fill(0, count($selected_users), '?'));
                        $params = array_merge([$new_role], $selected_users);

                        $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE user_id IN ($placeholders)");
                        $stmt->execute($params);
                        $count = $stmt->rowCount();

                        $role_text = $new_role === 'admin' ? 'Administrator' : 'User';
                        $success_message = "$count pengguna berhasil diubah menjadi $role_text!";
                    }
                }
            }
        } else {
            $error_message = "Silakan pilih pengguna dan aksi yang akan dilakukan.";
        }
    }

    // Handle nonaktifkan user
    if (isset($_POST['nonaktifkan_user_id']) && is_numeric($_POST['nonaktifkan_user_id'])) {
        $user_id = $_POST['nonaktifkan_user_id'];
        if ($user_id == $_SESSION['user_id']) {
            $error_message = "Anda tidak dapat menonaktifkan akun Anda sendiri.";
        } else {
            $stmt = $pdo->prepare("UPDATE users SET status = 'inactive' WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $success_message = "Pengguna berhasil dinonaktifkan.";
        }
    }

    // Handle aktifkan user
    if (isset($_POST['aktifkan_user_id']) && is_numeric($_POST['aktifkan_user_id'])) {
        $user_id = $_POST['aktifkan_user_id'];
        if ($user_id == $_SESSION['user_id']) {
            $error_message = "Anda tidak dapat mengaktifkan akun Anda sendiri.";
        } else {
            $stmt = $pdo->prepare("UPDATE users SET status = 'active' WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $success_message = "Pengguna berhasil diaktifkan kembali.";
        }
    }
}

// Set up pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Set up filtering
$where_clauses = [];
$params = [];

if (isset($_GET['filter_role']) && $_GET['filter_role'] !== 'all') {
    $where_clauses[] = "role = ?";
    $params[] = $_GET['filter_role'];
}

if (isset($_GET['filter_type']) && !empty($_GET['filter_type'])) {
    $where_clauses[] = "jenis_pengguna = ?";
    $params[] = $_GET['filter_type'];
}

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_term = '%' . $_GET['search'] . '%';
    $where_clauses[] = "(nama_lengkap LIKE ? OR username LIKE ? OR id_card LIKE ?)";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";

// Count total users for pagination
$count_sql = "SELECT COUNT(*) as total FROM users $where_sql";
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total_users = $stmt->fetch()['total'];
$total_pages = ceil($total_users / $limit);

// Get users with pagination and filtering
$users_sql = "
    SELECT * FROM users 
    $where_sql
    ORDER BY user_id DESC
    LIMIT $limit OFFSET $offset
";
$stmt = $pdo->prepare($users_sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Get unique user types for filter
$stmt = $pdo->query("SELECT DISTINCT jenis_pengguna FROM users ORDER BY jenis_pengguna");
$user_types = $stmt->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pengguna - Sistem Peminjaman Ruangan</title>
    <link rel="stylesheet" href="styles.css">
    <!-- Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    /* Additional styles for user management */
    .user-role {
        display: inline-block;
        padding: 0.25rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }

    .user-role.admin {
        background-color: #e0f2fe;
        color: #0369a1;
    }

    .user-role.user {
        background-color: #f3f4f6;
        color: #4b5563;
    }

    .user-actions {
        display: flex;
        gap: 0.5rem;
    }

    .user-actions button,
    .user-actions a {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
        border-radius: var(--radius);
        border: none;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        text-decoration: none;
    }

    .edit-btn {
        background-color: #e0f2fe;
        color: #0369a1;
    }

    .edit-btn:hover {
        background-color: #bae6fd;
    }

    .delete-btn {
        background-color: #fee2e2;
        color: #991b1b;
    }

    .delete-btn:hover {
        background-color: #fecaca;
    }

    .filter-form {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-bottom: 1rem;
    }

    .filter-form select,
    .filter-form input {
        padding: 0.5rem;
        border: 1px solid var(--border-color);
        border-radius: var(--radius);
        font-size: 0.875rem;
    }

    .filter-form button {
        padding: 0.5rem 1rem;
        background-color: var(--primary-color);
        color: white;
        border: none;
        border-radius: var(--radius);
        font-size: 0.875rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 0.25rem;
    }

    .filter-form button:hover {
        background-color: var(--primary-hover);
    }

    .filter-form .reset-btn {
        background-color: #f3f4f6;
        color: var(--text-primary);
    }

    .filter-form .reset-btn:hover {
        background-color: #e5e7eb;
    }

    .bulk-actions {
        display: flex;
        gap: 0.75rem;
        margin-bottom: 1rem;
        align-items: center;
        flex-wrap: wrap;
    }

    .bulk-actions select {
        padding: 0.5rem;
        border: 1px solid var(--border-color);
        border-radius: var(--radius);
        font-size: 0.875rem;
    }

    .bulk-actions button {
        padding: 0.5rem 1rem;
        background-color: var(--primary-color);
        color: white;
        border: none;
        border-radius: var(--radius);
        font-size: 0.875rem;
        cursor: pointer;
    }

    .bulk-actions button:hover {
        background-color: var(--primary-hover);
    }

    .checkbox-cell {
        width: 1.5rem;
    }

    .modal {
        display: none;
        position: fixed;
        z-index: 100;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.5);
        overflow: auto;
    }

    .modal-content {
        background-color: var(--card-bg);
        margin: 5% auto;
        padding: 2rem;
        border-radius: var(--radius);
        box-shadow: var(--shadow-md);
        width: 90%;
        max-width: 600px;
        position: relative;
        max-height: 90vh;
        overflow-y: auto;
    }

    .close-modal {
        position: absolute;
        top: 1rem;
        right: 1rem;
        font-size: 1.5rem;
        cursor: pointer;
        color: var(--text-secondary);
    }

    .close-modal:hover {
        color: var(--text-primary);
    }

    .modal-title {
        margin-bottom: 1.5rem;
        font-size: 1.25rem;
        font-weight: 600;
    }

    .form-row {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
        margin-bottom: 1rem;
    }

    @media (min-width: 640px) {
        .form-row {
            grid-template-columns: 1fr 1fr;
        }
    }

    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--text-primary);
    }

    .form-group input,
    .form-group select {
        width: 100%;
        padding: 0.75rem 1rem;
        border: 1px solid var(--border-color);
        border-radius: var(--radius);
        font-size: 0.875rem;
        outline: none;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .form-group input:focus,
    .form-group select:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
    }

    .form-note {
        font-size: 0.75rem;
        color: var(--text-secondary);
        margin-top: 0.25rem;
    }

    .pagination-container {
        display: flex;
        justify-content: center;
        margin-top: 1.5rem;
    }

    .pagination {
        display: flex;
        list-style: none;
        gap: 0.25rem;
    }

    .pagination li a,
    .pagination li span {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0.5rem 0.75rem;
        border-radius: var(--radius);
        text-decoration: none;
        font-size: 0.875rem;
    }

    .pagination li a {
        background-color: #f3f4f6;
        color: var(--text-primary);
    }

    .pagination li a:hover {
        background-color: #e5e7eb;
    }

    .pagination li.active span {
        background-color: var(--primary-color);
        color: white;
    }

    .pagination li.disabled span {
        background-color: #f3f4f6;
        color: var(--text-secondary);
        opacity: 0.5;
        cursor: not-allowed;
    }

    .empty-state {
        text-align: center;
        padding: 3rem 1rem;
        color: var(--text-secondary);
    }

    .empty-state i {
        font-size: 3rem;
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    .empty-state h3 {
        font-size: 1.125rem;
        margin-bottom: 0.5rem;
        color: var(--text-primary);
    }

    .password-toggle {
        position: relative;
    }

    .password-toggle input {
        padding-right: 2.5rem;
    }

    .password-toggle-btn {
        position: absolute;
        right: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: var(--text-secondary);
        cursor: pointer;
        font-size: 0.875rem;
    }

    .password-toggle-btn:hover {
        color: var(--text-primary);
    }

    .password-strength {
        height: 4px;
        margin-top: 0.5rem;
        border-radius: 2px;
        background-color: #e5e7eb;
        overflow: hidden;
    }

    .password-strength-bar {
        height: 100%;
        width: 0;
        transition: width 0.3s, background-color 0.3s;
    }

    .password-strength-text {
        font-size: 0.75rem;
        margin-top: 0.25rem;
    }

    .strength-weak {
        background-color: #ef4444;
        width: 25%;
    }

    .strength-medium {
        background-color: #f59e0b;
        width: 50%;
    }

    .strength-good {
        background-color: #10b981;
        width: 75%;
    }

    .strength-strong {
        background-color: #059669;
        width: 100%;
    }

    @media (max-width: 768px) {
        .bulk-actions {
            flex-direction: column;
            align-items: flex-start;
        }

        .bulk-actions>div {
            width: 100%;
        }
    }

    .logo {
        background: #2563eb;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
    }

    .page-fade-in {
        opacity: 0;
        transform: translateY(20px);
        animation: fadeInPage 0.6s cubic-bezier(.4, 0, .2, 1) forwards;
    }

    @keyframes fadeInPage {
        to {
            opacity: 1;
            transform: none;
        }
    }

    .mobile-menu-button {
        display: block;
        position: fixed;
        top: 1rem;
        left: 1rem;
        z-index: 1100;
        background: #1e293b;
        color: #fff;
        border: none;
        border-radius: 50%;
        padding: 0.6rem 0.7rem;
        font-size: 1.3rem;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        transition: background 0.2s;
    }

    .mobile-menu-button:active,
    .mobile-menu-button:focus {
        background: #2563eb;
        color: #fff;
    }

    .sidebar {
        background: #111827;
        color: #fff;
    }

    @media (max-width: 900px) {
        .dashboard-header h1 {
            margin-left: 3.2rem;
        }
    }

    @media (min-width: 900px) {
        .mobile-menu-button {
            display: none !important;
        }
    }
    </style>
    <link rel="stylesheet" href="modern-theme.css?v=2">
</head>

<body>
    <!-- Mobile menu button -->
    <button id="mobile-menu-button" class="mobile-menu-button">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Overlay for mobile -->
    <div id="mobile-overlay" class="mobile-overlay"></div>

    <!-- Sidebar -->
    <aside id="sidebar" class="sidebar">
        <!-- Logo and toggle -->
        <div class="sidebar-header">
            <div class="logo-container">
                <div class="logo">
                    <i class="fas fa-building"></i>
                </div>
                <div class="logo-text">
                    <h1>RoomBook</h1>
                    <p>Admin Panel</p>
                </div>
            </div>
            <button id="sidebar-toggle" class="sidebar-toggle">
                <i class="fas fa-bars"></i>
            </button>
        </div>

        <!-- User info -->
        <div class="user-info">
            <div class="user-avatar">
                <i class="fas fa-user-shield"></i>
            </div>
            <div class="user-details">
                <span class="user-name"><?php echo htmlspecialchars($current_user['nama_lengkap']); ?></span>
                <span class="user-role">Administrator</span>
            </div>
        </div>

        <!-- Navigation -->
        <nav class="sidebar-nav">
            <ul>
                <li>
                    <a href="index.php">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="manage_bookings.php">
                        <i class="fas fa-calendar"></i>
                        <span>Kelola Peminjaman</span>
                    </a>
                </li>
                <li>
                    <a href="kelola_pengembalian.php">
                        <i class="fas fa-undo"></i>
                        <span>Kelola Pengembalian</span>
                    </a>
                </li>
                <li>
                    <a href="manage_rooms.php">
                        <i class="fas fa-building"></i>
                        <span>Kelola Ruangan</span>
                    </a>
                </li>
                <li>
                    <a href="manage_users.php" class="active">
                        <i class="fas fa-users"></i>
                        <span>Kelola Pengguna</span>
                    </a>
                </li>
                <li>
                    <a href="reports.php">
                        <i class="fas fa-chart-bar"></i>
                        <span>Laporan</span>
                    </a>
                </li>
            </ul>
        </nav>

        <!-- Logout button -->
        <div class="sidebar-footer">
            <a href="logout.php" class="logout-button">
                <i class="fas fa-sign-out-alt"></i>
                <span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- Main content -->
    <main id="main-content" class="main-content page-fade-in">
        <div class="dashboard-header">
            <h1>Kelola Pengguna</h1>
            <p>Mengelola data pengguna sistem peminjaman ruangan</p>
        </div>

        <?php if ($success_message): ?>
        <div class="success-message">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success_message); ?>
        </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
        <div class="error-message">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_message); ?>
        </div>
        <?php endif; ?>

        <!-- Action buttons -->
        <div class="action-buttons" style="margin-bottom: 1.5rem;">
            <button id="add-user-btn" class="submit-btn">
                <i class="fas fa-user-plus"></i>
                Tambah Pengguna Baru
            </button>
        </div>

        <!-- Filter form -->
        <form method="GET" class="filter-form">
            <select name="filter_role">
                <option value="all"
                    <?php echo (!isset($_GET['filter_role']) || $_GET['filter_role'] === 'all') ? 'selected' : ''; ?>>
                    Semua Role</option>
                <option value="admin"
                    <?php echo (isset($_GET['filter_role']) && $_GET['filter_role'] === 'admin') ? 'selected' : ''; ?>>
                    Admin</option>
                <option value="user"
                    <?php echo (isset($_GET['filter_role']) && $_GET['filter_role'] === 'user') ? 'selected' : ''; ?>>
                    User</option>
            </select>

            <select name="filter_type">
                <option value="">Semua Jenis Pengguna</option>
                <?php foreach ($user_types as $type): ?>
                <option value="<?php echo htmlspecialchars($type); ?>"
                    <?php echo (isset($_GET['filter_type']) && $_GET['filter_type'] === $type) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($type); ?>
                </option>
                <?php endforeach; ?>
            </select>

            <input type="text" name="search"
                value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>"
                placeholder="Cari nama, username, atau ID card...">

            <button type="submit">
                <i class="fas fa-filter"></i>
                Filter
            </button>

            <a href="manage_users.php" class="reset-btn"
                style="padding: 0.5rem 1rem; text-decoration: none; display: inline-flex; align-items: center; gap: 0.25rem;">
                <i class="fas fa-undo"></i>
                Reset
            </a>
        </form>

        <!-- Bulk actions -->
        <form method="POST" id="users-form">
            <div class="bulk-actions">
                <div style="display: flex; gap: 0.75rem; align-items: center;">
                    <select name="bulk_action" id="bulk-action-select">
                        <option value="">-- Pilih Aksi --</option>
                        <option value="change_role">Ubah Role</option>
                        <option value="delete">Hapus Terpilih</option>
                    </select>

                    <div id="role-select-container" style="display: none;">
                        <select name="new_role">
                            <option value="">-- Pilih Role Baru --</option>
                            <option value="admin">Admin</option>
                            <option value="user">User</option>
                        </select>
                    </div>

                    <button type="submit" name="apply_bulk_action">Terapkan</button>
                </div>

                <div style="margin-left: auto;">
                    <span style="font-size: 0.875rem; color: var(--text-secondary);">
                        Menampilkan <?php echo count($users); ?> dari <?php echo $total_users; ?> pengguna
                    </span>
                </div>
            </div>

            <!-- Users table -->
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th class="checkbox-cell">
                                    <input type="checkbox" id="select-all">
                                </th>
                                <th>ID Card</th>
                                <th>Username</th>
                                <th>Nama Lengkap</th>
                                <th>Jenis Pengguna</th>
                                <th>Role</th>
                                <th>Terdaftar</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($users) > 0): ?>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td class="checkbox-cell">
                                    <?php if ($user['user_id'] != $_SESSION['user_id']): ?>
                                    <input type="checkbox" name="selected_users[]"
                                        value="<?php echo $user['user_id']; ?>" class="user-checkbox">
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($user['id_card']); ?></td>
                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                <td><?php echo htmlspecialchars($user['nama_lengkap']); ?></td>
                                <td><?php echo htmlspecialchars($user['jenis_pengguna']); ?></td>
                                <td>
                                    <span class="user-role <?php echo $user['role']; ?>">
                                        <?php echo $user['role'] === 'admin' ? 'Admin' : 'User'; ?>
                                    </span>
                                </td>
                                <td><?php echo date('d M Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <div class="user-actions">
                                        <a href="?edit=<?php echo $user['user_id']; ?>" class="edit-btn">
                                            <i class="fas fa-edit"></i>
                                            Edit
                                        </a>
                                        <?php if ($user['user_id'] != $_SESSION['user_id']): ?>
                                        <?php if ($user['status'] !== 'inactive'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="nonaktifkan_user_id"
                                                value="<?php echo $user['user_id']; ?>">
                                            <button type="submit" class="delete-btn"
                                                onclick="return confirm('Nonaktifkan pengguna ini?')">
                                                <i class="fas fa-user-slash"></i> Nonaktifkan
                                            </button>
                                        </form>
                                        <?php else: ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="aktifkan_user_id"
                                                value="<?php echo $user['user_id']; ?>">
                                            <button type="submit" class="edit-btn"
                                                onclick="return confirm('Aktifkan kembali pengguna ini?')">
                                                <i class="fas fa-user-check"></i> Aktifkan
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center">Tidak ada data pengguna yang sesuai dengan filter
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </form>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination-container">
            <ul class="pagination">
                <li class="<?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <?php if ($page <= 1): ?>
                    <span><i class="fas fa-chevron-left"></i></span>
                    <?php else: ?>
                    <a
                        href="?page=<?php echo $page - 1; ?><?php echo isset($_GET['filter_role']) ? '&filter_role=' . htmlspecialchars($_GET['filter_role']) : ''; ?><?php echo isset($_GET['filter_type']) ? '&filter_type=' . htmlspecialchars($_GET['filter_type']) : ''; ?><?php echo isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : ''; ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                    <?php endif; ?>
                </li>

                <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);

                    if ($start_page > 1) {
                        echo '<li><a href="?page=1' .
                            (isset($_GET['filter_role']) ? '&filter_role=' . htmlspecialchars($_GET['filter_role']) : '') .
                            (isset($_GET['filter_type']) ? '&filter_type=' . htmlspecialchars($_GET['filter_type']) : '') .
                            (isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : '') .
                            '">1</a></li>';
                        if ($start_page > 2) {
                            echo '<li class="disabled"><span>...</span></li>';
                        }
                    }

                    for ($i = $start_page; $i <= $end_page; $i++) {
                        if ($i == $page) {
                            echo '<li class="active"><span>' . $i . '</span></li>';
                        } else {
                            echo '<li><a href="?page=' . $i .
                                (isset($_GET['filter_role']) ? '&filter_role=' . htmlspecialchars($_GET['filter_role']) : '') .
                                (isset($_GET['filter_type']) ? '&filter_type=' . htmlspecialchars($_GET['filter_type']) : '') .
                                (isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : '') .
                                '">' . $i . '</a></li>';
                        }
                    }

                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<li class="disabled"><span>...</span></li>';
                        }
                        echo '<li><a href="?page=' . $total_pages .
                            (isset($_GET['filter_role']) ? '&filter_role=' . htmlspecialchars($_GET['filter_role']) : '') .
                            (isset($_GET['filter_type']) ? '&filter_type=' . htmlspecialchars($_GET['filter_type']) : '') .
                            (isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : '') .
                            '">' . $total_pages . '</a></li>';
                    }
                    ?>

                <li class="<?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <?php if ($page >= $total_pages): ?>
                    <span><i class="fas fa-chevron-right"></i></span>
                    <?php else: ?>
                    <a
                        href="?page=<?php echo $page + 1; ?><?php echo isset($_GET['filter_role']) ? '&filter_role=' . htmlspecialchars($_GET['filter_role']) : ''; ?><?php echo isset($_GET['filter_type']) ? '&filter_type=' . htmlspecialchars($_GET['filter_type']) : ''; ?><?php echo isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : ''; ?>">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                    <?php endif; ?>
                </li>
            </ul>
        </div>
        <?php endif; ?>

        <!-- Add/Edit User Modal -->
        <div id="user-modal" class="modal">
            <div class="modal-content">
                <span class="close-modal">&times;</span>
                <h2 class="modal-title"><?php echo $edit_user ? 'Edit Pengguna' : 'Tambah Pengguna Baru'; ?></h2>

                <form method="POST" action="" id="user-form">
                    <?php if ($edit_user): ?>
                    <input type="hidden" name="user_id" value="<?php echo $edit_user['user_id']; ?>">
                    <?php endif; ?>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="id_card">ID Card / NIM / NIP</label>
                            <input type="text" id="id_card" name="id_card"
                                value="<?php echo $edit_user ? htmlspecialchars($edit_user['id_card']) : ''; ?>"
                                required>
                        </div>

                        <div class="form-group">
                            <label for="username">Username</label>
                            <input type="text" id="username" name="username"
                                value="<?php echo $edit_user ? htmlspecialchars($edit_user['username']) : ''; ?>"
                                required>
                            <p class="form-note">Username harus unik dan digunakan untuk login</p>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="nama_lengkap">Nama Lengkap</label>
                            <input type="text" id="nama_lengkap" name="nama_lengkap"
                                value="<?php echo $edit_user ? htmlspecialchars($edit_user['nama_lengkap']) : ''; ?>"
                                required>
                        </div>

                        <div class="form-group">
                            <label for="jenis_pengguna">Jenis Pengguna</label>
                            <input type="text" id="jenis_pengguna" name="jenis_pengguna"
                                value="<?php echo $edit_user ? htmlspecialchars($edit_user['jenis_pengguna']) : ''; ?>"
                                placeholder="Contoh: Mahasiswa, Dosen, Staff" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="role">Role</label>
                        <select id="role" name="role" required>
                            <option value="user"
                                <?php echo ($edit_user && $edit_user['role'] == 'user') ? 'selected' : ''; ?>>User
                            </option>
                            <option value="admin"
                                <?php echo ($edit_user && $edit_user['role'] == 'admin') ? 'selected' : ''; ?>>Admin
                            </option>
                        </select>
                        <p class="form-note">Admin memiliki akses penuh ke sistem, User hanya dapat melakukan peminjaman
                        </p>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="password">Password
                                <?php echo $edit_user ? '(Kosongkan jika tidak diubah)' : ''; ?></label>
                            <div class="password-toggle">
                                <input type="password" id="password" name="password"
                                    <?php echo $edit_user ? '' : 'required'; ?>>
                                <button type="button" class="password-toggle-btn"
                                    onclick="togglePasswordVisibility('password')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="password-strength">
                                <div class="password-strength-bar"></div>
                            </div>
                            <p class="password-strength-text"></p>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">Konfirmasi Password</label>
                            <div class="password-toggle">
                                <input type="password" id="confirm_password" name="confirm_password"
                                    <?php echo $edit_user ? '' : 'required'; ?>>
                                <button type="button" class="password-toggle-btn"
                                    onclick="togglePasswordVisibility('confirm_password')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <?php if ($edit_user): ?>
                        <button type="submit" name="update_user" class="submit-btn">
                            <i class="fas fa-save"></i>
                            Simpan Perubahan
                        </button>
                        <?php else: ?>
                        <button type="submit" name="add_user" class="submit-btn">
                            <i class="fas fa-user-plus"></i>
                            Tambah Pengguna
                        </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <script src="script.js"></script>
    <script>
    // Modal functionality
    const modal = document.getElementById('user-modal');
    const addUserBtn = document.getElementById('add-user-btn');
    const closeModal = document.querySelector('.close-modal');

    // Open modal when add button is clicked
    addUserBtn.addEventListener('click', function() {
        modal.style.display = 'block';
    });

    // Close modal when X is clicked
    closeModal.addEventListener('click', function() {
        modal.style.display = 'none';
    });

    // Close modal when clicking outside
    window.addEventListener('click', function(event) {
        if (event.target === modal) {
            modal.style.display = 'none';
        }
    });

    // Show modal if in edit mode
    <?php if ($edit_user): ?>
    document.addEventListener('DOMContentLoaded', function() {
        modal.style.display = 'block';
    });
    <?php endif; ?>

    // Toggle password visibility
    function togglePasswordVisibility(inputId) {
        const input = document.getElementById(inputId);
        const icon = input.nextElementSibling.querySelector('i');

        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }

    // Password strength checker
    const passwordInput = document.getElementById('password');
    const strengthBar = document.querySelector('.password-strength-bar');
    const strengthText = document.querySelector('.password-strength-text');

    passwordInput.addEventListener('input', function() {
        const password = this.value;
        let strength = 0;
        let message = '';

        if (password.length === 0) {
            strengthBar.className = 'password-strength-bar';
            strengthBar.style.width = '0';
            strengthText.textContent = '';
            return;
        }

        // Length check
        if (password.length >= 8) {
            strength += 1;
        }

        // Uppercase check
        if (/[A-Z]/.test(password)) {
            strength += 1;
        }

        // Lowercase check
        if (/[a-z]/.test(password)) {
            strength += 1;
        }

        // Number check
        if (/[0-9]/.test(password)) {
            strength += 1;
        }

        // Special character check
        if (/[^A-Za-z0-9]/.test(password)) {
            strength += 1;
        }

        // Set strength bar and message
        strengthBar.className = 'password-strength-bar';

        if (password.length < 6) {
            strengthBar.classList.add('strength-weak');
            message = 'Terlalu pendek';
        } else if (strength < 3) {
            strengthBar.classList.add('strength-weak');
            message = 'Lemah';
        } else if (strength < 4) {
            strengthBar.classList.add('strength-medium');
            message = 'Sedang';
        } else if (strength < 5) {
            strengthBar.classList.add('strength-good');
            message = 'Baik';
        } else {
            strengthBar.classList.add('strength-strong');
            message = 'Kuat';
        }

        strengthText.textContent = message;
    });

    // Confirm delete
    function confirmDelete(id, username) {
        if (confirm('Apakah Anda yakin ingin menghapus pengguna "' + username +
                '"?\n\nPerhatian: Pengguna yang masih memiliki peminjaman tidak dapat dihapus.')) {
            window.location.href = 'manage_users.php?delete=' + id;
        }
    }

    // Select all checkboxes
    document.getElementById('select-all').addEventListener('change', function() {
        const checkboxes = document.querySelectorAll('.user-checkbox');
        checkboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
    });

    // Show/hide role select based on bulk action
    document.getElementById('bulk-action-select').addEventListener('change', function() {
        const roleSelectContainer = document.getElementById('role-select-container');
        if (this.value === 'change_role') {
            roleSelectContainer.style.display = 'block';
        } else {
            roleSelectContainer.style.display = 'none';
        }
    });

    // Confirm bulk action
    document.getElementById('users-form').addEventListener('submit', function(e) {
        const action = document.querySelector('select[name="bulk_action"]').value;
        const checkboxes = document.querySelectorAll('.user-checkbox:checked');

        if (action === '') {
            e.preventDefault();
            alert('Silakan pilih aksi yang akan dilakukan.');
            return;
        }

        if (checkboxes.length === 0) {
            e.preventDefault();
            alert('Silakan pilih setidaknya satu pengguna.');
            return;
        }

        if (action === 'delete' && !confirm('Apakah Anda yakin ingin menghapus ' + checkboxes.length +
                ' pengguna terpilih?\n\nPerhatian: Pengguna yang masih memiliki peminjaman tidak dapat dihapus.'
            )) {
            e.preventDefault();
            return;
        }

        if (action === 'change_role') {
            const newRole = document.querySelector('select[name="new_role"]').value;
            if (!newRole) {
                e.preventDefault();
                alert('Silakan pilih role baru.');
                return;
            }

            if (!confirm('Apakah Anda yakin ingin mengubah role ' + checkboxes.length +
                    ' pengguna terpilih menjadi ' + (newRole === 'admin' ? 'Admin' : 'User') + '?')) {
                e.preventDefault();
                return;
            }
        }
    });

    // Password confirmation check
    document.getElementById('user-form').addEventListener('submit', function(e) {
        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('confirm_password').value;

        if (password && password !== confirmPassword) {
            e.preventDefault();
            alert('Password dan konfirmasi password tidak cocok!');
            return;
        }
    });

    window.addEventListener('DOMContentLoaded', function() {
        document.getElementById('main-content').classList.add('page-fade-in');
    });
    </script>
</body>

</html>