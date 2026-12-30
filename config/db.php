<?php
declare(strict_types=1);

//obtenemos las funciones para leer lo que hay en los archivos env
require_once __DIR__ . '/../config/env.php';


//esta funcion servira para conectarnos a la base de datos
/**
 * lo que hacemos aqui es cargar las claves de la base de datos,
 * nos conectamos a la base de datos de la empresa y esta conexion 
 * la devolvemos 
 * @throws RuntimeException
 * @return PDO
 */
function getConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    loadEnv(__DIR__ . '/../.env');

    $host = getValueInEnv('DB_HOST', '.\\SQLEXPRESS');
    $dbName = getValueInEnv('DB_NAME', '');
    $user = getValueInEnv('DB_USER', '');
    $pass = getValueInEnv('DB_PASS', '');

    if ($dbName === '') {
        throw new RuntimeException(
            'Faltan variables obligatorias de base de datos en .env'
        );
    }

    $dsn = sprintf(
        'sqlsrv:Server=%s;Database=%s;TrustServerCertificate=1',
        $host,
        $dbName
    );

    $opciones = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::SQLSRV_ATTR_ENCODING => PDO::SQLSRV_ENCODING_UTF8,
    ];

    $pdo = new PDO(
        $dsn,
        $user !== '' ? $user : null,
        $user !== '' ? $pass : null,
        $opciones
    );

    return $pdo;
}