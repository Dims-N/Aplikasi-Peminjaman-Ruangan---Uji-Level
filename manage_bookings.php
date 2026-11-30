<?php
require_once 'config.php';
requireAdmin(); // Hanya admin yang bisa mengakses halaman ini

// Get current user info
$current_user = getUserInfo($_SESSION['user_id']);

// Initialize variables
$success_message = '';
$error_message = '';
$edit_booking = null;

// Handle delete booking
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $booking_id = $_GET['delete'];

    // Check if booking exists
    $stmt = $pdo->prepare("SELECT * FROM peminjaman_ruangan WHERE peminjaman_id = ?");
    $stmt->execute([$booking_id]);
    $booking = $stmt->fetch();

    if ($booking) {
        // Delete booking
        $stmt = $pdo->prepare("DELETE FROM peminjaman_ruangan WHERE peminjaman_id = ?");
        $result = $stmt->execute([$booking_id]);

        if ($result) {
            $success_message = "Peminjaman berhasil dihapus!";
        } else {
            $error_message = "Gagal menghapus peminjaman. Silakan coba lagi.";
        }
    } else {
        $error_message = "Peminjaman tidak ditemukan.";
    }
}

// Handle edit booking - fetch data for form
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $booking_id = $_GET['edit'];

    // Get booking details with user and room info
    $stmt = $pdo->prepare("
        SELECT pr.*, u.nama_lengkap, r.nama_ruangan 
        FROM peminjaman_ruangan pr 
        JOIN users u ON pr.user_id = u.user_id 
        JOIN ruangan r ON pr.ruangan_id = r.ruangan_id 
        WHERE pr.peminjaman_id = ?
    ");
    $stmt->execute([$booking_id]);
    $edit_booking = $stmt->fetch();

    if (!$edit_booking) {
        $error_message = "Peminjaman tidak ditemukan.";
    }
}

// Handle form submission for add/edit booking
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_booking']) || isset($_POST['update_booking'])) {
        $user_id = $_POST['user_id'] ?? '';
        $ruangan_id = $_POST['ruangan_id'] ?? '';
        $tanggal = $_POST['tanggal'] ?? '';
        $waktu_mulai = $_POST['waktu_mulai'] ?? '';
        $durasi_pinjam = $_POST['durasi_pinjam'] ?? '';
        $status = $_POST['status'] ?? 'pending';

        // Validate inputs
        if (empty($user_id) || empty($ruangan_id) || empty($tanggal) || empty($waktu_mulai) || empty($durasi_pinjam)) {
            $error_message = "Semua field harus diisi!";
        } else {
            // Calculate end time
            $waktu_mulai_obj = new DateTime($waktu_mulai);
            $waktu_selesai_obj = clone $waktu_mulai_obj;
            $waktu_selesai_obj->add(new DateInterval('PT' . $durasi_pinjam . 'H'));
            $waktu_selesai = $waktu_selesai_obj->format('H:i:s');

            // Check for conflicts (only if not the same booking being edited)
            $conflict_params = [
                $ruangan_id,
                $tanggal,
                $waktu_selesai,
                $waktu_mulai,
                $waktu_selesai,
                $waktu_mulai,
                $waktu_mulai,
                $waktu_selesai
            ];

            $conflict_sql = "
                SELECT COUNT(*) as conflict_count 
                FROM peminjaman_ruangan 
                WHERE ruangan_id = ? 
                AND tanggal = ? 
                AND status = 'approved'
                AND (
                    (waktu_mulai <= ? AND waktu_selesai > ?) OR
                    (waktu_mulai < ? AND waktu_selesai >= ?) OR
                    (waktu_mulai >= ? AND waktu_selesai <= ?)
                )
            ";

            // If editing, exclude the current booking from conflict check
            if (isset($_POST['update_booking'])) {
                $booking_id = $_POST['booking_id'];
                $conflict_sql .= " AND peminjaman_id != ?";
                $conflict_params[] = $booking_id;
            }

            $stmt = $pdo->prepare($conflict_sql);
            $stmt->execute($conflict_params);
            $conflict_count = $stmt->fetch()['conflict_count'];

            if ($conflict_count > 0 && $status === 'approved') {
                $error_message = "Terjadi konflik jadwal! Ruangan sudah dibooking pada waktu tersebut.";
            } else {
                // Add or update booking
                if (isset($_POST['add_booking'])) {
                    // Insert new booking
                    $stmt = $pdo->prepare("
                        INSERT INTO peminjaman_ruangan 
                        (user_id, ruangan_id, tanggal, waktu_mulai, durasi_pinjam, waktu_selesai, status) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");

                    $result = $stmt->execute([
                        $user_id,
                        $ruangan_id,
                        $tanggal,
                        $waktu_mulai,
                        $durasi_pinjam,
                        $waktu_selesai,
                        $status
                    ]);

                    if ($result) {
                        $success_message = "Peminjaman baru berhasil ditambahkan!";
                        // Reset form
                        $_POST = [];
                    } else {
                        $error_message = "Gagal menambahkan peminjaman. Silakan coba lagi.";
                    }
                } else {
                    // Update existing booking
                    $booking_id = $_POST['booking_id'];

                    $stmt = $pdo->prepare("
                        UPDATE peminjaman_ruangan 
                        SET user_id = ?, ruangan_id = ?, tanggal = ?, waktu_mulai = ?, 
                            durasi_pinjam = ?, waktu_selesai = ?, status = ? 
                        WHERE peminjaman_id = ?
                    ");

                    $result = $stmt->execute([
                        $user_id,
                        $ruangan_id,
                        $tanggal,
                        $waktu_mulai,
                        $durasi_pinjam,
                        $waktu_selesai,
                        $status,
                        $booking_id
                    ]);

                    if ($result) {
                        $success_message = "Peminjaman berhasil diperbarui!";
                        // Reset edit mode
                        $edit_booking = null;
                    } else {
                        $error_message = "Gagal memperbarui peminjaman. Silakan coba lagi.";
                    }
                }
            }
        }
    }

    // Handle bulk actions
    if (isset($_POST['bulk_action']) && isset($_POST['selected_bookings'])) {
        $action = $_POST['bulk_action'];
        $selected_bookings = $_POST['selected_bookings'];

        if (!empty($action) && !empty($selected_bookings)) {
            $count = 0;

            if ($action === 'delete') {
                // Delete selected bookings
                $placeholders = implode(',', array_fill(0, count($selected_bookings), '?'));
                $stmt = $pdo->prepare("DELETE FROM peminjaman_ruangan WHERE peminjaman_id IN ($placeholders)");
                $stmt->execute($selected_bookings);
                $count = $stmt->rowCount();

                $success_message = "$count peminjaman berhasil dihapus!";
            } elseif (in_array($action, ['approve', 'reject'])) {
                // Update status for selected bookings
                $status = ($action === 'approve') ? 'approved' : 'rejected';
                $placeholders = implode(',', array_fill(0, count($selected_bookings), '?'));

                $stmt = $pdo->prepare("UPDATE peminjaman_ruangan SET status = ? WHERE peminjaman_id IN ($placeholders)");
                $params = array_merge([$status], $selected_bookings);
                $stmt->execute($params);
                $count = $stmt->rowCount();

                $status_text = ($action === 'approve') ? 'disetujui' : 'ditolak';
                $success_message = "$count peminjaman berhasil $status_text!";
            }
        } else {
            $error_message = "Silakan pilih peminjaman dan aksi yang akan dilakukan.";
        }
    }
}

// Get all users for the form
$stmt = $pdo->query("SELECT user_id, nama_lengkap, username FROM users ORDER BY nama_lengkap");
$users = $stmt->fetchAll();

// Get all rooms for the form
$stmt = $pdo->query("SELECT ruangan_id, nama_ruangan, kapasitas FROM ruangan ORDER BY nama_ruangan");
$rooms = $stmt->fetchAll();

// Set up pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Set up filtering
$where_clauses = [];
$params = [];

if (isset($_GET['filter_status']) && $_GET['filter_status'] !== 'all') {
    $where_clauses[] = "pr.status = ?";
    $params[] = $_GET['filter_status'];
}

if (isset($_GET['filter_date']) && !empty($_GET['filter_date'])) {
    $where_clauses[] = "pr.tanggal = ?";
    $params[] = $_GET['filter_date'];
}

if (isset($_GET['filter_room']) && !empty($_GET['filter_room'])) {
    $where_clauses[] = "pr.ruangan_id = ?";
    $params[] = $_GET['filter_room'];
}

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_term = '%' . $_GET['search'] . '%';
    $where_clauses[] = "(u.nama_lengkap LIKE ? OR r.nama_ruangan LIKE ?)";
    $params[] = $search_term;
    $params[] = $search_term;
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";

// Count total bookings for pagination
$count_sql = "
    SELECT COUNT(*) as total 
    FROM peminjaman_ruangan pr 
    JOIN users u ON pr.user_id = u.user_id 
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id 
    $where_sql
";
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total_bookings = $stmt->fetch()['total'];
$total_pages = ceil($total_bookings / $limit);

// Get bookings with pagination and filtering
$bookings_sql = "
    SELECT pr.*, u.nama_lengkap, r.nama_ruangan 
    FROM peminjaman_ruangan pr 
    JOIN users u ON pr.user_id = u.user_id 
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id 
    $where_sql
    ORDER BY pr.tanggal DESC, pr.waktu_mulai DESC
    LIMIT $limit OFFSET $offset
";
$stmt = $pdo->prepare($bookings_sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Peminjaman - Sistem Peminjaman Ruangan</title>
    <link rel="stylesheet" href="styles.css">
    <!-- Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    /* Additional styles for this page */
    .booking-actions {
        display: flex;
        gap: 0.5rem;
    }

    .booking-actions button,
    .booking-actions a {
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
        margin: 10% auto;
        padding: 1.5rem;
        border-radius: var(--radius);
        box-shadow: var(--shadow-md);
        width: 90%;
        max-width: 600px;
        position: relative;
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
                    <a href="manage_bookings.php" class="active">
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
                    <a href="manage_users.php">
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
            <h1>Kelola Peminjaman Ruangan</h1>
            <p>Mengelola semua peminjaman ruangan dalam sistem</p>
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
            <button id="add-booking-btn" class="submit-btn">
                <i class="fas fa-plus"></i>
                Tambah Peminjaman Baru
            </button>
        </div>

        <!-- Filter form -->
        <form method="GET" class="filter-form">
            <select name="filter_status">
                <option value="all"
                    <?php echo (!isset($_GET['filter_status']) || $_GET['filter_status'] === 'all') ? 'selected' : ''; ?>>
                    Semua Status</option>
                <option value="pending"
                    <?php echo (isset($_GET['filter_status']) && $_GET['filter_status'] === 'pending') ? 'selected' : ''; ?>>
                    Menunggu</option>
                <option value="approved"
                    <?php echo (isset($_GET['filter_status']) && $_GET['filter_status'] === 'approved') ? 'selected' : ''; ?>>
                    Disetujui</option>
                <option value="rejected"
                    <?php echo (isset($_GET['filter_status']) && $_GET['filter_status'] === 'rejected') ? 'selected' : ''; ?>>
                    Ditolak</option>
            </select>

            <select name="filter_room">
                <option value="">Semua Ruangan</option>
                <?php foreach ($rooms as $room): ?>
                <option value="<?php echo $room['ruangan_id']; ?>"
                    <?php echo (isset($_GET['filter_room']) && $_GET['filter_room'] == $room['ruangan_id']) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($room['nama_ruangan']); ?>
                </option>
                <?php endforeach; ?>
            </select>

            <input type="date" name="filter_date"
                value="<?php echo isset($_GET['filter_date']) ? htmlspecialchars($_GET['filter_date']) : ''; ?>"
                placeholder="Pilih Tanggal">

            <input type="text" name="search"
                value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>"
                placeholder="Cari peminjam atau ruangan...">

            <button type="submit">
                <i class="fas fa-filter"></i>
                Filter
            </button>

            <a href="manage_bookings.php" class="reset-btn"
                style="padding: 0.5rem 1rem; text-decoration: none; display: inline-flex; align-items: center; gap: 0.25rem;">
                <i class="fas fa-undo"></i>
                Reset
            </a>
        </form>

        <!-- Bulk actions -->
        <form method="POST" id="bookings-form">
            <div class="bulk-actions">
                <select name="bulk_action">
                    <option value="">-- Pilih Aksi --</option>
                    <option value="approve">Setujui Terpilih</option>
                    <option value="reject">Tolak Terpilih</option>
                    <option value="delete">Hapus Terpilih</option>
                </select>

                <button type="submit" name="apply_bulk_action">Terapkan</button>

                <div style="margin-left: auto;">
                    <span style="font-size: 0.875rem; color: var(--text-secondary);">
                        Menampilkan <?php echo count($bookings); ?> dari <?php echo $total_bookings; ?> peminjaman
                    </span>
                </div>
            </div>

            <!-- Bookings table -->
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th class="checkbox-cell">
                                    <input type="checkbox" id="select-all">
                                </th>
                                <th>ID</th>
                                <th>Peminjam</th>
                                <th>Ruangan</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Durasi</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($bookings) > 0): ?>
                            <?php foreach ($bookings as $booking): ?>
                            <tr>
                                <td class="checkbox-cell">
                                    <input type="checkbox" name="selected_bookings[]"
                                        value="<?php echo $booking['peminjaman_id']; ?>" class="booking-checkbox">
                                </td>
                                <td>B<?php echo str_pad($booking['peminjaman_id'], 3, '0', STR_PAD_LEFT); ?></td>
                                <td><?php echo htmlspecialchars($booking['nama_lengkap']); ?></td>
                                <td><?php echo htmlspecialchars($booking['nama_ruangan']); ?></td>
                                <td><?php echo formatDate($booking['tanggal']); ?></td>
                                <td><?php echo formatTime($booking['waktu_mulai']) . ' - ' . formatTime($booking['waktu_selesai']); ?>
                                </td>
                                <td><?php echo $booking['durasi_pinjam']; ?> jam</td>
                                <td>
                                    <span class="status-badge <?php echo $booking['status']; ?>">
                                        <?php
                                                switch ($booking['status']) {
                                                    case 'approved':
                                                        echo 'Disetujui';
                                                        break;
                                                    case 'pending':
                                                        echo 'Menunggu';
                                                        break;
                                                    case 'rejected':
                                                        echo 'Ditolak';
                                                        break;
                                                    default:
                                                        echo ucfirst($booking['status']);
                                                }
                                                ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="booking-actions">
                                        <a href="?edit=<?php echo $booking['peminjaman_id']; ?>" class="edit-btn">
                                            <i class="fas fa-edit"></i>
                                            Edit
                                        </a>
                                        <button type="button" class="delete-btn"
                                            onclick="confirmDelete(<?php echo $booking['peminjaman_id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php else: ?>
                            <tr>
                                <td colspan="9" class="text-center">Tidak ada data peminjaman yang sesuai dengan filter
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
                        href="?page=<?php echo $page - 1; ?><?php echo isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : ''; ?><?php echo isset($_GET['filter_room']) ? '&filter_room=' . htmlspecialchars($_GET['filter_room']) : ''; ?><?php echo isset($_GET['filter_date']) ? '&filter_date=' . htmlspecialchars($_GET['filter_date']) : ''; ?><?php echo isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : ''; ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                    <?php endif; ?>
                </li>

                <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);

                    if ($start_page > 1) {
                        echo '<li><a href="?page=1' .
                            (isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : '') .
                            (isset($_GET['filter_room']) ? '&filter_room=' . htmlspecialchars($_GET['filter_room']) : '') .
                            (isset($_GET['filter_date']) ? '&filter_date=' . htmlspecialchars($_GET['filter_date']) : '') .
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
                                (isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : '') .
                                (isset($_GET['filter_room']) ? '&filter_room=' . htmlspecialchars($_GET['filter_room']) : '') .
                                (isset($_GET['filter_date']) ? '&filter_date=' . htmlspecialchars($_GET['filter_date']) : '') .
                                (isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : '') .
                                '">' . $i . '</a></li>';
                        }
                    }

                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<li class="disabled"><span>...</span></li>';
                        }
                        echo '<li><a href="?page=' . $total_pages .
                            (isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : '') .
                            (isset($_GET['filter_room']) ? '&filter_room=' . htmlspecialchars($_GET['filter_room']) : '') .
                            (isset($_GET['filter_date']) ? '&filter_date=' . htmlspecialchars($_GET['filter_date']) : '') .
                            (isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : '') .
                            '">' . $total_pages . '</a></li>';
                    }
                    ?>

                <li class="<?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <?php if ($page >= $total_pages): ?>
                    <span><i class="fas fa-chevron-right"></i></span>
                    <?php else: ?>
                    <a
                        href="?page=<?php echo $page + 1; ?><?php echo isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : ''; ?><?php echo isset($_GET['filter_room']) ? '&filter_room=' . htmlspecialchars($_GET['filter_room']) : ''; ?><?php echo isset($_GET['filter_date']) ? '&filter_date=' . htmlspecialchars($_GET['filter_date']) : ''; ?><?php echo isset($_GET['search']) ? '&search=' . htmlspecialchars($_GET['search']) : ''; ?>">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                    <?php endif; ?>
                </li>
            </ul>
        </div>
        <?php endif; ?>

        <!-- Add/Edit Booking Modal -->
        <div id="booking-modal" class="modal">
            <div class="modal-content">
                <span class="close-modal">&times;</span>
                <h2 class="modal-title"><?php echo $edit_booking ? 'Edit Peminjaman' : 'Tambah Peminjaman Baru'; ?></h2>

                <form method="POST" action="">
                    <?php if ($edit_booking): ?>
                    <input type="hidden" name="booking_id" value="<?php echo $edit_booking['peminjaman_id']; ?>">
                    <?php endif; ?>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="user_id">Peminjam</label>
                            <select id="user_id" name="user_id" required>
                                <option value="">-- Pilih Peminjam --</option>
                                <?php foreach ($users as $user): ?>
                                <option value="<?php echo $user['user_id']; ?>"
                                    <?php echo ($edit_booking && $edit_booking['user_id'] == $user['user_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['nama_lengkap']); ?>
                                    (<?php echo htmlspecialchars($user['username']); ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="ruangan_id">Ruangan</label>
                            <select id="ruangan_id" name="ruangan_id" required>
                                <option value="">-- Pilih Ruangan --</option>
                                <?php foreach ($rooms as $room): ?>
                                <option value="<?php echo $room['ruangan_id']; ?>"
                                    <?php echo ($edit_booking && $edit_booking['ruangan_id'] == $room['ruangan_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($room['nama_ruangan']); ?> (Kapasitas:
                                    <?php echo $room['kapasitas']; ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="tanggal">Tanggal Peminjaman</label>
                            <input type="date" id="tanggal" name="tanggal"
                                value="<?php echo $edit_booking ? $edit_booking['tanggal'] : ''; ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="status">Status</label>
                            <select id="status" name="status" required>
                                <option value="pending"
                                    <?php echo ($edit_booking && $edit_booking['status'] == 'pending') ? 'selected' : ''; ?>>
                                    Menunggu</option>
                                <option value="approved"
                                    <?php echo ($edit_booking && $edit_booking['status'] == 'approved') ? 'selected' : ''; ?>>
                                    Disetujui</option>
                                <option value="rejected"
                                    <?php echo ($edit_booking && $edit_booking['status'] == 'rejected') ? 'selected' : ''; ?>>
                                    Ditolak</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="waktu_mulai">Waktu Mulai</label>
                            <input type="time" id="waktu_mulai" name="waktu_mulai"
                                value="<?php echo $edit_booking ? substr($edit_booking['waktu_mulai'], 0, 5) : ''; ?>"
                                required>
                        </div>

                        <div class="form-group">
                            <label for="durasi_pinjam">Durasi (jam)</label>
                            <select id="durasi_pinjam" name="durasi_pinjam" required>
                                <?php for ($i = 1; $i <= 8; $i++): ?>
                                <option value="<?php echo $i; ?>"
                                    <?php echo ($edit_booking && $edit_booking['durasi_pinjam'] == $i) ? 'selected' : ''; ?>>
                                    <?php echo $i; ?> jam
                                </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group" style="margin-top: 1.5rem;">
                        <?php if ($edit_booking): ?>
                        <button type="submit" name="update_booking" class="submit-btn">
                            <i class="fas fa-save"></i>
                            Simpan Perubahan
                        </button>
                        <?php else: ?>
                        <button type="submit" name="add_booking" class="submit-btn">
                            <i class="fas fa-plus"></i>
                            Tambah Peminjaman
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
    const modal = document.getElementById('booking-modal');
    const addBookingBtn = document.getElementById('add-booking-btn');
    const closeModal = document.querySelector('.close-modal');

    // Open modal when add button is clicked
    addBookingBtn.addEventListener('click', function() {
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
    <?php if ($edit_booking): ?>
    document.addEventListener('DOMContentLoaded', function() {
        modal.style.display = 'block';
    });
    <?php endif; ?>

    // Select all checkboxes
    document.getElementById('select-all').addEventListener('change', function() {
        const checkboxes = document.querySelectorAll('.booking-checkbox');
        checkboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
    });

    // Confirm delete
    function confirmDelete(id) {
        if (confirm('Apakah Anda yakin ingin menghapus peminjaman ini?')) {
            window.location.href = 'manage_bookings.php?delete=' + id;
        }
    }

    // Confirm bulk action
    document.getElementById('bookings-form').addEventListener('submit', function(e) {
        const action = document.querySelector('select[name="bulk_action"]').value;
        const checkboxes = document.querySelectorAll('.booking-checkbox:checked');

        if (action === '') {
            e.preventDefault();
            alert('Silakan pilih aksi yang akan dilakukan.');
            return;
        }

        if (checkboxes.length === 0) {
            e.preventDefault();
            alert('Silakan pilih setidaknya satu peminjaman.');
            return;
        }

        if (action === 'delete' && !confirm('Apakah Anda yakin ingin menghapus ' + checkboxes.length +
                ' peminjaman terpilih?')) {
            e.preventDefault();
            return;
        }

        if ((action === 'approve' || action === 'reject') && !confirm(
                'Apakah Anda yakin ingin mengubah status ' + checkboxes.length + ' peminjaman terpilih?')) {
            e.preventDefault();
            return;
        }
    });

    window.addEventListener('DOMContentLoaded', function() {
        document.getElementById('main-content').classList.add('page-fade-in');
    });
    </script>
</body>

</html>