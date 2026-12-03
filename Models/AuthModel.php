<?php
final class AuthModel {
    private ?string $huella = null;
    public function huella(): ?string { return $this->huella; }
    public function verificar(string $usuario, string $pass): ?int {
        $pdo = (new Conexion())->conect();
        $pdo->beginTransaction();
        try {
            $s=$pdo->prepare('SELECT u.*, r.activo AS rol_activo FROM usuarios u JOIN roles r ON r.id=u.id_rol WHERE u.usuario=? FOR UPDATE');
            $s->execute([$usuario]); $u=$s->fetch(PDO::FETCH_ASSOC);
            $id=$u ? (int)$u['id'] : null;
            $ahora=time();
            $bloqueado=$u && $u['bloqueado_hasta'] && strtotime($u['bloqueado_hasta'])>$ahora;
            // Hash de prueba para evitar respuesta inmediata para usuarios inexistentes.
            $hash=$u ? $u['contrasena'] : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            $valido=password_verify($pass,$hash);
            if (!$u || !$u['activo'] || !$u['rol_activo'] || $bloqueado || !$valido) {
                if ($u && $u['activo'] && $u['rol_activo'] && !$bloqueado) {
                    $n=($u['bloqueado_hasta'] ? 0 : (int)$u['intentos_fallidos'])+1;
                    $s=$pdo->prepare('UPDATE usuarios SET intentos_fallidos=?, bloqueado_hasta=? WHERE id=?');
                    $s->execute([$n,$n>=5?date('Y-m-d H:i:s',$ahora+900):null,$id]);
                }
                Bitacora::registrar($pdo,$id,'auth','LOGIN_FALLIDO','usuarios',$id,'Acceso rechazado');
                $pdo->commit(); return null;
            }
            $s=$pdo->prepare('UPDATE usuarios SET intentos_fallidos=0,bloqueado_hasta=NULL,ultimo_acceso=NOW() WHERE id=?');
            $s->execute([$id]);
            Bitacora::registrar($pdo,$id,'auth','LOGIN','usuarios',$id,'Credenciales verificadas');
            $pdo->commit(); $this->huella=hash('sha256',$u['contrasena']); return $id;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
