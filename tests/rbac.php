<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
try {
    require_once __DIR__.'/../Config/Config.php';
    require_once __DIR__.'/../Config/App/Conexion.php';
    require_once __DIR__.'/../Libraries/Services/Bitacora.php';
    require_once __DIR__.'/../Models/UsuariosModel.php';
    require_once __DIR__.'/../Models/RolesModel.php';
    $pdo=(new Conexion())->conect();
    $fallos=0;
    $check=static function(bool $ok,string $label) use (&$fallos): void { echo ($ok?'[OK] ':'[ERROR] ').$label.PHP_EOL; if (!$ok) $fallos++; };
    $n=static function(string $sql) use ($pdo): int {return (int)$pdo->query($sql)->fetchColumn();};
    $check($n('SELECT COUNT(*) FROM roles WHERE id=1 AND protegido=1 AND activo=1')===1,'Rol Root protegido y activo');
    $check($n('SELECT COUNT(*) FROM usuarios WHERE id_rol=1 AND activo=1')>=1,'Existe Root activo');
    $check($n('SELECT COUNT(*) FROM roles_permisos rp JOIN permisos p ON p.id=rp.id_permiso WHERE rp.id_rol<>1 AND p.exclusivo_root=1')===0,'Sin permisos exclusivos asignados a otros roles');
    $check($n('SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id=u.id_rol WHERE u.activo=1 AND r.activo=0')===0,'Sin usuarios activos en roles inactivos');
    $check($n('SELECT COUNT(*) FROM permisos p LEFT JOIN roles_permisos rp ON rp.id_permiso=p.id AND rp.id_rol=1 WHERE p.activo=1 AND rp.id_permiso IS NULL')===0,'Root conserva todos los permisos activos');
    foreach ($pdo->query('SELECT r.nombre,COUNT(rp.id_permiso) AS cantidad FROM roles r LEFT JOIN roles_permisos rp ON rp.id_rol=r.id GROUP BY r.id,r.nombre ORDER BY r.id') as $r) echo $r['nombre'].': '.$r['cantidad'].' asignaciones'.PHP_EOL;
    // Actor inexistente: el modelo debe rechazar antes de escribir cualquier dato.
    foreach ([static function(){ (new UsuariosModel())->guardar(0,['nombre'=>'Prueba','usuario'=>'diagnostico_rbac','correo'=>'','id_rol'=>'3','contrasena'=>'PruebaTemporal123','confirmar'=>'PruebaTemporal123'],0); },static function(){ (new UsuariosModel())->gestionarAcceso(0,'desactivar',[],0); },static function(){ (new RolesModel())->guardar(0,['nombre'=>'Diagnostico','descripcion'=>''],0,false); }] as $prueba) {
        $rechazado=false; try { $prueba(); } catch (InvalidArgumentException $e) { $rechazado=$e->getMessage()==='Acceso administrativo denegado.'||$e->getMessage()==='Acceso denegado.'; }
        $check($rechazado,'Modelo rechaza actor sin autorización');
    }
    $pdo->beginTransaction();
    try {
        Bitacora::registrar($pdo,null,'diagnostico','PRUEBA',null,null,'Prueba temporal',['nombre'=>'Prueba','contrasena'=>'secreto','token'=>'secreto'],null);
        $id=$pdo->lastInsertId(); $s=$pdo->prepare('SELECT datos_anteriores FROM bitacora WHERE id=?'); $s->execute([$id]); $datos=json_decode($s->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
        $check($datos===['nombre'=>'Prueba'],'Auditoría excluye secretos');
    } finally { $pdo->rollBack(); }
    $s=$pdo->prepare('SELECT COUNT(*) FROM bitacora WHERE id=?'); $s->execute([$id]); $check((int)$s->fetchColumn()===0,'Rollback de auditoría verificado');
    echo $fallos?'Diagnóstico con incidencias. No se repararon datos automáticamente.':'[OK] Diagnóstico RBAC completado.'; echo PHP_EOL; exit($fallos?1:0);
} catch (Throwable $e) { if(isset($pdo)&&$pdo->inTransaction()) $pdo->rollBack(); fwrite(STDERR,'[ERROR] '.$e->getMessage().PHP_EOL); exit(1); }
