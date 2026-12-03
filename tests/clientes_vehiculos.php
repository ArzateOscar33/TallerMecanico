<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
try {
    require_once __DIR__.'/../Config/Config.php';
    require_once __DIR__.'/../Config/App/Conexion.php';
    require_once __DIR__.'/../Models/ClientesModel.php';
    require_once __DIR__.'/../Models/VehiculosModel.php';
    require_once __DIR__.'/../Libraries/Services/Bitacora.php';
    $pdo=(new Conexion())->conect(); $fallos=0;
    $check=static function(bool $ok,string $msg) use (&$fallos): void {echo ($ok?'[OK] ':'[ERROR] ').$msg.PHP_EOL; if(!$ok)$fallos++;};
    $n=static function(string $sql) use ($pdo): int {return (int)$pdo->query($sql)->fetchColumn();};
    $cm=new ClientesModel(); $vm=new VehiculosModel();
    foreach(['clientes','vehiculos'] as $tabla){
        $total=$n('SELECT COUNT(*) FROM '.$tabla); echo "$tabla: $total registros\n";
        $page=static function(string $estado,int $p,int $l) use($tabla,$cm,$vm):array{return $tabla==='clientes'?$cm->paginar('',$estado,$p,$l):$vm->paginar('',$estado,0,$p,$l);};
        foreach([20,50,100] as $l){
            $r=$page('',1,$l);$check($r['total']===$total&&count($r['registros'])===min($l,$total)&&$r['pagina']===1,"$tabla primera pagina ($l)");
            $r=$page('',PHP_INT_MAX,$l);$last=max(1,(int)ceil($total/$l));$check($r['pagina']===$last&&count($r['registros'])===max(0,$total-($last-1)*$l),"$tabla ultima pagina ($l)");
        }
        foreach(['0','1'] as $e){$r=$page($e,1,20);$check($r['total']===$n('SELECT COUNT(*) FROM '.$tabla.' WHERE activo='.$e),"$tabla filtro estado $e");}
        $check($page('',1,999)['limite']===20,"$tabla limite invalido normalizado");
    }
    $check($n('SELECT COUNT(*) FROM (SELECT v.id FROM vehiculos v LEFT JOIN vehiculos_propietarios p ON p.id_vehiculo=v.id AND p.fecha_fin IS NULL GROUP BY v.id HAVING COUNT(p.id)<>1) x')===0,'Un propietario actual por vehiculo');
    $check($n('SELECT COUNT(*) FROM vehiculos_propietarios WHERE fecha_fin IS NOT NULL AND fecha_fin<=fecha_inicio')===0,'Fechas de propiedad validas');
    $check($n('SELECT COUNT(*) FROM vehiculos_propietarios a JOIN vehiculos_propietarios b ON a.id_vehiculo=b.id_vehiculo AND a.id<b.id WHERE (a.fecha_fin IS NULL OR b.fecha_inicio<a.fecha_fin) AND (b.fecha_fin IS NULL OR a.fecha_inicio<b.fecha_fin)')===0,'Periodos de propiedad sin solapamientos');
    $check($n('SELECT COUNT(*) FROM vehiculos v LEFT JOIN modelos_vehiculos m ON m.id=v.id_modelo LEFT JOIN marcas_vehiculos a ON a.id=m.id_marca WHERE m.id IS NULL OR a.id IS NULL')===0,'Referencias marca-modelo validas');
    $check($n("SELECT COUNT(*) FROM permisos WHERE activo=1 AND codigo IN ('clientes.ver','clientes.crear','clientes.editar','clientes.eliminar','clientes.restaurar','vehiculos.ver','vehiculos.crear','vehiculos.editar','vehiculos.eliminar','vehiculos.restaurar','vehiculos.transferir')")===11,'Permisos base disponibles');
    $dups=$n("SELECT COUNT(*) FROM (SELECT UPPER(REPLACE(REPLACE(TRIM(placas),' ',''),'-','')) p FROM vehiculos WHERE activo=1 AND placas IS NOT NULL AND TRIM(placas)<>'' GROUP BY p HAVING COUNT(*)>1) x");
    echo ($dups?'[AVISO] ':'[OK] ')."Grupos de placas activas repetidas: $dups (no se modifican).\n";
    $id=(int)$pdo->query('SELECT id_cliente FROM vehiculos_propietarios WHERE fecha_fin IS NULL ORDER BY id LIMIT 1')->fetchColumn();
    if($id){$r=$vm->paginar('','',0,1,20,$id);$s=$pdo->prepare('SELECT COUNT(*) FROM vehiculos_propietarios WHERE id_cliente=? AND fecha_fin IS NULL');$s->execute([$id]);$check($r['total']===(int)$s->fetchColumn(),'Filtro por propietario actual');}else echo "[OMITIDO] Filtro por propietario: sin datos.\n";
    $method=new ReflectionMethod(Bitacora::class,'limpiar');$method->setAccessible(true);$check($method->invoke(null,['id_cliente'=>1,'id_vehiculo'=>2,'telefono'=>'prueba','correo'=>'prueba','contrasena'=>'prueba','token'=>'prueba'])===['id_cliente'=>1,'id_vehiculo'=>2],'Filtro de auditoria sin secretos');
    echo ($fallos?'Diagnostico con incidencias.':'[OK] Diagnostico completado.')." No se modificaron datos.\n";exit($fallos?1:0);
} catch(Throwable $e){fwrite(STDERR,'[ERROR] Diagnostico interrumpido: '.get_class($e).PHP_EOL);exit(1);}
