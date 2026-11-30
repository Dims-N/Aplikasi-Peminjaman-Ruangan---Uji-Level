<?php
require_once 'config.php';
requireAdmin();

$current_user = getUserInfo($_SESSION['user_id']);
if (!isAdmin()) {
    header('Location: index.php');
    exit();
}

// Ambil data pengembalian
$filter_status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';
$where = '1=1';
$params = [];
if ($filter_status && in_array($filter_status, ['pending', 'approved', 'rejected'])) {
    $where .= ' AND pe.status = ?';
    $params[] = $filter_status;
}
if ($search) {
    $where .= ' AND (u.nama_lengkap LIKE ? OR r.nama_ruangan LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$sql = "
    SELECT pe.*, pr.tanggal, pr.waktu_mulai, pr.waktu_selesai, r.nama_ruangan, u.nama_lengkap
    FROM pengembalian_ruangan pe
    JOIN peminjaman_ruangan pr ON pe.peminjaman_id = pr.peminjaman_id
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id
    JOIN users u ON pe.user_id = u.user_id
    WHERE $where
    ORDER BY pe.created_at DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$returns = $stmt->fetchAll();
// Proses aksi admin
$action_success = false;
$action_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proses_pengembalian'])) {
    $pengembalian_id = $_POST['pengembalian_id'];
    $aksi = $_POST['aksi'] ?? '';
    $alasan = trim($_POST['alasan_penolakan'] ?? '');
    if ($aksi === 'approved') {
        $stmt = $pdo->prepare("UPDATE pengembalian_ruangan SET status = 'approved', alasan_penolakan = NULL WHERE pengembalian_id = ?");
        $stmt->execute([$pengembalian_id]);
        // Update status peminjaman_ruangan juga
        $stmt = $pdo->prepare("UPDATE peminjaman_ruangan SET status = 'returned' WHERE peminjaman_id = (SELECT peminjaman_id FROM pengembalian_ruangan WHERE pengembalian_id = ?)");
        $stmt->execute([$pengembalian_id]);
        $action_success = true;
    } elseif ($aksi === 'rejected') {
        if (empty($alasan)) {
            $action_error = 'Alasan penolakan wajib diisi.';
        } else {
            $stmt = $pdo->prepare("UPDATE pengembalian_ruangan SET status = 'rejected', alasan_penolakan = ? WHERE pengembalian_id = ?");
            $stmt->execute([$alasan, $pengembalian_id]);
            $action_success = true;
        }
    }
    if ($action_success) {
        header('Location: kelola_pengembalian.php?success=1');
        exit();
    }
}
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $action_success = true;
}
function statusBadge($status)
{
    switch ($status) {
        case 'approved':
            return '<span class="badge approved">Disetujui</span>';
        case 'pending':
            return '<span class="badge pending">Menunggu</span>';
        case 'rejected':
            return '<span class="badge rejected">Ditolak</span>';
        default:
            return '<span class="badge">' . ucfirst($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pengembalian - RoomBook</title>
    <link rel="stylesheet" href="styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .table-container {
            margin-top: 2.5rem;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            padding: 2rem;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 0.8rem 1rem;
            text-align: left;
        }

        th {
            background: #f4f6fa;
            font-weight: 600;
        }

        tr:not(:last-child) {
            border-bottom: 1px solid #e5e7eb;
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

        .aksi-btn {
            border: none;
            border-radius: 8px;
            padding: 0.4rem 1.2rem;
            font-size: 0.97rem;
            font-weight: 500;
            cursor: pointer;
            margin-right: 0.5rem;
        }

        .aksi-approve {
            background: #4ade80;
            color: #065f46;
        }

        .aksi-approve:hover {
            background: #22c55e;
        }

        .aksi-reject {
            background: #f87171;
            color: #fff;
        }

        .aksi-reject:hover {
            background: #dc2626;
        }

        .aksi-form {
            display: inline;
        }

        .alasan-penolakan {
            width: 180px;
            padding: 0.3rem 0.7rem;
            border-radius: 6px;
            border: 1px solid #d1d5db;
            font-size: 0.97rem;
        }

        .success-message,
        .error-message {
            margin-bottom: 1.2rem;
            padding: 0.7rem 1rem;
            border-radius: 8px;
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 0.7rem;
        }

        .success-message {
            background: #d1fae5;
            color: #059669;
        }

        .error-message {
            background: #fee2e2;
            color: #dc2626;
        }

        .filter-bar {
            display: flex;
            gap: 1rem;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .filter-bar select,
        .filter-bar input {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            border: 1px solid #d1d5db;
            font-size: 1rem;
        }

        .filter-bar button {
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 0.5rem 1.3rem;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
        }

        .filter-bar button:hover {
            background: #1d4ed8;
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
    <button id="mobile-menu-button" class="mobile-menu-button"><i class="fas fa-bars"></i></button>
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
                    <a href="kelola_pengembalian.php" class="active">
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
                    <a href="settings.php">
                        <i class="fas fa-cog"></i>
                        <span>Pengaturan</span>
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
    <main id="main-content" class="main-content page-fade-in">
        <div class="dashboard-header">
            <h1>Kelola Pengembalian Ruangan</h1>
            <p>Mengelola semua pengembalian ruangan dalam sistem</p>
        </div>
        <form class="filter-bar" method="GET">
            <select name="status">
                <option value="">Semua Status</option>
                <option value="pending" <?php if ($filter_status == 'pending') echo 'selected'; ?>>Menunggu</option>
                <option value="approved" <?php if ($filter_status == 'approved') echo 'selected'; ?>>Disetujui</option>
                <option value="rejected" <?php if ($filter_status == 'rejected') echo 'selected'; ?>>Ditolak</option>
            </select>
            <input type="text" name="search" placeholder="Cari peminjam atau ruangan"
                value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit">Filter</button>
        </form>
        <div class="table-container">
            <?php if ($action_success): ?>
                <div class="success-message"><i class="fas fa-check-circle"></i> Pengembalian berhasil diproses.</div>
            <?php endif; ?>
            <?php if ($action_error): ?>
                <div class="error-message"><i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($action_error); ?></div>
            <?php endif; ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Ruangan</th>
                        <th>Tanggal Pinjam</th>
                        <th>Tanggal Pengembalian</th>
                        <th>Waktu</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($returns) > 0): ?>
                        <?php foreach ($returns as $ret): ?>
                            <tr>
                                <td>B<?php echo str_pad($ret['peminjaman_id'], 3, '0', STR_PAD_LEFT); ?></td>
                                <td><?php echo htmlspecialchars($ret['nama_lengkap']); ?></td>
                                <td><?php echo htmlspecialchars($ret['nama_ruangan']); ?></td>
                                <td><?php echo formatDate($ret['tanggal']); ?></td>
                                <td><?php echo formatDate($ret['tanggal_pengembalian']); ?></td>
                                <td><?php echo formatTime($ret['waktu_pengembalian']); ?></td>
                                <td><?php echo statusBadge($ret['status']);
                                    if ($ret['status'] === 'rejected' && $ret['alasan_penolakan']) {
                                        echo '<br><span style="color:#dc2626;font-size:0.97rem;">Alasan: ' . htmlspecialchars($ret['alasan_penolakan']) . '</span>';
                                    }
                                    ?></td>
                                <td>
                                    <?php if ($ret['status'] === 'pending'): ?>
                                        <form method="POST" class="aksi-form" style="display:inline;">
                                            <input type="hidden" name="pengembalian_id"
                                                value="<?php echo $ret['pengembalian_id']; ?>">
                                            <input type="hidden" name="proses_pengembalian" value="1">
                                            <button type="submit" name="aksi" value="approved"
                                                class="aksi-btn aksi-approve">Setujui</button>
                                        </form>
                                        <form method="POST" class="aksi-form" style="display:inline;">
                                            <input type="hidden" name="pengembalian_id"
                                                value="<?php echo $ret['pengembalian_id']; ?>">
                                            <input type="hidden" name="proses_pengembalian" value="1">
                                            <input type="text" name="alasan_penolakan" class="alasan-penolakan"
                                                placeholder="Alasan penolakan" required>
                                            <button type="submit" name="aksi" value="rejected"
                                                class="aksi-btn aksi-reject">Tolak</button>
                                        </form>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align:center;color:#888;">Tidak ada data pengembalian.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
    <script src="script.js"></script>
    <script>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('main-content').classList.add('page-fade-in');
        });
    </script>
</body>

</html>