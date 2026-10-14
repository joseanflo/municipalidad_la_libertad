<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/documents_public.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD'); http_response_code(405); exit('Método no permitido.');
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$id = documentos_publicos_id($_GET['id'] ?? null);
try { $download = $id === null ? null : documentos_publicos_abrir(obtener_conexion(), $id); }
catch (Throwable) { $download = null; }
if ($download === null) {
    http_response_code(404); header('Content-Type: text/plain; charset=UTF-8'); exit('Documento no disponible.');
}
header('Content-Type: application/pdf');
header('Content-Disposition: ' . $download['disposition']);
header('Content-Length: ' . $download['size']);
header('Content-Security-Policy: sandbox');
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        while (!feof($download['stream']) && !connection_aborted()) {
            $chunk = fread($download['stream'], 65536);
            if ($chunk === false) break;
            echo $chunk;
        }
    }
} finally { fclose($download['stream']); }
