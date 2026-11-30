<?php
require_once 'config.php';
requireLogin(); // Memastikan user sudah login

// Redirect admin ke halaman admin
if (isAdmin()) {
    header('Location: index.php');
    exit();
}

// Get user info
$current_user = getUserInfo($_SESSION['user_id']);
$user_id = $_SESSION['user_id'];

// Get user's bookings
$stmt = $pdo->prepare("
    SELECT pr.*, r.nama_ruangan 
    FROM peminjaman_ruangan pr 
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id 
    WHERE pr.user_id = ? 
    ORDER BY pr.tanggal DESC, pr.waktu_mulai DESC
");
$stmt->execute([$user_id]);
$user_bookings = $stmt->fetchAll();

// Count bookings by status
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM peminjaman_ruangan WHERE user_id = ?");
$stmt->execute([$user_id]);
$total_bookings = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM peminjaman_ruangan WHERE user_id = ? AND status = 'approved'");
$stmt->execute([$user_id]);
$approved_bookings = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM peminjaman_ruangan WHERE user_id = ? AND status = 'pending'");
$stmt->execute([$user_id]);
$pending_bookings = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM peminjaman_ruangan WHERE user_id = ? AND status = 'rejected'");
$stmt->execute([$user_id]);
$rejected_bookings = $stmt->fetch()['total'];

// Get available rooms for booking form
$stmt = $pdo->query("SELECT * FROM ruangan ORDER BY nama_ruangan");
$available_rooms = $stmt->fetchAll();

// Handle booking form submission
$booking_success = false;
$booking_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_booking'])) {
    $ruangan_id = $_POST['ruangan_id'] ?? '';
    $tanggal = $_POST['tanggal'] ?? '';
    $waktu_mulai = $_POST['waktu_mulai'] ?? '';
    $durasi_pinjam = $_POST['durasi_pinjam'] ?? '';

    // Validate inputs
    $durasi_int = (int)$durasi_pinjam;
    if (empty($ruangan_id) || empty($tanggal) || empty($waktu_mulai) || $durasi_int <= 0) {
        $booking_error = 'Semua field harus diisi dengan benar';
    } else {
        // Calculate end time
        $waktu_mulai_obj = new DateTime($waktu_mulai);
        $waktu_selesai_obj = clone $waktu_mulai_obj;
        $waktu_selesai_obj->add(new DateInterval('PT' . $durasi_int . 'H'));
        $waktu_selesai = $waktu_selesai_obj->format('H:i:s');

        // Check for conflicts (both pending & approved to prevent double-booking)
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as conflict_count 
            FROM peminjaman_ruangan 
            WHERE ruangan_id = ? 
            AND tanggal = ? 
            AND status IN ('pending', 'approved')
            AND (
                (waktu_mulai <= ? AND waktu_selesai > ?) OR
                (waktu_mulai < ? AND waktu_selesai >= ?) OR
                (waktu_mulai >= ? AND waktu_selesai <= ?)
            )
        ");
        $stmt->execute([
            $ruangan_id,
            $tanggal,
            $waktu_selesai,
            $waktu_mulai,
            $waktu_selesai,
            $waktu_mulai,
            $waktu_mulai,
            $waktu_selesai
        ]);

        $conflict_count = $stmt->fetch()['conflict_count'];

        if ($conflict_count > 0) {
            $booking_error = 'Ruangan sudah dibooking pada waktu tersebut. Silakan pilih waktu lain.';
        } else {
            // Insert booking
            $stmt = $pdo->prepare("
                INSERT INTO peminjaman_ruangan 
                (user_id, ruangan_id, tanggal, waktu_mulai, durasi_pinjam, waktu_selesai, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'pending')
            ");
            $result = $stmt->execute([
                $user_id,
                $ruangan_id,
                $tanggal,
                $waktu_mulai,
                $durasi_pinjam,
                $waktu_selesai
            ]);
            if ($result) {
                $booking_success = true;
                // Refresh the page to show the new booking
                header('Location: user_dashboard.php?booking_success=1');
                exit();
            } else {
                $booking_error = 'Gagal membuat peminjaman. Silakan coba lagi.';
            }
        }
    }
}

// Check for success message from redirect
if (isset($_GET['booking_success']) && $_GET['booking_success'] == 1) {
    $booking_success = true;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - Sistem Peminjaman Ruangan</title>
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
                    <p>User Panel</p>
                </div>
            </div>
            <button id="sidebar-toggle" class="sidebar-toggle">
                <i class="fas fa-bars"></i>
            </button>
        </div>

        <!-- User info -->
        <div class="user-info">
            <div class="user-avatar">
                <i class="fas fa-user"></i>
            </div>
            <div class="user-details">
                <span class="user-name"><?php echo htmlspecialchars($current_user['nama_lengkap']); ?></span>
                <span class="user-role"><?php echo htmlspecialchars($current_user['jenis_pengguna']); ?></span>
            </div>
        </div>

        <!-- Navigation -->
        <nav class="sidebar-nav">
            <ul>
                <li>
                    <a href="user_dashboard.php" class="active">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="ajukan_peminjaman.php" onclick="scrollToBookingForm()">
                        <i class="fas fa-calendar-plus"></i>
                        <span>Ajukan Peminjaman</span>
                    </a>
                </li>
                <li>
                    <a href="peminjaman_saya.php" onclick="scrollToMyBookings()">
                        <i class="fas fa-list"></i>
                        <span>Peminjaman Saya</span>
                    </a>
                </li>
                <li>
                    <a href="ajukan_pengembalian.php">
                        <i class="fas fa-undo"></i>
                        <span>Ajukan Pengembalian</span>
                    </a>
                </li>
                <li>
                    <a href="user_profile.php">
                        <i class="fas fa-user-cog"></i>
                        <span>Profil Saya</span>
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
            <h1>Dashboard Pengguna</h1>
            <p>Selamat datang, <?php echo htmlspecialchars($current_user['nama_lengkap']); ?></p>
        </div>

        <!-- Summary Cards -->
        <div class="summary-cards">
            <div class="card animate-fade-in">
                <div class="card-content">
                    <div>
                        <p class="card-title">Total Peminjaman</p>
                        <h3 class="card-value"><?php echo $total_bookings; ?></h3>
                        <p class="card-change neutral">Semua peminjaman Anda</p>
                    </div>
                    <div class="card-icon blue">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                </div>
            </div>

            <div class="card animate-fade-in">
                <div class="card-content">
                    <div>
                        <p class="card-title">Peminjaman Disetujui</p>
                        <h3 class="card-value"><?php echo $approved_bookings; ?></h3>
                        <p class="card-change positive">Peminjaman aktif</p>
                    </div>
                    <div class="card-icon green">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>

            <div class="card animate-fade-in">
                <div class="card-content">
                    <div>
                        <p class="card-title">Menunggu Persetujuan</p>
                        <h3 class="card-value"><?php echo $pending_bookings; ?></h3>
                        <p class="card-change neutral">Dalam proses</p>
                    </div>
                    <div class="card-icon yellow">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
            </div>

            <div class="card animate-fade-in">
                <div class="card-content">
                    <div>
                        <p class="card-title">Peminjaman Ditolak</p>
                        <h3 class="card-value"><?php echo $rejected_bookings; ?></h3>
                        <p class="card-change negative">Tidak disetujui</p>
                    </div>
                    <div class="card-icon red">
                        <i class="fas fa-times-circle"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Grid -->
        <div class="main-grid user-grid">
            <!-- Booking Form -->
            <div id="booking-form" class="booking-form animate-fade-in">
                <div class="section-header">
                    <div class="section-title">
                        <i class="fas fa-calendar-plus"></i>
                        <h2>Ajukan Peminjaman Ruangan</h2>
                    </div>
                </div>

                <?php if ($booking_success): ?>
                    <div class="success-message">
                        <i class="fas fa-check-circle"></i>
                        Peminjaman berhasil diajukan! Silakan tunggu persetujuan dari admin.
                    </div>
                <?php endif; ?>

                <?php if ($booking_error): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i>
                        <?php echo htmlspecialchars($booking_error); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="form">
                    <div class="form-group">
                        <label for="ruangan_id">Pilih Ruangan</label>
                        <select id="ruangan_id" name="ruangan_id" required>
                            <option value="">-- Pilih Ruangan --</option>
                            <?php foreach ($available_rooms as $room): ?>
                                <option value="<?php echo $room['ruangan_id']; ?>">
                                    <?php echo htmlspecialchars($room['nama_ruangan']); ?> (Kapasitas:
                                    <?php echo $room['kapasitas']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="tanggal">Tanggal Peminjaman</label>
                        <input type="date" id="tanggal" name="tanggal" min="<?php echo date('Y-m-d'); ?>" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="waktu_mulai">Waktu Mulai</label>
                            <input type="time" id="waktu_mulai" name="waktu_mulai" required>
                        </div>

                        <div class="form-group">
                            <label for="durasi_pinjam">Durasi (jam)</label>
                            <select id="durasi_pinjam" name="durasi_pinjam" required>
                                <option value="1">1 jam</option>
                                <option value="2">2 jam</option>
                                <option value="3">3 jam</option>
                                <option value="4">4 jam</option>
                                <option value="5">5 jam</option>
                                <option value="6">6 jam</option>
                                <option value="7">7 jam</option>
                                <option value="8">8 jam</option>
                            </select>
                        </div>
                    </div>

                    <button type="submit" name="submit_booking" class="submit-btn">
                        <i class="fas fa-paper-plane"></i>
                        Ajukan Peminjaman
                    </button>
                </form>
            </div>

            <!-- My Bookings -->
            <div id="my-bookings" class="my-bookings animate-fade-in">
                <div class="section-header">
                    <div class="section-title">
                        <i class="fas fa-list"></i>
                        <h2>Peminjaman Saya</h2>
                    </div>
                    <div class="search-container">
                        <i class="fas fa-search"></i>
                        <input type="text" id="my-bookings-search" placeholder="Cari peminjaman...">
                    </div>
                </div>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Ruangan</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Durasi</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="my-bookings-table-body">
                            <?php if (count($user_bookings) > 0): ?>
                                <?php foreach ($user_bookings as $booking): ?>
                                    <tr>
                                        <td>B<?php echo str_pad($booking['peminjaman_id'], 3, '0', STR_PAD_LEFT); ?></td>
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
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center">Anda belum memiliki peminjaman ruangan</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script src="script.js"></script>
    <script>
        // Scroll to booking form
        function scrollToBookingForm() {
            document.getElementById('booking-form').scrollIntoView({
                behavior: 'smooth'
            });
        }

        // Scroll to my bookings
        function scrollToMyBookings() {
            document.getElementById('my-bookings').scrollIntoView({
                behavior: 'smooth'
            });
        }

        // Search functionality for my bookings
        document.getElementById('my-bookings-search').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.getElementById('my-bookings-table-body').querySelectorAll('tr');

            rows.forEach(row => {
                if (row.cells.length > 1) { // Skip empty state row
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                }
            });
        });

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