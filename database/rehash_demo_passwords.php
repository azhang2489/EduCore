<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    echo "Este script solo se puede ejecutar desde la terminal.\n";
    exit(1);
}

require_once __DIR__ . '/../config/database.php';

$demoPassword = 'EduCore2026!';
$sharedSeedHash = '$2y$10$QNcuTjiKasqSfEibJvX/ru06BGg8wUSpO2aYORsppTDuKgYWBbC2.';
$pdo = db();
$pdo->beginTransaction();
try {
    $select = $pdo->prepare('SELECT id FROM users WHERE password_hash = :hash ORDER BY id FOR UPDATE');
    $select->execute(['hash' => $sharedSeedHash]);
    $userIds = array_map('intval', $select->fetchAll(PDO::FETCH_COLUMN));
    if (!$userIds) {
        $pdo->commit();
        echo "No hay cuentas de demostración pendientes de actualizar.\n";
        exit(0);
    }

    $update = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id AND password_hash = :shared_hash');
    $usedHashes = [];
    foreach ($userIds as $userId) {
        do {
            $hash = password_hash($demoPassword, PASSWORD_DEFAULT);
        } while (isset($usedHashes[$hash]));

        $usedHashes[$hash] = true;
        $update->execute(['hash' => $hash, 'id' => $userId, 'shared_hash' => $sharedSeedHash]);
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

printf("Se generaron hashes únicos para %d cuentas de demostración.\n", count($userIds));
