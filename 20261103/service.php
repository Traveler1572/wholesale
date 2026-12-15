<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
function documentNo(string $prefix): string { return $prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4))); }
function transaction(callable $fn) {
    $pdo = db(); $pdo->beginTransaction();
    try { $result = $fn(); $pdo->commit(); return $result; }
    catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function logBatch(string $type, int $count, string $message, string $status = 'success'): int {
    
}
?>