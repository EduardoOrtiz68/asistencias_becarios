<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

try {
    $pdo = getConnection();

    $stmt = $pdo->query(
        'SELECT DB_NAME() AS database_name'
    );

    $result = $stmt->fetch();

    echo 'Conexión exitosa a SQL Server.<br>';
    echo 'Base de datos: ' . $result['database_name'];

} catch (Throwable $e) {
    echo 'Error de conexión: ' . $e->getMessage();
}