<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
try {
    require_once __DIR__.'/../Config/Config.php';
    require_once __DIR__.'/../Config/App/Conexion.php';
    require_once __DIR__.'/../Models/CatalogosModel.php';
    require_once __DIR__.'/../Libraries/Services/Bitacora.php';
    $pdo=(new Conexion())->conect();
    $fallos=0;
    $check=static function(bool $ok,string $msg) use (&$fallos): void {echo ($ok?'[OK] ':'[ERROR] ').$msg.PHP_EOL; if(!$ok)$fallos++;};
    $n=static function(string $sql) use ($pdo): int {return (int)$pdo->query($sql)->fetchColumn();};
    $m=new CatalogosModel();
    foreach(['marcas'=>'marcas_vehiculos','modelos'=>'modelos_vehiculos','servicios'=>'servicios','proveedores'=>'proveedores','estatus'=>'estatus_ordenes'] as $tipo=>$tabla){
        $total=$n('SELECT COUNT(*) FROM '.$tabla);
        echo $tipo.': '.$total.' registros'.PHP_EOL;
        foreach([20,50,100] as $limite){
            $p=$m->paginar($tipo,'','',0,1,$limite);
            $check($p['total']===$total && count($p['registros'])===min($total,$limite) && $p['pagina']===1,$tipo.' primera pagina ('.$limite.')');
            $p=$m->paginar($tipo,'','',0,PHP_INT_MAX,$limite);
            $last=max(1,(int)ceil($total/$limite));
            $check($p['pagina']===$last && count($p['registros'])===max(0,$total-($last-1)*$limite),$tipo.' ultima pagina');
        }
        $p=$m->paginar($tipo,'','1',0,1,20);
        $check($p['total']===$n('SELECT COUNT(*) FROM '.$tabla.' WHERE activo=1'),$tipo.' filtro activo');
        $p=$m->paginar($tipo,'','0',0,1,20);
        $check($p['total']===$n('SELECT COUNT(*) FROM '.$tabla.' WHERE activo=0'),$tipo.' filtro inactivo');
        $p=$m->paginar($tipo,'','',0,1,999);
        $check($p['limite']===20,$tipo.' limite invalido normalizado');
    }
    $check($n('SELECT COUNT(*) FROM modelos_vehiculos m LEFT JOIN marcas_vehiculos a ON a.id=m.id_marca WHERE a.id IS NULL OR (m.activo=1 AND a.activo=0)')===0,'Integridad marca-modelo');
    $check($n("SELECT COUNT(*) FROM (SELECT nombre,COALESCE(sucursal,'') FROM proveedores GROUP BY nombre,COALESCE(sucursal,'') HAVING COUNT(*)>1) d")===0,'Proveedores sin duplicados');
    $check($n('SELECT COUNT(*) FROM servicios WHERE precio_sugerido<0 OR (intervalo_cantidad IS NULL)<>(intervalo_unidad IS NULL) OR intervalo_cantidad=0')===0,'Precios e intervalos validos');
    $check($n("SELECT COUNT(*) FROM estatus_ordenes WHERE codigo IN ('PENDIENTE','EN_PROCESO','FINALIZADO','CANCELADO') AND activo=1 AND protegido=1 AND color REGEXP '^#[0-9A-Fa-f]{6}$'")===4 && $n('SELECT COUNT(*) FROM estatus_ordenes')===4,'Cuatro estados protegidos');
    $check($n("SELECT COUNT(*) FROM permisos WHERE activo=1 AND (codigo IN ('marcas.ver','modelos.ver','servicios.ver','proveedores.ver','estatus.ver') OR (codigo='estatus.administrar' AND exclusivo_root=1))")===6,'Permisos base de catalogos');
    $check($n("SELECT COUNT(*) FROM roles_permisos rp JOIN permisos p ON p.id=rp.id_permiso WHERE p.codigo='estatus.administrar' AND rp.id_rol<>1")===0,'Administracion exclusiva de Root');
    $method=new ReflectionMethod(Bitacora::class,'limpiar'); $method->setAccessible(true);
    $a=$method->invoke(null,['precio_sugerido'=>'450.00','intervalo_cantidad'=>3,'intervalo_unidad'=>'MESES','color'=>'#123456','contrasena'=>'prueba','token'=>'prueba']);
    $check($a===['precio_sugerido'=>'450.00','intervalo_cantidad'=>3,'intervalo_unidad'=>'MESES','color'=>'#123456'],'Auditoria de catalogos sin secretos');
    echo ($fallos?'Diagnostico con incidencias; no se modificaron datos.':'[OK] Diagnostico de catalogos completado.').PHP_EOL; exit($fallos?1:0);
} catch(Throwable $e){fwrite(STDERR,'[ERROR] '.$e->getMessage().PHP_EOL);exit(1);}
