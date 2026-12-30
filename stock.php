<?php
declare(strict_types=1);

require __DIR__ . '/src/Database.php';
require __DIR__ . '/src/InventoryService.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc !== 4) {
    fwrite(STDERR, "Usage: php stock.php SKU SIGNED_DELTA REQUEST_KEY\n");
    exit(2);
}

$delta = filter_var($argv[2], FILTER_VALIDATE_INT);
if ($delta === false) {
    fwrite(STDERR, "Invalid integer adjustment.\n");
    exit(2);
}

$db = null;
try {
    $db = openDatabase();
    $service = new InventoryService($db);
    echo json_encode($service->adjust($argv[1], $delta, $argv[3]), JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (InvalidArgumentException | StockAdjustmentException $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(2);
} catch (Throwable $e) {
    // Avoid emitting connection details or SQL into command output.
    fwrite(STDERR, "Stock adjustment failed. Retry with the same key if the outcome is uncertain.\n");
    exit(1);
} finally {
    if ($db !== null) {
        $db->close();
    }
}
