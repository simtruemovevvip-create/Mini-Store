<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode([
    'ok' => true,
    'app' => 'Mini-Store',
    'runtime' => 'PHP',
    'php_version' => PHP_VERSION,
    'time' => gmdate(DATE_ATOM)
], JSON_UNESCAPED_SLASHES);
