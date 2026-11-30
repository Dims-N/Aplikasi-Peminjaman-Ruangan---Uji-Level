<?php
require_once 'config.php';
requireAdmin(); // Hanya admin yang bisa mengakses halaman ini

// Get current user info
$current_user = getUserInfo($_SESSION['user_id']);

// Set default date range (current month)
$default_start_date = date('Y-m-01'); // First day of current month
$default_end_date = date('Y-m-t'); // Last day of current month

// Get filter parameters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : $default_start_date;
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : $default_end_date;
$status = isset($_GET['status']) ? $_GET['status'] : 'all';
$ruangan_id = isset($_GET['ruangan_id']) ? $_GET['ruangan_id'] : '';
$user_id = isset($_GET['user_id']) ? $_GET['user_id'] : '';

// Validate dates
if (!validateDate($start_date) || !validateDate($end_date)) {
    $start_date = $default_start_date;
    $end_date = $default_end_date;
}

// Make sure end_date is not before start_date
if (strtotime($end_date) < strtotime($start_date)) {
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// Build query conditions (prefixed with pr. to prevent ambiguous column errors in JOIN queries)
$conditions = ["pr.tanggal BETWEEN ? AND ?"];
$params = [$start_date, $end_date];

if ($status !== 'all') {
    $conditions[] = "pr.status = ?";
    $params[] = $status;
}

if (!empty($ruangan_id)) {
    $conditions[] = "pr.ruangan_id = ?";
    $params[] = $ruangan_id;
}

if (!empty($user_id)) {
    $conditions[] = "pr.user_id = ?";
    $params[] = $user_id;
}

$where_clause = implode(" AND ", $conditions);

// Get summary statistics
$stats = [
    'total' => 0,
    'approved' => 0,
    'pending' => 0,
    'rejected' => 0,
    'rooms_used' => 0,
    'users' => 0,
    'hours_booked' => 0
];

// Total bookings
$stmt = $pdo->prepare("SELECT COUNT(*) as count FROM peminjaman_ruangan pr WHERE $where_clause");
$stmt->execute($params);
$stats['total'] = $stmt->fetch()['count'];

// Bookings by status
$stmt = $pdo->prepare("SELECT pr.status, COUNT(*) as count FROM peminjaman_ruangan pr WHERE $where_clause GROUP BY pr.status");
$stmt->execute($params);
$status_counts = $stmt->fetchAll();

foreach ($status_counts as $count) {
    $stats[$count['status']] = $count['count'];
}

// Number of unique rooms used
$stmt = $pdo->prepare("SELECT COUNT(DISTINCT pr.ruangan_id) as count FROM peminjaman_ruangan pr WHERE $where_clause");
$stmt->execute($params);
$stats['rooms_used'] = $stmt->fetch()['count'];

// Number of unique users
$stmt = $pdo->prepare("SELECT COUNT(DISTINCT pr.user_id) as count FROM peminjaman_ruangan pr WHERE $where_clause");
$stmt->execute($params);
$stats['users'] = $stmt->fetch()['count'];

// Total hours booked
$stmt = $pdo->prepare("SELECT SUM(pr.durasi_pinjam) as total_hours FROM peminjaman_ruangan pr WHERE $where_clause");
$stmt->execute($params);
$result = $stmt->fetch();
$stats['hours_booked'] = $result['total_hours'] ? $result['total_hours'] : 0;

// Get detailed booking data
$stmt = $pdo->prepare("
    SELECT pr.*, u.nama_lengkap, r.nama_ruangan 
    FROM peminjaman_ruangan pr 
    JOIN users u ON pr.user_id = u.user_id 
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id 
    WHERE $where_clause
    ORDER BY pr.tanggal DESC, pr.waktu_mulai DESC
");
$stmt->execute($params);
$bookings = $stmt->fetchAll();

// Get rooms for filter
$stmt = $pdo->query("SELECT ruangan_id, nama_ruangan FROM ruangan ORDER BY nama_ruangan");
$rooms = $stmt->fetchAll();

// Get users for filter
$stmt = $pdo->query("SELECT user_id, nama_lengkap FROM users ORDER BY nama_lengkap");
$users = $stmt->fetchAll();

// Function to validate date format
function validateDate($date, $format = 'Y-m-d')
{
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

// Get most used rooms
$stmt = $pdo->prepare("
    SELECT r.nama_ruangan, COUNT(pr.peminjaman_id) as booking_count 
    FROM peminjaman_ruangan pr 
    JOIN ruangan r ON pr.ruangan_id = r.ruangan_id 
    WHERE $where_clause
    GROUP BY pr.ruangan_id 
    ORDER BY booking_count DESC 
    LIMIT 5
");
$stmt->execute($params);
$top_rooms = $stmt->fetchAll();

// Pastikan $top_rooms tidak null
if (!$top_rooms) {
    $top_rooms = [];
}

// Handle Excel export
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    // Include the Excel generation code
    include 'generate_excel.php';
    exit;
}

// Handle PDF export
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    // Include the PDF generation code
    include 'generate_pdf.php';
    exit;
}

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    // Set headers for CSV download
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="laporan_peminjaman_' . date('Y-m-d') . '.csv"');

    // Create output stream
    $output = fopen('php://output', 'w');

    // Add UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // Add CSV header
    fputcsv($output, ['ID', 'Peminjam', 'Ruangan', 'Tanggal', 'Waktu Mulai', 'Waktu Selesai', 'Durasi (jam)', 'Status']);

    // Add data rows
    foreach ($bookings as $booking) {
        $status_text = '';
        switch ($booking['status']) {
            case 'approved':
                $status_text = 'Disetujui';
                break;
            case 'pending':
                $status_text = 'Menunggu';
                break;
            case 'rejected':
                $status_text = 'Ditolak';
                break;
            default:
                $status_text = ucfirst($booking['status']);
        }

        fputcsv($output, [
            'B' . str_pad($booking['peminjaman_id'], 3, '0', STR_PAD_LEFT),
            $booking['nama_lengkap'],
            $booking['nama_ruangan'],
            formatDate($booking['tanggal']),
            formatTime($booking['waktu_mulai']),
            formatTime($booking['waktu_selesai']),
            $booking['durasi_pinjam'],
            $status_text
        ]);
    }

    fclose($output);
    exit;
}

// Get bookings by day of week
$stmt = $pdo->prepare("
    SELECT DAYOFWEEK(pr.tanggal) as day_num, COUNT(*) as count 
    FROM peminjaman_ruangan pr
    WHERE $where_clause
    GROUP BY day_num 
    ORDER BY day_num
");
$stmt->execute($params);
$bookings_by_day = $stmt->fetchAll();

// Initialize days array
$days_of_week = [
    1 => 'Minggu',
    2 => 'Senin',
    3 => 'Selasa',
    4 => 'Rabu',
    5 => 'Kamis',
    6 => 'Jumat',
    7 => 'Sabtu'
];

$bookings_by_day_data = [];
foreach ($days_of_week as $day_num => $day_name) {
    $bookings_by_day_data[$day_name] = 0;
}

// Fill in the data
foreach ($bookings_by_day as $day_data) {
    $day_name = $days_of_week[$day_data['day_num']];
    $bookings_by_day_data[$day_name] = (int)$day_data['count'];
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Peminjaman - Sistem Peminjaman Ruangan</title>
    <link rel="stylesheet" href="styles.css">
    <!-- Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
    /* Additional styles for reports page */
    .filter-form {
        background-color: var(--card-bg);
        border-radius: var(--radius);
        border: 1px solid var(--border-color);
        padding: 1.5rem;
        margin-bottom: 1.5rem;
        box-shadow: var(--shadow-sm);
    }

    .filter-form-title {
        font-size: 1rem;
        font-weight: 600;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .filter-form-title i {
        color: var(--text-secondary);
    }

    .filter-form-row {
        display: grid;
        grid-template-columns: repeat(1, 1fr);
        gap: 1rem;
        margin-bottom: 1rem;
    }

    .filter-form-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .filter-form-group label {
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--text-primary);
    }

    .filter-form-group select,
    .filter-form-group input {
        padding: 0.75rem 1rem;
        border: 1px solid var(--border-color);
        border-radius: var(--radius);
        font-size: 0.875rem;
        outline: none;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .filter-form-group select:focus,
    .filter-form-group input:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
    }

    .filter-form-buttons {
        display: flex;
        gap: 0.75rem;
        margin-top: 1rem;
    }

    .filter-btn {
        padding: 0.75rem 1rem;
        border-radius: var(--radius);
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        transition: background-color 0.2s;
    }

    .apply-btn {
        background-color: var(--primary-color);
        color: white;
        border: none;
    }

    .apply-btn:hover {
        background-color: var(--primary-hover);
    }

    .reset-btn {
        background-color: #f3f4f6;
        color: var(--text-primary);
        border: 1px solid var(--border-color);
    }

    .reset-btn:hover {
        background-color: #e5e7eb;
    }

    .export-btn {
        background-color: #10b981;
        color: white;
        border: none;
        text-decoration: none;
    }

    .export-btn:hover {
        background-color: #059669;
    }

    .export-csv-btn {
        background-color: #f59e0b;
        color: white;
        border: none;
        text-decoration: none;
    }

    .export-csv-btn:hover {
        background-color: #d97706;
    }

    .export-excel-btn {
        background-color: #16a34a;
        color: white;
        border: none;
        text-decoration: none;
    }

    .export-excel-btn:hover {
        background-color: #15803d;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .stats-card {
        background-color: var(--card-bg);
        border-radius: var(--radius);
        border: 1px solid var(--border-color);
        padding: 1.5rem;
        box-shadow: var(--shadow-sm);
        display: flex;
        flex-direction: column;
    }

    .stats-card-title {
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--text-secondary);
        margin-bottom: 0.5rem;
    }

    .stats-card-value {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--text-primary);
    }

    .stats-card-subtitle {
        font-size: 0.75rem;
        color: var(--text-secondary);
        margin-top: 0.25rem;
    }

    .charts-grid {
        display: grid;
        grid-template-columns: repeat(1, 1fr);
        gap: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .chart-card {
        background-color: var(--card-bg);
        border-radius: var(--radius);
        border: 1px solid var(--border-color);
        padding: 1.5rem;
        box-shadow: var(--shadow-sm);
    }

    .chart-card-title {
        font-size: 1rem;
        font-weight: 600;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .chart-card-title i {
        color: var(--text-secondary);
    }

    .chart-container {
        position: relative;
        height: 300px;
        width: 100%;
    }

    .report-table {
        background-color: var(--card-bg);
        border-radius: var(--radius);
        border: 1px solid var(--border-color);
        box-shadow: var(--shadow-sm);
        margin-bottom: 1.5rem;
    }

    .report-table-header {
        padding: 1.5rem;
        border-bottom: 1px solid var(--border-color);
    }

    .report-table-title {
        font-size: 1rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .report-table-title i {
        color: var(--text-secondary);
    }

    .report-table-subtitle {
        font-size: 0.875rem;
        color: var(--text-secondary);
        margin-top: 0.25rem;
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

    @media (min-width: 640px) {
        .filter-form-row {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (min-width: 768px) {
        .filter-form-row {
            grid-template-columns: repeat(3, 1fr);
        }

        .charts-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (min-width: 1024px) {
        .stats-grid {
            grid-template-columns: repeat(4, 1fr);
        }

        .filter-form-row {
            grid-template-columns: repeat(5, 1fr);
        }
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
                    <a href="reports.php" class="active">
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
            <h1>Laporan Peminjaman Ruangan</h1>
            <p>Lihat dan analisis data peminjaman ruangan</p>
        </div>

        <!-- Filter Form -->
        <form method="GET" class="filter-form">
            <h3 class="filter-form-title">
                <i class="fas fa-filter"></i>
                Filter Laporan
            </h3>

            <div class="filter-form-row">
                <div class="filter-form-group">
                    <label for="start_date">Tanggal Mulai</label>
                    <input type="date" id="start_date" name="start_date"
                        value="<?php echo htmlspecialchars($start_date); ?>">
                </div>

                <div class="filter-form-group">
                    <label for="end_date">Tanggal Akhir</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                </div>

                <div class="filter-form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>Semua Status</option>
                        <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Menunggu</option>
                        <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Disetujui
                        </option>
                        <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Ditolak
                        </option>
                    </select>
                </div>

                <div class="filter-form-group">
                    <label for="ruangan_id">Ruangan</label>
                    <select id="ruangan_id" name="ruangan_id">
                        <option value="">Semua Ruangan</option>
                        <?php foreach ($rooms as $room): ?>
                        <option value="<?php echo $room['ruangan_id']; ?>"
                            <?php echo $ruangan_id == $room['ruangan_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($room['nama_ruangan']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-form-group">
                    <label for="user_id">Peminjam</label>
                    <select id="user_id" name="user_id">
                        <option value="">Semua Peminjam</option>
                        <?php foreach ($users as $user): ?>
                        <option value="<?php echo $user['user_id']; ?>"
                            <?php echo $user_id == $user['user_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($user['nama_lengkap']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="filter-form-buttons">
                <button type="submit" class="filter-btn apply-btn">
                    <i class="fas fa-search"></i>
                    Terapkan Filter
                </button>

                <a href="reports.php" class="filter-btn reset-btn">
                    <i class="fas fa-undo"></i>
                    Reset Filter
                </a>

                <a href="<?php echo $_SERVER['REQUEST_URI'] . (strpos($_SERVER['REQUEST_URI'], '?') !== false ? '&' : '?') . 'export=pdf'; ?>"
                    class="filter-btn export-btn" target="_blank">
                    <i class="fas fa-file-pdf"></i>
                    Export PDF
                </a>

                <a href="<?php echo $_SERVER['REQUEST_URI'] . (strpos($_SERVER['REQUEST_URI'], '?') !== false ? '&' : '?') . 'export=excel'; ?>"
                    class="filter-btn export-excel-btn">
                    <i class="fas fa-file-excel"></i>
                    Export Excel
                </a>
            </div>
        </form>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stats-card">
                <span class="stats-card-title">Total Peminjaman</span>
                <span class="stats-card-value"><?php echo $stats['total']; ?></span>
                <span class="stats-card-subtitle">Periode <?php echo formatDate($start_date); ?> -
                    <?php echo formatDate($end_date); ?></span>
            </div>

            <div class="stats-card">
                <span class="stats-card-title">Peminjaman Disetujui</span>
                <span class="stats-card-value"><?php echo $stats['approved']; ?></span>
                <span
                    class="stats-card-subtitle"><?php echo $stats['total'] > 0 ? round(($stats['approved'] / $stats['total']) * 100) : 0; ?>%
                    dari total peminjaman</span>
            </div>

            <div class="stats-card">
                <span class="stats-card-title">Ruangan Digunakan</span>
                <span class="stats-card-value"><?php echo $stats['rooms_used']; ?></span>
                <span class="stats-card-subtitle">Dari total <?php echo count($rooms); ?> ruangan</span>
            </div>

            <div class="stats-card">
                <span class="stats-card-title">Total Jam Peminjaman</span>
                <span class="stats-card-value"><?php echo $stats['hours_booked']; ?></span>
                <span class="stats-card-subtitle">Jam penggunaan ruangan</span>
            </div>
        </div>

        <!-- Charts -->
        <div class="charts-grid">
            <!-- Status Distribution Chart -->
            <div class="chart-card">
                <h3 class="chart-card-title">
                    <i class="fas fa-chart-pie"></i>
                    Distribusi Status Peminjaman
                </h3>
                <div class="chart-container">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>

            <!-- Bookings by Day of Week Chart -->
            <div class="chart-card">
                <h3 class="chart-card-title">
                    <i class="fas fa-chart-bar"></i>
                    Peminjaman Berdasarkan Hari
                </h3>
                <div class="chart-container">
                    <canvas id="dayOfWeekChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Rooms Table -->
        <div class="report-table">
            <div class="report-table-header">
                <h3 class="report-table-title">
                    <i class="fas fa-star"></i>
                    Ruangan Paling Sering Digunakan
                </h3>
                <p class="report-table-subtitle">Ruangan dengan jumlah peminjaman terbanyak</p>
            </div>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Ruangan</th>
                            <th>Jumlah Peminjaman</th>
                            <th>Persentase</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($top_rooms) > 0): ?>
                        <?php foreach ($top_rooms as $index => $room): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td><?php echo htmlspecialchars($room['nama_ruangan']); ?></td>
                            <td><?php echo $room['booking_count']; ?></td>
                            <td><?php echo $stats['total'] > 0 ? round(($room['booking_count'] / $stats['total']) * 100) : 0; ?>%
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php else: ?>
                        <tr>
                            <td colspan="4" class="text-center">Tidak ada data peminjaman ruangan</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Detailed Bookings Table -->
        <div class="report-table">
            <div class="report-table-header">
                <h3 class="report-table-title">
                    <i class="fas fa-list"></i>
                    Detail Peminjaman Ruangan
                </h3>
                <p class="report-table-subtitle">
                    Menampilkan <?php echo count($bookings); ?> peminjaman untuk periode
                    <?php echo formatDate($start_date); ?> - <?php echo formatDate($end_date); ?>
                </p>
            </div>

            <?php if (count($bookings) > 0): ?>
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
                    <tbody>
                        <?php foreach ($bookings as $booking): ?>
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
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-search"></i>
                <h3>Tidak ada data peminjaman</h3>
                <p>Tidak ada peminjaman ruangan yang sesuai dengan filter yang dipilih.</p>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="script.js"></script>
    <script>
    // Status Distribution Chart
    const statusCtx = document.getElementById('statusChart').getContext('2d');
    const statusChart = new Chart(statusCtx, {
        type: 'pie',
        data: {
            labels: ['Disetujui', 'Menunggu', 'Ditolak'],
            datasets: [{
                data: [
                    <?php echo $stats['approved']; ?>,
                    <?php echo $stats['pending']; ?>,
                    <?php echo $stats['rejected']; ?>
                ],
                backgroundColor: [
                    '#22c55e', // green
                    '#f59e0b', // yellow
                    '#ef4444' // red
                ],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right',
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.raw || 0;
                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                            const percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                            return `${label}: ${value} (${percentage}%)`;
                        }
                    }
                }
            }
        }
    });

    // Day of Week Chart
    const dayOfWeekCtx = document.getElementById('dayOfWeekChart').getContext('2d');
    const dayOfWeekChart = new Chart(dayOfWeekCtx, {
        type: 'bar',
        data: {
            labels: Object.keys(<?php echo json_encode($bookings_by_day_data); ?>),
            datasets: [{
                label: 'Jumlah Peminjaman',
                data: Object.values(<?php echo json_encode($bookings_by_day_data); ?>),
                backgroundColor: '#3b82f6',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0
                    }
                }
            }
        }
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