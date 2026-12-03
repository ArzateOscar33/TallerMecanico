<?php
final class AsignacionesCompraModel {
    private function db(): PDO {return (new Conexion())->conect();}
    public const CONSULTA=['compras.ver','ordenes.ver','clientes.ver','vehiculos.ver'];
    public const ESCRITURA=['compras.ver','compras.editar','ordenes.ver','ordenes.editar','clientes.ver','vehiculos.ver'];
    public static function validar(array $datos): array {
        $r=[];
        foreach(['compra','partida','detalle'] as $k){$v=filter_var($datos[$k]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);if(!$v)throw new InvalidArgumentException('Selecciona una compra, refacción y servicio válidos.');$r[$k]=$v;}
        foreach(['cantidad'=>[7,3],'precio'=>[10,2]] as $k=>[$e,$d]){$v=$datos[$k]??null;if(!is_string($v)||!preg_match('/\A[0-9]{1,'.$e.'}(?:\.[0-9]{1,'.$d.'})?\z/',$v))throw new InvalidArgumentException('Cantidad o precio inválido. Usa punto decimal.');$p=explode('.',$v);$r[$k]=(ltrim($p[0],'0')?:'0').'.'.str_pad($p[1]??'',$d,'0');}
        if($r['cantidad']==='0.000')throw new InvalidArgumentException('La cantidad debe ser mayor que cero.');
        $obs=$datos['observaciones']??'';if(!is_string($obs)||!preg_match('/\A.{0,500}\z/us',$obs)||strpos($obs,"\0")!==false)throw new InvalidArgumentException('Observaciones inválidas (máximo 500 caracteres).');$obs=trim($obs);$r['observaciones']=$obs===''?null:$obs;return $r;
    }
    private static function miles(string $n): int { $p=explode('.',$n,2);return (int)$p[0]*1000+(int)str_pad($p[1]??'',3,'0'); }
    public function consultar(int $compra,int $partida,string $q,int $pagina,int $busqueda): ?array {
        $pdo=$this->db();
        $s=$pdo->prepare('SELECT d.id,d.nombre,d.marca,d.numero_parte,d.cantidad,d.costo_unitario,c.activo,c.fecha_compra,p.nombre proveedor,p.sucursal,COALESCE((SELECT SUM(sr.cantidad) FROM servicios_refacciones sr WHERE sr.id_compra_detalle=d.id),0) asignada,d.cantidad-COALESCE((SELECT SUM(sr.cantidad) FROM servicios_refacciones sr WHERE sr.id_compra_detalle=d.id),0) disponible FROM compras_detalle d JOIN compras c ON c.id=d.id_compra JOIN proveedores p ON p.id=c.id_proveedor WHERE d.id=? AND c.id=?');$s->execute([$partida,$compra]);$pieza=$s->fetch(PDO::FETCH_ASSOC);if(!$pieza)return null;
        $from=' FROM servicios_refacciones sr JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle JOIN ordenes_servicio o ON o.id=od.id_orden JOIN estatus_ordenes e ON e.id=o.id_estatus JOIN vehiculos_propietarios vp ON vp.id=o.id_vehiculo_propietario JOIN clientes cl ON cl.id=vp.id_cliente JOIN vehiculos v ON v.id=vp.id_vehiculo JOIN modelos_vehiculos mo ON mo.id=v.id_modelo JOIN marcas_vehiculos ma ON ma.id=mo.id_marca WHERE sr.id_compra_detalle=?';
        $s=$pdo->prepare('SELECT COUNT(*)'.$from);$s->execute([$partida]);$total=(int)$s->fetchColumn();$paginas=max(1,(int)ceil($total/20));$pagina=max(1,min($pagina,$paginas));
        $s=$pdo->prepare('SELECT sr.id,sr.cantidad,sr.precio_venta_unitario,sr.observaciones,e.codigo,ROUND(sr.cantidad*sr.precio_venta_unitario,2) importe,o.id orden,od.nombre_servicio,e.nombre estatus,cl.nombre cliente,ma.nombre marca,mo.nombre modelo,v.anio,v.placas'.$from.' ORDER BY sr.id DESC LIMIT 20 OFFSET ?');$s->bindValue(1,$partida,PDO::PARAM_INT);$s->bindValue(2,($pagina-1)*20,PDO::PARAM_INT);$s->execute();$asignaciones=$s->fetchAll(PDO::FETCH_ASSOC);
        $busquedaOriginal=$busqueda;$resultados=[];$busPaginas=1;$busqueda=1;$busTotal=0;
        if((int)$pieza['activo']===1&&self::miles((string)$pieza['cantidad'])>self::miles((string)$pieza['asignada'])&&Seguridad::permite('compras.editar')&&Seguridad::permite('ordenes.editar')){
            $from=" FROM ordenes_servicio_detalle od JOIN ordenes_servicio o ON o.id=od.id_orden JOIN estatus_ordenes e ON e.id=o.id_estatus JOIN vehiculos_propietarios vp ON vp.id=o.id_vehiculo_propietario JOIN clientes cl ON cl.id=vp.id_cliente JOIN vehiculos v ON v.id=vp.id_vehiculo JOIN modelos_vehiculos mo ON mo.id=v.id_modelo JOIN marcas_vehiculos ma ON ma.id=mo.id_marca WHERE e.codigo IN ('PENDIENTE','EN_PROCESO') AND e.activo=1 AND NOT EXISTS (SELECT 1 FROM servicios_refacciones sr WHERE sr.id_orden_detalle=od.id AND sr.id_compra_detalle=?)";
            $a=[$partida];if($q!==''){$like='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$from.=" AND (CAST(o.id AS CHAR) LIKE ? ESCAPE '!' OR cl.nombre LIKE ? ESCAPE '!' OR cl.telefono LIKE ? ESCAPE '!' OR cl.telefono_secundario LIKE ? ESCAPE '!' OR v.placas LIKE ? ESCAPE '!' OR CONCAT(ma.nombre,' ',mo.nombre,' ',v.anio) LIKE ? ESCAPE '!' OR od.nombre_servicio LIKE ? ESCAPE '!')";$a=array_merge($a,array_fill(0,7,$like));}
            $s=$pdo->prepare('SELECT COUNT(*)'.$from);$s->execute($a);$busTotal=(int)$s->fetchColumn();$busPaginas=max(1,(int)ceil($busTotal/20));$busqueda=max(1,min($busquedaOriginal,$busPaginas));
            $s=$pdo->prepare('SELECT od.id detalle,od.nombre_servicio,o.id orden,cl.nombre cliente,ma.nombre marca,mo.nombre modelo,v.anio,v.placas,e.nombre estatus'.$from.' ORDER BY o.id DESC,od.id DESC LIMIT 20 OFFSET ?');foreach($a as $i=>$v)$s->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);$s->bindValue(count($a)+1,($busqueda-1)*20,PDO::PARAM_INT);$s->execute();$resultados=$s->fetchAll(PDO::FETCH_ASSOC);
        }
        $s=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN e.codigo<>'CANCELADO' THEN ROUND(sr.cantidad*sr.precio_venta_unitario,2) ELSE 0 END),0) venta,COALESCE(SUM(CASE WHEN e.codigo<>'CANCELADO' THEN ROUND(sr.cantidad*d.costo_unitario,2) ELSE 0 END),0) costo,COALESCE(SUM(CASE WHEN e.codigo<>'CANCELADO' THEN ROUND(sr.cantidad*sr.precio_venta_unitario,2)-ROUND(sr.cantidad*d.costo_unitario,2) ELSE 0 END),0) margen FROM servicios_refacciones sr JOIN compras_detalle d ON d.id=sr.id_compra_detalle JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle JOIN ordenes_servicio o ON o.id=od.id_orden JOIN estatus_ordenes e ON e.id=o.id_estatus WHERE sr.id_compra_detalle=?");$s->execute([$partida]);$economia=$s->fetch(PDO::FETCH_ASSOC);
        return compact('economia','pieza' ,'asignaciones','total','pagina','paginas','resultados','busqueda','busPaginas','busTotal','q','compra','partida');
    }
    public function asignar(array $datos,int $actor): int {
        $r=self::validar($datos);$u=Seguridad::usuario();if(!$u||(int)$u['id']!==$actor)throw new InvalidArgumentException('Sesión inválida.');
        $pdo=$this->db();$pdo->beginTransaction();try{
            $s=$pdo->prepare('SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND p.activo=1 AND p.codigo=? AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1)) FOR UPDATE');foreach(self::ESCRITURA as $perm){$s->execute([$actor,$perm]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('No tienes autorización para asignar refacciones.');}
            // Identificar la orden y bloquear su cabecera antes del servicio, como OrdenesModel.
            $s=$pdo->prepare('SELECT id_orden FROM ordenes_servicio_detalle WHERE id=?');$s->execute([$r['detalle']]);$orden=$s->fetchColumn();$s->closeCursor();if(!$orden)throw new InvalidArgumentException('Servicio no encontrado.');
            $s=$pdo->prepare('SELECT id_estatus FROM ordenes_servicio WHERE id=? FOR UPDATE');$s->execute([$orden]);$estado=$s->fetchColumn();$s->closeCursor();if(!$estado)throw new InvalidArgumentException('Orden no encontrada.');
            $s=$pdo->prepare('SELECT codigo FROM estatus_ordenes WHERE id=? AND activo=1 AND protegido=1 FOR UPDATE');$s->execute([$estado]);$codigo=$s->fetchColumn();$s->closeCursor();if(!in_array($codigo,['PENDIENTE','EN_PROCESO'],true))throw new InvalidArgumentException('La orden está cerrada o no admite asignaciones.');
            $s=$pdo->prepare('SELECT id FROM ordenes_servicio_detalle WHERE id=? AND id_orden=? FOR UPDATE');$s->execute([$r['detalle'],$orden]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('El servicio ya no está disponible.');
            $s=$pdo->prepare('SELECT activo FROM compras WHERE id=? FOR UPDATE');$s->execute([$r['compra']]);$activo=$s->fetchColumn();$s->closeCursor();if((int)$activo!==1)throw new InvalidArgumentException('Compra inexistente o anulada.');
            $s=$pdo->prepare('SELECT cantidad FROM compras_detalle WHERE id=? AND id_compra=? FOR UPDATE');$s->execute([$r['partida'],$r['compra']]);$comprada=$s->fetchColumn();$s->closeCursor();if($comprada===false)throw new InvalidArgumentException('La refacción no pertenece a esta compra.');
            // Lectura bloqueante, no una instantánea anterior de REPEATABLE READ.
            $s=$pdo->prepare('SELECT id_orden_detalle,cantidad FROM servicios_refacciones WHERE id_compra_detalle=? FOR UPDATE');$s->execute([$r['partida']]);$asignada=0;foreach($s->fetchAll(PDO::FETCH_ASSOC) as $fila){if((int)$fila['id_orden_detalle']===$r['detalle'])throw new InvalidArgumentException('Esta partida ya está asignada a ese servicio.');$asignada+=self::miles((string)$fila['cantidad']);}$s->closeCursor();
            if(self::miles($r['cantidad'])>self::miles((string)$comprada)-$asignada)throw new InvalidArgumentException('Cantidad superior a la disponible. Recarga la pantalla.');
            $s=$pdo->prepare('INSERT INTO servicios_refacciones (id_orden_detalle,id_compra_detalle,cantidad,precio_venta_unitario,observaciones) VALUES (?,?,?,?,?)');$s->execute([$r['detalle'],$r['partida'],$r['cantidad'],$r['precio'],$r['observaciones']]);$id=(int)$pdo->lastInsertId();
            Bitacora::registrar($pdo,$actor,'compras','asignar_refaccion','servicios_refacciones',$id,'Compra #'.$r['compra'].' partida #'.$r['partida'].' → orden #'.$orden.' servicio #'.$r['detalle'],null,['id'=>$id,'id_compra'=>$r['compra'],'id_compra_detalle'=>$r['partida'],'id_orden_detalle'=>$r['detalle'],'id_orden'=>(int)$orden,'cantidad'=>$r['cantidad'],'precio_venta_unitario'=>$r['precio']]);$pdo->commit();return $id;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public static function versionAsignacion(array $r): string {
        return hash('sha256',json_encode(array_map(static fn($v)=>$v===null?null:(string)$v,[$r['id'],$r['cantidad'],$r['precio_venta_unitario'],$r['observaciones']]),JSON_THROW_ON_ERROR));
    }
    public static function versionCosto(array $r): string {
        return hash('sha256',(string)$r['id'].'|'.(string)$r['costo_unitario']);
    }
    public static function precioValido($v): string {
        if(!is_string($v)||!preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',$v))throw new InvalidArgumentException('Costo o precio inválido.');
        $p=explode('.',$v);return (ltrim($p[0],'0')?:'0').'.'.str_pad($p[1]??'',2,'0');
    }
    private function autorizarEconomia(PDO $pdo,int $actor,array $permisos): void {
        $u=Seguridad::usuario();if(!$u||(int)$u['id']!==$actor)throw new InvalidArgumentException('Sesión inválida.');
        $s=$pdo->prepare('SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND p.activo=1 AND p.codigo=? AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1)) FOR UPDATE');
        foreach($permisos as $perm){$s->execute([$actor,$perm]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('No tienes autorización.');}
    }
    public function modificarCosto(int $compra,int $partida,string $version,$costo,int $actor): void {
        $costo=self::precioValido($costo);$pdo=$this->db();$pdo->beginTransaction();try{
            $this->autorizarEconomia($pdo,$actor,self::ESCRITURA);
            $s=$pdo->prepare('SELECT activo FROM compras WHERE id=? FOR UPDATE');$s->execute([$compra]);$activo=$s->fetchColumn();$s->closeCursor();if((int)$activo!==1)throw new InvalidArgumentException('Compra inexistente o anulada.');
            $s=$pdo->prepare('SELECT id,costo_unitario FROM compras_detalle WHERE id=? AND id_compra=? FOR UPDATE');$s->execute([$partida,$compra]);$r=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();if(!$r||!hash_equals(self::versionCosto($r),$version))throw new InvalidArgumentException('La partida cambió. Recarga la pantalla.');
            $s=$pdo->prepare('SELECT id FROM servicios_refacciones WHERE id_compra_detalle=? FOR UPDATE');$s->execute([$partida]);$existe=$s->fetchColumn();$s->closeCursor();if($existe)throw new InvalidArgumentException('No se puede cambiar el costo de una partida con asignaciones.');
            $s=$pdo->prepare('UPDATE compras_detalle SET costo_unitario=? WHERE id=? AND id_compra=?');$s->execute([$costo,$partida,$compra]);
            Bitacora::registrar($pdo,$actor,'compras','editar','compras_detalle',$partida,'Costo de partida de compra #'.$compra,$r,['costo_unitario'=>$costo]);$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function modificarAsignacion(int $compra,int $partida,int $id,string $accion,string $version,array $datos,int $actor): void {
        if(!in_array($accion,['editar','revertir'],true))throw new InvalidArgumentException('Acción inválida.');
        $motivo=$datos['motivo']??'';if($accion==='revertir'&&(!is_string($motivo)||!preg_match('/\A.{1,350}\z/us',trim($motivo))||strpos($motivo,"\0")!==false))throw new InvalidArgumentException('Indica el motivo de reversión (1 a 350 caracteres).');
        $pdo=$this->db();$pdo->beginTransaction();try{
            $this->autorizarEconomia($pdo,$actor,self::ESCRITURA);
            $s=$pdo->prepare('SELECT sr.id_orden_detalle,od.id_orden FROM servicios_refacciones sr JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle WHERE sr.id=? AND sr.id_compra_detalle=?');$s->execute([$id,$partida]);$rel=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();if(!$rel)throw new InvalidArgumentException('Asignación no encontrada.');
            $s=$pdo->prepare('SELECT id_estatus FROM ordenes_servicio WHERE id=? FOR UPDATE');$s->execute([$rel['id_orden']]);$estado=$s->fetchColumn();$s->closeCursor();
            $s=$pdo->prepare('SELECT codigo FROM estatus_ordenes WHERE id=? AND activo=1 AND protegido=1 FOR UPDATE');$s->execute([$estado]);$codigo=$s->fetchColumn();$s->closeCursor();
            if(!in_array($codigo,$accion==='editar'?['PENDIENTE','EN_PROCESO']:['PENDIENTE','EN_PROCESO','CANCELADO'],true))throw new InvalidArgumentException('El estatus no permite esta operación.');
            $s=$pdo->prepare('SELECT id FROM ordenes_servicio_detalle WHERE id=? AND id_orden=? FOR UPDATE');$s->execute([$rel['id_orden_detalle'],$rel['id_orden']]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('Servicio no encontrado.');
            $s=$pdo->prepare('SELECT activo FROM compras WHERE id=? FOR UPDATE');$s->execute([$compra]);$activo=$s->fetchColumn();$s->closeCursor();if((int)$activo!==1)throw new InvalidArgumentException('Compra inexistente o anulada.');
            $s=$pdo->prepare('SELECT cantidad FROM compras_detalle WHERE id=? AND id_compra=? FOR UPDATE');$s->execute([$partida,$compra]);$comprada=$s->fetchColumn();$s->closeCursor();if($comprada===false)throw new InvalidArgumentException('Partida no encontrada.');
            $s=$pdo->prepare('SELECT id,id_orden_detalle,cantidad,precio_venta_unitario,observaciones FROM servicios_refacciones WHERE id_compra_detalle=? FOR UPDATE');$s->execute([$partida]);$r=null;$otras=0;foreach($s->fetchAll(PDO::FETCH_ASSOC) as $fila){if((int)$fila['id']===$id)$r=$fila;else $otras+=self::miles((string)$fila['cantidad']);}$s->closeCursor();
            if(!$r||(int)$r['id_orden_detalle']!==(int)$rel['id_orden_detalle']||!hash_equals(self::versionAsignacion($r),$version))throw new InvalidArgumentException('La asignación cambió. Recarga la pantalla.');
            $s=$pdo->prepare('SELECT id FROM garantias_reclamaciones WHERE id_servicio_refaccion=? OR id_refaccion_reemplazo=? FOR UPDATE');$s->execute([$id,$id]);$dep=$s->fetchColumn();$s->closeCursor();if($dep)throw new InvalidArgumentException('La asignación tiene una reclamación o reemplazo asociado.');
            if($accion==='editar'){
                $n=self::validar(['compra'=>$compra,'partida'=>$partida,'detalle'=>$rel['id_orden_detalle'],'cantidad'=>$datos['cantidad']??null,'precio'=>$datos['precio']??null,'observaciones'=>$datos['observaciones']??'']);
                if(self::miles($n['cantidad'])>self::miles((string)$comprada)-$otras)throw new InvalidArgumentException('Cantidad superior a la disponible.');
                $s=$pdo->prepare('UPDATE servicios_refacciones SET cantidad=?,precio_venta_unitario=?,observaciones=? WHERE id=?');$s->execute([$n['cantidad'],$n['precio'],$n['observaciones'],$id]);$nuevo=['cantidad'=>$n['cantidad'],'precio_venta_unitario'=>$n['precio']];
            }else{$s=$pdo->prepare('DELETE FROM servicios_refacciones WHERE id=?');$s->execute([$id]);$nuevo=null;}
            Bitacora::registrar($pdo,$actor,'compras',$accion,'servicios_refacciones',$id,'Compra #'.$compra.' partida #'.$partida.' orden #'.$rel['id_orden'].' servicio #'.$rel['id_orden_detalle'].($accion==='revertir'?' · Motivo: '.trim($motivo):''),$r,$nuevo);$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
