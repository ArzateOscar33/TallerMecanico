<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
try {
    require_once __DIR__ . '/../Config/Config.php';
    require_once __DIR__ . '/../Config/App/Conexion.php';
    require_once __DIR__ . '/../Config/App/Query.php';
    function verificar($condicion, $mensaje) {
        if (!$condicion) { throw new RuntimeException($mensaje); }
        echo '[OK] ' . $mensaje . PHP_EOL;
    }
    $q = new Query();
    $otro = new Query();
    verificar($q->conect() === $otro->conect(), 'Conexión compartida');
    verificar((int)$q->select('SELECT ? AS valor', [42])['valor'] === 42, 'Consulta parametrizada');
    verificar(count($q->selectAll('SELECT 1 AS valor LIMIT ?', [1])) === 1, 'Consulta múltiple y parámetro entero');
    verificar($q->select('SELECT :valor AS valor', ['valor' => null])['valor'] === null, 'Parámetro nombrado NULL');
    verificar($q->select('SELECT 1 WHERE 1=0') === false, 'Consulta sin resultados');
    $r = $q->transaccion(function ($db) use ($otro) {
        verificar($db->enTransaccion() && $otro->enTransaccion(), 'Transacción compartida');
        return 123;
    });
    verificar($r === 123 && !$q->enTransaccion(), 'Commit');
    $revertida = false;
    try { $q->transaccion(function ($db) { throw new LogicException('Prueba rollback'); }); }
    catch (LogicException $e) { $revertida = $e->getMessage() === 'Prueba rollback'; }
    verificar($revertida && !$q->enTransaccion(), 'Rollback ante excepción');
    $fallo = false;
    try { $q->transaccion(function ($db) { $db->select('SELECT FROM'); }); }
    catch (PDOException $e) { $fallo = true; }
    verificar($fallo && !$q->enTransaccion(), 'Error SQL propagado y rollback');
    echo '[OK] Diagnóstico terminado sin modificar datos ni tablas.' . PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR, '[ERROR] ' . $e->getMessage() . PHP_EOL); exit(1); }
