<?php
class CatalogosModel {
    private function tabla(string $tipo): string { if (!in_array($tipo,['marcas','modelos','servicios','proveedores','estatus'],true)) throw new InvalidArgumentException('Catálogo inválido.'); return $tipo==='estatus'?'estatus_ordenes':(in_array($tipo,['servicios','proveedores'],true)?$tipo:$tipo.'_vehiculos'); }
    private function consulta(string $tipo,string $q,string $estado,int $marca): array {
        $this->tabla($tipo); $w=[]; $p=[];
        if ($q!=='') { $w[]="c.nombre LIKE ? ESCAPE '!'"; $p[]='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%'; if($tipo==='proveedores'){ $w[count($w)-1]="(c.nombre LIKE ? ESCAPE '!' OR c.sucursal LIKE ? ESCAPE '!' OR c.telefono LIKE ? ESCAPE '!')"; $p[]=$p[0];$p[]=$p[0]; } }
        if (in_array($estado,['0','1'],true)) { $w[]='c.activo=?'; $p[]=(int)$estado; }
        if ($tipo==='modelos' && $marca) { $w[]='c.id_marca=?'; $p[]=$marca; }
        $from=$tipo==='modelos'?' FROM modelos_vehiculos c JOIN marcas_vehiculos m ON m.id=c.id_marca':' FROM '.$this->tabla($tipo).' c';
        return [$from.($w?' WHERE '.implode(' AND ',$w):''),$p];
    }
    public function listar(string $tipo,string $q='',string $estado='',int $marca=0): array {
        [$from,$p]=$this->consulta($tipo,$q,$estado,$marca);
        $cols=$tipo==='modelos'?'c.*,m.nombre AS marca,m.activo AS marca_activa':'c.*';
        $s=(new Conexion())->conect()->prepare('SELECT '.$cols.$from.' ORDER BY c.nombre,c.id');
        $s->execute($p); return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function paginar(string $tipo,string $q,string $estado,int $marca,int $pagina,int $limite): array {
        if(!in_array($limite,[20,50,100],true)) $limite=20;
        [$from,$p]=$this->consulta($tipo,$q,$estado,$marca);
        $pdo=(new Conexion())->conect();
        $s=$pdo->prepare('SELECT COUNT(*)'.$from); $s->execute($p); $total=(int)$s->fetchColumn();
        $paginas=max(1,(int)ceil($total/$limite)); $pagina=max(1,min($pagina,$paginas));
        $offset=($pagina-1)*$limite;
        $cols=$tipo==='modelos'?'c.*,m.nombre AS marca,m.activo AS marca_activa':'c.*';
        $s=$pdo->prepare('SELECT '.$cols.$from.' ORDER BY c.nombre,c.id LIMIT ? OFFSET ?');
        foreach($p as $i=>$v) $s->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);
        $s->bindValue(count($p)+1,$limite,PDO::PARAM_INT); $s->bindValue(count($p)+2,$offset,PDO::PARAM_INT);
        $s->execute(); $registros=$s->fetchAll(PDO::FETCH_ASSOC);
        return ['registros'=>$registros,'total'=>$total,'pagina'=>$pagina,'paginas'=>$paginas,'limite'=>$limite,'desde'=>$registros?$offset+1:0,'hasta'=>$registros?$offset+count($registros):0];
    }
    public function guardar(string $tipo,int $id,array $entrada,int $actor,bool $estado): void {
        $tabla=$this->tabla($tipo); $accion=$estado?'desactivar':($id?'editar':'crear');
        if($tipo==='estatus'){ $this->editarEstatus($id,$entrada,$actor,$estado); return; }
        $nombre=$entrada['nombre']??''; $activo=$entrada['activo']??null;
        if ($estado) { if (!$id || !in_array($activo,['0','1'],true)) throw new InvalidArgumentException('Estado inválido.'); }
        else { if (!is_string($nombre)||trim($nombre)===''||mb_strlen(trim($nombre))>(in_array($tipo,['servicios','proveedores'],true)?150:($tipo==='marcas'?80:100))) throw new InvalidArgumentException('Revisa el nombre.'); $nombre=trim($nombre); }
        $extra=[];
        if ($tipo==='proveedores' && !$estado) {
            foreach(['sucursal'=>100,'telefono'=>20,'correo'=>150,'direccion'=>255,'observaciones'=>2000] as $campo=>$max) {
                $v=$entrada[$campo]??'';
                if(!is_string($v)||mb_strlen(trim($v))>$max) throw new InvalidArgumentException('Revisa los datos del proveedor.');
                $extra[]=trim($v)===''?null:trim($v);
            }
            if($extra[2]!==null && !filter_var($extra[2],FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Correo electrónico inválido.');
        }
        if ($tipo==='servicios' && !$estado) {
            $descripcion=$entrada['descripcion']??''; $precio=$entrada['precio_sugerido']??'';
            $cantidad=$entrada['intervalo_cantidad']??''; $unidad=$entrada['intervalo_unidad']??'';
            if(!is_string($descripcion)||mb_strlen($descripcion)>2000||!is_string($precio)||!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$precio)) throw new InvalidArgumentException('Revisa la descripción y el precio en pesos.');
            if($cantidad==='' && $unidad==='') {$cantidad=null;$unidad=null;}
            else { $cantidad=filter_var($cantidad,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]); if($cantidad===false||!in_array($unidad,['DIAS','MESES','ANIOS'],true)) throw new InvalidArgumentException('Indica un intervalo completo o selecciona sin recordatorio.'); }
            $extra=[trim($descripcion)?:null,$precio,$cantidad,$unidad];
        }
        $pdo=(new Conexion())->conect(); $pdo->beginTransaction();
        try {
            $s=$pdo->prepare('SELECT p.codigo FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND p.activo=1 AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1)) AND p.codigo IN (?,?) FOR UPDATE'); $s->execute([$actor,$tipo.'.ver',$tipo.'.'.$accion]); if(count(array_unique($s->fetchAll(PDO::FETCH_COLUMN)))!==2) throw new InvalidArgumentException('Acceso denegado.');
            $antes=null; $marca=0;
            if ($id) { $s=$pdo->prepare("SELECT * FROM $tabla WHERE id=? FOR UPDATE"); $s->execute([$id]); $antes=$s->fetch(PDO::FETCH_ASSOC); if (!$antes) throw new InvalidArgumentException('Registro no encontrado.'); }
            if ($tipo==='modelos') {
                $marca=$id?(int)$antes['id_marca']:filter_var($entrada['id_marca']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if (!$marca) throw new InvalidArgumentException('Selecciona una marca.');
                $s=$pdo->prepare('SELECT activo FROM marcas_vehiculos WHERE id=? FOR UPDATE'); $s->execute([$marca]); $ma=$s->fetchColumn();
                if ($ma===false || ((!$estado || $activo==='1') && !(int)$ma)) throw new InvalidArgumentException('La marca debe estar activa.');
            }
            if ($estado) {
                if ($tipo==='marcas' && $activo==='0') { $s=$pdo->prepare('SELECT id FROM modelos_vehiculos WHERE id_marca=? AND activo=1 LIMIT 1 FOR UPDATE'); $s->execute([$id]); if($s->fetchColumn()) throw new InvalidArgumentException('Desactiva primero los modelos activos de esta marca.'); }
                $s=$pdo->prepare("UPDATE $tabla SET activo=? WHERE id=?"); $s->execute([(int)$activo,$id]);
             } elseif ($tipo==='proveedores') {
                $s=$pdo->prepare('SELECT id FROM proveedores WHERE nombre=? AND COALESCE(sucursal,\'\')=COALESCE(?,\'\') AND id<>? LIMIT 1 FOR UPDATE');
                $s->execute([$nombre,$extra[0],$id]); if($s->fetchColumn()) throw new InvalidArgumentException('Ya existe un proveedor con ese nombre y sucursal.');
                if($id){$s=$pdo->prepare('UPDATE proveedores SET nombre=?,sucursal=?,telefono=?,correo=?,direccion=?,observaciones=? WHERE id=?');$s->execute(array_merge([$nombre],$extra,[$id]));}
                else{$s=$pdo->prepare('INSERT INTO proveedores(nombre,sucursal,telefono,correo,direccion,observaciones) VALUES (?,?,?,?,?,?)');$s->execute(array_merge([$nombre],$extra));$id=(int)$pdo->lastInsertId();}
            } elseif ($tipo==='servicios') {
                if($id){$s=$pdo->prepare('UPDATE servicios SET nombre=?,descripcion=?,precio_sugerido=?,intervalo_cantidad=?,intervalo_unidad=? WHERE id=?');$s->execute(array_merge([$nombre],$extra,[$id]));}
                else {$s=$pdo->prepare('INSERT INTO servicios(nombre,descripcion,precio_sugerido,intervalo_cantidad,intervalo_unidad) VALUES (?,?,?,?,?)');$s->execute(array_merge([$nombre],$extra));$id=(int)$pdo->lastInsertId();}
            } elseif ($id) { $s=$pdo->prepare("UPDATE $tabla SET nombre=? WHERE id=?"); $s->execute([$nombre,$id]); }
            else { $s=$pdo->prepare($tipo==='marcas'?'INSERT INTO marcas_vehiculos(nombre) VALUES (?)':'INSERT INTO modelos_vehiculos(nombre,id_marca) VALUES (?,?)'); $s->execute($tipo==='marcas'?[$nombre]:[$nombre,$marca]); $id=(int)$pdo->lastInsertId(); }
            $s=$pdo->prepare("SELECT * FROM $tabla WHERE id=?"); $s->execute([$id]); $nuevo=$s->fetch(PDO::FETCH_ASSOC);
            Bitacora::registrar($pdo,$actor,$tipo,$estado?($activo==='1'?'ACTIVAR':'DESACTIVAR'):($antes?'EDITAR':'CREAR'),$tabla,$id,'Administración de catálogo'.($marca?' · Marca ID '.$marca:''),$antes,$nuevo);
            $pdo->commit();
        } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    private function editarEstatus(int $id,array $entrada,int $actor,bool $estado): void {
        $nombre=$entrada['nombre']??null; $color=$entrada['color']??null;
        if($estado||$id<1||!is_string($nombre)||trim($nombre)===''||mb_strlen(trim($nombre))>80||!is_string($color)||!preg_match('/^#[0-9a-fA-F]{6}$/D',$color)) throw new InvalidArgumentException('Revisa el nombre y el color.');
        $nombre=trim($nombre); $color=strtoupper($color); $pdo=(new Conexion())->conect(); $pdo->beginTransaction();
        try {
            $s=$pdo->prepare("SELECT p.codigo FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND r.id=1 AND r.protegido=1 AND p.activo=1 AND p.codigo IN ('estatus.ver','estatus.administrar') FOR UPDATE");
            $s->execute([$actor]); if(count(array_unique($s->fetchAll(PDO::FETCH_COLUMN)))!==2) throw new InvalidArgumentException('Acceso denegado.');
            $s=$pdo->prepare('SELECT * FROM estatus_ordenes WHERE id=? FOR UPDATE'); $s->execute([$id]); $antes=$s->fetch(PDO::FETCH_ASSOC); if(!$antes) throw new InvalidArgumentException('Estado no encontrado.');
            if (!(int)$antes['protegido'] || !(int)$antes['activo'] || !in_array($antes['codigo'],['PENDIENTE','EN_PROCESO','FINALIZADO','CANCELADO'],true)) throw new InvalidArgumentException('Estado fuera del flujo protegido.');
            $s=$pdo->prepare('SELECT id FROM estatus_ordenes WHERE nombre=? AND id<>? LIMIT 1'); $s->execute([$nombre,$id]); if($s->fetchColumn()) throw new InvalidArgumentException('Ya existe un estado con ese nombre.');
            $s=$pdo->prepare('UPDATE estatus_ordenes SET nombre=?,color=? WHERE id=?'); $s->execute([$nombre,$color,$id]);
            $nuevo=$antes; $nuevo['nombre']=$nombre; $nuevo['color']=$color;
            Bitacora::registrar($pdo,$actor,'estatus','EDITAR','estatus_ordenes',$id,'Color anterior: '.$antes['color'].'; nuevo: '.$color,$antes,$nuevo);
            $pdo->commit();
        } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
