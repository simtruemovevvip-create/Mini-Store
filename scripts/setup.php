<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

try {
    $result = MarketplaceSchema::ensure(app_store());
    echo json_encode(['ok' => true] + $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
