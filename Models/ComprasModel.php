<?php
class ComprasModel {
    private function db(): PDO { return (new Conexion())->conect(); }
    public function proveedores(): array {
        return $this->db()->query("SELECT p.id,p.nombre,p.sucursal,p.activo FROM proveedores p WHERE EXISTS (SELECT 1 FROM compras c WHERE c.id_proveedor=p.id) ORDER BY p.nombre,p.sucursal,p.id")->fetchAll(PDO::FETCH_ASSOC);
    }
    public function paginar(string $q,int $proveedor,string $estado,string $desde,string $hasta,int $pagina,int $limite): array {
        if(!in_array($limite,[20,50,100],true)) $limite=20;
        $w=[];$a=[];
        if($q!==''){
            $like='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $w[]="(CAST(c.id AS CHAR) LIKE ? ESCAPE '!' OR c.numero_comprobante LIKE ? ESCAPE '!' OR p.nombre LIKE ? ESCAPE '!' OR p.sucursal LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM compras_detalle b WHERE b.id_compra=c.id AND (b.nombre LIKE ? ESCAPE '!' OR b.numero_parte LIKE ? ESCAPE '!')))";
            $a=array_fill(0,6,$like);
        }
        if($proveedor>0){$w[]='c.id_proveedor=?';$a[]=$proveedor;}
        if(in_array($estado,['1','0'],true)){$w[]='c.activo=?';$a[]=(int)$estado;}
        if($desde!==''){$w[]='c.fecha_compra>=?';$a[]=$desde;}
        if($hasta!==''){$w[]='c.fecha_compra<=?';$a[]=$hasta;}
        $from=' FROM compras c JOIN proveedores p ON p.id=c.id_proveedor'.($w?' WHERE '.implode(' AND ',$w):'');
        $pdo=$this->db();$s=$pdo->prepare('SELECT COUNT(*)'.$from);$s->execute($a);
        $total=(int)$s->fetchColumn();$paginas=max(1,(int)ceil($total/$limite));$pagina=max(1,min($pagina,$paginas));$offset=($pagina-1)*$limite;
        $s=$pdo->prepare('SELECT c.id,c.fecha_compra,c.numero_comprobante,c.activo,p.nombre proveedor,p.sucursal,(SELECT COUNT(*) FROM compras_detalle d WHERE d.id_compra=c.id) partidas,(SELECT COALESCE(SUM(ROUND(d.cantidad*d.costo_unitario,2)),0) FROM compras_detalle d WHERE d.id_compra=c.id) total_costo'.$from.' ORDER BY c.fecha_compra DESC,c.id DESC LIMIT ? OFFSET ?');
        foreach($a as $i=>$x)$s->bindValue($i+1,$x,is_int($x)?PDO::PARAM_INT:PDO::PARAM_STR);
        $s->bindValue(count($a)+1,$limite,PDO::PARAM_INT);$s->bindValue(count($a)+2,$offset,PDO::PARAM_INT);$s->execute();$r=$s->fetchAll(PDO::FETCH_ASSOC);
        return ['registros'=>$r,'total'=>$total,'pagina'=>$pagina,'paginas'=>$paginas,'limite'=>$limite,'desde'=>$r?$offset+1:0,'hasta'=>$r?$offset+count($r):0];
    }
    public function proveedoresActivos(): array {
        return $this->db()->query('SELECT id,nombre,sucursal FROM proveedores WHERE activo=1 ORDER BY nombre,sucursal,id')->fetchAll(PDO::FETCH_ASSOC);
    }
    public function crearCompra(int $proveedor,string $fecha,?string $numero,?string $observaciones,int $actor,bool $confirmar): int {
        if($proveedor<1||!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$fecha,$f)||!checkdate((int)$f[2],(int)$f[3],(int)$f[1])||$fecha<'1900-01-01')throw new InvalidArgumentException('Datos de compra inválidos.');
        $numero=$numero===null?null:trim($numero);if($numero==='')$numero=null;
        if(($numero!==null&&(!mb_check_encoding($numero,'UTF-8')||mb_strlen($numero,'UTF-8')>100))||($observaciones!==null&&(!mb_check_encoding($observaciones,'UTF-8')||mb_strlen($observaciones,'UTF-8')>2000)))throw new InvalidArgumentException('Datos de compra inválidos.');
        $u=Seguridad::usuario();if(!$u||(int)$u['id']!==$actor)throw new InvalidArgumentException('Sesión o actor inválido.');
        $pdo=$this->db();$pdo->beginTransaction();try {
            $s=$pdo->prepare('SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND p.activo=1 AND p.codigo=? AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1)) FOR UPDATE');
            foreach(['compras.ver','compras.crear','proveedores.ver'] as $perm){$s->execute([$actor,$perm]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('No tienes autorización para registrar compras.');}
            if($fecha>$pdo->query('SELECT CURRENT_DATE')->fetchColumn())throw new InvalidArgumentException('La fecha de compra no puede ser futura.');
            $s=$pdo->prepare('SELECT id FROM proveedores WHERE id=? AND activo=1 FOR UPDATE');$s->execute([$proveedor]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('El proveedor no está disponible.');
            if($numero!==null){$s=$pdo->prepare('SELECT id FROM compras WHERE id_proveedor=? AND numero_comprobante=? LIMIT 1 FOR UPDATE');$s->execute([$proveedor,$numero]);$duplicado=$s->fetchColumn();$s->closeCursor();if($duplicado&&!$confirmar)throw new DomainException('Ya existe una compra con este comprobante para el proveedor seleccionado, incluso si está anulada. Verifica el listado antes de confirmar.');}
            $s=$pdo->prepare('INSERT INTO compras (id_proveedor,id_usuario,numero_comprobante,fecha_compra,observaciones) VALUES (?,?,?,?,?)');$s->execute([$proveedor,$actor,$numero,$fecha,$observaciones]);$id=(int)$pdo->lastInsertId();
            Bitacora::registrar($pdo,$actor,'compras','crear','compras',$id,'Registro de compra #'.$id,null,['id'=>$id,'activo'=>1]);
            $pdo->commit();return $id;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function compraRefacciones(int $id,int $pagina): ?array {
        $pdo=$this->db();
        $s=$pdo->prepare('SELECT c.id,c.activo,c.fecha_compra,c.numero_comprobante,p.nombre proveedor,p.sucursal FROM compras c JOIN proveedores p ON p.id=c.id_proveedor WHERE c.id=?');$s->execute([$id]);$compra=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();if(!$compra)return null;
        $s=$pdo->prepare('SELECT COUNT(*) partidas,COALESCE(SUM(ROUND(cantidad*costo_unitario,2)),0) total FROM compras_detalle WHERE id_compra=?');$s->execute([$id]);$resumen=$s->fetch(PDO::FETCH_ASSOC);$s->closeCursor();
        $paginas=max(1,(int)ceil((int)$resumen['partidas']/20));$pagina=max(1,min($pagina,$paginas));
        $s=$pdo->prepare('SELECT id,nombre,marca,numero_parte,cantidad,costo_unitario,ROUND(cantidad*costo_unitario,2) subtotal,tipo_garantia,garantia_cantidad,garantia_unidad,condiciones_garantia,observaciones FROM compras_detalle WHERE id_compra=? ORDER BY id LIMIT 20 OFFSET ?');$s->bindValue(1,$id,PDO::PARAM_INT);$s->bindValue(2,($pagina-1)*20,PDO::PARAM_INT);$s->execute();
        return ['compra'=>$compra,'partidas'=>$s->fetchAll(PDO::FETCH_ASSOC),'resumen'=>$resumen,'pagina'=>$pagina,'paginas'=>$paginas];
    }
    private static function textoRefaccion($v,int $max,bool $obligatorio=false): ?string {
        if(!is_string($v))throw new InvalidArgumentException('Texto de refacción inválido.');
        $v=trim($v);if(($obligatorio&&$v==='')||!preg_match('/\A.{0,'.$max.'}\z/us',$v)||strpos($v,"\0")!==false)throw new InvalidArgumentException('Texto obligatorio o longitud inválida (máximo '.$max.' caracteres).');return $v===''?null:$v;
    }
    private static function decimalRefaccion($v,int $enteros,int $decimales,bool $positivo=false): string {
        if(!is_string($v)||!preg_match('/\A[0-9]{1,'.$enteros.'}(?:\.[0-9]{1,'.$decimales.'})?\z/',$v))throw new InvalidArgumentException('Cantidad o costo inválido. Usa punto decimal y no ingreses valores negativos.');
        $p=explode('.',$v,2);$a=ltrim($p[0],'0');$a=$a===''?'0':$a;$b=str_pad($p[1]??'',$decimales,'0');if($positivo&&$a==='0'&&trim($b,'0')==='')throw new InvalidArgumentException('La cantidad debe ser mayor que cero.');return $a.'.'.$b;
    }
    public static function validarRefacciones(array $filas): array {
        if(!array_is_list($filas)||count($filas)<1||count($filas)>50)throw new InvalidArgumentException('Registra entre 1 y 50 renglones por lote.');$normal=[];
        foreach($filas as $i=>$f){try {
            if(!is_array($f))throw new InvalidArgumentException('Renglón inválido.');
            $tipo=$f['tipo_garantia']??null;if(!in_array($tipo,['SIN_GARANTIA','TEMPORAL','DE_POR_VIDA','NO_ESPECIFICADA'],true))throw new InvalidArgumentException('Selecciona un tipo de garantía válido.');
            $gc=$f['garantia_cantidad']??'';$gu=$f['garantia_unidad']??'';
            if($tipo==='TEMPORAL'){
                if(!is_string($gc)||!preg_match('/\A[0-9]{1,5}\z/',$gc)||(int)$gc<1||(int)$gc>65535||!in_array($gu,['DIAS','MESES','ANIOS'],true))throw new InvalidArgumentException('Indica duración de garantía entre 1 y 65535 y su unidad.');$gc=(int)$gc;
            }else{if($gc!==''||$gu!=='')throw new InvalidArgumentException('La duración solo corresponde a garantías temporales.');$gc=null;$gu=null;}
            $normal[]=['nombre'=>self::textoRefaccion($f['nombre']??null,150,true),'marca'=>self::textoRefaccion($f['marca']??'',100),'numero_parte'=>self::textoRefaccion($f['numero_parte']??'',100),'cantidad'=>self::decimalRefaccion($f['cantidad']??null,7,3,true),'costo_unitario'=>self::decimalRefaccion($f['costo_unitario']??null,10,2),'tipo_garantia'=>$tipo,'garantia_cantidad'=>$gc,'garantia_unidad'=>$gu,'condiciones_garantia'=>self::textoRefaccion($f['condiciones_garantia']??'',2000),'observaciones'=>self::textoRefaccion($f['observaciones']??'',2000)];
        }catch(InvalidArgumentException $e){throw new InvalidArgumentException('Renglón '.($i+1).': '.$e->getMessage());}}
        return $normal;
    }
    public function agregarRefacciones(int $id,array $filas,int $actor): int {
        if($id<1)throw new InvalidArgumentException('Compra inválida.');$filas=self::validarRefacciones($filas);
        $u=Seguridad::usuario();if(!$u||(int)$u['id']!==$actor)throw new InvalidArgumentException('Sesión o actor inválido.');
        $pdo=$this->db();$pdo->beginTransaction();try {
            $s=$pdo->prepare('SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND p.activo=1 AND p.codigo=? AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1)) FOR UPDATE');
            foreach(['compras.ver','compras.editar'] as $perm){$s->execute([$actor,$perm]);$ok=$s->fetchColumn();$s->closeCursor();if(!$ok)throw new InvalidArgumentException('No tienes autorización para agregar refacciones.');}
            $s=$pdo->prepare('SELECT activo FROM compras WHERE id=? FOR UPDATE');$s->execute([$id]);$activo=$s->fetchColumn();$s->closeCursor();if($activo===false||(int)$activo!==1)throw new InvalidArgumentException('Compra inexistente o anulada.');
            $s=$pdo->prepare('SELECT id FROM compras_detalle WHERE id_compra=? FOR UPDATE');$s->execute([$id]);$n=count($s->fetchAll(PDO::FETCH_COLUMN));$s->closeCursor();if($n+count($filas)>200)throw new InvalidArgumentException('Máximo de 200 partidas por compra.');
            $s=$pdo->prepare('INSERT INTO compras_detalle (id_compra,nombre,marca,numero_parte,cantidad,costo_unitario,tipo_garantia,garantia_cantidad,garantia_unidad,condiciones_garantia,observaciones) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            foreach($filas as $f){$s->execute(array_merge([$id],array_values($f)));$detalle=(int)$pdo->lastInsertId();Bitacora::registrar($pdo,$actor,'compras','agregar_refaccion','compras_detalle',$detalle,'Refacción registrada en compra #'.$id,null,['id'=>$detalle,'id_compra'=>$id,'cantidad'=>$f['cantidad'],'costo_unitario'=>$f['costo_unitario'],'tipo_garantia'=>$f['tipo_garantia'],'garantia_cantidad'=>$f['garantia_cantidad'],'garantia_unidad'=>$f['garantia_unidad']]);}
            $pdo->commit();return count($filas);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
