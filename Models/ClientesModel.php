<?php
class ClientesModel {
    public function paginar(string $q,string $estado,int $pagina,int $limite): array {
        if (!in_array($limite,[20,50,100],true)) $limite=20;
        $w=[]; $params=[];
        if ($q!=='') {
            $like='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $w[]="(c.nombre LIKE ? ESCAPE '!' OR c.telefono LIKE ? ESCAPE '!' OR c.telefono_secundario LIKE ? ESCAPE '!')";
            $params=[$like,$like,$like];
            $digits=preg_replace('/[^0-9]/','',$q);
            if (strlen($digits)>=3 && preg_match('/^[0-9+().\s-]+$/D',$q)) {
                $normalize=static function($col) { return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE($col,' ',''),'-',''),'(',''),')',''),'+',''),'.','')"; };
                $w[0]=substr($w[0],0,-1).' OR '.$normalize('c.telefono').' LIKE ? OR '.$normalize('c.telefono_secundario').' LIKE ?)';
                $params[]='%'.$digits.'%'; $params[]='%'.$digits.'%';
            }
        }
        if (in_array($estado,['0','1'],true)) { $w[]='c.activo=?'; $params[]=(int)$estado; }
        $from=' FROM clientes c'.($w?' WHERE '.implode(' AND ',$w):'');
        $pdo=(new Conexion())->conect();
        $s=$pdo->prepare('SELECT COUNT(*)'.$from); $s->execute($params); $total=(int)$s->fetchColumn();
        $paginas=max(1,(int)ceil($total/$limite)); $pagina=max(1,min($pagina,$paginas)); $offset=($pagina-1)*$limite;
        $s=$pdo->prepare('SELECT c.id,c.nombre,c.telefono,c.telefono_secundario,c.correo,c.activo,(SELECT COUNT(*) FROM vehiculos_propietarios vp JOIN vehiculos v ON v.id=vp.id_vehiculo WHERE vp.id_cliente=c.id AND vp.fecha_fin IS NULL AND v.activo=1) AS vehiculos'.$from.' ORDER BY c.nombre,c.id LIMIT ? OFFSET ?');
        foreach($params as $i=>$v) $s->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);
        $s->bindValue(count($params)+1,$limite,PDO::PARAM_INT); $s->bindValue(count($params)+2,$offset,PDO::PARAM_INT);
        $s->execute(); $registros=$s->fetchAll(PDO::FETCH_ASSOC);
        return ['registros'=>$registros,'total'=>$total,'pagina'=>$pagina,'paginas'=>$paginas,'limite'=>$limite,'desde'=>$registros?$offset+1:0,'hasta'=>$registros?$offset+count($registros):0];
    }

    public function obtener(int $id): array {
        $pdo=(new Conexion())->conect();
        $s=$pdo->prepare('SELECT * FROM clientes WHERE id=?');$s->execute([$id]);
        $r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)throw new InvalidArgumentException('Cliente no encontrado.');return $r;
    }
    public function guardar(int $id,array $entrada,int $actor,bool $estado=false): array {
        $pdo=(new Conexion())->conect();$pdo->beginTransaction();
        try {
            $prev=null;
            if($id){$s=$pdo->prepare('SELECT * FROM clientes WHERE id=? FOR UPDATE');$s->execute([$id]);$prev=$s->fetch(PDO::FETCH_ASSOC);if(!$prev)throw new InvalidArgumentException('Cliente no encontrado.');}
            if($estado){
                $activo=$entrada['activo']??null;if(!$id||!in_array($activo,['0','1'],true))throw new InvalidArgumentException('Estado inválido.');
                $s=$pdo->prepare('UPDATE clientes SET activo=? WHERE id=?');$s->execute([$activo,$id]);
                Bitacora::registrar($pdo,$actor,'clientes',$activo==='1'?'restaurar':'desactivar','clientes',$id,'Cambio de estado del cliente',['activo'=>$prev['activo']],['activo'=>(int)$activo]);
            }else{
                $v=[];foreach(['nombre'=>150,'telefono'=>20,'telefono_secundario'=>20,'correo'=>150,'direccion'=>255,'observaciones'=>2000] as $k=>$max){
                    $x=$entrada[$k]??'';if(!is_string($x)||!mb_check_encoding($x,'UTF-8')||mb_strlen(trim($x))>$max)throw new InvalidArgumentException('Revisa el campo '.$k.'.');$v[$k]=trim($x)===''?null:trim($x);
                }
                if(!$v['nombre']||!$v['telefono'])throw new InvalidArgumentException('Nombre y teléfono son obligatorios.');
                foreach(['telefono','telefono_secundario'] as $k){if($v[$k]!==null){if(!preg_match('/^\+?[0-9(). -]+$/D',$v[$k]))throw new InvalidArgumentException('Teléfono inválido.');$v[$k]=preg_replace('/[^0-9]/','',$v[$k]);if(strlen($v[$k])<7||strlen($v[$k])>15)throw new InvalidArgumentException('El teléfono debe tener entre 7 y 15 dígitos.');}}
                if($v['correo']!==null&&!filter_var($v['correo'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Correo inválido.');
                foreach(['acepta_whatsapp','acepta_correo'] as $k){$x=$entrada[$k]??'0';if(!in_array($x,['0','1'],true))throw new InvalidArgumentException('Consentimiento inválido.');$v[$k]=(int)$x;}
                if($v['acepta_correo']&&!$v['correo'])throw new InvalidArgumentException('Registra un correo para autorizar comunicaciones por correo.');
                $normalize=static fn($c)=>"REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE($c,' ',''),'-',''),'(',''),')',''),'+',''),'.','')";
                $nums=array_values(array_unique(array_filter([$v['telefono'],$v['telefono_secundario']])));$marks=implode(',',array_fill(0,count($nums),'?'));
                $s=$pdo->prepare('SELECT COUNT(*) FROM clientes WHERE id<>? AND ('.$normalize('telefono')." IN ($marks) OR ".$normalize('telefono_secundario')." IN ($marks))");$s->execute(array_merge([$id],$nums,$nums));$duplicados=(int)$s->fetchColumn();
                if($duplicados&&($entrada['confirmar_duplicado']??'')!=='1'){$pdo->rollBack();return ['duplicado'=>true,'cantidad'=>$duplicados];}
                $cols=array_keys($v);if($id){$s=$pdo->prepare('UPDATE clientes SET '.implode(',',array_map(static fn($k)=>$k.'=?',$cols)).' WHERE id=?');$s->execute(array_merge(array_values($v),[$id]));}else{$s=$pdo->prepare('INSERT INTO clientes ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')');$s->execute(array_values($v));$id=(int)$pdo->lastInsertId();}
                // Registrar los campos modificados sin copiar teléfonos, correos ni domicilios a la bitácora.
                $cambios=[];foreach($v as $k=>$valor){if(!$prev||(string)($prev[$k]??'')!==(string)$valor)$cambios[]=$k;}
                Bitacora::registrar($pdo,$actor,'clientes',$prev?'editar':'crear','clientes',$id,'Campos: '.implode(', ',$cambios),$prev,$v);
            }
            $pdo->commit();return ['duplicado'=>false,'id'=>$id];
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
