<?php
class Compras extends Controller {
    public function __construct(){ $this->views=new Views(); }
    public function index(): void {
        $u=Seguridad::usuario();if(!$u){header('Location: '.mvcEndpoint('Home/index'));return;}
        Seguridad::exigirPermiso('compras.ver');header('Cache-Control: no-store');
        require_once dirname(__DIR__).'/Models/ComprasModel.php';$m=new ComprasModel();
        $q=$_GET['q']??'';$q=is_string($q)&&strlen($q)<=600?trim($q):'';
        $proveedor=max(0,(int)filter_var($_GET['proveedor']??0,FILTER_VALIDATE_INT));
        $estado=$_GET['estado']??'1';if(!in_array($estado,['todos','1','0'],true))$estado='1';
        $pagina=max(1,(int)filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT));
        $limite=(int)filter_var($_GET['limite']??20,FILTER_VALIDATE_INT);
        $desde=$this->fechaCompraFiltro($_GET['desde']??'');$hasta=$this->fechaCompraFiltro($_GET['hasta']??'');
        if($desde===null||$hasta===null||($desde!==''&&$hasta!==''&&$desde>$hasta)){http_response_code(400);echo 'Rango de fechas inválido.';return;}
        $this->views->getView('compras','index',['usuario'=>$u,'q'=>$q,'proveedor'=>$proveedor,'estado'=>$estado,'desde'=>$desde,'hasta'=>$hasta,'proveedores'=>$m->proveedores(),'proveedoresAlta'=>(Seguridad::permite('compras.crear')&&Seguridad::permite('proveedores.ver'))?$m->proveedoresActivos():[],'paginacion'=>$m->paginar($q,$proveedor,$estado,$desde,$hasta,$pagina,$limite)]);
    }
    public function expediente(): void {
        Seguridad::exigirPermiso('compras.ver');header('Cache-Control: private, no-store');
        try{$id=$this->documentoId('id',$_GET);}catch(InvalidArgumentException $e){http_response_code(400);echo 'Compra inválida.';return;}
        $pagina=static fn(string $k):int=>max(1,(int)filter_var($_GET[$k]??1,FILTER_VALIDATE_INT));
        require_once dirname(__DIR__).'/Models/ExpedienteCompraModel.php';
        require_once dirname(__DIR__).'/Libraries/Services/ImporteOrden.php';
        $r=(new ExpedienteCompraModel())->consultar($id,$pagina('pp'),$pagina('pa'),$pagina('pd'));
        if(!$r){http_response_code(404);echo 'Compra no encontrada.';return;}
        $r['usuario']=Seguridad::exigirUsuario();$r['descargar']=$r['documentos']!==null&&Seguridad::permite('documentos.descargar');
        $this->views->getView('compras','expediente',$r);
    }
    private function fechaCompraFiltro($s): ?string {if($s==='')return '';if(!is_string($s)||!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$s,$x)||!checkdate((int)$x[2],(int)$x[3],(int)$x[1])||(int)$x[1]<1000)return null;return $s;}
    public function guardar(): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        foreach(['compras.ver','compras.crear','proveedores.ver'] as $perm)Seguridad::exigirPermiso($perm);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){$this->json(['success'=>false,'message'=>'Método no permitido.'],405);return;}
        Seguridad::exigirCsrf();
        try {
            $u=Seguridad::exigirUsuario();
            require_once dirname(__DIR__).'/Models/ComprasModel.php';
            require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
            require_once dirname(__DIR__).'/Libraries/Services/ReintentoOrden.php';
            $proveedor=filter_var($_POST['proveedor']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
            $fecha=$this->fechaCompraFiltro($_POST['fecha']??null);
            $numero=$_POST['comprobante']??'';$obs=$_POST['observaciones']??'';
            if(!$proveedor||!$fecha||$fecha<'1900-01-01')throw new InvalidArgumentException('Selecciona un proveedor y una fecha válidos.');
            if(!is_string($numero)||!mb_check_encoding($numero,'UTF-8')||mb_strlen(trim($numero),'UTF-8')>100)throw new InvalidArgumentException('Comprobante inválido (máximo 100 caracteres).');
            if(!is_string($obs)||!mb_check_encoding($obs,'UTF-8')||mb_strlen(trim($obs),'UTF-8')>2000)throw new InvalidArgumentException('Observaciones inválidas (máximo 2000 caracteres).');
            $numero=trim($numero);$obs=trim($obs);$datos=[$proveedor,$fecha,$numero===''?null:$numero,$obs===''?null:$obs,(int)$u['id']];
            $confirmar=($_POST['confirmar_duplicado']??'')==='1';
            $resultado=ReintentoOrden::ejecutar($_POST['_operacion']??null,'compra.crear',$datos,function()use($datos,$confirmar){
                $id=(new ComprasModel())->crearCompra(...array_merge($datos,[$confirmar]));return ['success'=>true,'id'=>$id,'message'=>'Compra registrada correctamente.'];
            });$this->json($resultado);
        }catch(DomainException $e){$this->json(['success'=>false,'duplicado'=>true,'message'=>$e->getMessage()],409);}
        catch(InvalidArgumentException $e){$this->json(['success'=>false,'message'=>$e->getMessage()],422);}
        catch(Throwable $e){error_log('[Compras guardar] '.get_class($e));$this->json(['success'=>false,'message'=>'No se pudo confirmar el registro. Comprueba el listado o reintenta este mismo formulario.'],500);}
    }
    public function refacciones(): void {
        Seguridad::exigirPermiso('compras.ver');header('Cache-Control: no-store');
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
        if(!$id){http_response_code(400);echo 'Compra inválida.';return;}
        require_once dirname(__DIR__).'/Models/ComprasModel.php';
        $r=(new ComprasModel())->compraRefacciones($id,max(1,(int)filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT)));
        if(!$r){http_response_code(404);echo 'Compra no encontrada.';return;}
        $r['usuario']=Seguridad::exigirUsuario();$r['editable']=(int)$r['compra']['activo']===1&&Seguridad::permite('compras.editar');
        $this->views->getView('compras','refacciones',$r);
    }
    public function agregarRefacciones(): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        foreach(['compras.ver','compras.editar'] as $perm)Seguridad::exigirPermiso($perm);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){$this->json(['success'=>false,'message'=>'Método no permitido.'],405);return;}
        Seguridad::exigirCsrf();
        try {
            $id=filter_var($_POST['compra']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);$raw=$_POST['refacciones']??null;
            if(!$id||!is_string($raw)||strlen($raw)>1500000)throw new InvalidArgumentException('Lote inválido.');
            $filas=json_decode($raw,true,32);if(!is_array($filas)||!array_is_list($filas))throw new InvalidArgumentException('Lote inválido.');
            require_once dirname(__DIR__).'/Models/ComprasModel.php';require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';require_once dirname(__DIR__).'/Libraries/Services/ReintentoOrden.php';
            // Validar antes de consultar la clave; el modelo vuelve a validar la entrada original.
            $normal=ComprasModel::validarRefacciones($filas);$u=Seguridad::exigirUsuario();$actor=(int)$u['id'];
            $r=ReintentoOrden::ejecutar($_POST['_operacion']??null,'compra.refacciones',[$actor,$id,$normal],function()use($id,$filas,$actor){$n=(new ComprasModel())->agregarRefacciones($id,$filas,$actor);return ['success'=>true,'cantidad'=>$n,'message'=>'Refacciones registradas correctamente.'];});$this->json($r);
        }catch(InvalidArgumentException $e){$this->json(['success'=>false,'message'=>$e->getMessage()],422);}
        catch(Throwable $e){error_log('[Compras refacciones] '.get_class($e));$this->json(['success'=>false,'message'=>'No se pudo confirmar el lote. Reintenta el mismo envío o verifica la compra.'],500);}
    }
    private function documentoId(string $key,array $source): int {
        $id=filter_var($source[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
        if(!$id)throw new InvalidArgumentException('Identificador inválido.');return $id;
    }
    private function cargarDocumentosCompra(): DocumentosCompraModel {
        require_once dirname(__DIR__).'/Libraries/Services/ArchivoCompra.php';
        require_once dirname(__DIR__).'/Models/DocumentosCompraModel.php';return new DocumentosCompraModel();
    }
    public function documentos(): void {
        foreach(['compras.ver','documentos.ver'] as $p)Seguridad::exigirPermiso($p);header('Cache-Control: no-store');
        try{$id=$this->documentoId('id',$_GET);}catch(InvalidArgumentException $e){http_response_code(400);echo 'Compra inválida.';return;}
        $r=$this->cargarDocumentosCompra()->listar($id,max(1,(int)filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT)));
        if(!$r){http_response_code(404);echo 'Compra no encontrada.';return;}
        $r['usuario']=Seguridad::exigirUsuario();$r['subir']=(int)$r['compra']['activo']===1&&Seguridad::permite('documentos.subir');$r['descargar']=Seguridad::permite('documentos.descargar');
        $r['almacen']=true;try{ArchivoCompra::directorio();}catch(Throwable $e){$r['almacen']=false;}
        $this->views->getView('compras','documentos',$r);
    }
    public function subirDocumento(): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        foreach(['compras.ver','documentos.ver','documentos.subir'] as $p)Seguridad::exigirPermiso($p);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){$this->json(['success'=>false,'message'=>'Método no permitido.'],405);return;}
        Seguridad::exigirCsrf();
        try{
            $id=$this->documentoId('compra',$_POST);$f=$_FILES['documento']??null;if(!is_array($f))throw new InvalidArgumentException('Selecciona un archivo o revisa el límite de PHP.');
            require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';$m=$this->cargarDocumentosCompra();$u=Seguridad::exigirUsuario();$r=$m->subir($id,$f,(int)$u['id']);
            $this->json(['success'=>true,'id'=>$r['id'],'duplicado'=>$r['duplicado'],'message'=>$r['duplicado']?'Este comprobante ya está registrado en la compra.':'Comprobante registrado correctamente.']);
        }catch(InvalidArgumentException $e){$this->json(['success'=>false,'message'=>$e->getMessage()],422);}
        catch(Throwable $e){error_log('[Compras documentos] '.get_class($e));$this->json(['success'=>false,'message'=>'No se pudo guardar el comprobante. Revisa el almacenamiento privado y vuelve a consultar la compra.'],500);}
    }
    public function descargarDocumento(): void {
        foreach(['compras.ver','documentos.ver','documentos.descargar'] as $p)Seguridad::exigirPermiso($p);
        header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('Content-Security-Policy: default-src \'none\'; sandbox');
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);return;}
        try{$compra=$this->documentoId('compra',$_GET);$id=$this->documentoId('id',$_GET);}catch(InvalidArgumentException $e){http_response_code(400);echo 'Documento inválido.';return;}
        $d=$this->cargarDocumentosCompra()->obtener($compra,$id);if(!$d){http_response_code(404);echo 'Documento no encontrado.';return;}
        try{$ruta=ArchivoCompra::verificar($d);$mime=$d['tipo_mime'];$ext=ArchivoCompra::TIPOS[$mime];
            $h=fopen($ruta,'rb');if(!$h)throw new RuntimeException('Archivo no disponible.');
        }catch(Throwable $e){http_response_code(404);echo 'Archivo no disponible o dañado.';return;}
        $inline=$mime!=='application/pdf'&&($_GET['vista']??'')==='1';
        $nombre=pathinfo($d['nombre_original'],PATHINFO_FILENAME).'.'.$ext;
        header('Content-Type: '.$mime);header('Content-Length: '.(int)$d['tamanio_bytes']);
        header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="comprobante-'.$id.'.'.$ext.'"; filename*=UTF-8\'\''.rawurlencode($nombre));
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();fpassthru($h);fclose($h);exit;
    }
    private function cargarAsignacionesCompra(): AsignacionesCompraModel {
        require_once dirname(__DIR__).'/Models/AsignacionesCompraModel.php';return new AsignacionesCompraModel();
    }
    public function asignaciones(): void {
        foreach(['compras.ver','ordenes.ver','clientes.ver','vehiculos.ver'] as $p)Seguridad::exigirPermiso($p);header('Cache-Control: no-store');
        try{$compra=$this->documentoId('compra',$_GET);$partida=$this->documentoId('partida',$_GET);}catch(InvalidArgumentException $e){http_response_code(400);echo 'Compra o partida inválida.';return;}
        $q=$_GET['q']??'';$q=is_string($q)&&strlen($q)<=600?trim($q):'';
        $m=$this->cargarAsignacionesCompra();$r=$m->consultar($compra,$partida,$q,max(1,(int)filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT)),max(1,(int)filter_var($_GET['busqueda']??1,FILTER_VALIDATE_INT)));
        if(!$r){http_response_code(404);echo 'Partida no encontrada.';return;}
        $r['usuario']=Seguridad::exigirUsuario();$r['editable']=(int)$r['pieza']['activo']===1&&Seguridad::permite('compras.editar')&&Seguridad::permite('ordenes.editar');$this->views->getView('compras','asignaciones',$r);
    }
    public function asignarRefaccion(): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        foreach(['compras.ver','compras.editar','ordenes.ver','ordenes.editar','clientes.ver','vehiculos.ver'] as $p)Seguridad::exigirPermiso($p);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){$this->json(['success'=>false,'message'=>'Método no permitido.'],405);return;}Seguridad::exigirCsrf();
        try{
            $m=$this->cargarAsignacionesCompra();require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';require_once dirname(__DIR__).'/Libraries/Services/ReintentoOrden.php';
            $normal=AsignacionesCompraModel::validar($_POST);$u=Seguridad::exigirUsuario();$actor=(int)$u['id'];
            $r=ReintentoOrden::ejecutar($_POST['_operacion']??null,'compra.asignar_refaccion',[$actor,$normal],function()use($m,$actor){$id=$m->asignar($_POST,$actor);return ['success'=>true,'id'=>$id,'message'=>'Refacción asignada correctamente.'];});$this->json($r);
        }catch(InvalidArgumentException $e){$this->json(['success'=>false,'message'=>$e->getMessage()],422);}
        catch(Throwable $e){error_log('[Compras asignar refacción] '.get_class($e));$this->json(['success'=>false,'message'=>'No se pudo confirmar la asignación. Verifica los registros o reintenta el mismo formulario.'],500);}
    }

    public function modificarAsignacion(): void { $this->guardarEconomiaCompra(false); }
    public function modificarCosto(): void { $this->guardarEconomiaCompra(true); }
    private function guardarEconomiaCompra(bool $costo): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        foreach(['compras.ver','compras.editar','ordenes.ver','ordenes.editar','clientes.ver','vehiculos.ver'] as $p)Seguridad::exigirPermiso($p);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){$this->json(['success'=>false,'message'=>'Método no permitido.'],405);return;}Seguridad::exigirCsrf();
        try{$compra=$this->documentoId('compra',$_POST);$partida=$this->documentoId('partida',$_POST);$v=$_POST['version']??null;if(!is_string($v)||!preg_match('/\A[a-f0-9]{64}\z/',$v))throw new InvalidArgumentException('Versión inválida.');
            require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';$m=$this->cargarAsignacionesCompra();$u=Seguridad::exigirUsuario();$actor=(int)$u['id'];
            if($costo)$m->modificarCosto($compra,$partida,$v,$_POST['costo']??null,$actor);
            else{$id=$this->documentoId('asignacion',$_POST);$accion=$_POST['accion']??null;if(!is_string($accion))throw new InvalidArgumentException('Acción inválida.');$m->modificarAsignacion($compra,$partida,$id,$accion,$v,$_POST,$actor);}
            $this->json(['success'=>true,'message'=>'Movimiento registrado.']);
        }catch(InvalidArgumentException $e){$this->json(['success'=>false,'message'=>$e->getMessage()],422);}
        catch(Throwable $e){error_log('[Compras economía] '.get_class($e));$this->json(['success'=>false,'message'=>'No se pudo confirmar el movimiento. Recarga y verifica el historial.'],500);}
    }
}
