<?php
require_once 'config.php';
requireLogin();
if (isAdmin()) {
    header('Location: index.php');
    exit();
}
$user_id = $_SESSION['user_id'];
$current_user = getUserInfo($user_id);
// Ambil peminjaman yang bisa diajukan pengembalian (approved & belum ada pengembalian aktif/disetujui)
$stmt = $pdo->prepare("
    SELECT pr.*, r.nama_ruangan, r.lokasi, r.kapasitas, r.deskripsi, r.foto
    FROM peminjaman_ruangan pr
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id
    WHERE pr.user_id = ? AND pr.status = 'approved' AND pr.peminjaman_id NOT IN (
        SELECT peminjaman_id FROM pengembalian_ruangan WHERE status IN ('pending', 'approved')
    )
    ORDER BY pr.tanggal DESC, pr.waktu_mulai DESC
");
$stmt->execute([$user_id]);
$can_return = $stmt->fetchAll();
// Handle pengajuan pengembalian
$return_success = false;
$return_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_pengembalian'])) {
    $peminjaman_id = $_POST['peminjaman_id'] ?? '';
    $now_date = date('Y-m-d');
    $now_time = date('H:i:s');
    // Cek valid
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM peminjaman_ruangan WHERE peminjaman_id = ? AND user_id = ? AND status = 'approved'");
    $stmt->execute([$peminjaman_id, $user_id]);
    if ($stmt->fetchColumn() == 0) {
        $return_error = 'Data peminjaman tidak valid.';
    } else {
        // Cek sudah pernah diajukan & masih aktif/disetujui?
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pengembalian_ruangan WHERE peminjaman_id = ? AND status IN ('pending', 'approved')");
        $stmt->execute([$peminjaman_id]);
        if ($stmt->fetchColumn() > 0) {
            $return_error = 'Pengembalian sudah diajukan.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO pengembalian_ruangan (peminjaman_id, user_id, tanggal_pengembalian, waktu_pengembalian, status) VALUES (?, ?, ?, ?, 'pending')");
            $result = $stmt->execute([$peminjaman_id, $user_id, $now_date, $now_time]);
            if ($result) {
                $return_success = true;
                header('Location: ajukan_pengembalian.php?success=1');
                exit();
            } else {
                $return_error = 'Gagal mengajukan pengembalian.';
            }
        }
    }
}
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $return_success = true;
}
// Riwayat pengembalian user
$stmt = $pdo->prepare("
    SELECT pr.*, r.nama_ruangan, r.lokasi, r.foto, pe.tanggal_pengembalian, pe.waktu_pengembalian, pe.status as status_pengembalian, pe.alasan_penolakan
    FROM pengembalian_ruangan pe
    JOIN peminjaman_ruangan pr ON pe.peminjaman_id = pr.peminjaman_id
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id
    WHERE pe.user_id = ?
    ORDER BY pe.created_at DESC
");
$stmt->execute([$user_id]);
$return_history = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajukan Pengembalian - RoomBook</title>
    <link rel="stylesheet" href="styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .return-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
            gap: 2rem;
            margin-top: 2rem;
        }

        .return-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            transition: box-shadow 0.2s;
        }

        .return-card:hover {
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
        }

        .return-card-image {
            background: #f4f6fa;
            height: 120px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .return-card-image img {
            width: 100%;
            height: 120px;
            object-fit: cover;
            border-top-left-radius: 16px;
            border-top-right-radius: 16px;
        }

        .return-card-content {
            padding: 1.2rem 1.5rem 1rem 1.5rem;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .return-card-title {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 0.3rem;
        }

        .return-card-meta {
            color: #6b7280;
            font-size: 0.95rem;
            margin-bottom: 0.3rem;
        }

        .return-card-desc {
            color: #444;
            font-size: 0.97rem;
            margin-bottom: 0.7rem;
        }

        .return-card-action {
            margin-top: auto;
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
        }

        .btn-return {
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 0.5rem 1.3rem;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-return:hover {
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

        .badge {
            display: inline-block;
            padding: 0.25em 0.8em;
            border-radius: 8px;
            font-size: 0.95em;
            font-weight: 600;
        }

        .badge.pending {
            background: #fef9c3;
            color: #b45309;
        }

        .badge.approved {
            background: #d1fae5;
            color: #059669;
        }

        .badge.rejected {
            background: #fee2e2;
            color: #dc2626;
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
                <li><a href="peminjaman_saya.php"><i class="fas fa-list"></i><span>Peminjaman Saya</span></a></li>
                <li><a href="ajukan_pengembalian.php" class="active"><i class="fas fa-undo"></i><span>Ajukan
                            Pengembalian</span></a></li>
                <li><a href="user_profile.php"><i class="fas fa-user-cog"></i><span>Profil Saya</span></a></li>
            </ul>
        </nav>
        <div class="sidebar-footer"><a href="logout.php" class="logout-button"><i
                    class="fas fa-sign-out-alt"></i><span>Keluar</span></a></div>
    </aside>
    <main id="main-content" class="main-content page-fade-in">
        <div class="dashboard-header">
            <h1>Ajukan Pengembalian</h1>
            <p>Ajukan pengembalian ruangan yang sudah selesai digunakan.</p>
        </div>
        <div class="return-cards">
            <?php if (count($can_return) > 0): ?>
                <?php foreach ($can_return as $r): ?>
                    <div class="return-card">
                        <div class="return-card-image">
                            <?php if (!empty($r['foto']) && $r['foto'] !== 'default-room.jpg'): ?>
                                <img src="uploads/rooms/<?php echo htmlspecialchars($r['foto']); ?>"
                                    alt="<?php echo htmlspecialchars($r['nama_ruangan']); ?>">
                            <?php else: ?>
                                <img src="uploads/rooms/default-room.jpg" alt="<?php echo htmlspecialchars($r['nama_ruangan']); ?>">
                            <?php endif; ?>
                        </div>
                        <div class="return-card-content">
                            <div class="return-card-title"><?php echo htmlspecialchars($r['nama_ruangan']); ?></div>
                            <div class="return-card-meta"><i class="fas fa-map-marker-alt"></i>
                                <?php echo htmlspecialchars($r['lokasi']); ?></div>
                            <div class="return-card-meta"><i class="fas fa-calendar"></i>
                                <?php echo formatDate($r['tanggal']); ?> | <i class="fas fa-clock"></i>
                                <?php echo formatTime($r['waktu_mulai']); ?> - <?php echo formatTime($r['waktu_selesai']); ?>
                            </div>
                            <div class="return-card-desc"><?php echo htmlspecialchars($r['deskripsi']); ?></div>
                            <div class="return-card-action">
                                <button class="btn-return" data-peminjaman-id="<?php echo $r['peminjaman_id']; ?>"
                                    data-nama-ruangan="<?php echo htmlspecialchars($r['nama_ruangan']); ?>">Ajukan
                                    Pengembalian</button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="grid-column:1/-1;text-align:center;color:#888;font-size:1.1rem;">Tidak ada ruangan yang bisa
                    diajukan pengembalian.</div>
            <?php endif; ?>
        </div>
        <!-- Modal Form Pengembalian -->
        <div class="modal" id="modalReturn">
            <div class="modal-content">
                <button class="modal-close" id="closeModal" title="Tutup">&times;</button>
                <div class="section-header">
                    <div class="section-title">
                        <i class="fas fa-undo"></i>
                        <h2>Konfirmasi Pengembalian Ruangan</h2>
                    </div>
                </div>
                <?php if ($return_success): ?>
                    <div class="success-message">
                        <i class="fas fa-check-circle"></i>
                        Pengembalian berhasil diajukan! Silakan tunggu persetujuan admin.
                    </div>
                <?php endif; ?>
                <?php if ($return_error): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i>
                        <?php echo htmlspecialchars($return_error); ?>
                    </div>
                <?php endif; ?>
                <form method="POST" class="form" id="returnForm">
                    <input type="hidden" id="peminjaman_id" name="peminjaman_id" required>
                    <div class="form-group">
                        <label for="ruangan_nama">Ruangan</label>
                        <input type="text" id="ruangan_nama" value="" readonly style="background:#f4f6fa;">
                    </div>
                    <div class="form-group">
                        <label for="tanggal_pengembalian">Tanggal Pengembalian</label>
                        <input type="text" id="tanggal_pengembalian" value="<?php echo date('d M Y'); ?>" readonly
                            style="background:#f4f6fa;">
                    </div>
                    <div class="form-group">
                        <label for="waktu_pengembalian">Waktu Pengembalian</label>
                        <input type="text" id="waktu_pengembalian" value="<?php echo date('H:i'); ?>" readonly
                            style="background:#f4f6fa;">
                    </div>
                    <button type="submit" name="ajukan_pengembalian" class="submit-btn">
                        <i class="fas fa-paper-plane"></i>
                        Ajukan Pengembalian
                    </button>
                </form>
            </div>
        </div>
        <!-- Riwayat Pengembalian -->
        <div style="margin-top:3rem;">
            <h2 style="font-size:1.2rem;font-weight:600;margin-bottom:1rem;">Riwayat Pengembalian</h2>
            <div class="return-cards">
                <?php if (count($return_history) > 0): ?>
                    <?php foreach ($return_history as $rh): ?>
                        <div class="return-card">
                            <div class="return-card-image">
                                <?php if (!empty($rh['foto']) && $rh['foto'] !== 'default-room.jpg'): ?>
                                    <img src="uploads/rooms/<?php echo htmlspecialchars($rh['foto']); ?>"
                                        alt="<?php echo htmlspecialchars($rh['nama_ruangan']); ?>">
                                <?php else: ?>
                                    <img src="uploads/rooms/default-room.jpg" alt="<?php echo htmlspecialchars($rh['nama_ruangan']); ?>">
                                <?php endif; ?>
                            </div>
                            <div class="return-card-content">
                                <div class="return-card-title"><?php echo htmlspecialchars($rh['nama_ruangan']); ?></div>
                                <div class="return-card-meta"><i class="fas fa-map-marker-alt"></i>
                                    <?php echo htmlspecialchars($rh['lokasi']); ?></div>
                                <div class="return-card-meta"><i class="fas fa-calendar"></i>
                                    <?php echo formatDate($rh['tanggal_pengembalian']); ?> | <i class="fas fa-clock"></i>
                                    <?php echo formatTime($rh['waktu_pengembalian']); ?></div>
                                <div class="return-card-status">
                                    <span class="badge <?php echo $rh['status_pengembalian']; ?>">
                                        <?php
                                        switch ($rh['status_pengembalian']) {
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
                                                echo ucfirst($rh['status_pengembalian']);
                                        }
                                        ?>
                                    </span>
                                    <?php if ($rh['status_pengembalian'] === 'rejected' && $rh['alasan_penolakan']): ?>
                                        <div style="color:#dc2626;font-size:0.97rem;margin-top:0.3rem;">Alasan:
                                            <?php echo htmlspecialchars($rh['alasan_penolakan']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="grid-column:1/-1;text-align:center;color:#888;font-size:1.1rem;">Belum ada riwayat
                        pengembalian.</div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <script src="script.js"></script>
    <script>
        // Modal logic
        const modal = document.getElementById('modalReturn');
        const closeModalBtn = document.getElementById('closeModal');
        const returnForm = document.getElementById('returnForm');
        const peminjamanIdInput = document.getElementById('peminjaman_id');
        const ruanganNamaInput = document.getElementById('ruangan_nama');
        document.querySelectorAll('.btn-return').forEach(btn => {
            btn.addEventListener('click', function() {
                peminjamanIdInput.value = this.getAttribute('data-peminjaman-id');
                ruanganNamaInput.value = this.getAttribute('data-nama-ruangan');
                modal.classList.add('active');
            });
        });
        closeModalBtn.addEventListener('click', function() {
            modal.classList.remove('active');
            returnForm.reset();
            ruanganNamaInput.value = '';
        });
        window.onclick = function(event) {
            if (event.target === modal) {
                modal.classList.remove('active');
                returnForm.reset();
                ruanganNamaInput.value = '';
            }
        }
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('main-content').classList.add('page-fade-in');
        });
    </script>
</body>

</html>