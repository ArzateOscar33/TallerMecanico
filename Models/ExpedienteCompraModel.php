<?php
/** Consulta de solo lectura; no accede al almacenamiento privado. */
final class ExpedienteCompraModel {
    private function db(): PDO {return (new Conexion())->conect();}
    private static function fila(PDO $pdo,string $sql,int $id): ?array {
        $s=$pdo->prepare($sql);$s->execute([$id]);$r=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();return $r?:null;
    }
    private static function pagina(PDO $pdo,string $sql,int $id,int $n,int $total): array {
        $paginas=max(1,(int)ceil($total/20));$n=max(1,min($n,$paginas));
        $s=$pdo->prepare($sql.' LIMIT 20 OFFSET ?');$s->bindValue(1,$id,PDO::PARAM_INT);$s->bindValue(2,($n-1)*20,PDO::PARAM_INT);$s->execute();$filas=$s->fetchAll(PDO::FETCH_ASSOC);$s->closeCursor();
        return ['filas'=>$filas,'total'=>$total,'pagina'=>$n,'paginas'=>$paginas];
    }
    public function consultar(int $id,int $pp,int $pa,int $pd): ?array {
        Seguridad::exigirPermiso('compras.ver');
        $asignaciones=Seguridad::permite('ordenes.ver')&&Seguridad::permite('clientes.ver')&&Seguridad::permite('vehiculos.ver');
        $documentos=Seguridad::permite('documentos.ver');
        $pdo=$this->db();
        $c=self::fila($pdo,'SELECT c.id,c.activo,c.fecha_compra,c.numero_comprobante,c.observaciones,c.fecha_creacion,p.nombre proveedor,p.sucursal,u.nombre responsable FROM compras c JOIN proveedores p ON p.id=c.id_proveedor JOIN usuarios u ON u.id=c.id_usuario WHERE c.id=?',$id);
        if(!$c)return null;
        $res=self::fila($pdo,'SELECT COUNT(*) partidas,COALESCE(SUM(ROUND(cantidad*costo_unitario,2)),0) costo FROM compras_detalle WHERE id_compra=?',$id);
        $cant=$asignaciones?',COALESCE((SELECT SUM(sr.cantidad) FROM servicios_refacciones sr WHERE sr.id_compra_detalle=d.id),0) asignada,d.cantidad-COALESCE((SELECT SUM(sr.cantidad) FROM servicios_refacciones sr WHERE sr.id_compra_detalle=d.id),0) disponible':'';
        $partes=self::pagina($pdo,'SELECT d.id,d.nombre,d.marca,d.numero_parte,d.cantidad,d.costo_unitario,ROUND(d.cantidad*d.costo_unitario,2) subtotal,d.tipo_garantia,d.garantia_cantidad,d.garantia_unidad,d.condiciones_garantia'.$cant.' FROM compras_detalle d WHERE d.id_compra=? ORDER BY d.id',$id,$pp,(int)$res['partidas']);
        $eco=null;$asig=null;$docs=null;
        if($asignaciones){
            $from=' FROM servicios_refacciones sr JOIN compras_detalle d ON d.id=sr.id_compra_detalle JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle JOIN ordenes_servicio o ON o.id=od.id_orden JOIN estatus_ordenes e ON e.id=o.id_estatus';
            $eco=self::fila($pdo,"SELECT COUNT(*) asignaciones,COUNT(DISTINCT o.id) ordenes,COALESCE(SUM(CASE WHEN e.codigo<>'CANCELADO' THEN ROUND(sr.cantidad*d.costo_unitario,2) ELSE 0 END),0) costo,COALESCE(SUM(CASE WHEN e.codigo<>'CANCELADO' THEN ROUND(sr.cantidad*sr.precio_venta_unitario,2) ELSE 0 END),0) venta,COALESCE(SUM(CASE WHEN e.codigo<>'CANCELADO' THEN ROUND(sr.cantidad*sr.precio_venta_unitario,2)-ROUND(sr.cantidad*d.costo_unitario,2) ELSE 0 END),0) margen".$from.' WHERE d.id_compra=?',$id);
            $from.=' JOIN vehiculos_propietarios vp ON vp.id=o.id_vehiculo_propietario JOIN clientes cl ON cl.id=vp.id_cliente JOIN vehiculos v ON v.id=vp.id_vehiculo JOIN modelos_vehiculos mo ON mo.id=v.id_modelo JOIN marcas_vehiculos ma ON ma.id=mo.id_marca';
            $asig=self::pagina($pdo,'SELECT sr.id,d.id partida,d.nombre refaccion,sr.cantidad,sr.precio_venta_unitario,ROUND(sr.cantidad*sr.precio_venta_unitario,2) importe,o.id orden,od.nombre_servicio,e.nombre estatus,e.codigo,cl.nombre cliente,ma.nombre marca,mo.nombre modelo,v.anio,v.placas'.$from.' WHERE d.id_compra=? ORDER BY sr.id DESC',$id,$pa,(int)$eco['asignaciones']);
        }
        if($documentos){
            $n=self::fila($pdo,'SELECT COUNT(*) total FROM compras_documentos WHERE id_compra=? AND activo=1',$id);
            $docs=self::pagina($pdo,'SELECT id,nombre_original,tipo_mime,tamanio_bytes,fecha_subida FROM compras_documentos WHERE id_compra=? AND activo=1 ORDER BY id DESC',$id,$pd,(int)$n['total']);
        }
        return ['compra'=>$c,'resumen'=>$res,'partes'=>$partes,'economia'=>$eco,'asignaciones'=>$asig,'documentos'=>$docs];
    }
}
