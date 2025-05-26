<?php
// Script untuk mengunduh dan menginstal PhpSpreadsheet tanpa Composer

// Buat direktori untuk PhpSpreadsheet
if (!file_exists('PhpSpreadsheet')) {
    mkdir('PhpSpreadsheet', 0777, true);
    mkdir('PhpSpreadsheet/src', 0777, true);
}

// Buat file Bootstrap.php sederhana
$bootstrap_content = <<<'EOT'
<?php
// Fallback autoloader for PhpSpreadsheet
spl_autoload_register(function ($class) {
    // Hanya load class dari namespace PhpOffice\PhpSpreadsheet
    if (strpos($class, 'PhpOffice\\PhpSpreadsheet') === 0) {
        // Convert namespace to path
        $path = str_replace('\\', DIRECTORY_SEPARATOR, $class);
        $path = str_replace('PhpOffice' . DIRECTORY_SEPARATOR . 'PhpSpreadsheet', 'PhpSpreadsheet' . DIRECTORY_SEPARATOR . 'src', $path);
        $file = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . $path . '.php';
        
        if (file_exists($file)) {
            require $file;
            return true;
        }
    }
    return false;
});

// Pesan untuk administrator
echo '<div style="background-color: #f8d7da; color: #721c24; padding: 15px; margin: 20px; border-radius: 5px; border: 1px solid #f5c6cb;">';
echo '<h3>PhpSpreadsheet Fallback Loader</h3>';
echo '<p>Ini adalah loader fallback sederhana untuk PhpSpreadsheet. Untuk penggunaan produksi, sangat disarankan untuk menginstal PhpSpreadsheet melalui Composer.</p>';
echo '<p>Jalankan perintah berikut di terminal:</p>';
echo '<pre>composer require phpoffice/phpspreadsheet</pre>';
echo '<p>Atau unduh dari <a href="https://github.com/PHPOffice/PhpSpreadsheet" target="_blank">GitHub</a>.</p>';
echo '</div>';
EOT;

file_put_contents('PhpSpreadsheet/src/Bootstrap.php', $bootstrap_content);

// Buat file informasi
$info_content = <<<'EOT'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PhpSpreadsheet Installation</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 4px;
        }
        .alert-info {
            color: #0c5460;
            background-color: #d1ecf1;
            border-color: #bee5eb;
        }
        .alert-warning {
            color: #856404;
            background-color: #fff3cd;
            border-color: #ffeeba;
        }
        code {
            background-color: #f8f9fa;
            padding: 2px 4px;
            border-radius: 4px;
        }
        pre {
            background-color: #f8f9fa;
            padding: 10px;
            border-radius: 4px;
            overflow-x: auto;
        }
    </style>
</head>
<body>
    <h1>PhpSpreadsheet Installation</h1>
    
    <div class="alert alert-info">
        <h3>Placeholder Files Created</h3>
        <p>Placeholder files for PhpSpreadsheet have been created. However, these are not functional files.</p>
    </div>
    
    <div class="alert alert-warning">
        <h3>Important: Install PhpSpreadsheet</h3>
        <p>To use the Excel export feature, you need to install PhpSpreadsheet properly. There are two ways to do this:</p>
        
        <h4>Option 1: Using Composer (Recommended)</h4>
        <p>Run the following command in your project directory:</p>
        <pre><code>composer require phpoffice/phpspreadsheet</code></pre>
        
        <h4>Option 2: Manual Download</h4>
        <p>Download PhpSpreadsheet from <a href="https://github.com/PHPOffice/PhpSpreadsheet" target="_blank">GitHub</a> and extract it to your project.</p>
        
        <p>After installation, make sure to update the <code>generate_excel.php</code> file to use the correct path to PhpSpreadsheet.</p>
    </div>
</body>
</html>
EOT;

file_put_contents('PhpSpreadsheet/README.html', $info_content);

// Redirect to the info page
header('Location: PhpSpreadsheet/README.html');
exit;
?>