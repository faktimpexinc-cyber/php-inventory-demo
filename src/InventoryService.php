<?php
declare(strict_types=1);

final class StockAdjustmentException extends RuntimeException {}

final class InventoryService
{
    private const MAX_QUANTITY = 1_000_000_000;
    private const MAX_DELTA = 1_000_000;

    public function __construct(private readonly mysqli $db) {}

    /**
     * Atomically adjust stock and record the movement.
     *
     * A request key is scoped to a SKU. Repeating a request with the same
     * delta returns the original result, not the updated current quantity.
     * Reusing the key for a different delta is rejected.
     *
     * @return array{sku:string, delta:int, resulting_quantity:int, replayed:bool}
     */
    public function adjust(string $sku, int $delta, string $requestKey): array
    {
        if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,39}\z/', $sku)) {
            throw new InvalidArgumentException('Invalid SKU.');
        }
        if ($delta === 0 || $delta < -self::MAX_DELTA || $delta > self::MAX_DELTA) {
            throw new InvalidArgumentException('Delta must be nonzero and within +/-1,000,000.');
        }
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/', $requestKey)) {
            throw new InvalidArgumentException('Invalid request key.');
        }

        $this->db->begin_transaction();
        try {
            // Lock the stock row first: all writers for the same SKU serialize.
            $qty = $this->lockQuantity($sku);
            $prior = $this->priorMovement($sku, $requestKey);

            if ($prior !== null) {
                if ($prior['delta'] !== $delta) {
                    throw new StockAdjustmentException('Request key was used for a different adjustment.');
                }
                $this->db->commit();
                return $this->result($sku, $delta, $prior['quantity'], true);
            }

            $next = $qty + $delta;
            if ($next < 0 || $next > self::MAX_QUANTITY) {
                throw new StockAdjustmentException('Adjustment would put stock outside its allowed range.');
            }

            $update = $this->db->prepare('UPDATE inventory SET on_hand = ? WHERE sku = ?');
            try {
                $update->bind_param('is', $next, $sku);
                $update->execute();
                if ($update->affected_rows !== 1) {
                    throw new RuntimeException('Stock update did not affect exactly one row.');
                }
            } finally {
                $update->close();
            }

            $insert = $this->db->prepare(
                'INSERT INTO stock_movements (sku, request_key, delta, resulting_quantity) VALUES (?, ?, ?, ?)'
            );
            try {
                $insert->bind_param('ssii', $sku, $requestKey, $delta, $next);
                $insert->execute();
            } finally {
                $insert->close();
            }

            $this->db->commit();
            return $this->result($sku, $delta, $next, false);
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function lockQuantity(string $sku): int
    {
        $stmt = $this->db->prepare('SELECT on_hand FROM inventory WHERE sku = ? FOR UPDATE');
        try {
            $stmt->bind_param('s', $sku);
            $stmt->execute();
            $stmt->bind_result($qty);
            if ($stmt->fetch() !== true) {
                throw new StockAdjustmentException('SKU not found.');
            }
            return (int)$qty;
        } finally {
            $stmt->close();
        }
    }

    /** @return array{delta:int, quantity:int}|null */
    private function priorMovement(string $sku, string $requestKey): ?array
    {
        // A locking read sees committed changes after the stock-row lock.
        $stmt = $this->db->prepare(
            'SELECT delta, resulting_quantity FROM stock_movements WHERE sku = ? AND request_key = ? FOR UPDATE'
        );
        try {
            $stmt->bind_param('ss', $sku, $requestKey);
            $stmt->execute();
            $stmt->bind_result($delta, $qty);
            return $stmt->fetch() === true ? ['delta' => (int)$delta, 'quantity' => (int)$qty] : null;
        } finally {
            $stmt->close();
        }
    }

    /** @return array{sku:string, delta:int, resulting_quantity:int, replayed:bool} */
    private function result(string $sku, int $delta, int $quantity, bool $replayed): array
    {
        return ['sku' => $sku, 'delta' => $delta, 'resulting_quantity' => $quantity, 'replayed' => $replayed];
    }
}
