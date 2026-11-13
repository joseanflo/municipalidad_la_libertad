<?php
declare(strict_types=1);

require_once __DIR__ . '/message_notifications.php';

/** Catálogo cerrado: nunca se interpolan identificadores provenientes de la petición. */
function admin_dashboard_modulos(array $user): array
{
    if (!admin_notificaciones_permitidas($user)) return [];
    $modules = [];
    foreach (['proyectos'=>'Proyectos', 'programas'=>'Programas', 'noticias'=>'Noticias', 'documentos'=>'Documentos'] as $key=>$label) {
        $modules[$key] = ['grupo'=>'Contenido institucional', 'titulo'=>$label, 'url'=>$key.'/index.php', 'tabla'=>$key, 'visible'=>true, 'estado'=>false];
    }
    $modules['facebook'] = ['grupo'=>'Facebook y OMM', 'titulo'=>'Publicaciones de Facebook', 'url'=>'publicaciones_facebook/index.php', 'tabla'=>'publicaciones_facebook', 'visible'=>true, 'estado'=>false];
    $modules['omm'] = ['grupo'=>'Facebook y OMM', 'titulo'=>'Publicaciones en OMM', 'url'=>'publicaciones_facebook/index.php', 'tabla'=>'publicaciones_facebook', 'visible'=>true, 'estado'=>false,
        'descripcion'=>'Publicaciones de Facebook asignadas a OMM',
        'where'=>" WHERE EXISTS (SELECT 1 FROM publicaciones_facebook_secciones s WHERE s.publicacion_facebook_id = publicaciones_facebook.id AND s.seccion = 'omm')"];
    $modules['tramites'] = ['grupo'=>'Atención ciudadana', 'titulo'=>'Trámites municipales', 'url'=>'tramites/index.php', 'tabla'=>'tramites', 'visible'=>true, 'estado'=>false];
    $modules['contacto'] = ['grupo'=>'Atención ciudadana', 'titulo'=>'Contacto', 'url'=>'mensajes/index.php', 'tabla'=>'mensajes_contacto', 'visible'=>false, 'estado'=>true];
    if (($user['rol'] ?? null) === 'Administrador') {
        $modules['usuarios'] = ['grupo'=>'Usuarios', 'titulo'=>'Administración de Usuarios', 'url'=>'usuarios/index.php', 'tabla'=>'usuarios', 'visible'=>false, 'estado'=>true];
    }
    return $modules;
}

/** Solo agregados; una lectura por bloque, sin cargar registros ni datos personales. */
function admin_dashboard_estadisticas(PDO $pdo, array $user): array
{
    $result = [];
    foreach (admin_dashboard_modulos($user) as $key=>$module) {
        try {
            $sql = 'SELECT COUNT(*) AS total';
            if ($module['visible']) $sql .= ', COALESCE(SUM(visible = 1), 0) AS visibles, COALESCE(SUM(visible = 0), 0) AS ocultos';
            if ($module['estado']) $sql .= ', estado';
            $sql .= ' FROM '.$module['tabla'].($module['where'] ?? '');
            if ($module['estado']) $sql .= ' GROUP BY estado ORDER BY estado';
            $statement = $pdo->query($sql);
            if ($statement === false) throw new RuntimeException('Consulta no disponible.');
            $metrics = ['Total'=>0];
            if ($module['visible']) $metrics += ['Visibles'=>0, 'Ocultos'=>0];
            $states = match ($key) {
                'contacto'=>['nuevo'=>'Nuevos', 'en_seguimiento'=>'En seguimiento', 'atendido'=>'Atendidos'],
                'usuarios'=>['activo'=>'Activos', 'inactivo'=>'Inactivos'],
                default=>[],
            };
            foreach ($states as $label) $metrics[$label] = 0;
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $metrics['Total'] += (int)$row['total'];
                if ($module['visible']) {
                    $metrics['Visibles'] += (int)$row['visibles'];
                    $metrics['Ocultos'] += (int)$row['ocultos'];
                }
                if ($module['estado']) {
                    $state = (string)$row['estado'];
                    $label = $states[$state] ?? 'Estado: '.($state === '' ? 'Sin estado' : str_replace('_', ' ', $state));
                    $metrics[$label] = ($metrics[$label] ?? 0) + (int)$row['total'];
                }
            }
            $result[$key] = $metrics;
        } catch (Throwable) {
            $result[$key] = null;
        }
    }
    return $result;
}
