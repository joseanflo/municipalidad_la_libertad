<?php

declare(strict_types=1);

/**
 * Crea la conexion PDO centralizada de la aplicacion.
 *
 * En produccion, define estas variables de entorno antes de cargar este archivo:
 * DB_HOST, DB_PORT, DB_NAME, DB_USER y DB_PASSWORD.
 */
function obtener_conexion(): PDO
{
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3307';
    $database = getenv('DB_NAME') ?: 'municipalidad_la_libertad';
    $username = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASSWORD');

    if ($password === false) {
        $password = '';
    }

    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
