<?php
class Ordenes extends Controller {
    public function __construct(){ $this->views=new Views(); }
    public function index(): void {
        $u=Seguridad::usuario(); if(!$u){header('Location: '.mvcEndpoint('Home/index'));return;}
        Seguridad::exigirPermiso('ordenes.ver'); header('Cache-Control: no-store');
        require_once dirname(__DIR__).'/Models/OrdenesModel.php';
        $m=new OrdenesModel();
        $q=$_GET['q']??''; $q=is_string($q)&&strlen($q)<=300?trim($q):'';
        $estado=max(0,(int)filter_var($_GET['estado']??0,FILTER_VALIDATE_INT));
        $pagina=max(1,(int)filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT));
        $limite=(int)filter_var($_GET['limite']??20,FILTER_VALIDATE_INT);
        $desde=$this->fechaFiltro($_GET['desde']??'');$hasta=$this->fechaFiltro($_GET['hasta']??'');
        if($desde===null||$hasta===null||($desde!==''&&$hasta!==''&&$desde>$hasta)){http_response_code(400);echo 'Rango de fechas inválido.';return;}
        $this->views->getView('ordenes','index',['usuario'=>$u,'q'=>$q,'estado'=>$estado,'desde'=>$desde,'hasta'=>$hasta,'estatus'=>$m->estatus(),'paginacion'=>$m->paginar($q,$estado,$desde,$hasta,$pagina,$limite)]);
    }
    private function fechaFiltro($s): ?string {if($s==='')return '';if(!is_string($s)||!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$s,$x)||!checkdate((int)$x[2],(int)$x[3],(int)$x[1]))return null;return $s;}
    private function modeloOrden(): OrdenesModel {require_once dirname(__DIR__).'/Models/OrdenesModel.php';return new OrdenesModel();}
    private function idOrden($v): int {$n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$n)throw new InvalidArgumentException('Selecciona un registro válido.');return $n;}
    private function responderOrden(callable $fn): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        foreach(['ordenes.ver','ordenes.crear','clientes.ver','vehiculos.ver'] as $perm)Seguridad::exigirPermiso($perm);
        try {echo json_encode(['success'=>true]+$fn(),JSON_THROW_ON_ERROR);}
        catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}
        catch(Throwable $e){error_log('[Ordenes] '.get_class($e));http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo completar la operación.']);}
    }
    public function clientes(): void {$this->responderOrden(function(){ $q=$_GET['q']??'';if(!is_string($q)||strlen($q)>300)throw new InvalidArgumentException('Búsqueda inválida.');$q=trim($q);return ['registros'=>mb_strlen($q)>=2?$this->modeloOrden()->buscarClientes($q):[]];});}
    public function vehiculos(): void {$this->responderOrden(fn()=>['registros'=>$this->modeloOrden()->vehiculosCliente($this->idOrden($_GET['cliente']??null))]);}
    public function guardar(): void {$this->responderOrden(function(){
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new InvalidArgumentException('Método no permitido.');Seguridad::exigirCsrf();$u=Seguridad::exigirUsuario();
        $fecha=$this->fechaFiltro($_POST['fecha']??null);if(!$fecha||$fecha>date('Y-m-d')||$fecha<'1900-01-01')throw new InvalidArgumentException('Fecha de orden inválida.');
        $obs=$_POST['observaciones']??'';if(!is_string($obs)||mb_strlen($obs)>2000)throw new InvalidArgumentException('Observaciones inválidas.');
        require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
        $datos=[$this->idOrden($_POST['cliente']??null),$this->idOrden($_POST['vehiculo']??null),$this->idOrden($_POST['propiedad']??null),$fecha,trim($obs),(int)$u['id']];
        require_once dirname(__DIR__).'/Libraries/Services/ReintentoOrden.php';
        return ReintentoOrden::ejecutar($_POST['_operacion']??null,'crear',$datos,function()use($datos){$id=$this->modeloOrden()->crear(...$datos);return ['id'=>$id,'message'=>'Orden registrada correctamente.'];});
    });}
    public function servicios(): void {
        Seguridad::exigirPermiso('ordenes.ver'); header('Cache-Control: no-store');
        $u=Seguridad::exigirUsuario();
        try {$id=$this->idOrden($_GET['id']??null);$m=$this->modeloOrden();$orden=$m->ordenServicios($id);if(!$orden){http_response_code(404);echo 'Orden no encontrada.';return;}
            $editable=Seguridad::permite('ordenes.editar')&&Seguridad::permite('servicios.ver')&&in_array($orden['codigo'],['PENDIENTE','EN_PROCESO'],true);
            $this->views->getView('ordenes','servicios',['usuario'=>$u,'orden'=>$orden,'detalles'=>$m->detallesServicios($id),'catalogo'=>$editable?$m->catalogoServicios():[],'editable'=>$editable]);
        }catch(InvalidArgumentException $e){http_response_code(400);echo 'Orden inválida.';}
    }
    public function agregarServicios(): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        foreach(['ordenes.ver','ordenes.editar','servicios.ver'] as $perm)Seguridad::exigirPermiso($perm);
        try {if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['success'=>false,'message'=>'Método no permitido.']);return;}
            Seguridad::exigirCsrf();$u=Seguridad::exigirUsuario();$id=$this->idOrden($_POST['orden']??null);
            $raw=$_POST['servicios']??'';if(!is_string($raw)||strlen($raw)>4096)throw new InvalidArgumentException('Selección inválida.');
            $ids=json_decode($raw,true);if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>50)throw new InvalidArgumentException('Selecciona entre 1 y 50 servicios.');
            $ids=array_map(fn($v)=>$this->idOrden($v),$ids);
            require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
            require_once dirname(__DIR__).'/Libraries/Services/ReintentoOrden.php';
            $resultado=ReintentoOrden::ejecutar($_POST['_operacion']??null,'servicios',[$id,$ids,(int)$u['id']],function()use($id,$ids,$u){$this->modeloOrden()->agregarServicios($id,$ids,(int)$u['id']);return ['success'=>true,'message'=>'Servicios agregados.'];});echo json_encode($resultado);
        }catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}
        catch(Throwable $e){error_log('[Ordenes servicios] '.get_class($e));http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo guardar. Consulta la orden antes de reintentar.']);}
    }
    public function modificarServicio(): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        foreach(['ordenes.ver','ordenes.editar','servicios.ver'] as $perm) Seguridad::exigirPermiso($perm);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['success'=>false,'message'=>'Método no permitido.']);return;}
        Seguridad::exigirCsrf();
        try {
            $u=Seguridad::exigirUsuario();$accion=$_POST['accion']??'';
            if(!in_array($accion,['editar','quitar'],true))throw new InvalidArgumentException('Acción inválida.');
            $version=$_POST['version']??'';if(!is_string($version)||!preg_match('/\A[a-f0-9]{64}\z/',$version))throw new InvalidArgumentException('Versión inválida.');
            $datos=[];
            if($accion==='editar'){
                $precio=$_POST['precio']??''; $cantidad=$_POST['cantidad']??''; $unidad=$_POST['unidad']??'';$obs=$_POST['observaciones']??'';
                if(!is_string($precio)||!preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',$precio))throw new InvalidArgumentException('Precio inválido. Usa hasta dos decimales.');
                if(!is_string($obs)||mb_strlen($obs)>2000)throw new InvalidArgumentException('Observaciones demasiado largas.');
                if($unidad===''){if($cantidad!=='')throw new InvalidArgumentException('Selecciona la unidad del intervalo.');$cantidad=null;$unidad=null;}
                else {if(!in_array($unidad,['DIAS','MESES','ANIOS'],true))throw new InvalidArgumentException('Unidad inválida.');$cantidad=filter_var($cantidad,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);if($cantidad===false)throw new InvalidArgumentException('Intervalo inválido.');}
                $datos=['precio'=>$precio,'intervalo_cantidad'=>$cantidad,'intervalo_unidad'=>$unidad,'observaciones'=>trim($obs)?:null];
            }
            require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
            $this->modeloOrden()->modificarServicio($this->idOrden($_POST['orden']??null),$this->idOrden($_POST['detalle']??null),$accion,$datos,$version,(int)$u['id']);
            echo json_encode(['success'=>true,'message'=>'Servicio actualizado.']);
        }catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}
        catch(Throwable $e){error_log('[Ordenes modificar servicio] '.get_class($e));http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo modificar el servicio. Si tiene referencias asociadas, no se puede quitar. Consulta la orden antes de reintentar.']);}
    }
    public function detalle(): void {
        Seguridad::exigirPermiso('ordenes.ver');header('Cache-Control: no-store');
        try {$id=$this->idOrden($_GET['id']??null);$m=$this->modeloOrden();$exp=$m->expedienteOrden($id);if(!$exp){http_response_code(404);echo 'Orden no encontrada.';return;}
            $this->views->getView('ordenes','detalle',['usuario'=>Seguridad::exigirUsuario(),'expediente'=>$exp]);
        }catch(InvalidArgumentException $e){http_response_code(400);echo 'Orden inválida.';}
    }
    public function estatus(): void {
        Seguridad::exigirPermiso('ordenes.ver');header('Cache-Control: no-store');
        try {$id=$this->idOrden($_GET['id']??null);$m=$this->modeloOrden();$orden=$m->estadoOrden($id);if(!$orden){http_response_code(404);echo 'Orden no encontrada.';return;}
            $opciones=[];foreach(OrdenesModel::transiciones($orden['codigo']) as $codigo=>$permiso)if(Seguridad::permite($permiso))$opciones[]=$codigo;
            $this->views->getView('ordenes','estatus',['usuario'=>Seguridad::exigirUsuario(),'orden'=>$orden,'historial'=>$m->historialEstatus($id),'opciones'=>$opciones]);
        }catch(InvalidArgumentException $e){http_response_code(400);echo 'Orden inválida.';}
    }
    public function cambiarEstatus(): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');Seguridad::exigirPermiso('ordenes.ver');
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['success'=>false,'message'=>'Método no permitido.']);return;}
        Seguridad::exigirCsrf();
        try {$destino=$_POST['destino']??'';$motivo=$_POST['motivo']??'';
            $permisos=['EN_PROCESO'=>'ordenes.editar','FINALIZADO'=>'ordenes.finalizar','CANCELADO'=>'ordenes.cancelar'];
            if(!is_string($destino)||!isset($permisos[$destino]))throw new InvalidArgumentException('Estado inválido.');
            Seguridad::exigirPermiso($permisos[$destino]);
            if(!is_string($motivo)||mb_strlen(trim($motivo))>500||($destino==='CANCELADO'&&trim($motivo)===''))throw new InvalidArgumentException('Indica un motivo de cancelación (máximo 500 caracteres).');
            require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
            $u=Seguridad::exigirUsuario();$this->modeloOrden()->cambiarEstatus($this->idOrden($_POST['orden']??null),$this->idOrden($_POST['esperado']??null),$destino,trim($motivo),(int)$u['id']);
            echo json_encode(['success'=>true,'message'=>'Estatus actualizado.']);
        }catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}
        catch(Throwable $e){error_log('[Ordenes estatus] '.get_class($e));http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo cambiar el estatus. Consulta la orden antes de reintentar.']);}
    }
    public function pdf(): void {
        Seguridad::exigirPermiso('ordenes.ver'); Seguridad::exigirPermiso('ordenes.pdf');
        header('Cache-Control: private, no-store');
        try {
            $id=$this->idOrden($_GET['id']??null);$m=$this->modeloOrden();$exp=$m->expedienteOrden($id);
            if(!$exp){http_response_code(404);echo 'Orden no encontrada.';return;}
            if($exp['orden']['codigo']!=='FINALIZADO'){http_response_code(409);echo 'El comprobante requiere una orden finalizada.';return;}
            require_once dirname(__DIR__).'/Libraries/Services/ComprobanteOrden.php';
            $pdf=ComprobanteOrden::generar($exp,$m->configuracionComprobante());
            header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: '.(($_GET['descargar']??'')==='1'?'attachment':'inline').'; filename="orden-'.$id.'.pdf"');
            header('Content-Length: '.strlen($pdf));echo $pdf;
        } catch(InvalidArgumentException $e){http_response_code(400);echo 'Orden inválida.';}
        catch(Throwable $e){error_log('[Comprobante] '.get_class($e));http_response_code(500);echo 'No se pudo generar el comprobante.';}
    }
}
