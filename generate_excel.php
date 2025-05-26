<?php
// Make sure this file is included from reports.php
if (!isset($stats) || !isset($bookings)) {
    die('File ini hanya dapat diakses melalui reports.php');
}

// Require composer autoload if available, otherwise include PhpSpreadsheet directly
if (file_exists('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    // Fallback jika tidak menggunakan Composer
    require_once 'PhpSpreadsheet/src/Bootstrap.php';
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

// Create new Spreadsheet object
$spreadsheet = new Spreadsheet();

// Set document properties
$spreadsheet->getProperties()
    ->setCreator('RoomBook System')
    ->setLastModifiedBy('Administrator')
    ->setTitle('Laporan Peminjaman Ruangan')
    ->setSubject('Laporan Peminjaman Ruangan')
    ->setDescription('Laporan peminjaman ruangan periode ' . formatDate($start_date) . ' - ' . formatDate($end_date))
    ->setKeywords('laporan peminjaman ruangan')
    ->setCategory('Laporan');

// ===== SHEET 1: RINGKASAN =====
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Ringkasan');

// Set header style
$headerStyle = [
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF'],
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER,
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => '3B82F6'], // Primary color
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => 'D1D5DB'],
        ],
    ],
];

// Set data style
$dataStyle = [
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => 'D1D5DB'],
        ],
    ],
    'alignment' => [
        'vertical' => Alignment::VERTICAL_CENTER,
    ],
];

// Set title style
$titleStyle = [
    'font' => [
        'bold' => true,
        'size' => 16,
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
    ],
];

// Set subtitle style
$subtitleStyle = [
    'font' => [
        'bold' => true,
        'size' => 12,
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
    ],
];

// Set section title style
$sectionTitleStyle = [
    'font' => [
        'bold' => true,
        'size' => 12,
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => 'F3F4F6'],
    ],
    'borders' => [
        'bottom' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => 'D1D5DB'],
        ],
    ],
];

// Set column widths
$sheet->getColumnDimension('A')->setWidth(5);
$sheet->getColumnDimension('B')->setWidth(25);
$sheet->getColumnDimension('C')->setWidth(25);
$sheet->getColumnDimension('D')->setWidth(15);
$sheet->getColumnDimension('E')->setWidth(20);
$sheet->getColumnDimension('F')->setWidth(15);
$sheet->getColumnDimension('G')->setWidth(15);

// Title and subtitle
$sheet->setCellValue('A1', 'LAPORAN PEMINJAMAN RUANGAN');
$sheet->mergeCells('A1:G1');
$sheet->getStyle('A1')->applyFromArray($titleStyle);

$sheet->setCellValue('A2', 'Periode: ' . formatDate($start_date) . ' - ' . formatDate($end_date));
$sheet->mergeCells('A2:G2');
$sheet->getStyle('A2')->applyFromArray($subtitleStyle);

// Filter information
$sheet->setCellValue('A4', 'Informasi Filter:');
$sheet->mergeCells('A4:G4');
$sheet->getStyle('A4')->applyFromArray($sectionTitleStyle);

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

$sheet->setCellValue('A5', $filter_text);
$sheet->mergeCells('A5:G5');

// Summary statistics
$sheet->setCellValue('A7', 'Ringkasan Statistik');
$sheet->mergeCells('A7:G7');
$sheet->getStyle('A7')->applyFromArray($sectionTitleStyle);

$sheet->setCellValue('A8', 'Total Peminjaman:');
$sheet->setCellValue('C8', $stats['total']);

$sheet->setCellValue('A9', 'Peminjaman Disetujui:');
$sheet->setCellValue('C9', $stats['approved'] . ' (' . ($stats['total'] > 0 ? round(($stats['approved'] / $stats['total']) * 100) : 0) . '%)');

$sheet->setCellValue('A10', 'Peminjaman Menunggu:');
$sheet->setCellValue('C10', $stats['pending'] . ' (' . ($stats['total'] > 0 ? round(($stats['pending'] / $stats['total']) * 100) : 0) . '%)');

$sheet->setCellValue('A11', 'Peminjaman Ditolak:');
$sheet->setCellValue('C11', $stats['rejected'] . ' (' . ($stats['total'] > 0 ? round(($stats['rejected'] / $stats['total']) * 100) : 0) . '%)');

$sheet->setCellValue('A12', 'Ruangan Digunakan:');
$sheet->setCellValue('C12', $stats['rooms_used'] . ' dari ' . count($rooms));

$sheet->setCellValue('A13', 'Total Jam Peminjaman:');
$sheet->setCellValue('C13', $stats['hours_booked'] . ' jam');

// Top rooms table
if (isset($top_rooms) && count($top_rooms) > 0) {
    $sheet->setCellValue('A15', 'Ruangan Paling Sering Digunakan');
    $sheet->mergeCells('A15:G15');
    $sheet->getStyle('A15')->applyFromArray($sectionTitleStyle);

    // Table header
    $sheet->setCellValue('A16', 'No');
    $sheet->setCellValue('B16', 'Nama Ruangan');
    $sheet->setCellValue('C16', 'Jumlah Peminjaman');
    $sheet->setCellValue('D16', 'Persentase');
    $sheet->getStyle('A16:D16')->applyFromArray($headerStyle);

    // Table data
    $row = 17;
    foreach ($top_rooms as $index => $room) {
        $sheet->setCellValue('A' . $row, $index + 1);
        $sheet->setCellValue('B' . $row, $room['nama_ruangan']);
        $sheet->setCellValue('C' . $row, $room['booking_count']);
        $sheet->setCellValue('D' . $row, ($stats['total'] > 0 ? round(($room['booking_count'] / $stats['total']) * 100) : 0) . '%');
        $sheet->getStyle('A' . $row . ':D' . $row)->applyFromArray($dataStyle);
        $row++;
    }
}

// ===== SHEET 2: DETAIL PEMINJAMAN =====
$spreadsheet->createSheet();
$spreadsheet->setActiveSheetIndex(1);
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Detail Peminjaman');

// Set column widths
$sheet->getColumnDimension('A')->setWidth(8);
$sheet->getColumnDimension('B')->setWidth(25);
$sheet->getColumnDimension('C')->setWidth(25);
$sheet->getColumnDimension('D')->setWidth(15);
$sheet->getColumnDimension('E')->setWidth(20);
$sheet->getColumnDimension('F')->setWidth(10);
$sheet->getColumnDimension('G')->setWidth(15);

// Title
$sheet->setCellValue('A1', 'DETAIL PEMINJAMAN RUANGAN');
$sheet->mergeCells('A1:G1');
$sheet->getStyle('A1')->applyFromArray($titleStyle);

$sheet->setCellValue('A2', 'Periode: ' . formatDate($start_date) . ' - ' . formatDate($end_date));
$sheet->mergeCells('A2:G2');
$sheet->getStyle('A2')->applyFromArray($subtitleStyle);

// Table header
$sheet->setCellValue('A4', 'ID');
$sheet->setCellValue('B4', 'Peminjam');
$sheet->setCellValue('C4', 'Ruangan');
$sheet->setCellValue('D4', 'Tanggal');
$sheet->setCellValue('E4', 'Waktu');
$sheet->setCellValue('F4', 'Durasi');
$sheet->setCellValue('G4', 'Status');
$sheet->getStyle('A4:G4')->applyFromArray($headerStyle);

// Table data
if (count($bookings) > 0) {
    $row = 5;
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

        $sheet->setCellValue('A' . $row, 'B' . str_pad($booking['peminjaman_id'], 3, '0', STR_PAD_LEFT));
        $sheet->setCellValue('B' . $row, $booking['nama_lengkap']);
        $sheet->setCellValue('C' . $row, $booking['nama_ruangan']);
        $sheet->setCellValue('D' . $row, formatDate($booking['tanggal']));
        $sheet->setCellValue('E' . $row, formatTime($booking['waktu_mulai']) . ' - ' . formatTime($booking['waktu_selesai']));
        $sheet->setCellValue('F' . $row, $booking['durasi_pinjam'] . ' jam');
        $sheet->setCellValue('G' . $row, $status_text);

        // Apply status color
        $statusColor = '';
        switch ($booking['status']) {
            case 'approved':
                $statusColor = '22C55E';
                break; // green
            case 'pending':
                $statusColor = 'F59E0B';
                break; // yellow
            case 'rejected':
                $statusColor = 'EF4444';
                break; // red
        }

        $sheet->getStyle('G' . $row)->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $statusColor],
            ],
            'font' => [
                'color' => ['rgb' => 'FFFFFF'],
            ],
        ]);

        $sheet->getStyle('A' . $row . ':G' . $row)->applyFromArray($dataStyle);
        $row++;
    }

    // Add autofilter
    $sheet->setAutoFilter('A4:G' . ($row - 1));

    // Freeze panes
    $sheet->freezePane('A5');
} else {
    $sheet->setCellValue('A5', 'Tidak ada data peminjaman yang sesuai dengan filter yang dipilih.');
    $sheet->mergeCells('A5:G5');
    $sheet->getStyle('A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
}

// ===== SHEET 3: GRAFIK =====
$spreadsheet->createSheet();
$spreadsheet->setActiveSheetIndex(2);
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Grafik');

// Title
$sheet->setCellValue('A1', 'GRAFIK PEMINJAMAN RUANGAN');
$sheet->mergeCells('A1:G1');
$sheet->getStyle('A1')->applyFromArray($titleStyle);

$sheet->setCellValue('A2', 'Periode: ' . formatDate($start_date) . ' - ' . formatDate($end_date));
$sheet->mergeCells('A2:G2');
$sheet->getStyle('A2')->applyFromArray($subtitleStyle);

// Status distribution data
$sheet->setCellValue('A4', 'Status');
$sheet->setCellValue('B4', 'Jumlah');
$sheet->getStyle('A4:B4')->applyFromArray($headerStyle);

$sheet->setCellValue('A5', 'Disetujui');
$sheet->setCellValue('B5', $stats['approved']);
$sheet->getStyle('A5')->applyFromArray([
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => '22C55E'], // green
    ],
]);

$sheet->setCellValue('A6', 'Menunggu');
$sheet->setCellValue('B6', $stats['pending']);
$sheet->getStyle('A6')->applyFromArray([
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => 'F59E0B'], // yellow
    ],
]);

$sheet->setCellValue('A7', 'Ditolak');
$sheet->setCellValue('B7', $stats['rejected']);
$sheet->getStyle('A7')->applyFromArray([
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => 'EF4444'], // red
    ],
]);

// Inisialisasi default jika belum ada data
if (!isset($bookings_by_day_data) || !is_array($bookings_by_day_data)) {
    $days_of_week = [
        'Minggu',
        'Senin',
        'Selasa',
        'Rabu',
        'Kamis',
        'Jumat',
        'Sabtu'
    ];
    $bookings_by_day_data = [];
    foreach ($days_of_week as $day) {
        $bookings_by_day_data[$day] = 0;
    }
}

$sheet->getStyle('A5:B7')->applyFromArray($dataStyle);

// Day of week data
$sheet->setCellValue('D4', 'Hari');
$sheet->setCellValue('E4', 'Jumlah Peminjaman');
$sheet->getStyle('D4:E4')->applyFromArray($headerStyle);

$row = 5;
foreach ($bookings_by_day_data as $day => $count) {
    $sheet->setCellValue('D' . $row, $day);
    $sheet->setCellValue('E' . $row, $count);
    $sheet->getStyle('D' . $row . ':E' . $row)->applyFromArray($dataStyle);
    $row++;
}

// Create pie chart for status distribution
$dataSeriesLabels = [
    new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, 'Grafik!$A$5:$A$7', null, 3),
];
$dataSeriesValues = [
    new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, 'Grafik!$B$5:$B$7', null, 3),
];
$dataSeries = new DataSeries(
    DataSeries::TYPE_PIECHART,
    null,
    range(0, count($dataSeriesValues) - 1),
    $dataSeriesLabels,
    [],
    $dataSeriesValues
);
$plotArea = new PlotArea(null, [$dataSeries]);
$legend = new Legend(Legend::POSITION_RIGHT, null, false);
$title = new Title('Distribusi Status Peminjaman');

$chart = new Chart(
    'chart1',
    $title,
    $legend,
    $plotArea
);
$chart->setTopLeftPosition('A10');
$chart->setBottomRightPosition('C25');
$sheet->addChart($chart);

// Create bar chart for day of week
$dataSeriesLabels2 = [
    new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, 'Grafik!$D$4', null, 1),
];
$xAxisTickValues = [
    new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, 'Grafik!$D$5:$D$11', null, 7),
];
$dataSeriesValues2 = [
    new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, 'Grafik!$E$5:$E$11', null, 7),
];
$dataSeries2 = new DataSeries(
    DataSeries::TYPE_BARCHART,
    DataSeries::GROUPING_STANDARD,
    range(0, count($dataSeriesValues2) - 1),
    $dataSeriesLabels2,
    $xAxisTickValues,
    $dataSeriesValues2
);
$plotArea2 = new PlotArea(null, [$dataSeries2]);
$legend2 = new Legend(Legend::POSITION_TOP, null, false);
$title2 = new Title('Peminjaman Berdasarkan Hari');

$chart2 = new Chart(
    'chart2',
    $title2,
    $legend2,
    $plotArea2
);
$chart2->setTopLeftPosition('D10');
$chart2->setBottomRightPosition('G25');
$sheet->addChart($chart2);

// Set active sheet to first sheet
$spreadsheet->setActiveSheetIndex(0);

// Create writer and output file
$writer = new Xlsx($spreadsheet);

// Set headers for Excel download
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="laporan_peminjaman_' . date('Y-m-d') . '.xlsx"');
header('Cache-Control: max-age=0');

// Save to PHP output
$writer->save('php://output');
exit;