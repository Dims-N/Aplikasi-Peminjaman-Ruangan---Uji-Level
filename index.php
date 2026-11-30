<?php
require_once 'config.php';
requireAdmin(); // Hanya admin yang bisa mengakses dashboard ini

// Get summary statistics
$stmt = $pdo->query("SELECT COUNT(*) as total_peminjaman FROM peminjaman_ruangan");
$total_peminjaman = $stmt->fetch()['total_peminjaman'];

$stmt = $pdo->query("SELECT COUNT(*) as peminjaman_aktif FROM peminjaman_ruangan WHERE status = 'approved' AND tanggal >= CURDATE()");
$peminjaman_aktif = $stmt->fetch()['peminjaman_aktif'];

$stmt = $pdo->query("SELECT COUNT(*) as peminjaman_ditolak FROM peminjaman_ruangan WHERE status = 'rejected'");
$peminjaman_ditolak = $stmt->fetch()['peminjaman_ditolak'];

$stmt = $pdo->query("SELECT COUNT(*) as total_ruangan FROM ruangan");
$total_ruangan = $stmt->fetch()['total_ruangan'];

// Get recent bookings with user and room info
$stmt = $pdo->query("
    SELECT pr.*, u.nama_lengkap, r.nama_ruangan 
    FROM peminjaman_ruangan pr 
    JOIN users u ON pr.user_id = u.user_id 
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id 
    ORDER BY pr.peminjaman_id DESC 
    LIMIT 10
");
$recent_bookings = $stmt->fetchAll();

// Get pending bookings for status section
$stmt = $pdo->query("
    SELECT pr.*, u.nama_lengkap, r.nama_ruangan 
    FROM peminjaman_ruangan pr 
    JOIN users u ON pr.user_id = u.user_id 
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id 
    WHERE pr.status IN ('pending', 'approved', 'rejected')
    ORDER BY pr.peminjaman_id DESC 
    LIMIT 10
");
$status_bookings = $stmt->fetchAll();

// Handle AJAX requests for status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    if ($_POST['action'] === 'update_status') {
        $peminjaman_id = $_POST['peminjaman_id'];
        $new_status = $_POST['status'];

        $stmt = $pdo->prepare("UPDATE peminjaman_ruangan SET status = ? WHERE peminjaman_id = ?");
        $result = $stmt->execute([$new_status, $peminjaman_id]);

        echo json_encode(['success' => $result]);
        exit();
    }
}

$current_user = getUserInfo($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Sistem Peminjaman Ruangan</title>
    <link rel="stylesheet" href="styles.css">
    <!-- Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    .table-container {
        overflow-x: auto;
    }

    table {
        width: 100%;
        min-width: 600px;
    }

    @media (max-width: 900px) {
        table {
            min-width: 400px;
            font-size: 0.95em;
        }

        .main-content,
        .dashboard-header,
        .summary-cards,
        .card,
        .form,
        .user-grid {
            padding: 1rem !important;
            margin: 0 !important;
        }

        .sidebar {
            width: 80vw;
            left: -80vw;
            transition: left 0.3s;
            position: fixed;
            z-index: 1000;
        }

        .sidebar.active {
            left: 0;
        }

        .mobile-menu-button {
            display: block;
            position: fixed;
            top: 1rem;
            left: 1rem;
            z-index: 1100;
        }

        .dashboard-header h1 {
            margin-left: 3rem;
        }
    }

    @media (max-width: 600px) {
        .sidebar {
            width: 100vw;
            left: -100vw;
        }

        .sidebar.active {
            left: 0;
        }

        .dashboard-header h1 {
            font-size: 1.2rem;
            margin-left: 2.5rem;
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
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        font-size: 1.3rem;
    }

    .mobile-menu-button:active,
    .mobile-menu-button:focus {
        background: #2563eb;
        color: #fff;
    }

    #mobile-overlay {
        display: none;
        position: fixed;
        z-index: 1099;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.3);
    }

    #mobile-overlay.active {
        display: block;
    }

    @media (min-width: 900px) {

        .mobile-menu-button,
        #mobile-overlay {
            display: none !important;
        }
    }

    .logo {
        background: #2563eb;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 0;
        /* Biar kotak */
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
                    <a href="index.php" class="active">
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
                <li>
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
            <h1>Dashboard Admin</h1>
            <p>Selamat datang di Sistem Peminjaman Ruangan</p>
        </div>

        <!-- Summary Cards -->
        <div class="summary-cards">
            <div class="card animate-fade-in">
                <div class="card-content">
                    <div>
                        <p class="card-title">Total Peminjaman</p>
                        <h3 class="card-value"><?php echo $total_peminjaman; ?></h3>
                        <p class="card-change positive">Semua peminjaman</p>
                    </div>
                    <div class="card-icon blue">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                </div>
            </div>

            <div class="card animate-fade-in">
                <div class="card-content">
                    <div>
                        <p class="card-title">Peminjaman Aktif</p>
                        <h3 class="card-value"><?php echo $peminjaman_aktif; ?></h3>
                        <p class="card-change positive">Disetujui & akan datang</p>
                    </div>
                    <div class="card-icon green">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
            </div>

            <div class="card animate-fade-in">
                <div class="card-content">
                    <div>
                        <p class="card-title">Peminjaman Ditolak</p>
                        <h3 class="card-value"><?php echo $peminjaman_ditolak; ?></h3>
                        <p class="card-change negative">Total ditolak</p>
                    </div>
                    <div class="card-icon red">
                        <i class="fas fa-calendar-times"></i>
                    </div>
                </div>
            </div>

            <div class="card animate-fade-in">
                <div class="card-content">
                    <div>
                        <p class="card-title">Total Ruangan</p>
                        <h3 class="card-value"><?php echo $total_ruangan; ?></h3>
                        <p class="card-change neutral">Ruangan tersedia</p>
                    </div>
                    <div class="card-icon purple">
                        <i class="fas fa-building"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Grid -->
        <div class="main-grid">
            <!-- Recent Bookings -->
            <div class="recent-bookings animate-fade-in">
                <div class="section-header">
                    <div class="section-title">
                        <i class="fas fa-calendar"></i>
                        <h2>Peminjaman Terbaru</h2>
                    </div>
                    <div class="search-container">
                        <i class="fas fa-search"></i>
                        <input type="text" id="booking-search" placeholder="Cari peminjaman...">
                    </div>
                </div>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Peminjam</th>
                                <th>Ruangan</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Durasi</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="bookings-table-body">
                            <?php foreach ($recent_bookings as $booking): ?>
                            <tr>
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
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="table-footer">
                    <p>Menampilkan <?php echo count($recent_bookings); ?> dari <?php echo $total_peminjaman; ?>
                        peminjaman</p>
                    <div class="pagination">
                        <button><i class="fas fa-chevron-left"></i></button>
                        <button><i class="fas fa-chevron-right"></i></button>
                    </div>
                </div>
            </div>

            <!-- Booking Status -->
            <div class="booking-status animate-fade-in">
                <div class="section-header">
                    <div class="section-title">
                        <i class="fas fa-exclamation-circle"></i>
                        <h2>Kelola Status</h2>
                    </div>
                </div>

                <div class="status-filters">
                    <button class="filter-btn active" data-filter="all">Semua</button>
                    <button class="filter-btn" data-filter="pending">Menunggu</button>
                    <button class="filter-btn" data-filter="approved">Disetujui</button>
                    <button class="filter-btn" data-filter="rejected">Ditolak</button>
                </div>

                <div class="status-items">
                    <?php foreach ($status_bookings as $booking): ?>
                    <div class="status-item" data-status="<?php echo $booking['status']; ?>"
                        data-id="<?php echo $booking['peminjaman_id']; ?>">
                        <div class="status-item-header">
                            <div>
                                <h3><?php echo htmlspecialchars($booking['nama_ruangan']); ?></h3>
                                <p><strong><?php echo htmlspecialchars($booking['nama_lengkap']); ?></strong></p>
                                <p><?php echo formatDate($booking['tanggal']); ?></p>
                                <p><?php echo formatTime($booking['waktu_mulai']) . ' - ' . formatTime($booking['waktu_selesai']); ?>
                                </p>
                            </div>
                            <div class="status-indicator <?php echo $booking['status']; ?>">
                                <?php if ($booking['status'] === 'pending'): ?>
                                <i class="fas fa-clock"></i>
                                <span>Menunggu</span>
                                <?php elseif ($booking['status'] === 'approved'): ?>
                                <i class="fas fa-check-circle"></i>
                                <span>Disetujui</span>
                                <?php else: ?>
                                <i class="fas fa-times-circle"></i>
                                <span>Ditolak</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($booking['status'] === 'pending'): ?>
                        <div class="status-actions">
                            <button class="action-btn approve"
                                onclick="updateStatus(<?php echo $booking['peminjaman_id']; ?>, 'approved')">Setujui</button>
                            <button class="action-btn reject"
                                onclick="updateStatus(<?php echo $booking['peminjaman_id']; ?>, 'rejected')">Tolak</button>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </main>

    <script src="script.js"></script>
    <script>
    // Function to update booking status
    function updateStatus(peminjaman_id, status) {
        if (confirm('Apakah Anda yakin ingin mengubah status peminjaman ini?')) {
            fetch('index.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=update_status&peminjaman_id=${peminjaman_id}&status=${status}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload(); // Reload page to show updated status
                    } else {
                        alert('Gagal mengubah status peminjaman');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Terjadi kesalahan saat mengubah status');
                });
        }
    }

    // Burger menu toggle
    const sidebar = document.getElementById('sidebar');
    const burger = document.getElementById('mobile-menu-button');
    const overlay = document.getElementById('mobile-overlay');
    burger.addEventListener('click', function() {
        sidebar.classList.toggle('active');
        overlay.classList.toggle('active');
    });
    overlay.addEventListener('click', function() {
        sidebar.classList.remove('active');
        overlay.classList.remove('active');
    });

    window.addEventListener('DOMContentLoaded', function() {
        document.getElementById('main-content').classList.add('page-fade-in');
    });
    </script>
</body>

</html>