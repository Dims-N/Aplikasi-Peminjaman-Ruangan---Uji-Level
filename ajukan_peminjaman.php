<?php
require_once 'config.php';
requireLogin(); // Pastikan user sudah login

// Redirect admin ke halaman admin
if (isAdmin()) {
    header('Location: index.php');
    exit();
}

// Get user info
$current_user = getUserInfo($_SESSION['user_id']);
$user_id = $_SESSION['user_id'];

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

    // Validasi input
    $durasi_int = (int)$durasi_pinjam;
    if (empty($ruangan_id) || empty($tanggal) || empty($waktu_mulai) || $durasi_int <= 0) {
        $booking_error = 'Semua field harus diisi dengan benar';
    } else {
        // Hitung waktu selesai
        $waktu_mulai_obj = new DateTime($waktu_mulai);
        $waktu_selesai_obj = clone $waktu_mulai_obj;
        $waktu_selesai_obj->add(new DateInterval('PT' . $durasi_int . 'H'));
        $waktu_selesai = $waktu_selesai_obj->format('H:i:s');

        // Cek konflik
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
                header('Location: ajukan_peminjaman.php?booking_success=1');
                exit();
            } else {
                $booking_error = 'Gagal membuat peminjaman. Silakan coba lagi.';
            }
        }
    }
}

if (isset($_GET['booking_success']) && $_GET['booking_success'] == 1) {
    $booking_success = true;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajukan Peminjaman - Sistem Peminjaman Ruangan</title>
    <link rel="stylesheet" href="styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    .room-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
        gap: 2rem;
        margin-top: 2rem;
    }

    .room-card {
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transition: box-shadow 0.2s;
    }

    .room-card:hover {
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
    }

    .room-card-image {
        background: #f4f6fa;
        height: 160px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .room-card-image img {
        width: 100%;
        height: 180px;
        object-fit: cover;
        border-top-left-radius: 16px;
        border-top-right-radius: 16px;
    }

    .room-card-content {
        padding: 1.5rem 1.5rem 1rem 1.5rem;
        flex: 1;
        display: flex;
        flex-direction: column;
    }

    .room-card-title {
        font-size: 1.25rem;
        font-weight: 700;
        margin-bottom: 0.5rem;
    }

    .room-card-meta {
        color: #6b7280;
        font-size: 0.95rem;
        margin-bottom: 0.5rem;
    }

    .room-card-desc {
        color: #444;
        font-size: 1rem;
        margin-bottom: 1.2rem;
    }

    .room-card-action {
        margin-top: auto;
        display: flex;
        justify-content: flex-end;
    }

    .btn-pinjam {
        background: #2563eb;
        color: #fff;
        border: none;
        border-radius: 8px;
        padding: 0.6rem 1.5rem;
        font-size: 1rem;
        font-weight: 500;
        cursor: pointer;
        transition: background 0.2s;
    }

    .btn-pinjam:hover {
        background: #1d4ed8;
    }

    /* Modal */
    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(0, 0, 0, 0.25);
        align-items: center;
        justify-content: center;
    }

    .modal.active {
        display: flex;
    }

    .modal-content {
        background: #fff;
        border-radius: 12px;
        padding: 2rem 2.5rem;
        min-width: 340px;
        max-width: 95vw;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.18);
        position: relative;
    }

    .modal-close {
        position: absolute;
        top: 1rem;
        right: 1rem;
        background: none;
        border: none;
        font-size: 1.5rem;
        color: #888;
        cursor: pointer;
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
    <button id="mobile-menu-button" class="mobile-menu-button">
        <i class="fas fa-bars"></i>
    </button>
    <div id="mobile-overlay" class="mobile-overlay"></div>
    <aside id="sidebar" class="sidebar">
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
        <div class="user-info">
            <div class="user-avatar">
                <i class="fas fa-user"></i>
            </div>
            <div class="user-details">
                <span class="user-name"><?php echo htmlspecialchars($current_user['nama_lengkap']); ?></span>
                <span class="user-role"><?php echo htmlspecialchars($current_user['jenis_pengguna']); ?></span>
            </div>
        </div>
        <nav class="sidebar-nav">
            <ul>
                <li>
                    <a href="user_dashboard.php">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="ajukan_peminjaman.php" class="active">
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
        <div class="sidebar-footer">
            <a href="logout.php" class="logout-button">
                <i class="fas fa-sign-out-alt"></i>
                <span>Keluar</span>
            </a>
        </div>
    </aside>
    <main id="main-content" class="main-content page-fade-in">
        <div class="dashboard-header">
            <h1>Ajukan Peminjaman</h1>
            <p>Pilih ruangan yang ingin Anda pinjam, lalu klik tombol <b>Pinjam Ruangan</b>.</p>
        </div>
        <div class="room-cards">
            <?php foreach ($available_rooms as $room): ?>
            <div class="room-card">
                <div class="room-card-image">
                    <?php if (!empty($room['foto']) && $room['foto'] !== 'default-room.jpg'): ?>
                    <img src="uploads/rooms/<?php echo htmlspecialchars($room['foto']); ?>"
                        alt="<?php echo htmlspecialchars($room['nama_ruangan']); ?>">
                    <?php else: ?>
                    <img src="uploads/rooms/default-room.jpg"
                        alt="<?php echo htmlspecialchars($room['nama_ruangan']); ?>">
                    <?php endif; ?>
                </div>
                <div class="room-card-content">
                    <div class="room-card-title"><?php echo htmlspecialchars($room['nama_ruangan']); ?></div>
                    <div class="room-card-meta"><i class="fas fa-map-marker-alt"></i>
                        <?php echo htmlspecialchars($room['lokasi']); ?></div>
                    <div class="room-card-meta"><i class="fas fa-users"></i> Kapasitas:
                        <?php echo $room['kapasitas']; ?> orang</div>
                    <div class="room-card-desc"><?php echo htmlspecialchars($room['deskripsi']); ?></div>
                    <div class="room-card-action">
                        <button class="btn-pinjam" data-ruangan-id="<?php echo $room['ruangan_id']; ?>"
                            data-ruangan-nama="<?php echo htmlspecialchars($room['nama_ruangan']); ?>">Pinjam
                            Ruangan</button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <!-- Modal Form Peminjaman -->
        <div class="modal" id="modalBooking">
            <div class="modal-content">
                <button class="modal-close" id="closeModal" title="Tutup">&times;</button>
                <div class="section-header">
                    <div class="section-title">
                        <i class="fas fa-calendar-plus"></i>
                        <h2>Formulir Peminjaman Ruangan</h2>
                    </div>
                </div>
                <?php if ($booking_success): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    Peminjaman berhasil diajukan! Silakan tunggu persetujuan dari admin.
                </div>
                <?php endif; ?>
                <?php if (!empty($booking_error)): ?>
                <div class="alert alert-danger" style="margin-top:10px;">
                    <?= htmlspecialchars($booking_error) ?>
                    Ruangan sedang dipakai pada waktu tersebut. Silakan pilih waktu lain.'
                </div>
                <?php endif; ?>
                <form method="POST" class="form" id="bookingForm">
                    <input type="hidden" id="ruangan_id" name="ruangan_id" required>
                    <div class="form-group">
                        <label for="ruangan_nama">Ruangan</label>
                        <input type="text" id="ruangan_nama" value="" readonly style="background:#f4f6fa;">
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
        </div>
    </main>
    <script src="script.js"></script>
    <script>
    // Modal logic
    const modal = document.getElementById('modalBooking');
    const closeModalBtn = document.getElementById('closeModal');
    const bookingForm = document.getElementById('bookingForm');
    const ruanganIdInput = document.getElementById('ruangan_id');
    const ruanganNamaInput = document.getElementById('ruangan_nama');
    document.querySelectorAll('.btn-pinjam').forEach(btn => {
        btn.addEventListener('click', function() {
            ruanganIdInput.value = this.getAttribute('data-ruangan-id');
            ruanganNamaInput.value = this.getAttribute('data-ruangan-nama');
            modal.classList.add('active');
        });
    });
    closeModalBtn.addEventListener('click', function() {
        modal.classList.remove('active');
        bookingForm.reset();
        ruanganNamaInput.value = '';
    });
    // Tutup modal jika klik di luar konten
    window.onclick = function(event) {
        if (event.target === modal) {
            modal.classList.remove('active');
            bookingForm.reset();
            ruanganNamaInput.value = '';
        }
    }

    window.addEventListener('DOMContentLoaded', function() {
        document.getElementById('main-content').classList.add('page-fade-in');
    });
    </script>
</body>

</html>