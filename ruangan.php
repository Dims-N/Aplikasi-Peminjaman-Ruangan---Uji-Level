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

// Get all rooms
$stmt = $pdo->query("SELECT * FROM ruangan ORDER BY nama_ruangan");
$rooms = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ruangan - Sistem Peminjaman Ruangan</title>
    <link rel="stylesheet" href="styles.css">
    <!-- Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .room-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .room-card {
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .room-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.15);
        }

        .room-image {
            width: 100%;
            height: 180px;
            object-fit: cover;
        }

        .room-details {
            padding: 15px;
        }

        .room-name {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .room-info {
            display: flex;
            align-items: center;
            margin-bottom: 5px;
            color: #555;
        }

        .room-info i {
            width: 20px;
            margin-right: 8px;
            color: var(--primary-color);
        }

        .room-description {
            margin: 10px 0;
            color: #666;
            font-size: 14px;
            line-height: 1.4;
        }

        .room-action {
            margin-top: 15px;
        }

        .filter-container {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .filter-container select {
            min-width: 150px;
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

        .mobile-menu-button {
            display: block;
            position: fixed;
            top: 1rem;
            left: 1rem;
            z-index: 1100;
            background: #1e293b;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 0.6rem 0.7rem;
            font-size: 1.3rem;
            box-shadow: none;
            transition: background 0.2s;
        }

        .mobile-menu-button:active,
        .mobile-menu-button:focus {
            background: #2563eb;
            color: #fff;
        }
    </style>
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
                    <a href="user_dashboard.php">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="ajukan_peminjaman.php">
                        <i class="fas fa-calendar-plus"></i>
                        <span>Ajukan Peminjaman</span>
                    </a>
                </li>
                <li>
                    <a href="peminjaman_saya.php">
                        <i class="fas fa-list"></i>
                        <span>Peminjaman Saya</span>
                    </a>
                </li>
                <li>
                    <a href="ruangan.php" class="active">
                        <i class="fas fa-door-open"></i>
                        <span>Ruangan</span>
                    </a>
                </li>
                <li>
                    <a href="profil_saya.php">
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
            <h1>Daftar Ruangan</h1>
            <p>Lihat dan pinjam ruangan yang tersedia</p>
        </div>

        <!-- Search and Filter -->
        <div class="section-header">
            <div class="section-title">
                <i class="fas fa-door-open"></i>
                <h2>Ruangan Tersedia</h2>
            </div>
            <div class="search-container">
                <i class="fas fa-search"></i>
                <input type="text" id="room-search" placeholder="Cari ruangan...">
            </div>
        </div>

        <div class="filter-container">
            <select id="filter-location" class="form-control">
                <option value="">Semua Lokasi</option>
                <option value="Lantai 1">Lantai 1</option>
                <option value="Lantai 2">Lantai 2</option>
                <option value="Lantai 3">Lantai 3</option>
            </select>

            <select id="filter-capacity" class="form-control">
                <option value="">Semua Kapasitas</option>
                <option value="1-20">1-20 orang</option>
                <option value="21-50">21-50 orang</option>
                <option value="51+">50+ orang</option>
            </select>

            <button id="apply-filter" class="btn btn-primary">
                <i class="fas fa-filter"></i> Terapkan Filter
            </button>
        </div>

        <!-- Room Grid -->
        <div class="room-grid">
            <?php foreach ($rooms as $room):
                // Get image path or use default
                $image_path = "assets/img/rooms/" . ($room['foto'] ?? 'default-room.jpg');
                if (!file_exists($image_path)) {
                    $image_path = "assets/img/default-room.jpg";
                }
            ?>
                <div class="room-card" data-location="<?php echo htmlspecialchars($room['lokasi']); ?>"
                    data-capacity="<?php echo $room['kapasitas']; ?>">
                    <img src="<?php echo $image_path; ?>" alt="<?php echo htmlspecialchars($room['nama_ruangan']); ?>"
                        class="room-image">
                    <div class="room-details">
                        <h3 class="room-name"><?php echo htmlspecialchars($room['nama_ruangan']); ?></h3>

                        <div class="room-info">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo htmlspecialchars($room['lokasi']); ?></span>
                        </div>

                        <div class="room-info">
                            <i class="fas fa-users"></i>
                            <span>Kapasitas: <?php echo $room['kapasitas']; ?> orang</span>
                        </div>

                        <p class="room-description">
                            <?php
                            $description = $room['deskripsi'] ?? 'Ruangan dengan fasilitas standar untuk berbagai kegiatan.';
                            echo htmlspecialchars(substr($description, 0, 100) . (strlen($description) > 100 ? '...' : ''));
                            ?>
                        </p>

                        <div class="room-action">
                            <a href="ajukan_peminjaman.php?ruangan_id=<?php echo $room['ruangan_id']; ?>"
                                class="btn btn-primary btn-block">
                                <i class="fas fa-calendar-plus"></i> Pinjam Ruangan
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if (count($rooms) == 0): ?>
                <div class="empty-state">
                    <i class="fas fa-door-closed"></i>
                    <p>Tidak ada ruangan tersedia saat ini</p>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="script.js"></script>
    <script>
        // Search functionality
        document.getElementById('room-search').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const roomCards = document.querySelectorAll('.room-card');

            roomCards.forEach(card => {
                const roomName = card.querySelector('.room-name').textContent.toLowerCase();
                const roomLocation = card.querySelector('.room-info span').textContent.toLowerCase();
                const roomDescription = card.querySelector('.room-description').textContent.toLowerCase();

                if (roomName.includes(searchTerm) || roomLocation.includes(searchTerm) || roomDescription
                    .includes(searchTerm)) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });
        });

        // Filter functionality
        document.getElementById('apply-filter').addEventListener('click', function() {
            const locationFilter = document.getElementById('filter-location').value.toLowerCase();
            const capacityFilter = document.getElementById('filter-capacity').value;

            const roomCards = document.querySelectorAll('.room-card');

            roomCards.forEach(card => {
                const roomLocation = card.dataset.location.toLowerCase();
                const roomCapacity = parseInt(card.dataset.capacity);

                let showByLocation = true;
                let showByCapacity = true;

                if (locationFilter && !roomLocation.includes(locationFilter)) {
                    showByLocation = false;
                }

                if (capacityFilter) {
                    if (capacityFilter === '1-20' && (roomCapacity < 1 || roomCapacity > 20)) {
                        showByCapacity = false;
                    } else if (capacityFilter === '21-50' && (roomCapacity < 21 || roomCapacity > 50)) {
                        showByCapacity = false;
                    } else if (capacityFilter === '51+' && roomCapacity < 51) {
                        showByCapacity = false;
                    }
                }

                if (showByLocation && showByCapacity) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });
        });

        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('main-content').classList.add('page-fade-in');
        });
    </script>
</body>

</html>