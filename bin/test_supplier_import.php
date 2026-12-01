<?php

if (PHP_SAPI !== 'cli') {
    exit('CLI access only.');
}

require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

ini_set('memory_limit', '1024M');
set_time_limit(0);

$file = $argv[1] ?? '';

if (!is_file($file)) {
    exit("Spreadsheet not found.\n");
}

echo "Reading supplier spreadsheet...\n";
echo "File: " . basename($file) . "\n";

try {
    $reader = IOFactory::createReaderForFile($file);
    $reader->setReadDataOnly(false);

    $spreadsheet = $reader->load($file);

    echo "Workbook loaded successfully.\n";
    echo "Worksheets: " . $spreadsheet->getSheetCount() . "\n\n";

    foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
        echo "Worksheet: " . $sheet->getTitle() . "\n";
        echo "Rows: " . $sheet->getHighestDataRow() . "\n";
        echo "Columns: " . $sheet->getHighestDataColumn() . "\n";
        echo "Merged ranges: " . count($sheet->getMergeCells()) . "\n\n";
    }

    echo "Peak memory: " .
        round(memory_get_peak_usage(true) / 1048576, 2) .
        " MB\n";

    echo "TEST PASSED\n";
} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
