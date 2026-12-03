<?php
class OrdenesModel {
    private function db(): PDO {return (new Conexion())->conect();}
    private function autorizarEscritura(PDO $pdo,int $actor,array $permisos): void {
        $u=Seguridad::usuario();
        if(!$u||(int)$u['id']!==$actor)throw new InvalidArgumentException('Sesión o actor inválido.');
        $s=$pdo->prepare('SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND p.activo=1 AND p.codigo=? AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1)) FOR UPDATE');
        foreach($permisos as $permiso){$s->execute([$actor,$permiso]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('No tienes autorización para esta operación.');}
    }
    public function estatus(): array {return $this->db()->query('SELECT id,nombre FROM estatus_ordenes ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);}
    public function paginar(string $q,int $estado,string $desde,string $hasta,int $pagina,int $limite,int $cliente=0,int $vehiculo=0): array {
        if(!in_array($limite,[20,50,100],true))$limite=20;
        $w=[];$a=[];
        if($q!==''){
            $like='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $w[]="(CAST(o.id AS CHAR) LIKE ? ESCAPE '!' OR c.nombre LIKE ? ESCAPE '!' OR c.telefono LIKE ? ESCAPE '!' OR c.telefono_secundario LIKE ? ESCAPE '!' OR v.placas LIKE ? ESCAPE '!' OR CONCAT(m.nombre,' ',mo.nombre,' ',v.anio) LIKE ? ESCAPE '!')";
            $a=array_fill(0,6,$like);
        }
        if($cliente>0){$w[]='vp.id_cliente=?';$a[]=$cliente;}
        if($vehiculo>0){$w[]='vp.id_vehiculo=?';$a[]=$vehiculo;}
        if($estado>0){$w[]='o.id_estatus=?';$a[]=$estado;}
        if($desde!==''){$w[]='o.fecha_orden>=?';$a[]=$desde;}
        if($hasta!==''){$w[]='o.fecha_orden<=?';$a[]=$hasta;}
        $from=' FROM ordenes_servicio o JOIN vehiculos_propietarios vp ON vp.id=o.id_vehiculo_propietario JOIN clientes c ON c.id=vp.id_cliente JOIN vehiculos v ON v.id=vp.id_vehiculo JOIN modelos_vehiculos mo ON mo.id=v.id_modelo JOIN marcas_vehiculos m ON m.id=mo.id_marca JOIN estatus_ordenes e ON e.id=o.id_estatus'.($w?' WHERE '.implode(' AND ',$w):'');
        $pdo=$this->db();$s=$pdo->prepare('SELECT COUNT(*)'.$from);$s->execute($a);$total=(int)$s->fetchColumn();$paginas=max(1,(int)ceil($total/$limite));$pagina=max(1,min($pagina,$paginas));$offset=($pagina-1)*$limite;
        $s=$pdo->prepare('SELECT o.id,o.fecha_orden,v.id id_vehiculo,vp.fecha_fin fin_propiedad,c.nombre cliente,v.anio,v.placas,m.nombre marca,mo.nombre modelo,e.nombre estatus,e.codigo,e.color,(SELECT COUNT(*) FROM ordenes_servicio_detalle d WHERE d.id_orden=o.id) servicios,(SELECT COALESCE(SUM(d.precio),0) FROM ordenes_servicio_detalle d WHERE d.id_orden=o.id) total_servicios,((SELECT COALESCE(SUM(d.precio),0) FROM ordenes_servicio_detalle d WHERE d.id_orden=o.id)+(SELECT COALESCE(SUM(ROUND(sr.cantidad*sr.precio_venta_unitario,2)),0) FROM servicios_refacciones sr JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle WHERE od.id_orden=o.id)) total_general'.$from.' ORDER BY o.fecha_orden DESC,o.id DESC LIMIT ? OFFSET ?');
        foreach($a as $i=>$x)$s->bindValue($i+1,$x,is_int($x)?PDO::PARAM_INT:PDO::PARAM_STR);$s->bindValue(count($a)+1,$limite,PDO::PARAM_INT);$s->bindValue(count($a)+2,$offset,PDO::PARAM_INT);$s->execute();$r=$s->fetchAll(PDO::FETCH_ASSOC);
        return ['registros'=>$r,'total'=>$total,'pagina'=>$pagina,'paginas'=>$paginas,'limite'=>$limite,'desde'=>$r?$offset+1:0,'hasta'=>$r?$offset+count($r):0];
    }
    public function buscarClientes(string $q): array {
        $like='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$s=$this->db()->prepare("SELECT id,nombre,telefono FROM clientes WHERE activo=1 AND (nombre LIKE ? ESCAPE '!' OR telefono LIKE ? ESCAPE '!' OR telefono_secundario LIKE ? ESCAPE '!') ORDER BY nombre,id LIMIT 20");$s->execute([$like,$like,$like]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function vehiculosCliente(int $cliente): array {
        $s=$this->db()->prepare('SELECT vp.id propiedad,v.id,v.anio,v.placas,m.nombre marca,mo.nombre modelo FROM vehiculos_propietarios vp JOIN clientes c ON c.id=vp.id_cliente JOIN vehiculos v ON v.id=vp.id_vehiculo JOIN modelos_vehiculos mo ON mo.id=v.id_modelo JOIN marcas_vehiculos m ON m.id=mo.id_marca WHERE vp.id_cliente=? AND vp.fecha_fin IS NULL AND c.activo=1 AND v.activo=1 ORDER BY m.nombre,mo.nombre,v.id');$s->execute([$cliente]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function crear(int $cliente,int $vehiculo,int $propiedad,string $fecha,string $obs,int $actor): int {
        $pdo=$this->db();$pdo->beginTransaction();try {
            $this->autorizarEscritura($pdo,$actor,['ordenes.ver','ordenes.crear','clientes.ver','vehiculos.ver']);
            $s=$pdo->prepare('SELECT activo FROM vehiculos WHERE id=? FOR UPDATE');$s->execute([$vehiculo]);if((int)$s->fetchColumn()!==1)throw new InvalidArgumentException('El vehículo no está activo.');
            $s=$pdo->prepare('SELECT id,id_cliente,fecha_inicio FROM vehiculos_propietarios WHERE id_vehiculo=? AND fecha_fin IS NULL FOR UPDATE');$s->execute([$vehiculo]);$rel=$s->fetch(PDO::FETCH_ASSOC);
            if(!$rel||(int)$rel['id']!==$propiedad||(int)$rel['id_cliente']!==$cliente)throw new InvalidArgumentException('El propietario cambió. Selecciona nuevamente el vehículo.');
            if($fecha<substr($rel['fecha_inicio'],0,10))throw new InvalidArgumentException('La fecha precede al inicio de la propiedad actual.');
            $s=$pdo->prepare('SELECT activo FROM clientes WHERE id=? FOR UPDATE');$s->execute([$cliente]);if((int)$s->fetchColumn()!==1)throw new InvalidArgumentException('El cliente no está activo.');
            $s=$pdo->prepare("SELECT id FROM estatus_ordenes WHERE codigo='PENDIENTE' AND activo=1 AND protegido=1 FOR UPDATE");$s->execute();$estado=(int)$s->fetchColumn();if(!$estado)throw new RuntimeException('Estado inicial ausente.');
            $s=$pdo->prepare('INSERT INTO ordenes_servicio (id_vehiculo_propietario,id_estatus,id_usuario,fecha_orden,observaciones) VALUES (?,?,?,?,?)');$s->execute([$propiedad,$estado,$actor,$fecha,$obs!==''?$obs:null]);$id=(int)$pdo->lastInsertId();
            $s=$pdo->prepare('INSERT INTO ordenes_estatus_historial (id_orden,id_estatus_anterior,id_estatus_nuevo,id_usuario,observaciones) VALUES (?,NULL,?,?,?)');$s->execute([$id,$estado,$actor,'Creación de orden']);
            Bitacora::registrar($pdo,$actor,'ordenes','crear','ordenes_servicio',$id,'Creación de orden',null,['id_cliente'=>$cliente,'id_vehiculo'=>$vehiculo,'id_estatus'=>$estado]);$pdo->commit();return $id;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function ordenServicios(int $id): ?array {
        $s=$this->db()->prepare('SELECT o.id,o.fecha_orden,e.codigo,e.nombre estatus FROM ordenes_servicio o JOIN estatus_ordenes e ON e.id=o.id_estatus WHERE o.id=?');$s->execute([$id]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public function detallesServicios(int $id): array {
        $s=$this->db()->prepare('SELECT id,nombre_servicio,precio,intervalo_cantidad,intervalo_unidad,observaciones FROM ordenes_servicio_detalle WHERE id_orden=? ORDER BY id');$s->execute([$id]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function catalogoServicios(): array {
        return $this->db()->query('SELECT id,nombre,precio_sugerido,intervalo_cantidad,intervalo_unidad FROM servicios WHERE activo=1 ORDER BY nombre,id')->fetchAll(PDO::FETCH_ASSOC);
    }
    public function agregarServicios(int $id,array $ids,int $actor): void {
        if(count($ids)<1||count($ids)>50)throw new InvalidArgumentException('Selecciona entre 1 y 50 servicios.');
        $pdo=$this->db();$pdo->beginTransaction();try {
            $this->autorizarEscritura($pdo,$actor,['ordenes.ver','ordenes.editar','servicios.ver']);
            $s=$pdo->prepare('SELECT id_estatus FROM ordenes_servicio WHERE id=? FOR UPDATE');$s->execute([$id]);$estado=$s->fetchColumn();if(!$estado)throw new InvalidArgumentException('Orden no encontrada.');
            $s=$pdo->prepare('SELECT codigo FROM estatus_ordenes WHERE id=?');$s->execute([$estado]);if(!in_array($s->fetchColumn(),['PENDIENTE','EN_PROCESO'],true))throw new InvalidArgumentException('La orden ya no admite cambios.');
            $s=$pdo->prepare('SELECT COUNT(*) FROM ordenes_servicio_detalle WHERE id_orden=?');$s->execute([$id]);if((int)$s->fetchColumn()+count($ids)>200)throw new InvalidArgumentException('Máximo 200 servicios por orden.');
            $q=$pdo->prepare('SELECT id,nombre,descripcion,precio_sugerido,intervalo_cantidad,intervalo_unidad FROM servicios WHERE id=? AND activo=1 FOR UPDATE');
            $ins=$pdo->prepare('INSERT INTO ordenes_servicio_detalle (id_orden,id_servicio,nombre_servicio,descripcion,precio,intervalo_cantidad,intervalo_unidad) VALUES (?,?,?,?,?,?,?)');
            foreach($ids as $sid){$q->execute([$sid]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new InvalidArgumentException('Un servicio ya no está disponible.');$ins->execute([$id,$r['id'],$r['nombre'],isset($r['descripcion'])?mb_substr($r['descripcion'],0,255):null,$r['precio_sugerido'],$r['intervalo_cantidad'],$r['intervalo_unidad']]);$detalle=(int)$pdo->lastInsertId();Bitacora::registrar($pdo,$actor,'ordenes','crear','ordenes_servicio_detalle',$detalle,'Servicio agregado a orden #'.$id,null,['id_orden'=>$id,'id_servicio'=>$sid,'precio'=>$r['precio_sugerido']]);}
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public static function versionDetalle(array $r): string {
        return hash('sha256',json_encode(array_map(fn($v)=>$v===null?null:(string)$v,[$r['id'],$r['precio'],$r['intervalo_cantidad'],$r['intervalo_unidad'],$r['observaciones']]),JSON_THROW_ON_ERROR));
    }
    public function modificarServicio(int $orden,int $detalle,string $accion,array $datos,string $version,int $actor): void {
        $pdo=$this->db();$pdo->beginTransaction();try {
            $this->autorizarEscritura($pdo,$actor,['ordenes.ver','ordenes.editar','servicios.ver']);
            $s=$pdo->prepare('SELECT id_estatus FROM ordenes_servicio WHERE id=? FOR UPDATE');$s->execute([$orden]);$estado=$s->fetchColumn();
            $s=$pdo->prepare('SELECT codigo FROM estatus_ordenes WHERE id=?');$s->execute([$estado]);if(!in_array($s->fetchColumn(),['PENDIENTE','EN_PROCESO'],true))throw new InvalidArgumentException('La orden no admite cambios.');
            $s=$pdo->prepare('SELECT id,precio,intervalo_cantidad,intervalo_unidad,observaciones FROM ordenes_servicio_detalle WHERE id=? AND id_orden=? FOR UPDATE');$s->execute([$detalle,$orden]);$r=$s->fetch(PDO::FETCH_ASSOC);
            if(!$r||!hash_equals(self::versionDetalle($r),$version))throw new InvalidArgumentException('El servicio cambió. Recarga la orden.');
            if($accion==='quitar'){$s=$pdo->prepare('DELETE FROM ordenes_servicio_detalle WHERE id=? AND id_orden=?');$s->execute([$detalle,$orden]);$nuevo=null;}
            elseif($accion==='editar'){$s=$pdo->prepare('UPDATE ordenes_servicio_detalle SET precio=?,intervalo_cantidad=?,intervalo_unidad=?,observaciones=? WHERE id=? AND id_orden=?');$s->execute([$datos['precio'],$datos['intervalo_cantidad'],$datos['intervalo_unidad'],$datos['observaciones'],$detalle,$orden]);$nuevo=$datos;}
            else throw new InvalidArgumentException('Acción inválida.');
            Bitacora::registrar($pdo,$actor,'ordenes',$accion==='quitar'?'eliminar':'editar','ordenes_servicio_detalle',$detalle,'Servicio de orden #'.$orden,$r,$nuevo);$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public static function transiciones(string $codigo): array {
        return match($codigo){'PENDIENTE'=>['EN_PROCESO'=>'ordenes.editar','CANCELADO'=>'ordenes.cancelar'],'EN_PROCESO'=>['FINALIZADO'=>'ordenes.finalizar','CANCELADO'=>'ordenes.cancelar'],default=>[]};
    }
    public function expedienteOrden(int $id): ?array {
        $pdo=$this->db();$pdo->beginTransaction();try {
            $s=$pdo->prepare('SELECT o.id,o.fecha_orden,o.fecha_inicio,o.fecha_finalizacion,o.fecha_cancelacion,o.motivo_cancelacion,o.observaciones,o.fecha_creacion,e.codigo,e.nombre estatus,e.color,c.id id_cliente,c.nombre cliente,c.telefono,v.id id_vehiculo,v.anio,v.placas,m.nombre marca,mo.nombre modelo,u.nombre creador,vp.fecha_fin fin_propiedad FROM ordenes_servicio o JOIN vehiculos_propietarios vp ON vp.id=o.id_vehiculo_propietario JOIN clientes c ON c.id=vp.id_cliente JOIN vehiculos v ON v.id=vp.id_vehiculo JOIN modelos_vehiculos mo ON mo.id=v.id_modelo JOIN marcas_vehiculos m ON m.id=mo.id_marca JOIN estatus_ordenes e ON e.id=o.id_estatus JOIN usuarios u ON u.id=o.id_usuario WHERE o.id=?');$s->execute([$id]);$orden=$s->fetch(PDO::FETCH_ASSOC);if(!$orden){$pdo->commit();return null;}
            $s=$pdo->prepare('SELECT id,nombre_servicio,descripcion,precio,intervalo_cantidad,intervalo_unidad,observaciones FROM ordenes_servicio_detalle WHERE id_orden=? ORDER BY id');$s->execute([$id]);$detalles=$s->fetchAll(PDO::FETCH_ASSOC);
            $s=$pdo->prepare('SELECT COUNT(*) cantidad,COALESCE(SUM(precio),0) total FROM ordenes_servicio_detalle WHERE id_orden=?');$s->execute([$id]);$resumen=$s->fetch(PDO::FETCH_ASSOC);
            $s=$pdo->prepare('SELECT sr.id,od.nombre_servicio,cd.nombre,cd.marca,cd.numero_parte,sr.cantidad,sr.precio_venta_unitario,ROUND(sr.cantidad*sr.precio_venta_unitario,2) subtotal FROM servicios_refacciones sr JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle JOIN compras_detalle cd ON cd.id=sr.id_compra_detalle WHERE od.id_orden=? ORDER BY od.id,sr.id');$s->execute([$id]);$refacciones=$s->fetchAll(PDO::FETCH_ASSOC);
            $s=$pdo->prepare('SELECT COALESCE(SUM(ROUND(sr.cantidad*sr.precio_venta_unitario,2)),0) total_refacciones FROM servicios_refacciones sr JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle WHERE od.id_orden=?');$s->execute([$id]);$resumen['total_refacciones']=$s->fetchColumn();$s->closeCursor();
            $s=$pdo->prepare('SELECT CAST(? AS DECIMAL(30,2))+CAST(? AS DECIMAL(30,2))');$s->execute([$resumen['total'],$resumen['total_refacciones']]);$resumen['total_general']=$s->fetchColumn();$s->closeCursor();
            $s=$pdo->prepare('SELECT h.fecha_registro,a.nombre anterior,n.nombre nuevo,u.nombre responsable,h.observaciones FROM ordenes_estatus_historial h LEFT JOIN estatus_ordenes a ON a.id=h.id_estatus_anterior JOIN estatus_ordenes n ON n.id=h.id_estatus_nuevo JOIN usuarios u ON u.id=h.id_usuario WHERE h.id_orden=? ORDER BY h.id DESC');$s->execute([$id]);$historial=$s->fetchAll(PDO::FETCH_ASSOC);$pdo->commit();return compact('orden','detalles','resumen','historial','refacciones');
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function estadoOrden(int $id): ?array {
        $s=$this->db()->prepare('SELECT o.id,o.id_estatus,o.fecha_orden,o.fecha_inicio,o.fecha_finalizacion,o.fecha_cancelacion,o.motivo_cancelacion,e.codigo,e.nombre estatus FROM ordenes_servicio o JOIN estatus_ordenes e ON e.id=o.id_estatus WHERE o.id=?');$s->execute([$id]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public function historialEstatus(int $id): array {
        $s=$this->db()->prepare('SELECT h.fecha_registro,a.nombre anterior,n.nombre nuevo,u.nombre responsable,h.observaciones FROM ordenes_estatus_historial h LEFT JOIN estatus_ordenes a ON a.id=h.id_estatus_anterior JOIN estatus_ordenes n ON n.id=h.id_estatus_nuevo JOIN usuarios u ON u.id=h.id_usuario WHERE h.id_orden=? ORDER BY h.id DESC');$s->execute([$id]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function cambiarEstatus(int $id,int $esperado,string $destino,string $motivo,int $actor): void {
        $permisos=['EN_PROCESO'=>'ordenes.editar','FINALIZADO'=>'ordenes.finalizar','CANCELADO'=>'ordenes.cancelar'];
        if(!isset($permisos[$destino]))throw new InvalidArgumentException('Transición no permitida.');
        $pdo=$this->db();$pdo->beginTransaction();try {
            $this->autorizarEscritura($pdo,$actor,['ordenes.ver',$permisos[$destino]]);
            $s=$pdo->prepare('SELECT id_estatus,fecha_inicio,fecha_finalizacion,fecha_cancelacion FROM ordenes_servicio WHERE id=? FOR UPDATE');$s->execute([$id]);$o=$s->fetch(PDO::FETCH_ASSOC);
            if(!$o||(int)$o['id_estatus']!==$esperado)throw new InvalidArgumentException('La orden cambió. Recarga la pantalla.');
            $s=$pdo->prepare('SELECT codigo FROM estatus_ordenes WHERE id=? AND activo=1 AND protegido=1');$s->execute([$esperado]);$codigo=$s->fetchColumn();$permitidos=self::transiciones((string)$codigo);
            if(!isset($permitidos[$destino])||$o['fecha_finalizacion']!==null||$o['fecha_cancelacion']!==null)throw new InvalidArgumentException('Transición no permitida.');
            if(mb_strlen($motivo)>500||($destino==='CANCELADO'&&trim($motivo)===''))throw new InvalidArgumentException('Motivo inválido.');
            $s=$pdo->prepare('SELECT id FROM estatus_ordenes WHERE codigo=? AND activo=1 AND protegido=1');$s->execute([$destino]);$nuevo=(int)$s->fetchColumn();if(!$nuevo)throw new RuntimeException('Estado de destino ausente.');
            if($destino==='FINALIZADO'){$s=$pdo->prepare('SELECT COUNT(*) FROM ordenes_servicio_detalle WHERE id_orden=?');$s->execute([$id]);if(!(int)$s->fetchColumn())throw new InvalidArgumentException('Agrega al menos un servicio antes de finalizar.');if(!$o['fecha_inicio'])throw new InvalidArgumentException('La orden no tiene fecha de inicio.');}
            $ahora=$pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn();
            $inicio=$destino==='EN_PROCESO'?$ahora:$o['fecha_inicio'];$fin=$destino==='FINALIZADO'?$ahora:null;$cancel=$destino==='CANCELADO'?$ahora:null;
            $s=$pdo->prepare('UPDATE ordenes_servicio SET id_estatus=?,fecha_inicio=?,fecha_finalizacion=?,fecha_cancelacion=?,motivo_cancelacion=? WHERE id=?');$s->execute([$nuevo,$inicio,$fin,$cancel,$cancel?$motivo:null,$id]);
            $s=$pdo->prepare('INSERT INTO ordenes_estatus_historial (id_orden,id_estatus_anterior,id_estatus_nuevo,id_usuario,observaciones) VALUES (?,?,?,?,?)');$s->execute([$id,$esperado,$nuevo,$actor,$motivo!==''?$motivo:null]);
            Bitacora::registrar($pdo,$actor,'ordenes','editar','ordenes_servicio',$id,'Cambio de estatus',['id_estatus'=>$esperado],['id_estatus'=>$nuevo,'fecha_finalizacion'=>$fin]);$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function configuracionComprobante(): array {
        return $this->db()->query('SELECT nombre_taller,telefono,correo,direccion,mensaje_pie_pdf FROM configuraciones WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:[];
    }
}
