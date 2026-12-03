<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
try {
    require_once __DIR__ . '/../Config/Config.php';
    require_once __DIR__ . '/../Config/App/Conexion.php';
    $pdo = (new Conexion())->conect();
    $r = $pdo->query("SELECT DATABASE() AS bd, VERSION() AS motor")->fetch();
    echo "BD: {$r['bd']} | Motor: {$r['motor']}\n";
    $q = $pdo->query("SELECT TABLE_TYPE, COUNT(*) AS cantidad FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() GROUP BY TABLE_TYPE");
    $c = array_column($q->fetchAll(), 'cantidad', 'TABLE_TYPE');
    printf("Tablas: %d | Vistas: %d\n", $c['BASE TABLE'] ?? 0, $c['VIEW'] ?? 0);
    if ($r['bd'] !== 'taller_mecanico' || (int)($c['BASE TABLE'] ?? 0) !== 26 || (int)($c['VIEW'] ?? 0) !== 6) { throw new RuntimeException('El esquema no coincide con el aprobado.'); }
    echo "[OK] Conexión y esquema verificados.\n";
} catch (Throwable $e) { fwrite(STDERR, '[ERROR] '.$e->getMessage().PHP_EOL); exit(1); }
