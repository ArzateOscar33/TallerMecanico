<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
try {
    require_once __DIR__.'/../Config/App/Controller.php';
    require_once __DIR__.'/../Config/Helpers.php';
    require_once __DIR__.'/../Controllers/Ordenes.php';
    require_once __DIR__.'/../Models/OrdenesModel.php';
    require_once __DIR__.'/../Libraries/Services/Bitacora.php';
    require_once __DIR__.'/../Libraries/Services/ReintentoOrden.php';
    $fallos=0;$check=static function(bool $ok,string $msg)use(&$fallos):void{echo ($ok?'[OK] ':'[ERROR] ').$msg.PHP_EOL;if(!$ok)$fallos++;};
    // Sesión CLI aislada, no comparte cookies ni archivos de sesiones del taller.
    $dir=sys_get_temp_dir().'/tm-ordenes-'.bin2hex(random_bytes(8));if(!mkdir($dir,0700))throw new RuntimeException('No se pudo aislar sesión de prueba');
    $res=[];
    try {
        if(!session_start(['save_path'=>$dir,'use_cookies'=>0,'cache_limiter'=>'']))throw new RuntimeException('Sesión de prueba no disponible');
        $k=bin2hex(random_bytes(16));$calls=0;$fn=static function()use(&$calls):array{return ['id'=>++$calls];};
        $a=ReintentoOrden::ejecutar($k,'crear',[1],$fn);$b=ReintentoOrden::ejecutar($k,'crear',[1],$fn);
        $res['Reintento idéntico no ejecuta otra escritura']=$a===$b&&$calls===1;
        $reject=false;try{ReintentoOrden::ejecutar($k,'crear',[2],$fn);}catch(InvalidArgumentException $e){$reject=true;}$res['Reutilización de clave con datos distintos rechazada']=$reject&&$calls===1;
        $k2=bin2hex(random_bytes(16));try{ReintentoOrden::ejecutar($k2,'servicios',[1],static function(){throw new RuntimeException('simulación');});}catch(RuntimeException $e){}
        $res['Una operación fallida se puede reintentar']=ReintentoOrden::ejecutar($k2,'servicios',[1],$fn)===['id'=>2];
        $reject=false;try{ReintentoOrden::ejecutar(null,'crear',[1],$fn);}catch(InvalidArgumentException $e){$reject=true;}$res['Clave ausente rechazada']=$reject;
    }finally{if(session_status()===PHP_SESSION_ACTIVE){$_SESSION=[];session_destroy();}foreach(glob($dir.'/sess_*')?:[] as $f)unlink($f);rmdir($dir);}
    foreach($res as $msg=>$ok)$check($ok,$msg);
    $rc=new ReflectionClass(Ordenes::class);$routes=['index','clientes','vehiculos','guardar','servicios','agregarServicios','modificarServicio','estatus','cambiarEstatus','detalle','pdf'];
    foreach($routes as $r)$check(mvcAccionPermitida($rc,$r),'Ruta autorizada: '.$r);
    $check(!mvcAccionPermitida($rc,'json')&&!mvcAccionPermitida($rc,'cargarModel')&&!mvcAccionPermitida($rc,'__construct'),'Métodos internos no accesibles');
    $check(OrdenesModel::transiciones('PENDIENTE')===['EN_PROCESO'=>'ordenes.editar','CANCELADO'=>'ordenes.cancelar']&&OrdenesModel::transiciones('EN_PROCESO')===['FINALIZADO'=>'ordenes.finalizar','CANCELADO'=>'ordenes.cancelar']&&OrdenesModel::transiciones('FINALIZADO')===[]&&OrdenesModel::transiciones('CANCELADO')===[],'Transiciones y cierre de órdenes');
    $v=['id'=>1,'precio'=>'10.00','intervalo_cantidad'=>null,'intervalo_unidad'=>null,'observaciones'=>null];$v2=$v;$v2['precio']='11.00';$check(OrdenesModel::versionDetalle($v)!==OrdenesModel::versionDetalle($v2),'Versión cambia al modificar importe');
    $rm=new ReflectionMethod(Bitacora::class,'limpiar');$rm->setAccessible(true);$check($rm->invoke(null,['id_orden'=>1,'id_servicio'=>2,'precio'=>'10.00','token'=>'secreto','contrasena'=>'secreto','observaciones'=>'privado'])===['id_orden'=>1,'id_servicio'=>2,'precio'=>'10.00'],'Auditoría conserva identificadores y excluye secretos');
    if(in_array('--sin-db',$argv,true)){echo "Pruebas aisladas. MySQL no consultado.\n";exit($fallos?1:0);}
    require_once __DIR__.'/../Config/Config.php';require_once __DIR__.'/../Config/App/Conexion.php';
    $pdo=(new Conexion())->conect();$n=static fn(string $sql):int=>(int)$pdo->query($sql)->fetchColumn();$m=new OrdenesModel();
    $total=$n('SELECT COUNT(*) FROM ordenes_servicio');echo "Órdenes: $total\n";
    foreach([20,50,100] as $l){$p=$m->paginar('',0,'','',1,$l);$check($p['total']===$total&&count($p['registros'])===min($l,$total),'Primera página: '.$l);$p=$m->paginar('',0,'','',PHP_INT_MAX,$l);$last=max(1,(int)ceil($total/$l));$check($p['pagina']===$last&&count($p['registros'])===max(0,$total-($last-1)*$l),'Última página: '.$l);}
    $check($m->paginar('',0,'','',1,999)['limite']===20,'Límite inválido normalizado');
    $check($n("SELECT COUNT(*) FROM estatus_ordenes WHERE activo=1 AND protegido=1 AND codigo IN ('PENDIENTE','EN_PROCESO','FINALIZADO','CANCELADO')")===4,'Cuatro estatus protegidos');
    $check($n("SELECT COUNT(*) FROM permisos WHERE activo=1 AND codigo IN ('ordenes.ver','ordenes.crear','ordenes.editar','ordenes.finalizar','ordenes.cancelar','ordenes.pdf','clientes.ver','vehiculos.ver','servicios.ver')")===9,'Permisos requeridos activos');
    $check($n('SELECT COUNT(*) FROM ordenes_servicio o LEFT JOIN vehiculos_propietarios p ON p.id=o.id_vehiculo_propietario WHERE p.id IS NULL OR o.fecha_orden<DATE(p.fecha_inicio) OR (p.fecha_fin IS NOT NULL AND o.fecha_orden>DATE(p.fecha_fin))')===0,'Propietario histórico y fecha de orden coherentes');
    $check($n("SELECT COUNT(*) FROM ordenes_servicio_detalle WHERE precio<0 OR (intervalo_cantidad IS NULL)<>(intervalo_unidad IS NULL) OR intervalo_cantidad=0 OR (intervalo_unidad IS NOT NULL AND intervalo_unidad NOT IN ('DIAS','MESES','ANIOS'))")===0,'Precios e intervalos válidos');
    $check($n('SELECT COUNT(*) FROM (SELECT id_orden FROM ordenes_servicio_detalle GROUP BY id_orden HAVING COUNT(*)>200) d')===0,'Máximo de 200 servicios por orden');
    $check($n("SELECT COUNT(*) FROM ordenes_servicio o JOIN estatus_ordenes e ON e.id=o.id_estatus WHERE e.codigo NOT IN ('PENDIENTE','EN_PROCESO','FINALIZADO','CANCELADO') OR (e.codigo='PENDIENTE' AND (o.fecha_inicio IS NOT NULL OR o.fecha_finalizacion IS NOT NULL OR o.fecha_cancelacion IS NOT NULL)) OR (e.codigo='EN_PROCESO' AND (o.fecha_inicio IS NULL OR o.fecha_finalizacion IS NOT NULL OR o.fecha_cancelacion IS NOT NULL)) OR (e.codigo='FINALIZADO' AND (o.fecha_inicio IS NULL OR o.fecha_finalizacion IS NULL OR o.fecha_cancelacion IS NOT NULL OR o.fecha_finalizacion<o.fecha_inicio OR NOT EXISTS(SELECT 1 FROM ordenes_servicio_detalle d WHERE d.id_orden=o.id))) OR (e.codigo='CANCELADO' AND (o.fecha_cancelacion IS NULL OR o.fecha_finalizacion IS NOT NULL OR COALESCE(TRIM(o.motivo_cancelacion),'')='' OR o.fecha_cancelacion<o.fecha_inicio))")===0,'Fechas y requisitos de cada estatus');
    $s=$pdo->query('SELECT o.id orden,o.id_estatus actual,h.id historial,h.id_estatus_anterior previo,h.id_estatus_nuevo nuevo,a.codigo codigo_previo,b.codigo codigo_nuevo FROM ordenes_servicio o LEFT JOIN ordenes_estatus_historial h ON h.id_orden=o.id LEFT JOIN estatus_ordenes a ON a.id=h.id_estatus_anterior LEFT JOIN estatus_ordenes b ON b.id=h.id_estatus_nuevo ORDER BY o.id,h.id');
    $id=null;$prev=null;$actual=null;$bad=0;
    while($r=$s->fetch(PDO::FETCH_ASSOC)){
        if($id!==$r['orden']){if($id!==null&&$prev!==$actual)$bad++;$id=$r['orden'];$actual=$r['actual'];$prev=null;}
        if($r['historial']===null||$r['previo']!==$prev||($prev===null?$r['codigo_nuevo']!=='PENDIENTE':!isset(OrdenesModel::transiciones((string)$r['codigo_previo'])[$r['codigo_nuevo']])))$bad++;
        $prev=$r['nuevo'];
    }if($id!==null&&$prev!==$actual)$bad++;
    $check($bad===0,'Continuidad del historial y estatus actual');
    $dup=$n('SELECT COUNT(*) FROM (SELECT id_vehiculo_propietario,fecha_orden FROM ordenes_servicio GROUP BY id_vehiculo_propietario,fecha_orden HAVING COUNT(*)>1) t');echo ($dup?'[AVISO] ':'[OK] ')."Grupos de órdenes del mismo propietario/vehículo/fecha: $dup (pueden ser legítimos).\n";
    if($total){$id=(int)$pdo->query('SELECT id FROM ordenes_servicio ORDER BY id LIMIT 1')->fetchColumn();$exp=$m->expedienteOrden($id);$s=$pdo->prepare('SELECT COUNT(*),COALESCE(SUM(precio),0) FROM ordenes_servicio_detalle WHERE id_orden=?');$s->execute([$id]);$r=$s->fetch(PDO::FETCH_NUM);$check($exp!==null&&count($exp['detalles'])===(int)$r[0]&&(string)$exp['resumen']['total']===(string)$r[1],'Expediente: conteo e importe coinciden');}else echo "[OMITIDO] Expediente: sin órdenes.\n";
    echo ($fallos?'Diagnóstico con incidencias.':'[OK] Diagnóstico completado.')." Sin cambios en MySQL.\n";exit($fallos?1:0);
}catch(Throwable $e){fwrite(STDERR,'[ERROR] Diagnóstico interrumpido: '.get_class($e).PHP_EOL);exit(1);}
