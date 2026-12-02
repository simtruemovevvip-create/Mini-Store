<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

try {
    $hours = (int)AppConfig::get('UNPAID_ORDER_HOURS', '24');
    $result = (new MarketplaceService())->expireUnpaidOrders($hours);
    echo json_encode(['ok'=>true] + $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    error_log('Mini-Store expire job: ' . $e->getMessage());
    exit(1);
}
