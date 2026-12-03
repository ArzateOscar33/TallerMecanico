<?php
// Diagnóstico CLI. No actualiza tablas ni elimina comprobantes.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$fallos=0;$avisos=0;
function checkCompra(bool $ok,string $msg): void {global $fallos;echo ($ok?'[OK] ':'[ERROR] ').$msg.PHP_EOL;if(!$ok)$fallos++;}
function avisoCompra(string $msg): void {global $avisos;$avisos++;echo '[AVISO] '.$msg.PHP_EOL;}
function rechazaCompra(callable $fn): bool {try{$fn();return false;}catch(InvalidArgumentException|RuntimeException $e){return true;}}
try{
    $root=dirname(__DIR__);
    foreach(['Config/App/Controller.php','Config/Helpers.php','Controllers/Compras.php','Models/ComprasModel.php','Models/AsignacionesCompraModel.php','Libraries/Services/ArchivoCompra.php','Libraries/Services/Bitacora.php','Libraries/Services/ImporteOrden.php'] as $f)require_once $root.'/'.$f;
    $rc=new ReflectionClass(Compras::class);
    foreach(['index','guardar','refacciones','agregarRefacciones','documentos','subirDocumento','descargarDocumento','asignaciones','asignarRefaccion','modificarAsignacion','modificarCosto','expediente'] as $ruta)checkCompra(mvcAccionPermitida($rc,$ruta),'Ruta MVC: '.$ruta);
    checkCompra(!mvcAccionPermitida($rc,'json')&&!mvcAccionPermitida($rc,'__construct')&&!mvcAccionPermitida($rc,'cargarDocumentosCompra'),'Métodos internos no accesibles');
    $fila=['nombre'=>'Refacción de prueba','cantidad'=>'1.125','costo_unitario'=>'10.25','tipo_garantia'=>'TEMPORAL','garantia_cantidad'=>'12','garantia_unidad'=>'MESES'];
    $v=ComprasModel::validarRefacciones([$fila])[0];checkCompra($v['cantidad']==='1.125'&&$v['costo_unitario']==='10.25'&&$v['garantia_cantidad']===12,'Normalización decimal y garantía temporal');
    foreach(['cantidad'=>'0','costo_unitario'=>'-1','garantia_cantidad'=>'0','garantia_unidad'=>'HORAS'] as $k=>$x){$r=$fila;$r[$k]=$x;checkCompra(rechazaCompra(fn()=>ComprasModel::validarRefacciones([$r])),'Rechazo de '.$k.' inválido');}
    checkCompra(ImporteOrden::formato('123456789012345.67')==='123,456,789,012,345.67','Formato decimal sin float');
    $a=['compra'=>1,'partida'=>1,'detalle'=>1,'cantidad'=>'1.25','precio'=>'9.5'];$v=AsignacionesCompraModel::validar($a);checkCompra($v['cantidad']==='1.250'&&$v['precio']==='9.50','Normalización de asignaciones');
    $r=['id'=>1,'cantidad'=>'1.000','precio_venta_unitario'=>'2.00','observaciones'=>null];$r2=$r;$r2['cantidad']='2.000';checkCompra(AsignacionesCompraModel::versionAsignacion($r)!==AsignacionesCompraModel::versionAsignacion($r2),'Control de versión de asignación');
    $m=new ReflectionMethod(Bitacora::class,'limpiar');$m->setAccessible(true);$permitidos=['id_compra'=>1,'id_compra_detalle'=>2,'tipo_garantia'=>'TEMPORAL','garantia_cantidad'=>12,'garantia_unidad'=>'MESES','tipo_mime'=>'image/png','tamanio_bytes'=>68];
    checkCompra($m->invoke(null,$permitidos+['token'=>'secreto','password'=>'secreto','ruta_archivo'=>'privado','observaciones'=>'privado'])===$permitidos,'Bitácora: metadatos permitidos y secretos excluidos');
    // Archivo sintético en directorio temporal aislado, nunca en el almacén real.
    $tmp=sys_get_temp_dir().'/tm-compras-'.bin2hex(random_bytes(12));if(!mkdir($tmp,0700))throw new RuntimeException('No se pudo crear prueba temporal.');
    $f=$tmp.'/prueba.bin';try{
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWZkAAAAASUVORK5CYII=',true);
        file_put_contents($f,$png);chmod($f,0600);$meta=ArchivoCompra::inspeccionar($f,'prueba.png');$d=['nombre_original'=>'prueba.png','tipo_mime'=>$meta['mime'],'tamanio_bytes'=>$meta['bytes'],'hash_sha256'=>$meta['hash']];
        ArchivoCompra::verificarContenido($f,$d);checkCompra(true,'Archivo de prueba íntegro');
        foreach(['tipo_mime'=>'application/pdf','tamanio_bytes'=>1,'hash_sha256'=>str_repeat('0',64)] as $k=>$x){$bad=$d;$bad[$k]=$x;checkCompra(rechazaCompra(fn()=>ArchivoCompra::verificarContenido($f,$bad)),'Rechazo de '.$k.' inconsistente');}
        chmod($f,0644);checkCompra(rechazaCompra(fn()=>ArchivoCompra::verificarContenido($f,$d)),'Rechazo de archivo con permisos públicos');chmod($f,0600);
        file_put_contents($f,'archivo dañado');checkCompra(rechazaCompra(fn()=>ArchivoCompra::verificarContenido($f,$d)),'Rechazo de contenido alterado');
        unlink($f);checkCompra(rechazaCompra(fn()=>ArchivoCompra::verificarContenido($f,$d)),'Rechazo de archivo faltante');
    }finally{if(is_file($f))unlink($f);rmdir($tmp);}
    if(in_array('--sin-db',$argv,true)){echo "Pruebas aisladas: MySQL y documentos reales no consultados.\n";exit($fallos?1:0);}
    require_once $root.'/Config/Config.php';require_once $root.'/Config/App/Conexion.php';
    $pdo=(new Conexion())->conect();$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $n=static fn(string $sql):int=>(int)$pdo->query($sql)->fetchColumn();
    $total=$n('SELECT COUNT(*) FROM compras');echo "Compras: $total · Partidas: ".$n('SELECT COUNT(*) FROM compras_detalle')." · Asignaciones: ".$n('SELECT COUNT(*) FROM servicios_refacciones')." · Documentos: ".$n('SELECT COUNT(*) FROM compras_documentos').PHP_EOL;
    $checks=[
        'Compras con proveedor y responsable válidos'=>"SELECT COUNT(*) FROM compras c LEFT JOIN proveedores p ON p.id=c.id_proveedor LEFT JOIN usuarios u ON u.id=c.id_usuario WHERE p.id IS NULL OR u.id IS NULL OR c.fecha_compra>CURRENT_DATE",
        'Partidas con compra, cantidades y costos válidos'=>"SELECT COUNT(*) FROM compras_detalle d LEFT JOIN compras c ON c.id=d.id_compra WHERE c.id IS NULL OR d.cantidad<=0 OR d.costo_unitario<0",
        'Tipos y periodos de garantía coherentes'=>"SELECT COUNT(*) FROM compras_detalle WHERE tipo_garantia NOT IN ('SIN_GARANTIA','TEMPORAL','DE_POR_VIDA','NO_ESPECIFICADA') OR (tipo_garantia='TEMPORAL' AND (garantia_cantidad IS NULL OR garantia_cantidad=0 OR garantia_unidad IS NULL OR garantia_unidad NOT IN ('DIAS','MESES','ANIOS'))) OR (tipo_garantia<>'TEMPORAL' AND (garantia_cantidad IS NOT NULL OR garantia_unidad IS NOT NULL))",
        'Sin exceso de cantidades asignadas'=>"SELECT COUNT(*) FROM (SELECT d.id FROM compras_detalle d JOIN servicios_refacciones sr ON sr.id_compra_detalle=d.id GROUP BY d.id,d.cantidad HAVING SUM(sr.cantidad)>d.cantidad) t",
        'Asignaciones con relaciones y precios válidos'=>"SELECT COUNT(*) FROM servicios_refacciones sr LEFT JOIN compras_detalle d ON d.id=sr.id_compra_detalle LEFT JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle LEFT JOIN ordenes_servicio o ON o.id=od.id_orden WHERE d.id IS NULL OR od.id IS NULL OR o.id IS NULL OR sr.cantidad<=0 OR sr.precio_venta_unitario<0",
        'Sin pares partida-servicio repetidos'=>"SELECT COUNT(*) FROM (SELECT id_compra_detalle,id_orden_detalle FROM servicios_refacciones GROUP BY id_compra_detalle,id_orden_detalle HAVING COUNT(*)>1) t",
        'Máximo de 200 partidas por compra'=>"SELECT COUNT(*) FROM (SELECT id_compra FROM compras_detalle GROUP BY id_compra HAVING COUNT(*)>200) t",
        'Máximo de 30 documentos activos por compra'=>"SELECT COUNT(*) FROM (SELECT id_compra FROM compras_documentos WHERE activo=1 GROUP BY id_compra HAVING COUNT(*)>30) t",
        'Sin hash activo duplicado dentro de una compra'=>"SELECT COUNT(*) FROM (SELECT id_compra,hash_sha256 FROM compras_documentos WHERE activo=1 GROUP BY id_compra,hash_sha256 HAVING COUNT(*)>1) t",
        'Documentos con compra, responsable y tamaño válidos'=>"SELECT COUNT(*) FROM compras_documentos d LEFT JOIN compras c ON c.id=d.id_compra LEFT JOIN usuarios u ON u.id=d.id_usuario WHERE c.id IS NULL OR u.id IS NULL OR d.tamanio_bytes<1 OR d.tamanio_bytes>10485760 OR d.tipo_mime NOT IN ('image/jpeg','image/png','image/webp','application/pdf')",
    ];
    foreach($checks as $msg=>$sql){$bad=$n($sql);checkCompra($bad===0,$msg.' (incidencias: '.$bad.')');}
    checkCompra($n("SELECT COUNT(*) FROM permisos WHERE activo=1 AND codigo IN ('compras.ver','compras.crear','compras.editar','compras.anular','proveedores.ver','ordenes.ver','ordenes.editar','clientes.ver','vehiculos.ver','documentos.ver','documentos.subir','documentos.descargar')")===12,'Permisos activos requeridos');
    checkCompra($n("SELECT COUNT(*) FROM permisos WHERE codigo='documentos.eliminar' AND exclusivo_root=1")===1,'Eliminación de documentos exclusiva de Root');
    checkCompra($n("SELECT COUNT(*) FROM roles_permisos rp JOIN permisos p ON p.id=rp.id_permiso WHERE p.exclusivo_root=1 AND rp.id_rol<>1")===0,'Sin permisos exclusivos fuera de Root');
    $dup=$n("SELECT COUNT(*) FROM (SELECT id_proveedor,numero_comprobante FROM compras WHERE numero_comprobante IS NOT NULL AND TRIM(numero_comprobante)<>'' GROUP BY id_proveedor,numero_comprobante HAVING COUNT(*)>1) t");if($dup)avisoCompra("Comprobantes repetidos por proveedor: $dup (pueden ser legítimos).");else checkCompra(true,'Sin comprobantes repetidos por proveedor');
    $anuladas=$n('SELECT COUNT(*) FROM servicios_refacciones sr JOIN compras_detalle d ON d.id=sr.id_compra_detalle JOIN compras c ON c.id=d.id_compra WHERE c.activo=0');if($anuladas)avisoCompra("Asignaciones en compras anuladas: $anuladas. Revisar sin eliminar automáticamente.");
    // Verificar reconciliación económica por compra: margen = venta - costo, excluyendo órdenes canceladas.
    $bad=$n("SELECT COUNT(*) FROM (SELECT d.id_compra,SUM(ROUND(sr.cantidad*sr.precio_venta_unitario,2)) venta,SUM(ROUND(sr.cantidad*d.costo_unitario,2)) costo,SUM(ROUND(sr.cantidad*sr.precio_venta_unitario,2)-ROUND(sr.cantidad*d.costo_unitario,2)) margen FROM servicios_refacciones sr JOIN compras_detalle d ON d.id=sr.id_compra_detalle JOIN ordenes_servicio_detalle od ON od.id=sr.id_orden_detalle JOIN ordenes_servicio o ON o.id=od.id_orden JOIN estatus_ordenes e ON e.id=o.id_estatus WHERE e.codigo<>'CANCELADO' GROUP BY d.id_compra HAVING margen<>venta-costo) t");checkCompra($bad===0,'Identidad decimal de margen por compra');
    // Incluir referencias inactivas para no declarar huérfanos sus archivos.
    if(in_array('--sin-archivos',$argv,true)){echo "[OMITIDO] Almacenamiento privado no revisado.\n";}else{
        $_SERVER['DOCUMENT_ROOT']=dirname($root);$dir=ArchivoCompra::directorio();
        $s=$pdo->query('SELECT id,nombre_original,ruta_archivo,tipo_mime,tamanio_bytes,hash_sha256,activo FROM compras_documentos ORDER BY id');$referencias=[];$ok=0;$mal=0;
        while($d=$s->fetch(PDO::FETCH_ASSOC)){$referencias[$d['ruta_archivo']]=true;try{ArchivoCompra::verificar($d);$ok++;}catch(Throwable $e){$mal++;echo '[ERROR] Documento #'.(int)$d['id']." faltante, dañado o inseguro.\n";}}
        $s->closeCursor();checkCompra($mal===0,"Integridad de archivos registrados: $ok correctos, $mal incidencias");
        $huerfanos=0;$inesperados=0;foreach(new DirectoryIterator($dir) as $f){if($f->isDot())continue;$nombre=$f->getFilename();if($f->isLink()||!$f->isFile()||!preg_match('/\A[a-f0-9]{64}\.bin\z/',$nombre)){$inesperados++;continue;}if(!isset($referencias[$nombre]))$huerfanos++;}
        if($huerfanos)avisoCompra("Archivos sin referencia en compras_documentos: $huerfanos. No se eliminaron.");else checkCompra(true,'Sin archivos huérfanos de compras');
        if($inesperados)avisoCompra("Entradas inesperadas en el almacenamiento: $inesperados. No se tocaron.");
    }
    $pdo->rollBack();
    // Estos métodos abren su propia conexión, se usan exclusivamente para SELECT.
    $model=new ComprasModel();foreach([20,50,100] as $l){$p=$model->paginar('',0,'todos','','',1,$l);checkCompra($p['total']===$total&&count($p['registros'])===min($l,$total),'Paginación primera: '.$l);$p=$model->paginar('',0,'todos','','',PHP_INT_MAX,$l);$last=max(1,(int)ceil($total/$l));checkCompra($p['pagina']===$last&&count($p['registros'])===max(0,$total-($last-1)*$l),'Paginación última: '.$l);}
    checkCompra($model->paginar('',0,'todos','','',1,999)['limite']===20,'Límite inválido normalizado');
    $muestra=$model->paginar('',0,'todos','','',1,20)['registros'];
    foreach($muestra as $c){$detalle=$model->compraRefacciones((int)$c['id'],1);checkCompra($detalle!==null&&(int)$detalle['resumen']['partidas']===(int)$c['partidas']&&ImporteOrden::formato($detalle['resumen']['total'])===ImporteOrden::formato($c['total_costo']),'Importe y partidas coinciden entre listado y detalle de compra #'.(int)$c['id']);}
    if(!$muestra)echo "[OMITIDO] Comparación de importes: sin compras.\n";
    echo "Diagnóstico terminado: $fallos errores, $avisos avisos. Sin modificaciones en MySQL ni en los comprobantes.\n";exit($fallos?1:0);
}catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'[ERROR] Diagnóstico interrumpido: '.get_class($e).". Comprueba conexión, esquema y permisos del almacenamiento.\n");exit(1);}
