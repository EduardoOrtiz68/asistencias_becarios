<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

function getConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    loadEnv(__DIR__ . '/../.env');

    $host = getValueInEnv('DB_HOST', '127.0.0.1');
    $port = getValueInEnv('DB_PORT', '3306');
    $dbName = getValueInEnv('DB_NAME', '');
    $user = getValueInEnv('DB_USER', '');
    $pass = getValueInEnv('DB_PASS', '');
    $charset = getValueInEnv('DB_CHARSET', 'utf8mb4');

    if ($dbName === '' || $user === '') {
        throw new RuntimeException('Faltan variables obligatorias de base de datos en .env');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $host,
        $port,
        $dbName,
        $charset
    );

    $opciones = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $pdo = new PDO($dsn, $user, $pass, $opciones);
    return $pdo;
}