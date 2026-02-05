<?php
// public/qrcode.php
// Generates a PNG QR image for ?data=...&size=220 using the PHP QR Code library (phpqrcode).
// Place the phpqrcode library (qrlib.php) under public/phpqrcode/qrlib.php

// Basic input
$data = $_GET['data'] ?? '';
$sizePx = (int)($_GET['size'] ?? 220);
if ($data === '') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Missing data';
    exit;
}

// normalize and limit size
$data = rawurldecode($data);
$sizePx = max(80, min(1024, $sizePx)); // clamp between 80 and 1024px

// Compute scale (module size) approximate. PHP QR Code expects a "size" module scale.
// We choose a reasonable mapping from pixels -> module scale.
// If you want an exact pixel-perfect output, you can tweak this formula.
$moduleScale = max(1, (int)round($sizePx / 40));
$margin = 2; // quiet zone in modules

// load library
$lib = __DIR__ . '/phpqrcode/qrlib.php';
if (!file_exists($lib)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "QR library not found. Please install phpqrcode into public/phpqrcode/qrlib.php";
    exit;
}

require_once $lib;

// ensure no buffered output
while (ob_get_level()) ob_end_clean();

// send image headers
header('Content-Type: image/png');
header('Cache-Control: public, max-age=31536000'); // cacheable

// QR_ECLEVEL_L constant is defined in qrlib.php
// Output directly to browser
QRcode::png($data, false, QR_ECLEVEL_L, $moduleScale, $margin);
exit;
?>