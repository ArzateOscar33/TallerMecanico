<?php
final class DocumentosCompraModel {
    private function db(): PDO {return (new Conexion())->conect();}
    public function listar(int $id,int $pagina): ?array {
        $pdo=$this->db();$s=$pdo->prepare('SELECT c.id,c.activo,c.fecha_compra,c.numero_comprobante,p.nombre proveedor,p.sucursal FROM compras c JOIN proveedores p ON p.id=c.id_proveedor WHERE c.id=?');$s->execute([$id]);$c=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();if(!$c)return null;
        $s=$pdo->prepare('SELECT COUNT(*) FROM compras_documentos WHERE id_compra=? AND activo=1');$s->execute([$id]);$n=(int)$s->fetchColumn();$s->closeCursor();$pages=max(1,(int)ceil($n/20));$pagina=max(1,min($pages,$pagina));
        $s=$pdo->prepare('SELECT id,nombre_original,tipo_mime,tamanio_bytes,fecha_subida FROM compras_documentos WHERE id_compra=? AND activo=1 ORDER BY id DESC LIMIT 20 OFFSET ?');$s->bindValue(1,$id,PDO::PARAM_INT);$s->bindValue(2,($pagina-1)*20,PDO::PARAM_INT);$s->execute();return ['compra'=>$c,'documentos'=>$s->fetchAll(PDO::FETCH_ASSOC),'total'=>$n,'pagina'=>$pagina,'paginas'=>$pages];
    }
    public function obtener(int $compra,int $id): ?array {
        $s=$this->db()->prepare('SELECT id,nombre_original,ruta_archivo,tipo_mime,tamanio_bytes,hash_sha256 FROM compras_documentos WHERE id_compra=? AND id=? AND activo=1');$s->execute([$compra,$id]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public function subir(int $compra,array $f,int $actor): array {
        $u=Seguridad::usuario();if(!$u||(int)$u['id']!==$actor)throw new InvalidArgumentException('Sesión inválida.');
        $meta=ArchivoCompra::recibir($f);$pdo=$this->db();$clave=null;$commit=false;
        $pdo->beginTransaction();try {
            $s=$pdo->prepare('SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND p.activo=1 AND p.codigo=? AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1)) FOR UPDATE');
            foreach(['compras.ver','documentos.ver','documentos.subir'] as $perm){$s->execute([$actor,$perm]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('No tienes autorización para cargar documentos.');}
            $s=$pdo->prepare('SELECT activo FROM compras WHERE id=? FOR UPDATE');$s->execute([$compra]);$a=$s->fetchColumn();$s->closeCursor();if((int)$a!==1)throw new InvalidArgumentException('Compra no disponible o anulada.');
            $s=$pdo->prepare('SELECT id,nombre_original,ruta_archivo,tipo_mime,tamanio_bytes,hash_sha256 FROM compras_documentos WHERE id_compra=? AND hash_sha256=? AND activo=1 LIMIT 1');$s->execute([$compra,$meta['hash']]);$existente=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();
            if($existente){ArchivoCompra::verificar($existente);$pdo->commit();return ['id'=>(int)$existente['id'],'duplicado'=>true];}
            $s=$pdo->prepare('SELECT COUNT(*) FROM compras_documentos WHERE id_compra=? AND activo=1');$s->execute([$compra]);$n=(int)$s->fetchColumn();$s->closeCursor();if($n>=30)throw new InvalidArgumentException('Máximo de 30 documentos activos por compra.');
            $clave=ArchivoCompra::guardar($f['tmp_name'],$meta);
            $s=$pdo->prepare('INSERT INTO compras_documentos (id_compra,id_usuario,nombre_original,ruta_archivo,tipo_mime,tamanio_bytes,hash_sha256) VALUES (?,?,?,?,?,?,?)');$s->execute([$compra,$actor,$meta['nombre'],$clave,$meta['mime'],$meta['bytes'],$meta['hash']]);$id=(int)$pdo->lastInsertId();
            Bitacora::registrar($pdo,$actor,'documentos','subir','compras_documentos',$id,'Comprobante agregado a compra #'.$compra,null,['id'=>$id,'id_compra'=>$compra,'activo'=>1,'tipo_mime'=>$meta['mime'],'tamanio_bytes'=>$meta['bytes']]);
            $commit=true;$pdo->commit();return ['id'=>$id,'duplicado'=>false];
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($clave!==null&&!$commit){try{@unlink(ArchivoCompra::ruta($clave));}catch(Throwable $ignored){error_log('[Compras documentos] No se pudo limpiar un archivo.');}}throw $e;}
    }
}
