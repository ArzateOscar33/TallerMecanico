<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../Config/Config.php';
require_once __DIR__.'/../Config/App/Conexion.php';
require_once __DIR__.'/../Libraries/Services/Bitacora.php';
$pdo=null;
try {
    $pdo=(new Conexion())->conect(); $pdo->beginTransaction();
    Bitacora::registrar($pdo,null,'pruebas','DIAGNOSTICO',null,null,'Prueba reversible',null,['precio'=>'25.00','contrasena'=>'NO_REGISTRAR','token'=>'NO_REGISTRAR']);
    $id=$pdo->lastInsertId();
    $s=$pdo->prepare('SELECT datos_nuevos FROM bitacora WHERE id=?'); $s->execute([$id]);
    $d=json_decode($s->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    if ($d!==['precio'=>'25.00']) throw new RuntimeException('Filtro de auditoría incorrecto.');
    $pdo->rollBack(); $s->execute([$id]); if ($s->fetchColumn()!==false) throw new RuntimeException('Rollback incorrecto.');
    echo "[OK] Auditoría, filtro de secretos y rollback.\n";
    $n=(int)$pdo->query('SELECT COUNT(*) FROM usuarios WHERE id_rol=1 AND activo=1')->fetchColumn();
    echo "Usuarios Root activos: $n\n";
} catch (Throwable $e) { if ($pdo && $pdo->inTransaction()) $pdo->rollBack(); fwrite(STDERR,"[ERROR] Diagnóstico de auditoría fallido.\n"); exit(1); }
