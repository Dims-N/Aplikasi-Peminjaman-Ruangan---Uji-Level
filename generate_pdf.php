<?php
// Make sure this file is included from reports.php
if (!isset($stats) || !isset($bookings)) {
    die('File ini hanya dapat diakses melalui reports.php');
}

// Check if TCPDF is already included
if (!class_exists('TCPDF')) {
    // Include TCPDF library
    require_once 'tcpdf/tcpdf.php';
}

// Extend TCPDF to customize header and footer
class MYPDF extends TCPDF
{
    // Page header
    public function Header()
    {
        // Logo
        $image_file = 'logo.png';
        if (file_exists($image_file)) {
            $this->Image($image_file, 10, 10, 30, '', 'PNG', '', 'T', false, 300, '', false, false, 0, false, false, false);
        }

        // Set font
        $this->SetFont('helvetica', 'B', 16);

        // Title
        $this->Cell(0, 15, 'Sistem Peminjaman Ruangan', 0, false, 'C', 0, '', 0, false, 'M', 'M');

        // Line
        $this->Line(10, 25, $this->getPageWidth() - 10, 25);
    }

    // Page footer
    public function Footer()
    {
        // Position at 15 mm from bottom
        $this->SetY(-15);

        // Set font
        $this->SetFont('helvetica', 'I', 8);

        // Page number
        $this->Cell(0, 10, 'Halaman ' . $this->getAliasNumPage() . '/' . $this->getAliasNbPages(), 0, false, 'C', 0, '', 0, false, 'T', 'M');

        // Date
        $this->Cell(0, 10, 'Dicetak pada: ' . date('d/m/Y H:i:s'), 0, false, 'R', 0, '', 0, false, 'T', 'M');
    }
}

// Create new PDF document
$pdf = new MYPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

// Set document information
$pdf->SetCreator('RoomBook System');
$pdf->SetAuthor('Administrator');
$pdf->SetTitle('Laporan Peminjaman Ruangan');
$pdf->SetSubject('Laporan Peminjaman Ruangan');
$pdf->SetKeywords('Laporan, Peminjaman, Ruangan');

// Set default header data
$pdf->SetHeaderData(PDF_HEADER_LOGO, PDF_HEADER_LOGO_WIDTH, PDF_HEADER_TITLE, PDF_HEADER_STRING);

// Set header and footer fonts
$pdf->setHeaderFont(array(PDF_FONT_NAME_MAIN, '', PDF_FONT_SIZE_MAIN));
$pdf->setFooterFont(array(PDF_FONT_NAME_DATA, '', PDF_FONT_SIZE_DATA));

// Set default monospaced font
$pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);

// Set margins
$pdf->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
$pdf->SetHeaderMargin(PDF_MARGIN_HEADER);
$pdf->SetFooterMargin(PDF_MARGIN_FOOTER);

// Set auto page breaks
$pdf->SetAutoPageBreak(TRUE, PDF_MARGIN_BOTTOM);

// Set image scale factor
$pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);

// Add a page
$pdf->AddPage();

// Set font
$pdf->SetFont('helvetica', 'B', 14);

// Report title
$pdf->Cell(0, 10, 'LAPORAN PEMINJAMAN RUANGAN', 0, 1, 'C');

// Report period
$pdf->SetFont('helvetica', '', 12);
$pdf->Cell(0, 10, 'Periode: ' . formatDate($start_date) . ' - ' . formatDate($end_date), 0, 1, 'C');

// Filter information
$pdf->SetFont('helvetica', 'B', 10);
$pdf->Cell(0, 10, 'Informasi Filter:', 0, 1, 'L');

$pdf->SetFont('helvetica', '', 10);
$filter_text = 'Status: ';
if ($status === 'all') {
    $filter_text .= 'Semua Status';
} else {
    $filter_text .= ($status === 'approved' ? 'Disetujui' : ($status === 'pending' ? 'Menunggu' : 'Ditolak'));
}

if (!empty($ruangan_id)) {
    foreach ($rooms as $room) {
        if ($room['ruangan_id'] == $ruangan_id) {
            $filter_text .= ' | Ruangan: ' . $room['nama_ruangan'];
            break;
        }
    }
}

if (!empty($user_id)) {
    foreach ($users as $user) {
        if ($user['user_id'] == $user_id) {
            $filter_text .= ' | Peminjam: ' . $user['nama_lengkap'];
            break;
        }
    }
}

$pdf->Cell(0, 10, $filter_text, 0, 1, 'L');

// Summary statistics
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 10, 'Ringkasan Statistik', 0, 1, 'L');

$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(60, 7, 'Total Peminjaman:', 0, 0, 'L');
$pdf->Cell(30, 7, $stats['total'], 0, 1, 'L');

$pdf->Cell(60, 7, 'Peminjaman Disetujui:', 0, 0, 'L');
$pdf->Cell(30, 7, $stats['approved'] . ' (' . ($stats['total'] > 0 ? round(($stats['approved'] / $stats['total']) * 100) : 0) . '%)', 0, 1, 'L');

$pdf->Cell(60, 7, 'Peminjaman Menunggu:', 0, 0, 'L');
$pdf->Cell(30, 7, $stats['pending'] . ' (' . ($stats['total'] > 0 ? round(($stats['pending'] / $stats['total']) * 100) : 0) . '%)', 0, 1, 'L');

$pdf->Cell(60, 7, 'Peminjaman Ditolak:', 0, 0, 'L');
$pdf->Cell(30, 7, $stats['rejected'] . ' (' . ($stats['total'] > 0 ? round(($stats['rejected'] / $stats['total']) * 100) : 0) . '%)', 0, 1, 'L');

$pdf->Cell(60, 7, 'Ruangan Digunakan:', 0, 0, 'L');
$pdf->Cell(30, 7, $stats['rooms_used'] . ' dari ' . count($rooms), 0, 1, 'L');

$pdf->Cell(60, 7, 'Total Jam Peminjaman:', 0, 0, 'L');
$pdf->Cell(30, 7, $stats['hours_booked'] . ' jam', 0, 1, 'L');

// Add some space
$pdf->Ln(5);

// Top rooms table
if (isset($top_rooms) && count($top_rooms) > 0) {
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 10, 'Ruangan Paling Sering Digunakan', 0, 1, 'L');

    // Table header
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetFillColor(230, 230, 230);
    $pdf->Cell(10, 7, 'No', 1, 0, 'C', 1);
    $pdf->Cell(100, 7, 'Nama Ruangan', 1, 0, 'C', 1);
    $pdf->Cell(40, 7, 'Jumlah Peminjaman', 1, 0, 'C', 1);
    $pdf->Cell(30, 7, 'Persentase', 1, 1, 'C', 1);

    // Table data
    $pdf->SetFont('helvetica', '', 10);
    foreach ($top_rooms as $index => $room) {
        $pdf->Cell(10, 7, $index + 1, 1, 0, 'C');
        $pdf->Cell(100, 7, $room['nama_ruangan'], 1, 0, 'L');
        $pdf->Cell(40, 7, $room['booking_count'], 1, 0, 'C');
        $pdf->Cell(30, 7, ($stats['total'] > 0 ? round(($room['booking_count'] / $stats['total']) * 100) : 0) . '%', 1, 1, 'C');
    }

    // Add some space
    $pdf->Ln(5);
}

// Detailed bookings table
if (count($bookings) > 0) {
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 10, 'Detail Peminjaman Ruangan', 0, 1, 'L');

    // Table header
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetFillColor(230, 230, 230);
    $pdf->Cell(15, 7, 'ID', 1, 0, 'C', 1);
    $pdf->Cell(40, 7, 'Peminjam', 1, 0, 'C', 1);
    $pdf->Cell(40, 7, 'Ruangan', 1, 0, 'C', 1);
    $pdf->Cell(25, 7, 'Tanggal', 1, 0, 'C', 1);
    $pdf->Cell(35, 7, 'Waktu', 1, 0, 'C', 1);
    $pdf->Cell(15, 7, 'Durasi', 1, 0, 'C', 1);
    $pdf->Cell(20, 7, 'Status', 1, 1, 'C', 1);

    // Table data
    $pdf->SetFont('helvetica', '', 9);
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

        $pdf->Cell(15, 7, 'B' . str_pad($booking['peminjaman_id'], 3, '0', STR_PAD_LEFT), 1, 0, 'C');
        $pdf->Cell(40, 7, $booking['nama_lengkap'], 1, 0, 'L');
        $pdf->Cell(40, 7, $booking['nama_ruangan'], 1, 0, 'L');
        $pdf->Cell(25, 7, formatDate($booking['tanggal']), 1, 0, 'C');
        $pdf->Cell(35, 7, formatTime($booking['waktu_mulai']) . ' - ' . formatTime($booking['waktu_selesai']), 1, 0, 'C');
        $pdf->Cell(15, 7, $booking['durasi_pinjam'] . ' jam', 1, 0, 'C');
        $pdf->Cell(20, 7, $status_text, 1, 1, 'C');
    }
} else {
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 10, 'Detail Peminjaman Ruangan', 0, 1, 'L');

    $pdf->SetFont('helvetica', 'I', 10);
    $pdf->Cell(0, 10, 'Tidak ada data peminjaman yang sesuai dengan filter yang dipilih.', 0, 1, 'C');
}

// Output the PDF
$pdf->Output('laporan_peminjaman_' . date('Y-m-d') . '.pdf', 'I');