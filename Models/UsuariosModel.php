<?php
class UsuariosModel {
    private function exigirRoot(PDO $pdo,int $actor,string $permiso): void {
        $s=$pdo->prepare('SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.id=1 AND r.protegido=1 AND r.activo=1 AND p.codigo=? AND p.activo=1 FOR UPDATE');
        $s->execute([$actor,$permiso]);
        if (!$s->fetchColumn()) throw new InvalidArgumentException('Acceso administrativo denegado.');
    }
    public function listar(string $q='', string $estado='', int $pagina=1): array {
        $pdo=(new Conexion())->conect();
        $where=[]; $params=[];
        if ($q !== '') {
            $patron='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $where[]="(u.nombre LIKE ? ESCAPE '!' OR u.usuario LIKE ? ESCAPE '!' OR u.correo LIKE ? ESCAPE '!' OR r.nombre LIKE ? ESCAPE '!')";
            $params=array_fill(0,4,$patron);
        }
        if (in_array($estado,['1','0'],true)) { $where[]='u.activo=?'; $params[]=(int)$estado; }
        $from=' FROM usuarios u JOIN roles r ON r.id=u.id_rol'.($where?' WHERE '.implode(' AND ',$where):'');
        $s=$pdo->prepare('SELECT COUNT(*)'.$from); $s->execute($params); $total=(int)$s->fetchColumn();
        $paginas=max(1,(int)ceil($total/20)); $pagina=max(1,min($pagina,$paginas));
        $offset=($pagina-1)*20;
        $s=$pdo->prepare('SELECT u.id,u.id_rol,u.nombre,u.usuario,u.correo,u.activo,u.intentos_fallidos,u.bloqueado_hasta,u.ultimo_acceso,r.nombre AS rol,r.activo AS rol_activo'.$from.' ORDER BY u.nombre,u.id LIMIT 20 OFFSET '.$offset);
        $s->execute($params);
        return ['filas'=>$s->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'pagina'=>$pagina,'paginas'=>$paginas];
    }
    public function roles(): array {
        return (new Conexion())->conect()->query('SELECT id,nombre FROM roles WHERE activo=1 AND id<>1 AND protegido=0 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
    }
    public function guardar(int $id,array $entrada,int $actor): void {
        $texto=static function(string $k) use ($entrada): string {
            if (!isset($entrada[$k]) || !is_string($entrada[$k])) throw new InvalidArgumentException('Completa los campos requeridos.');
            return trim($entrada[$k]);
        };
        $nombre=$texto('nombre'); $usuario=$texto('usuario'); $correo=$texto('correo');
        if ($nombre==='' || mb_strlen($nombre)>150 || !preg_match('/^[A-Za-z0-9_.-]{3,60}$/D',$usuario)) throw new InvalidArgumentException('Revisa el nombre y el usuario (3 a 60 caracteres sin espacios).');
        if ($correo!=='' && (strlen($correo)>150 || !filter_var($correo,FILTER_VALIDATE_EMAIL))) throw new InvalidArgumentException('Correo inválido.');
        $rol=filter_var($entrada['id_rol']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$rol) throw new InvalidArgumentException('Selecciona un rol.');
        $hash=null;
        if (!$id) {
            $clave=$entrada['contrasena']??null;
            if (!is_string($clave)||strlen($clave)<12||strlen($clave)>72||strpos($clave,"\0")!==false||$clave!==($entrada['confirmar']??null)) throw new InvalidArgumentException('La contraseña debe tener entre 12 y 72 bytes y coincidir con la confirmación.');
            $hash=password_hash($clave,defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT);
        }
        $pdo=(new Conexion())->conect(); $pdo->beginTransaction();
        try {
            $this->exigirRoot($pdo,$actor,$id?'usuarios.editar':'usuarios.crear');
            $antes=null;
            if ($id) {
                $s=$pdo->prepare('SELECT id,id_rol,nombre,usuario,correo,activo FROM usuarios WHERE id=? FOR UPDATE'); $s->execute([$id]); $antes=$s->fetch(PDO::FETCH_ASSOC);
                if (!$antes) throw new InvalidArgumentException('Usuario no encontrado.');
                if ((int)$antes['id_rol']===1) {
                    if ($rol!==1 || $id!==$actor) throw new InvalidArgumentException('La cuenta Root está protegida.');
                } elseif ($rol===1) throw new InvalidArgumentException('No se permite asignar Root en este formulario.');
            } elseif ($rol===1) throw new InvalidArgumentException('No se permite crear otro Root en este formulario.');
            $s=$pdo->prepare('SELECT id FROM roles WHERE id=? AND activo=1 AND (protegido=0 OR id=1) FOR UPDATE'); $s->execute([$rol]);
            if (!$s->fetchColumn()) throw new InvalidArgumentException('El rol no está disponible.');
            $correo=$correo===''?null:$correo;
            if ($id) {
                $s=$pdo->prepare('UPDATE usuarios SET nombre=?,usuario=?,correo=?,id_rol=? WHERE id=?'); $s->execute([$nombre,$usuario,$correo,$rol,$id]);
            } else {
                $s=$pdo->prepare('INSERT INTO usuarios(nombre,usuario,correo,id_rol,contrasena) VALUES(?,?,?,?,?)'); $s->execute([$nombre,$usuario,$correo,$rol,$hash]); $id=(int)$pdo->lastInsertId();
            }
            $nuevo=['id'=>$id,'nombre'=>$nombre,'usuario'=>$usuario,'id_rol'=>$rol,'activo'=>$antes['activo']??1];
            Bitacora::registrar($pdo,$actor,'usuarios',$antes?'EDITAR':'CREAR','usuarios',$id,($antes?'Usuario actualizado':'Usuario creado').($antes && $antes['correo']!==$correo?' (correo modificado)':''),$antes?:null,$nuevo);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    public function gestionarAcceso(int $id,string $accion,array $entrada,int $actor): void {
        if (!in_array($accion,['activar','desactivar','desbloquear','restablecer'],true)) throw new InvalidArgumentException('Acción inválida.');
        $hash=null;
        if ($accion==='restablecer') {
            $clave=$entrada['contrasena']??null;
            if (!is_string($clave)||strlen($clave)<12||strlen($clave)>72||strpos($clave,"\0")!==false||$clave!==($entrada['confirmar']??null)) throw new InvalidArgumentException('La contraseña debe tener entre 12 y 72 bytes y coincidir con la confirmación.');
            $hash=password_hash($clave,defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT);
        }
        $pdo=(new Conexion())->conect(); $pdo->beginTransaction();
        try {
            $this->exigirRoot($pdo,$actor,in_array($accion,['activar','desactivar'],true)?'usuarios.desactivar':'usuarios.editar');
            $s=$pdo->prepare('SELECT id,id_rol,activo,intentos_fallidos,bloqueado_hasta,contrasena FROM usuarios WHERE id=? FOR UPDATE'); $s->execute([$id]); $u=$s->fetch(PDO::FETCH_ASSOC);
            if (!$u) throw new InvalidArgumentException('Usuario no encontrado.');
            if ((int)$u['id_rol']===1 && ($id!==$actor || $accion!=='restablecer')) throw new InvalidArgumentException('La cuenta Root está protegida.');
            if ($id===$actor && $accion==='desactivar') throw new InvalidArgumentException('No puedes desactivar tu propia cuenta.');
            if ($id===$actor && $accion==='restablecer') {
                $actual=$entrada['actual']??null;
                if (!is_string($actual)||strlen($actual)>72||strpos($actual,"\0")!==false||!password_verify($actual,$u['contrasena'])) throw new InvalidArgumentException('La contraseña actual no es correcta.');
            }
            $antes=['id'=>$id,'activo'=>(int)$u['activo']]; $nuevo=$antes;
            if ($accion==='activar' || $accion==='desactivar') {
                $nuevo['activo']=$accion==='activar'?1:0;
                if ($nuevo['activo']===$antes['activo']) throw new InvalidArgumentException('La cuenta ya tiene ese estado.');
                if ($nuevo['activo']) {
                    $s=$pdo->prepare('SELECT activo FROM roles WHERE id=? FOR UPDATE'); $s->execute([$u['id_rol']]);
                    if (!(int)$s->fetchColumn()) throw new InvalidArgumentException('El rol de esta cuenta está inactivo.');
                }
                $s=$pdo->prepare('UPDATE usuarios SET activo=? WHERE id=?'); $s->execute([$nuevo['activo'],$id]);
            } elseif ($accion==='desbloquear') {
                $s=$pdo->prepare('UPDATE usuarios SET intentos_fallidos=0,bloqueado_hasta=NULL WHERE id=?'); $s->execute([$id]);
            } else {
                $s=$pdo->prepare('UPDATE usuarios SET contrasena=?,intentos_fallidos=0,bloqueado_hasta=NULL WHERE id=?'); $s->execute([$hash,$id]);
            }
            Bitacora::registrar($pdo,$actor,'usuarios',strtoupper($accion),'usuarios',$id,'Gestión de acceso: '.$accion,$antes,$nuevo);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
