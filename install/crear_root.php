<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../Config/Config.php';
require_once __DIR__.'/../Config/App/Conexion.php';
require_once __DIR__.'/../Libraries/Services/Bitacora.php';
function leer(string $mensaje): string {
    fwrite(STDOUT,$mensaje); $v=fgets(STDIN); if ($v===false) throw new RuntimeException('Entrada cancelada.'); return rtrim($v,"\r\n");
}
function secreto(string $mensaje): string {
    fwrite(STDOUT,$mensaje);
    $estado=trim((string)shell_exec('stty -g 2>/dev/null'));
    if ($estado==='' || !preg_match('/^[0-9a-f:]+$/i',$estado)) throw new RuntimeException('Se requiere terminal interactiva con stty.');
    exec('stty -echo',$out,$rc); if ($rc!==0) throw new RuntimeException('No se pudo ocultar la entrada.');
    try { $v=fgets(STDIN); if ($v===false) throw new RuntimeException('Entrada cancelada.'); return rtrim($v,"\r\n"); }
    finally { exec('stty '.escapeshellarg($estado)); fwrite(STDOUT,PHP_EOL); }
}
$pdo=null;
try {
    $pdo=(new Conexion())->conect();
    if ((int)$pdo->query('SELECT COUNT(*) FROM usuarios WHERE id_rol=1')->fetchColumn()>0) throw new RuntimeException('Ya existe una cuenta Root. No se modificará.');
    $nombre=trim(leer('Nombre del administrador: '));
    $usuario=trim(leer('Usuario de acceso: '));
    if ($nombre==='' || strlen($nombre)>150 || !preg_match('/^[A-Za-z0-9_.-]{3,60}$/D',$usuario)) throw new RuntimeException('Nombre o usuario inválido.');
    $pass=secreto('Contraseña (12 a 72 bytes): ');
    $confirm=secreto('Confirmar contraseña: ');
    if (strlen($pass)<12 || strlen($pass)>72 || strpos($pass,"\0")!==false || !hash_equals($pass,$confirm)) throw new RuntimeException('Contraseña inválida o no coincide.');
    $hash=password_hash($pass,defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT);
    unset($pass,$confirm);
    if (!$hash) throw new RuntimeException('No se pudo generar el hash.');
    $pdo->beginTransaction();
    $r=$pdo->query('SELECT id FROM roles WHERE id=1 AND protegido=1 AND activo=1 FOR UPDATE')->fetchColumn();
    if (!$r) throw new RuntimeException('Rol Root protegido no disponible.');
    if ($pdo->query('SELECT id FROM usuarios WHERE id_rol=1 LIMIT 1 FOR UPDATE')->fetchColumn()) throw new RuntimeException('Ya existe una cuenta Root.');
    $s=$pdo->prepare('INSERT INTO usuarios (id_rol,nombre,usuario,contrasena) VALUES (1,?,?,?)');
    $s->execute([$nombre,$usuario,$hash]); $id=(int)$pdo->lastInsertId();
    Bitacora::registrar($pdo,$id,'usuarios','CREAR_ROOT','usuarios',$id,'Alta inicial desde terminal',null,['id'=>$id,'id_rol'=>1,'nombre'=>$nombre,'usuario'=>$usuario,'activo'=>1]);
    $pdo->commit(); echo "[OK] Usuario Root creado y auditado.\n";
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR,'[ERROR] '.($e instanceof PDOException?'Operación SQL rechazada. Revisa usuario duplicado o permisos de MySQL.':$e->getMessage()).PHP_EOL); exit(1);
}
