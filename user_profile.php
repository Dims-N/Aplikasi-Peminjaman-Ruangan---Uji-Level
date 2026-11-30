<?php
require_once 'config.php';
requireLogin();
if (isAdmin()) {
    header('Location: index.php');
    exit();
}
$user_id = $_SESSION['user_id'];
$current_user = getUserInfo($user_id);
// Ringkasan
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM peminjaman_ruangan WHERE user_id = ?");
$stmt->execute([$user_id]);
$total = $stmt->fetch()['total'];
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM peminjaman_ruangan WHERE user_id = ? AND status = 'approved'");
$stmt->execute([$user_id]);
$approved = $stmt->fetch()['total'];
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM peminjaman_ruangan WHERE user_id = ? AND status = 'pending'");
$stmt->execute([$user_id]);
$pending = $stmt->fetch()['total'];
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM peminjaman_ruangan WHERE user_id = ? AND status = 'rejected'");
$stmt->execute([$user_id]);
$rejected = $stmt->fetch()['total'];
// Handle update profil
$success = false;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $password = $_POST['password'] ?? '';
    if (empty($nama_lengkap)) {
        $error = 'Nama lengkap tidak boleh kosong.';
    } else {
        if (!empty($password)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET nama_lengkap = ?, password = ? WHERE user_id = ?");
            $stmt->execute([$nama_lengkap, $hash, $user_id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET nama_lengkap = ? WHERE user_id = ?");
            $stmt->execute([$nama_lengkap, $user_id]);
        }
        $success = true;
        $_SESSION['nama_lengkap'] = $nama_lengkap;
        // Refresh data
        $current_user = getUserInfo($user_id);
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - RoomBook</title>
    <link rel="stylesheet" href="styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .profile-container {
            max-width: 520px;
            margin: 2.5rem auto;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            padding: 2.5rem 2.5rem 2rem 2.5rem;
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 1.2rem;
            margin-bottom: 2rem;
        }

        .profile-avatar {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: #f4f6fa;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.2rem;
            color: #2563eb;
        }

        .profile-info {
            flex: 1;
        }

        .profile-info h2 {
            margin: 0 0 0.2rem 0;
            font-size: 1.5rem;
            font-weight: 700;
        }

        .profile-info .profile-role {
            color: #6b7280;
            font-size: 1rem;
        }

        .profile-summary {
            display: flex;
            gap: 1.2rem;
            margin-bottom: 2rem;
        }

        .profile-summary-card {
            background: #f4f6fa;
            border-radius: 10px;
            padding: 1.1rem 1.3rem;
            flex: 1;
            text-align: center;
        }

        .profile-summary-card h3 {
            margin: 0;
            font-size: 1.3rem;
            font-weight: 700;
        }

        .profile-summary-card p {
            margin: 0.2rem 0 0 0;
            color: #6b7280;
            font-size: 0.97rem;
        }

        .profile-form {
            margin-top: 1.5rem;
        }

        .form-group {
            margin-bottom: 1.2rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.4rem;
            font-weight: 500;
        }

        .form-group input {
            width: 100%;
            padding: 0.6rem 1rem;
            border-radius: 8px;
            border: 1px solid #d1d5db;
            font-size: 1rem;
        }

        .submit-btn {
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 0.7rem 1.7rem;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s;
        }

        .submit-btn:hover {
            background: #1d4ed8;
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
                <li><a href="ajukan_pengembalian.php"><i class="fas fa-undo"></i><span>Ajukan Pengembalian</span></a>
                </li>
                <li><a href="user_profile.php" class="active"><i class="fas fa-user-cog"></i><span>Profil
                            Saya</span></a></li>
            </ul>
        </nav>
        <div class="sidebar-footer"><a href="logout.php" class="logout-button"><i
                    class="fas fa-sign-out-alt"></i><span>Keluar</span></a></div>
    </aside>
    <main id="main-content" class="main-content page-fade-in">
        <div class="profile-container">
            <div class="profile-header">
                <div class="profile-avatar"><i class="fas fa-user"></i></div>
                <div class="profile-info">
                    <h2><?php echo htmlspecialchars($current_user['nama_lengkap']); ?></h2>
                    <div class="profile-role"><?php echo htmlspecialchars($current_user['jenis_pengguna']); ?> |
                        <?php echo htmlspecialchars($current_user['role']); ?></div>
                    <div style="color:#888;font-size:0.97rem;">ID Card:
                        <?php echo htmlspecialchars($current_user['id_card']); ?></div>
                </div>
            </div>
            <div class="profile-summary">
                <div class="profile-summary-card">
                    <h3><?php echo $total; ?></h3>
                    <p>Total Peminjaman</p>
                </div>
                <div class="profile-summary-card">
                    <h3><?php echo $approved; ?></h3>
                    <p>Disetujui</p>
                </div>
                <div class="profile-summary-card">
                    <h3><?php echo $pending; ?></h3>
                    <p>Menunggu</p>
                </div>
                <div class="profile-summary-card">
                    <h3><?php echo $rejected; ?></h3>
                    <p>Ditolak</p>
                </div>
            </div>
            <form method="POST" class="profile-form">
                <?php if ($success): ?>
                    <div class="success-message"><i class="fas fa-check-circle"></i> Profil berhasil diperbarui.</div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="error-message"><i class="fas fa-exclamation-circle"></i>
                        <?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <div class="form-group">
                    <label for="nama_lengkap">Nama Lengkap</label>
                    <input type="text" id="nama_lengkap" name="nama_lengkap"
                        value="<?php echo htmlspecialchars($current_user['nama_lengkap']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" value="<?php echo htmlspecialchars($current_user['username']); ?>"
                        readonly style="background:#f4f6fa;">
                </div>
                <div class="form-group">
                    <label for="password">Password Baru <span
                            style="color:#888;font-weight:400;">(Opsional)</span></label>
                    <input type="password" id="password" name="password"
                        placeholder="Kosongkan jika tidak ingin mengubah">
                </div>
                <div class="form-group">
                    <label for="created_at">Tanggal Daftar</label>
                    <input type="text" id="created_at"
                        value="<?php echo htmlspecialchars($current_user['created_at']); ?>" readonly
                        style="background:#f4f6fa;">
                </div>
                <button type="submit" name="update_profile" class="submit-btn"><i class="fas fa-save"></i> Simpan
                    Perubahan</button>
            </form>
        </div>
    </main>
    <script src="script.js"></script>
    <script>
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