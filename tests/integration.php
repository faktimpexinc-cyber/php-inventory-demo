<?php
declare(strict_types=1);

require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/InventoryService.php';

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException("FAIL: $label");
    }
    echo "PASS: $label\n";
}

function expectFailure(callable $operation, string $expectedClass, string $label): void
{
    try {
        $operation();
    } catch (Throwable $e) {
        check($e instanceof $expectedClass, $label);
        return;
    }
    check(false, $label);
}

$db = openDatabase();
$sku = 'TEST-' . strtoupper(bin2hex(random_bytes(6)));
$insert = $db->prepare("INSERT INTO inventory (sku, product_name, on_hand) VALUES (?, 'Fictional test stock', 10)");
$insert->bind_param('s', $sku);
$insert->execute();
$insert->close();

try {
    $service = new InventoryService($db);
    $first = $service->adjust($sku, -3, 'sale-001');
    check($first['resulting_quantity'] === 7 && !$first['replayed'], 'first adjustment');

    $service->adjust($sku, 2, 'restock-002');
    $replay = $service->adjust($sku, -3, 'sale-001');
    check($replay['resulting_quantity'] === 7 && $replay['replayed'], 'replay returns original result');

    expectFailure(fn() => $service->adjust($sku, -2, 'sale-001'), StockAdjustmentException::class, 'key reuse with different delta');
    expectFailure(fn() => $service->adjust($sku, -99, 'oversell'), StockAdjustmentException::class, 'negative stock rejected');
    expectFailure(fn() => $service->adjust($sku, 0, 'zero'), InvalidArgumentException::class, 'zero delta rejected');
    expectFailure(fn() => $service->adjust("INVALID' SKU", 1, 'bad-sku'), InvalidArgumentException::class, 'malformed SKU rejected');
    expectFailure(fn() => $service->adjust($sku . '-MISSING', 1, 'missing'), StockAdjustmentException::class, 'unknown SKU rejected');

    $query = $db->prepare('SELECT on_hand, (SELECT COUNT(*) FROM stock_movements WHERE sku = ?) FROM inventory WHERE sku = ?');
    $query->bind_param('ss', $sku, $sku);
    $query->execute();
    $query->bind_result($quantity, $movements);
    check($query->fetch() === true && (int)$quantity === 9 && (int)$movements === 2, 'stock and movement count remain correct');
    $query->close();
} finally {
    // Remove only the isolated test fixture. Do not run against production.
    foreach (['DELETE FROM stock_movements WHERE sku = ?', 'DELETE FROM inventory WHERE sku = ?'] as $sql) {
        $stmt = $db->prepare($sql);
        $stmt->bind_param('s', $sku);
        $stmt->execute();
        $stmt->close();
    }
    $db->close();
}
