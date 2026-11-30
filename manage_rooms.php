<?php
require_once 'config.php';
requireAdmin(); // Hanya admin yang bisa mengakses halaman ini

// Get current user info
$current_user = getUserInfo($_SESSION['user_id']);

// Initialize variables
$success_message = '';
$error_message = '';
$edit_room = null;

// Handle file upload
function uploadRoomPhoto($file)
{
    $upload_dir = 'uploads/rooms/';

    // Create directory if it doesn't exist
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
    $max_size = 5 * 1024 * 1024; // 5MB

    if (!in_array($file['type'], $allowed_types)) {
        return ['success' => false, 'message' => 'Tipe file tidak diizinkan. Gunakan JPG, PNG, atau GIF.'];
    }

    if ($file['size'] > $max_size) {
        return ['success' => false, 'message' => 'Ukuran file terlalu besar. Maksimal 5MB.'];
    }

    $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $new_filename = 'room_' . time() . '_' . rand(1000, 9999) . '.' . $file_extension;
    $upload_path = $upload_dir . $new_filename;

    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
        return ['success' => true, 'filename' => $new_filename];
    } else {
        return ['success' => false, 'message' => 'Gagal mengupload file.'];
    }
}

// Handle delete room
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $room_id = $_GET['delete'];

    // Check if room is being used in any bookings
    $stmt = $pdo->prepare("SELECT COUNT(*) as booking_count FROM peminjaman_ruangan WHERE ruangan_id = ?");
    $stmt->execute([$room_id]);
    $booking_count = $stmt->fetch()['booking_count'];

    if ($booking_count > 0) {
        $error_message = "Tidak dapat menghapus ruangan karena masih ada peminjaman yang menggunakan ruangan ini.";
    } else {
        // Get room info to delete photo
        $stmt = $pdo->prepare("SELECT foto FROM ruangan WHERE ruangan_id = ?");
        $stmt->execute([$room_id]);
        $room = $stmt->fetch();

        if ($room) {
            // Delete room
            $stmt = $pdo->prepare("DELETE FROM ruangan WHERE ruangan_id = ?");
            $result = $stmt->execute([$room_id]);

            if ($result) {
                // Delete photo file if exists and not default
                if ($room['foto'] && $room['foto'] !== 'default-room.jpg' && file_exists('uploads/rooms/' . $room['foto'])) {
                    unlink('uploads/rooms/' . $room['foto']);
                }
                $success_message = "Ruangan berhasil dihapus!";
            } else {
                $error_message = "Gagal menghapus ruangan. Silakan coba lagi.";
            }
        } else {
            $error_message = "Ruangan tidak ditemukan.";
        }
    }
}

// Handle edit room - fetch data for form
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $room_id = $_GET['edit'];

    $stmt = $pdo->prepare("SELECT * FROM ruangan WHERE ruangan_id = ?");
    $stmt->execute([$room_id]);
    $edit_room = $stmt->fetch();

    if (!$edit_room) {
        $error_message = "Ruangan tidak ditemukan.";
    }
}

// Handle form submission for add/edit room
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_room']) || isset($_POST['update_room'])) {
        $nama_ruangan = trim($_POST['nama_ruangan'] ?? '');
        $lokasi = trim($_POST['lokasi'] ?? '');
        $kapasitas = $_POST['kapasitas'] ?? '';
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        // Validate inputs
        if (empty($nama_ruangan) || empty($lokasi) || empty($kapasitas) || empty($deskripsi)) {
            $error_message = "Semua field harus diisi!";
        } elseif (!is_numeric($kapasitas) || $kapasitas <= 0) {
            $error_message = "Kapasitas harus berupa angka positif!";
        } else {
            $photo_filename = null;

            // Handle photo upload
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $upload_result = uploadRoomPhoto($_FILES['foto']);
                if ($upload_result['success']) {
                    $photo_filename = $upload_result['filename'];
                } else {
                    $error_message = $upload_result['message'];
                }
            }

            if (!$error_message) {
                if (isset($_POST['add_room'])) {
                    // Check if room name already exists
                    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM ruangan WHERE nama_ruangan = ?");
                    $stmt->execute([$nama_ruangan]);
                    $name_exists = $stmt->fetch()['count'] > 0;

                    if ($name_exists) {
                        $error_message = "Nama ruangan sudah digunakan. Silakan gunakan nama lain.";
                    } else {
                        // Insert new room
                        $stmt = $pdo->prepare("
                            INSERT INTO ruangan (nama_ruangan, lokasi, kapasitas, deskripsi, foto) 
                            VALUES (?, ?, ?, ?, ?)
                        ");

                        $result = $stmt->execute([
                            $nama_ruangan,
                            $lokasi,
                            $kapasitas,
                            $deskripsi,
                            $photo_filename ?: 'default-room.jpg'
                        ]);

                        if ($result) {
                            $success_message = "Ruangan baru berhasil ditambahkan!";
                            // Reset form
                            $_POST = [];
                        } else {
                            $error_message = "Gagal menambahkan ruangan. Silakan coba lagi.";
                        }
                    }
                } else {
                    // Update existing room
                    $room_id = $_POST['room_id'];

                    // Check if room name already exists (excluding current room)
                    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM ruangan WHERE nama_ruangan = ? AND ruangan_id != ?");
                    $stmt->execute([$nama_ruangan, $room_id]);
                    $name_exists = $stmt->fetch()['count'] > 0;

                    if ($name_exists) {
                        $error_message = "Nama ruangan sudah digunakan. Silakan gunakan nama lain.";
                    } else {
                        // Get current photo to delete old one if new photo uploaded
                        $stmt = $pdo->prepare("SELECT foto FROM ruangan WHERE ruangan_id = ?");
                        $stmt->execute([$room_id]);
                        $current_room = $stmt->fetch();

                        // Prepare update query
                        if ($photo_filename) {
                            $stmt = $pdo->prepare("
                                UPDATE ruangan 
                                SET nama_ruangan = ?, lokasi = ?, kapasitas = ?, deskripsi = ?, foto = ? 
                                WHERE ruangan_id = ?
                            ");
                            $result = $stmt->execute([
                                $nama_ruangan,
                                $lokasi,
                                $kapasitas,
                                $deskripsi,
                                $photo_filename,
                                $room_id
                            ]);

                            // Delete old photo if update successful and not default
                            if ($result && $current_room['foto'] && $current_room['foto'] !== 'default-room.jpg' && file_exists('uploads/rooms/' . $current_room['foto'])) {
                                unlink('uploads/rooms/' . $current_room['foto']);
                            }
                        } else {
                            $stmt = $pdo->prepare("
                                UPDATE ruangan 
                                SET nama_ruangan = ?, lokasi = ?, kapasitas = ?, deskripsi = ? 
                                WHERE ruangan_id = ?
                            ");
                            $result = $stmt->execute([
                                $nama_ruangan,
                                $lokasi,
                                $kapasitas,
                                $deskripsi,
                                $room_id
                            ]);
                        }

                        if ($result) {
                            $success_message = "Ruangan berhasil diperbarui!";
                            // Reset edit mode
                            $edit_room = null;
                        } else {
                            $error_message = "Gagal memperbarui ruangan. Silakan coba lagi.";
                        }
                    }
                }
            }
        }
    }
}

// Get all rooms with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 12; // 12 cards per page (3x4 grid)
$offset = ($page - 1) * $limit;

// Set up search
$search_term = '';
$where_clause = '';
$params = [];

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_term = $_GET['search'];
    $where_clause = "WHERE nama_ruangan LIKE ? OR lokasi LIKE ? OR deskripsi LIKE ?";
    $search_param = '%' . $search_term . '%';
    $params = [$search_param, $search_param, $search_param];
}

// Count total rooms for pagination
$count_sql = "SELECT COUNT(*) as total FROM ruangan $where_clause";
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total_rooms = $stmt->fetch()['total'];
$total_pages = ceil($total_rooms / $limit);

// Get rooms with pagination
$rooms_sql = "
    SELECT * FROM ruangan 
    $where_clause
    ORDER BY nama_ruangan ASC
    LIMIT $limit OFFSET $offset
";
$stmt = $pdo->prepare($rooms_sql);
$stmt->execute($params);
$rooms = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Ruangan - Sistem Peminjaman Ruangan</title>
    <link rel="stylesheet" href="styles.css">
    <!-- Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    /* Additional styles for room management */
    .rooms-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 1.5rem;
        margin-bottom: 2rem;
    }

    .room-card {
        background-color: var(--card-bg);
        border-radius: var(--radius);
        border: 1px solid var(--border-color);
        box-shadow: var(--shadow-sm);
        overflow: hidden;
        transition: transform 0.2s, box-shadow 0.2s;
    }

    .room-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-md);
    }

    .room-image {
        width: 100%;
        height: 200px;
        object-fit: cover;
        background-color: #f3f4f6;
    }

    .room-image-placeholder {
        width: 100%;
        height: 200px;
        background-color: #f3f4f6;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--text-secondary);
        font-size: 3rem;
    }

    .room-content {
        padding: 1.5rem;
    }

    .room-title {
        font-size: 1.125rem;
        font-weight: 600;
        margin-bottom: 0.5rem;
        color: var(--text-primary);
    }

    .room-location {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        color: var(--text-secondary);
        font-size: 0.875rem;
        margin-bottom: 0.5rem;
    }

    .room-capacity {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        color: var(--text-secondary);
        font-size: 0.875rem;
        margin-bottom: 1rem;
    }

    .room-description {
        color: var(--text-secondary);
        font-size: 0.875rem;
        line-height: 1.5;
        margin-bottom: 1.5rem;
        display: -webkit-box;
        -webkit-line-clamp: 3;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .room-actions {
        display: flex;
        gap: 0.5rem;
    }

    .room-actions button,
    .room-actions a {
        flex: 1;
        padding: 0.5rem 1rem;
        border-radius: var(--radius);
        border: none;
        cursor: pointer;
        font-size: 0.875rem;
        text-decoration: none;
        text-align: center;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.25rem;
        transition: background-color 0.2s;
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

    .search-bar {
        display: flex;
        gap: 1rem;
        margin-bottom: 2rem;
        align-items: center;
    }

    .search-input {
        flex: 1;
        max-width: 400px;
        position: relative;
    }

    .search-input input {
        width: 100%;
        padding: 0.75rem 1rem 0.75rem 2.5rem;
        border: 1px solid var(--border-color);
        border-radius: var(--radius);
        font-size: 0.875rem;
        outline: none;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .search-input input:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
    }

    .search-input i {
        position: absolute;
        left: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-secondary);
    }

    .add-room-btn {
        background-color: var(--primary-color);
        color: white;
        border: none;
        padding: 0.75rem 1.5rem;
        border-radius: var(--radius);
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        transition: background-color 0.2s;
        white-space: nowrap;
    }

    .add-room-btn:hover {
        background-color: var(--primary-hover);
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
    .form-group textarea,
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
    .form-group textarea:focus,
    .form-group select:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
    }

    .form-group textarea {
        resize: vertical;
        min-height: 100px;
    }

    .file-input-wrapper {
        position: relative;
        display: inline-block;
        width: 100%;
    }

    .file-input {
        position: absolute;
        opacity: 0;
        width: 100%;
        height: 100%;
        cursor: pointer;
    }

    .file-input-label {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.75rem 1rem;
        border: 2px dashed var(--border-color);
        border-radius: var(--radius);
        background-color: #f9fafb;
        cursor: pointer;
        transition: border-color 0.2s, background-color 0.2s;
    }

    .file-input-label:hover {
        border-color: var(--primary-color);
        background-color: #f0f9ff;
    }

    .file-input-label i {
        color: var(--text-secondary);
    }

    .file-input-label span {
        color: var(--text-secondary);
        font-size: 0.875rem;
    }

    .current-photo {
        margin-top: 0.5rem;
        text-align: center;
    }

    .current-photo img {
        max-width: 200px;
        max-height: 150px;
        border-radius: var(--radius);
        border: 1px solid var(--border-color);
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

    .pagination-container {
        display: flex;
        justify-content: center;
        margin-top: 2rem;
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

    @media (max-width: 768px) {
        .search-bar {
            flex-direction: column;
            align-items: stretch;
        }

        .search-input {
            max-width: none;
        }

        .rooms-grid {
            grid-template-columns: 1fr;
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
                    <a href="manage_rooms.php" class="active">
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
            <h1>Kelola Ruangan</h1>
            <p>Mengelola data ruangan dan fasilitas yang tersedia</p>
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

        <!-- Search and Add Room -->
        <div class="search-bar">
            <div class="search-input">
                <i class="fas fa-search"></i>
                <form method="GET" style="width: 100%;">
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search_term); ?>"
                        placeholder="Cari ruangan berdasarkan nama, lokasi, atau deskripsi...">
                </form>
            </div>
            <button id="add-room-btn" class="add-room-btn">
                <i class="fas fa-plus"></i>
                Tambah Ruangan
            </button>
        </div>

        <!-- Rooms Grid -->
        <?php if (count($rooms) > 0): ?>
        <div class="rooms-grid">
            <?php foreach ($rooms as $room): ?>
            <div class="room-card">
                <?php if ($room['foto'] && file_exists('uploads/rooms/' . $room['foto'])): ?>
                <img src="uploads/rooms/<?php echo htmlspecialchars($room['foto']); ?>"
                    alt="<?php echo htmlspecialchars($room['nama_ruangan']); ?>" class="room-image">
                <?php else: ?>
                <div class="room-image-placeholder">
                    <i class="fas fa-image"></i>
                </div>
                <?php endif; ?>

                <div class="room-content">
                    <h3 class="room-title"><?php echo htmlspecialchars($room['nama_ruangan']); ?></h3>

                    <div class="room-location">
                        <i class="fas fa-map-marker-alt"></i>
                        <span><?php echo htmlspecialchars($room['lokasi']); ?></span>
                    </div>

                    <div class="room-capacity">
                        <i class="fas fa-users"></i>
                        <span>Kapasitas: <?php echo $room['kapasitas']; ?> orang</span>
                    </div>

                    <p class="room-description">
                        <?php echo htmlspecialchars($room['deskripsi'] ?: 'Tidak ada deskripsi.'); ?>
                    </p>

                    <div class="room-actions">
                        <a href="?edit=<?php echo $room['ruangan_id']; ?>" class="edit-btn">
                            <i class="fas fa-edit"></i>
                            Edit
                        </a>
                        <button type="button" class="delete-btn"
                            onclick="confirmDelete(<?php echo $room['ruangan_id']; ?>, '<?php echo htmlspecialchars($room['nama_ruangan']); ?>')">
                            <i class="fas fa-trash"></i>
                            Hapus
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-building"></i>
            <h3>Tidak ada ruangan ditemukan</h3>
            <p>
                <?php if ($search_term): ?>
                Tidak ada ruangan yang sesuai dengan pencarian "<?php echo htmlspecialchars($search_term); ?>".
                <?php else: ?>
                Belum ada ruangan yang ditambahkan. Klik tombol "Tambah Ruangan" untuk menambah ruangan baru.
                <?php endif; ?>
            </p>
        </div>
        <?php endif; ?>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination-container">
            <ul class="pagination">
                <li class="<?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <?php if ($page <= 1): ?>
                    <span><i class="fas fa-chevron-left"></i></span>
                    <?php else: ?>
                    <a
                        href="?page=<?php echo $page - 1; ?><?php echo $search_term ? '&search=' . urlencode($search_term) : ''; ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                    <?php endif; ?>
                </li>

                <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);

                    if ($start_page > 1) {
                        echo '<li><a href="?page=1' . ($search_term ? '&search=' . urlencode($search_term) : '') . '">1</a></li>';
                        if ($start_page > 2) {
                            echo '<li class="disabled"><span>...</span></li>';
                        }
                    }

                    for ($i = $start_page; $i <= $end_page; $i++) {
                        if ($i == $page) {
                            echo '<li class="active"><span>' . $i . '</span></li>';
                        } else {
                            echo '<li><a href="?page=' . $i . ($search_term ? '&search=' . urlencode($search_term) : '') . '">' . $i . '</a></li>';
                        }
                    }

                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<li class="disabled"><span>...</span></li>';
                        }
                        echo '<li><a href="?page=' . $total_pages . ($search_term ? '&search=' . urlencode($search_term) : '') . '">' . $total_pages . '</a></li>';
                    }
                    ?>

                <li class="<?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <?php if ($page >= $total_pages): ?>
                    <span><i class="fas fa-chevron-right"></i></span>
                    <?php else: ?>
                    <a
                        href="?page=<?php echo $page + 1; ?><?php echo $search_term ? '&search=' . urlencode($search_term) : ''; ?>">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                    <?php endif; ?>
                </li>
            </ul>
        </div>
        <?php endif; ?>

        <!-- Add/Edit Room Modal -->
        <div id="room-modal" class="modal">
            <div class="modal-content">
                <span class="close-modal">&times;</span>
                <h2 class="modal-title"><?php echo $edit_room ? 'Edit Ruangan' : 'Tambah Ruangan Baru'; ?></h2>

                <form method="POST" action="" enctype="multipart/form-data">
                    <?php if ($edit_room): ?>
                    <input type="hidden" name="room_id" value="<?php echo $edit_room['ruangan_id']; ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="nama_ruangan">Nama Ruangan</label>
                        <input type="text" id="nama_ruangan" name="nama_ruangan"
                            value="<?php echo $edit_room ? htmlspecialchars($edit_room['nama_ruangan']) : ''; ?>"
                            required>
                    </div>

                    <div class="form-group">
                        <label for="lokasi">Lokasi</label>
                        <input type="text" id="lokasi" name="lokasi"
                            value="<?php echo $edit_room ? htmlspecialchars($edit_room['lokasi']) : ''; ?>"
                            placeholder="Contoh: Lantai 2, Gedung A" required>
                    </div>

                    <div class="form-group">
                        <label for="kapasitas">Kapasitas (orang)</label>
                        <input type="number" id="kapasitas" name="kapasitas"
                            value="<?php echo $edit_room ? $edit_room['kapasitas'] : ''; ?>" min="1" max="1000"
                            required>
                    </div>

                    <div class="form-group">
                        <label for="deskripsi">Deskripsi</label>
                        <textarea id="deskripsi" name="deskripsi"
                            placeholder="Deskripsikan fasilitas dan keunggulan ruangan..."
                            required><?php echo $edit_room ? htmlspecialchars($edit_room['deskripsi']) : ''; ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="foto">Foto Ruangan</label>
                        <div class="file-input-wrapper">
                            <input type="file" id="foto" name="foto" class="file-input" accept="image/*">
                            <label for="foto" class="file-input-label">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <span>Pilih foto ruangan (JPG, PNG, GIF - Max 5MB)</span>
                            </label>
                        </div>

                        <?php if ($edit_room && $edit_room['foto'] && file_exists('uploads/rooms/' . $edit_room['foto'])): ?>
                        <div class="current-photo">
                            <p style="font-size: 0.875rem; color: var(--text-secondary); margin-bottom: 0.5rem;">Foto
                                saat ini:</p>
                            <img src="uploads/rooms/<?php echo htmlspecialchars($edit_room['foto']); ?>"
                                alt="Current photo">
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <?php if ($edit_room): ?>
                        <button type="submit" name="update_room" class="submit-btn">
                            <i class="fas fa-save"></i>
                            Simpan Perubahan
                        </button>
                        <?php else: ?>
                        <button type="submit" name="add_room" class="submit-btn">
                            <i class="fas fa-plus"></i>
                            Tambah Ruangan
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
    const modal = document.getElementById('room-modal');
    const addRoomBtn = document.getElementById('add-room-btn');
    const closeModal = document.querySelector('.close-modal');

    // Open modal when add button is clicked
    addRoomBtn.addEventListener('click', function() {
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
    <?php if ($edit_room): ?>
    document.addEventListener('DOMContentLoaded', function() {
        modal.style.display = 'block';
    });
    <?php endif; ?>

    // File input preview
    document.getElementById('foto').addEventListener('change', function(e) {
        const file = e.target.files[0];
        const label = document.querySelector('.file-input-label span');

        if (file) {
            label.textContent = file.name;
        } else {
            label.textContent = 'Pilih foto ruangan (JPG, PNG, GIF - Max 5MB)';
        }
    });

    // Confirm delete
    function confirmDelete(id, name) {
        if (confirm('Apakah Anda yakin ingin menghapus ruangan "' + name +
                '"?\n\nPerhatian: Ruangan yang masih memiliki peminjaman tidak dapat dihapus.')) {
            window.location.href = 'manage_rooms.php?delete=' + id;
        }
    }

    // Auto submit search form on input
    document.querySelector('input[name="search"]').addEventListener('input', function() {
        clearTimeout(this.searchTimeout);
        this.searchTimeout = setTimeout(() => {
            this.form.submit();
        }, 500);
    });

    window.addEventListener('DOMContentLoaded', function() {
        document.getElementById('main-content').classList.add('page-fade-in');
    });
    </script>
</body>

</html>