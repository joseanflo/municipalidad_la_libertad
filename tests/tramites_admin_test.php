<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/tramites_test_support.php';
$count = 0;
function check_tramites(bool $condition, string $label): void
{
    global $count;
    if (!$condition) throw new RuntimeException($label);
    $count++;
    echo 'OK: ' . $label . PHP_EOL;
}
$admin = ['id' => 1, 'rol' => 'Administrador'];
$editor = ['id' => 2, 'rol' => 'Editor'];
foreach ([$admin, $editor] as $actor) {
    $pdo = new TramitesTestPDO();
    $input = tramites_fixture_valido();
    $id = tramites_crear($pdo, $input, $actor);
    $row = tramites_obtener($pdo, $id);
    check_tramites((int) $row['visible'] === 0 && (int) $row['creador_id'] === $actor['id'], $actor['rol'] . ' crea oculto y asigna creador');
    foreach (['resumen','requisitos','procedimiento','oficina_responsable','horario_atencion','costo','plazo'] as $field) check_tramites($row[$field] === null, $field . ' opcional NULL');
    $pdo->exec('DROP TRIGGER cambio_fecha');
    $pdo->exec("UPDATE tramites SET updated_at = '2000-01-01 00:00:00' WHERE id = $id");
    $pdo->exec("CREATE TRIGGER cambio_fecha AFTER UPDATE ON tramites BEGIN UPDATE tramites SET updated_at = CURRENT_TIMESTAMP WHERE id = NEW.id; END");
    $before = $pdo->updates;
    $noChange = $input; $noChange['resumen'] = '  '; $noChange['descripcion'] = str_replace("\n", "\r\n", $input['descripcion']);
    check_tramites(!tramites_actualizar($pdo, $id, $noChange, $actor), 'normalización sin cambios');
    check_tramites($pdo->updates === $before && tramites_obtener($pdo, $id)['updated_at'] === '2000-01-01 00:00:00', 'sin UPDATE ni cambio de fecha');
    $input['titulo'] = "Título ' OR 1=1 -- <script>alert(1)</script>";
    $input['costo'] = 'Valor sintético'; $input['orden'] = '7'; $input['visible'] = '1';
    check_tramites(tramites_actualizar($pdo, $id, $input, $actor), 'edición con cambios');
    $row = tramites_obtener($pdo, $id);
    check_tramites($row['updated_at'] !== '2000-01-01 00:00:00', 'fecha actualizada con cambios reales');
    check_tramites($row['titulo'] === $input['titulo'] && (int) $row['orden'] === 7 && (int) $row['visible'] === 1, 'texto literal, visibilidad y orden');
    check_tramites(!tramites_visibilidad($pdo, $id, 1, $actor), 'visibilidad sin cambios');
    check_tramites(tramites_visibilidad($pdo, $id, 0, $actor) && (int) tramites_obtener($pdo, $id)['visible'] === 0, 'ocultar');
    check_tramites(tramites_visibilidad($pdo, $id, 1, $actor), 'publicar');
    if ($actor['rol'] === 'Editor') {
        $before = $pdo->writes;
        try { tramites_eliminar($pdo, $id, $actor); check_tramites(false, 'Editor eliminar'); }
        catch (DomainException) { check_tramites($pdo->writes === $before && tramites_obtener($pdo, $id) !== null, 'Editor no elimina ni escribe'); }
    } else { tramites_eliminar($pdo, $id, $actor); check_tramites(tramites_obtener($pdo, $id) === null, 'Administrador elimina'); }
}
foreach (tramites_campos() as $field => [$label, $max, $required]) {
    foreach ([[], "bad\0value", str_repeat('a', $max + 1), "\xff"] as $bad) {
        $input = tramites_fixture_valido(); $input[$field] = $bad;
        check_tramites(isset(tramites_validar($input)[1][$field]), 'rechazo de dato ' . $field);
    }
    $input = tramites_fixture_valido(); $input[$field] = str_repeat('á', $max);
    check_tramites(!isset(tramites_validar($input)[1][$field]), 'límite UTF8 ' . $field);
    if ($required) { $input[$field] = '   '; check_tramites(isset(tramites_validar($input)[1][$field]), 'obligatorio ' . $field); }
}
foreach (['orden' => ['-1','2147483648','1.5',[],null], 'visible' => ['2','yes',[],null]] as $field => $invalids) {
    foreach ($invalids as $bad) { $input = tramites_fixture_valido(); $input[$field] = $bad; check_tramites(isset(tramites_validar($input)[1][$field]), 'rechazo ' . $field); }
}
foreach (['crear','actualizar','visibilidad','eliminar'] as $action) {
    $pdo = new TramitesTestPDO();
    try {
        $user = ['id' => 1, 'rol' => 'Visitante'];
        match ($action) { 'crear' => tramites_crear($pdo, tramites_fixture_valido(), $user), 'actualizar' => tramites_actualizar($pdo, 1, tramites_fixture_valido(), $user), 'visibilidad' => tramites_visibilidad($pdo, 1, 1, $user), 'eliminar' => tramites_eliminar($pdo, 1, $user) };
        check_tramites(false, 'rol ajeno');
    } catch (DomainException) { check_tramites($pdo->writes === 0, 'rol ajeno rechazado: ' . $action); }
}
foreach (['operation','operation_rollback_throw','operation_rollback_false','operation_status_throw','commit_throw','commit_false','commit_rollback_throw','begin_false'] as $fault) {
    $pdo = new TramitesTestPDO(); $pdo->fault = $fault;
    try { tramites_crear($pdo, tramites_fixture_valido(), $admin); check_tramites(false, 'fallo esperado'); }
    catch (RuntimeException $e) {
        check_tramites(!str_contains($e->getMessage(), 'SECRET') && !str_contains($e->getMessage(), '/private'), 'error seguro ' . $fault);
        check_tramites($pdo->rollbacks <= 1 && $pdo->writes <= 1, 'sin reintentos ni compensaciones ' . $fault);
        if (in_array($fault, ['operation','commit_throw','commit_false'], true)) check_tramites((int) $pdo->query('SELECT COUNT(*) FROM tramites')->fetchColumn() === 0, 'rollback exitoso ' . $fault);
        else check_tramites(str_contains($e->getMessage(), 'ni su recuperación'), 'incertidumbre explícita ' . $fault);
    }
}
$pdo = new TramitesTestPDO(); $pdo->beginTransaction();
try { tramites_crear($pdo, tramites_fixture_valido(), $admin); check_tramites(false, 'transacción ajena'); }
catch (RuntimeException) { check_tramites($pdo->inTransaction() && $pdo->rollbacks === 0 && $pdo->writes === 0, 'no tocar transacción ajena'); }
$pdo->rollBack();
$pdo = new TramitesTestPDO();
for ($i = 0; $i < 23; $i++) tramites_crear($pdo, array_replace(tramites_fixture_valido(), ['orden' => (string) ($i % 3)]), $admin);
$page = tramites_listar($pdo, 1); $last = tramites_listar($pdo, 99);
check_tramites(count($page['items']) === 20 && $last['page'] === 2 && count($last['items']) === 3, 'paginación acotada');
$ids = array_column($page['items'], 'id'); check_tramites($ids[0] === 22 && $ids[1] === 19, 'orden estable');
$pdo->exec('DELETE FROM usuarios WHERE id=1');
check_tramites(tramites_obtener($pdo, 1)['creador_id'] === null && (int) $pdo->query('SELECT COUNT(*) FROM tramites')->fetchColumn() === 23, 'eliminar creador conserva trámites');
$schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
check_tramites(substr_count($schema, 'CREATE TABLE IF NOT EXISTS tramites (') === 1, 'definición única de esquema');
echo "TOTAL: $count comprobaciones\n";
