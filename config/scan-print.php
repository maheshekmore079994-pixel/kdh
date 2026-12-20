<?php

return [
    // Enable only after the shop verifies its rates, UPI ID and PDF tools.
    'enabled' => (bool) env('SCAN_PRINT_ENABLED', false),
    'upi_id' => (string) env('SCAN_PRINT_UPI_ID', ''),
    'pdfinfo' => env('SCAN_PRINT_PDFINFO', 'pdfinfo'),
    'pdftoppm' => env('SCAN_PRINT_PDFTOPPM', 'pdftoppm'),
];
