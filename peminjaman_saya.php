<?php
require_once 'config.php';
requireLogin();
if (isAdmin()) {
    header('Location: index.php');
    exit();
}
$current_user = getUserInfo($_SESSION['user_id']);
$user_id = $_SESSION['user_id'];
// Ambil data peminjaman user
$stmt = $pdo->prepare("
    SELECT pr.*, r.nama_ruangan, r.lokasi, r.kapasitas, r.deskripsi, r.foto
    FROM peminjaman_ruangan pr
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id
    WHERE pr.user_id = ?
    ORDER BY pr.tanggal DESC, pr.waktu_mulai DESC
");
$stmt->execute([$user_id]);
$bookings = $stmt->fetchAll();
// Handle pembatalan
if (isset($_POST['cancel_id'])) {
    $cancel_id = $_POST['cancel_id'];
    $stmt = $pdo->prepare("UPDATE peminjaman_ruangan SET status = 'cancelled' WHERE peminjaman_id = ? AND user_id = ? AND status = 'pending'");
    $stmt->execute([$cancel_id, $user_id]);
    header('Location: peminjaman_saya.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Peminjaman Saya - RoomBook</title>
    <link rel="stylesheet" href="styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .booking-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
            gap: 2rem;
            margin-top: 2rem;
        }

        .booking-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            transition: box-shadow 0.2s;
        }

        .booking-card:hover {
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
        }

        .booking-card-image {
            background: #f4f6fa;
            height: 120px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .booking-card-image img {
            width: 100%;
            height: 180px;
            object-fit: cover;
            border-top-left-radius: 16px;
            border-top-right-radius: 16px;
        }

        .booking-card-content {
            padding: 1.2rem 1.5rem 1rem 1.5rem;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .booking-card-title {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 0.3rem;
            margin-top: 0.7rem;
        }

        .booking-card-meta {
            color: #6b7280;
            font-size: 0.95rem;
            margin-bottom: 0.3rem;
        }

        .booking-card-desc {
            color: #444;
            font-size: 0.97rem;
            margin-bottom: 0.7rem;
        }

        .booking-card-status {
            font-size: 0.95rem;
            font-weight: 600;
            margin-bottom: 0.7rem;
        }

        .badge {
            display: inline-block;
            padding: 0.25em 0.8em;
            border-radius: 8px;
            font-size: 0.95em;
            font-weight: 600;
        }

        .badge.approved {
            background: #d1fae5;
            color: #059669;
        }

        .badge.pending {
            background: #fef9c3;
            color: #b45309;
        }

        .badge.rejected {
            background: #fee2e2;
            color: #dc2626;
        }

        .badge.cancelled {
            background: #e5e7eb;
            color: #6b7280;
        }

        .booking-card-action {
            margin-top: auto;
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
        }

        .btn-cancel {
            background: #f87171;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 0.4rem 1.2rem;
            font-size: 0.97rem;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-cancel:hover {
            background: #dc2626;
        }

        .search-container {
            margin-top: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.7rem;
            position: relative;
        }

        .search-container i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #bdbdbd;
            z-index: 2;
        }

        .search-container input {
            padding: 0.5rem 1rem 0.5rem 2.5rem;
            border-radius: 8px;
            border: 1px solid #d1d5db;
            font-size: 1rem;
            width: 300px;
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

        .logo {
            background: #2563eb;
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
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
    <button id="mobile-menu-button" class="mobile-menu-button"><i class="fas fa-bars"></i></button>
    <div id="mobile-overlay" class="mobile-overlay"></div>
    <aside id="sidebar" class="sidebar">
        <div class="sidebar-header">
            <div class="logo-container">
                <div class="logo"><i class="fas fa-building"></i></div>
                <div class="logo-text">
                    <h1>RoomBook</h1>
                    <p>User Panel</p>
                </div>
            </div>
            <button id="sidebar-toggle" class="sidebar-toggle"><i class="fas fa-bars"></i></button>
        </div>
        <div class="user-info">
            <div class="user-avatar"><i class="fas fa-user"></i></div>
            <div class="user-details">
                <span class="user-name"><?php echo htmlspecialchars($current_user['nama_lengkap']); ?></span>
                <span class="user-role"><?php echo htmlspecialchars($current_user['jenis_pengguna']); ?></span>
            </div>
        </div>
        <nav class="sidebar-nav">
            <ul>
                <li><a href="user_dashboard.php"><i class="fas fa-home"></i><span>Dashboard</span></a></li>
                <li><a href="ajukan_peminjaman.php"><i class="fas fa-calendar-plus"></i><span>Ajukan
                            Peminjaman</span></a></li>
                <li><a href="peminjaman_saya.php" class="active"><i class="fas fa-list"></i><span>Peminjaman
                            Saya</span></a></li>
                <li><a href="ajukan_pengembalian.php"><i class="fas fa-undo"></i><span>Ajukan Pengembalian</span></a>
                </li>
                <li><a href="user_profile.php"><i class="fas fa-user-cog"></i><span>Profil Saya</span></a></li>
            </ul>
        </nav>
        <div class="sidebar-footer"><a href="logout.php" class="logout-button"><i
                    class="fas fa-sign-out-alt"></i><span>Keluar</span></a></div>
    </aside>
    <main id="main-content" class="main-content">
        <div class="dashboard-header">
            <h1>Peminjaman Saya</h1>
            <p>Daftar seluruh peminjaman ruangan Anda.</p>
        </div>
        <div class="search-container">
            <i class="fas fa-search"></i>
            <input type="text" id="searchBooking" placeholder="Cari ruangan, status, tanggal...">
        </div>
        <div class="booking-cards" id="bookingCards">
            <?php if (count($bookings) > 0): ?>
                <?php foreach ($bookings as $b): ?>
                    <div class="booking-card"
                        data-search="<?php echo strtolower($b['nama_ruangan'] . ' ' . $b['status'] . ' ' . formatDate($b['tanggal'])); ?>">
                        <div class="booking-card-image">
                            <?php if (!empty($b['foto']) && $b['foto'] !== 'default-room.jpg'): ?>
                                <img src="uploads/rooms/<?php echo htmlspecialchars($b['foto']); ?>"
                                    alt="<?php echo htmlspecialchars($b['nama_ruangan']); ?>">
                            <?php else: ?>
                                <img src="uploads/rooms/default-room.jpg" alt="<?php echo htmlspecialchars($b['nama_ruangan']); ?>">
                            <?php endif; ?>
                        </div>
                        <div class="booking-card-content">
                            <div class="booking-card-title"><?php echo htmlspecialchars($b['nama_ruangan']); ?></div>
                            <div class="booking-card-meta"><i class="fas fa-map-marker-alt"></i>
                                <?php echo htmlspecialchars($b['lokasi']); ?></div>
                            <div class="booking-card-meta"><i class="fas fa-users"></i> Kapasitas:
                                <?php echo $b['kapasitas']; ?> orang</div>
                            <div class="booking-card-meta"><i class="fas fa-calendar"></i>
                                <?php echo formatDate($b['tanggal']); ?> | <i class="fas fa-clock"></i>
                                <?php echo formatTime($b['waktu_mulai']); ?> - <?php echo formatTime($b['waktu_selesai']); ?>
                                (<?php echo $b['durasi_pinjam']; ?> jam)</div>
                            <div class="booking-card-desc"><?php echo htmlspecialchars($b['deskripsi']); ?></div>
                            <div class="booking-card-status">
                                <span class="badge <?php echo $b['status']; ?>">
                                    <?php
                                    switch ($b['status']) {
                                        case 'approved':
                                            echo 'Disetujui';
                                            break;
                                        case 'pending':
                                            echo 'Menunggu';
                                            break;
                                        case 'rejected':
                                            echo 'Ditolak';
                                            break;
                                        case 'cancelled':
                                            echo 'Dibatalkan';
                                            break;
                                        default:
                                            echo ucfirst($b['status']);
                                    }
                                    ?>
                                </span>
                            </div>
                            <div class="booking-card-action">
                                <?php if ($b['status'] === 'pending'): ?>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="cancel_id" value="<?php echo $b['peminjaman_id']; ?>">
                                        <button type="submit" class="btn-cancel"
                                            onclick="return confirm('Batalkan peminjaman ini?')">Batalkan</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="grid-column:1/-1;text-align:center;color:#888;font-size:1.1rem;">Belum ada peminjaman ruangan.
                </div>
            <?php endif; ?>
        </div>
    </main>
    <script src="script.js"></script>
    <script>
        // Search filter
        document.getElementById('searchBooking').addEventListener('input', function() {
            const val = this.value.toLowerCase();
            document.querySelectorAll('.booking-card').forEach(card => {
                card.style.display = card.getAttribute('data-search').includes(val) ? '' : 'none';
            });
        });
    </script>
</body>

</html>