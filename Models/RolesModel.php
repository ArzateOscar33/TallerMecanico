<?php
class RolesModel {
    public function listar(string $q='',string $estado=''): array {
        $pdo=(new Conexion())->conect(); $where=[]; $params=[];
        if ($q!=='') { $patron='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%'; $where[]="(r.nombre LIKE ? ESCAPE '!' OR r.descripcion LIKE ? ESCAPE '!')"; $params=[$patron,$patron]; }
        if (in_array($estado,['0','1'],true)) { $where[]='r.activo=?'; $params[]=(int)$estado; }
        $s=$pdo->prepare('SELECT r.id,r.nombre,r.descripcion,r.protegido,r.activo,(SELECT COUNT(*) FROM usuarios u WHERE u.id_rol=r.id) AS usuarios,(SELECT COUNT(*) FROM usuarios u WHERE u.id_rol=r.id AND u.activo=1) AS usuarios_activos,(SELECT COUNT(*) FROM roles_permisos rp JOIN permisos p ON p.id=rp.id_permiso WHERE rp.id_rol=r.id AND p.activo=1 AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1))) AS permisos FROM roles r'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY r.id=1 DESC,r.nombre,r.id');
        $s->execute($params); return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    private function permisosActuales(PDO $pdo,int $id,bool $bloquear=false): array {
        $s=$pdo->prepare('SELECT id_permiso FROM roles_permisos WHERE id_rol=? ORDER BY id_permiso'.($bloquear?' FOR UPDATE':'')); $s->execute([$id]);
        return array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
    }
    private function versionPermisos(array $ids): string { sort($ids,SORT_NUMERIC); return hash('sha256',implode(',',$ids)); }
    public function consultarPermisos(int $id): array {
        $pdo=(new Conexion())->conect();
        $s=$pdo->prepare('SELECT id,nombre,activo,protegido FROM roles WHERE id=?'); $s->execute([$id]); $rol=$s->fetch(PDO::FETCH_ASSOC);
        if (!$rol) throw new InvalidArgumentException('Rol no encontrado.');
        $ids=$this->permisosActuales($pdo,$id);
        $permisos=$pdo->query('SELECT id,modulo,codigo,nombre,descripcion,exclusivo_root,activo FROM permisos ORDER BY modulo,id')->fetchAll(PDO::FETCH_ASSOC);
        return ['rol'=>$rol,'permisos'=>$permisos,'asignados'=>$ids,'version'=>$this->versionPermisos($ids)];
    }
    public function guardarPermisos(int $id,array $ids,string $version,int $actor): void {
        $pdo=(new Conexion())->conect(); $pdo->beginTransaction();
        try {
            $s=$pdo->prepare("SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.id=1 AND r.protegido=1 AND r.activo=1 AND p.codigo='permisos.administrar' AND p.activo=1 FOR UPDATE"); $s->execute([$actor]); if (!$s->fetchColumn()) throw new InvalidArgumentException('Acceso denegado.');
            $s=$pdo->prepare('SELECT id,protegido,activo FROM roles WHERE id=? FOR UPDATE'); $s->execute([$id]); $rol=$s->fetch(PDO::FETCH_ASSOC);
            if (!$rol || $id===1 || (int)$rol['protegido']===1 || !(int)$rol['activo']) throw new InvalidArgumentException('El rol está protegido o inactivo.');
            $antes=$this->permisosActuales($pdo,$id,true);
            if (!hash_equals($this->versionPermisos($antes),$version)) throw new InvalidArgumentException('Los permisos cambiaron. Regresa al listado y vuelve a abrir el rol.');
            $validos=array_map('intval',$pdo->query('SELECT id FROM permisos WHERE activo=1 AND exclusivo_root=0 FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
            $ids=array_values(array_unique($ids)); sort($ids,SORT_NUMERIC);
            if (array_diff($ids,$validos)) throw new InvalidArgumentException('La selección contiene permisos no disponibles.');
            if ($antes!==$ids) {
                $s=$pdo->prepare('DELETE FROM roles_permisos WHERE id_rol=?'); $s->execute([$id]);
                $s=$pdo->prepare('INSERT INTO roles_permisos (id_rol,id_permiso) VALUES (?,?)'); foreach ($ids as $pid) $s->execute([$id,$pid]);
                Bitacora::registrar($pdo,$actor,'permisos','ASIGNAR','roles',$id,'Asignación de permisos',['id_rol'=>$id,'permisos_ids'=>implode(',',$antes)],['id_rol'=>$id,'permisos_ids'=>implode(',',$ids)]);
            }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    public function guardar(int $id,array $entrada,int $actor,bool $estado): void {
        $nombre=null; $descripcion=null; $activo=null;
        if ($estado) { if (!in_array($entrada['activo']??null,['0','1'],true)) throw new InvalidArgumentException('Estado inválido.'); $activo=(int)$entrada['activo']; }
        else { $nombre=$entrada['nombre']??null; $descripcion=$entrada['descripcion']??'';
            if (!is_string($nombre)||!is_string($descripcion)) throw new InvalidArgumentException('Revisa los campos.');
            $nombre=trim($nombre); $descripcion=trim($descripcion);
            if ($nombre===''||mb_strlen($nombre)>80||mb_strlen($descripcion)>255) throw new InvalidArgumentException('Nombre obligatorio (máximo 80 caracteres) y descripción de hasta 255 caracteres.');
        }
        $pdo=(new Conexion())->conect(); $pdo->beginTransaction();
        try {
            $s=$pdo->prepare('SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.id=1 AND r.protegido=1 AND r.activo=1 AND p.codigo=\'roles.administrar\' AND p.activo=1 FOR UPDATE'); $s->execute([$actor]); if (!$s->fetchColumn()) throw new InvalidArgumentException('Acceso denegado.');
            $antes=null;
            if ($id) { $s=$pdo->prepare('SELECT id,nombre,descripcion,activo,protegido FROM roles WHERE id=? FOR UPDATE'); $s->execute([$id]); $antes=$s->fetch(PDO::FETCH_ASSOC);
                if (!$antes) throw new InvalidArgumentException('Rol no encontrado.');
                if ($id===1||(int)$antes['protegido']===1) throw new InvalidArgumentException('Este rol está protegido.');
                if ($estado) {
                    if ((int)$antes['activo']===$activo) throw new InvalidArgumentException('El rol ya tiene ese estado.');
                    if (!$activo) { $s=$pdo->prepare('SELECT id FROM usuarios WHERE id_rol=? AND activo=1 LIMIT 1 FOR UPDATE'); $s->execute([$id]); if ($s->fetchColumn()) throw new InvalidArgumentException('Reasigna o desactiva primero los usuarios activos de este rol.'); }
                    $s=$pdo->prepare('UPDATE roles SET activo=? WHERE id=?'); $s->execute([$activo,$id]);
                } else { $s=$pdo->prepare('UPDATE roles SET nombre=?,descripcion=? WHERE id=?'); $s->execute([$nombre,$descripcion?:null,$id]); }
            } else { if ($estado) throw new InvalidArgumentException('Rol inválido.'); $s=$pdo->prepare('INSERT INTO roles (nombre,descripcion,protegido,activo) VALUES (?,?,0,1)'); $s->execute([$nombre,$descripcion?:null]); $id=(int)$pdo->lastInsertId(); }
            $s=$pdo->prepare('SELECT id,nombre,descripcion,activo,protegido FROM roles WHERE id=?'); $s->execute([$id]); $nuevo=$s->fetch(PDO::FETCH_ASSOC);
            Bitacora::registrar($pdo,$actor,'roles',$estado?($activo?'ACTIVAR':'DESACTIVAR'):($antes?'EDITAR':'CREAR'),'roles',$id,(!$estado&&$antes&&$antes['descripcion']!==$nuevo['descripcion'])?'Rol actualizado (descripción modificada)':'Administración de rol',$antes,$nuevo);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
