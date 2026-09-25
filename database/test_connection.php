<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    $conexion = obtener_conexion();
    $consulta = $conexion->query(
        "SELECT COUNT(*) AS total
         FROM roles
         WHERE nombre IN ('Administrador', 'Editor')"
    );
    $resultado = $consulta->fetch();

    if ((int) ($resultado['total'] ?? 0) !== 2) {
        http_response_code(500);
        echo "La conexion funciona, pero los roles iniciales no estan disponibles.";
        exit;
    }

    echo "Conexion exitosa a la base de datos municipalidad_la_libertad.";
} catch (Throwable $error) {
    http_response_code(500);
    echo "No fue posible conectar con la base de datos.";
}
