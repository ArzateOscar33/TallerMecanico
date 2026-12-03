<?php
class Clientes extends Controller {
    public function __construct() { $this->views = new Views(); }
    public function index(): void {
        $u = Seguridad::usuario();
        if (!$u) { header('Location: '.mvcEndpoint('Home/index')); return; }
        Seguridad::exigirPermiso('clientes.ver');
        header('Cache-Control: no-store');
        $q = $_GET['q'] ?? ''; $q = is_string($q) && strlen($q)<=600 ? trim($q) : '';
        $estado = $_GET['estado'] ?? '1'; if (!in_array($estado,['','0','1'],true)) $estado='1';
        $pagina=filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
        $limite=filter_var($_GET['limite']??20,FILTER_VALIDATE_INT);
        if (!in_array($limite,[20,50,100],true)) $limite=20;
        require_once dirname(__DIR__).'/Models/ClientesModel.php';
        $this->views->getView('clientes','index',['usuario'=>$u,'q'=>$q,'estado'=>$estado,'paginacion'=>(new ClientesModel())->paginar($q,$estado,$pagina,$limite)]);
    }

    public function expediente(): void {
        $u=Seguridad::usuario();
        if(!$u){header('Location: '.mvcEndpoint('Home/index'));return;}
        Seguridad::exigirPermiso('clientes.ver');
        header('Cache-Control: no-store');
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        require_once dirname(__DIR__).'/Models/ClientesModel.php';
        try {if(!$id)throw new InvalidArgumentException('Cliente no encontrado.');$cliente=(new ClientesModel())->obtener($id);}
        catch(InvalidArgumentException $e){mvcError(404);return;}
        $veh=null;
        if(Seguridad::permite('vehiculos.ver')){
            require_once dirname(__DIR__).'/Models/VehiculosModel.php';
            $pagina=max(1,(int)filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT));
            $veh=(new VehiculosModel())->paginar('','',0,$pagina,20,$id);
        }
        $histOrdenes=null;$filtroVehiculo=0;
        if(Seguridad::permite('ordenes.ver')){
            require_once dirname(__DIR__).'/Models/OrdenesModel.php';
            $filtroVehiculo=max(0,(int)filter_var($_GET['vehiculo']??0,FILTER_VALIDATE_INT));
            $paginaOrdenes=max(1,(int)filter_var($_GET['pagina_ordenes']??1,FILTER_VALIDATE_INT));
            $histOrdenes=(new OrdenesModel())->paginar('',0,'','',$paginaOrdenes,20,$id,$filtroVehiculo);
        }
        $this->views->getView('clientes','expediente',['usuario'=>$u,'cliente'=>$cliente,'vehiculos'=>$veh,'histOrdenes'=>$histOrdenes,'filtroVehiculo'=>$filtroVehiculo]);
    }

    public function obtener(): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        Seguridad::exigirPermiso('clientes.ver');Seguridad::exigirPermiso('clientes.editar');
        try{$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new InvalidArgumentException('Cliente inválido.');require_once dirname(__DIR__).'/Models/ClientesModel.php';echo json_encode(['success'=>true,'registro'=>(new ClientesModel())->obtener($id)],JSON_THROW_ON_ERROR);}
        catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}
        catch(Throwable $e){http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo consultar el cliente.']);}
    }
    public function guardar(): void {$this->mutar(false);}
    public function estado(): void {$this->mutar(true);}
    private function mutar(bool $estado): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['success'=>false,'message'=>'Método no permitido.']);return;}
        Seguridad::exigirCsrf();$u=Seguridad::exigirUsuario();Seguridad::exigirPermiso('clientes.ver');
        try{$id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$estado?1:0]]);if($id===false)throw new InvalidArgumentException('Solicitud inválida.');
            if($estado&&!in_array($_POST['activo']??null,['0','1'],true))throw new InvalidArgumentException('Estado inválido.');
            Seguridad::exigirPermiso('clientes.'.($estado?(($_POST['activo']==='1')?'restaurar':'eliminar'):($id?'editar':'crear')));
            require_once dirname(__DIR__).'/Models/ClientesModel.php';require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
            $r=(new ClientesModel())->guardar($id,$_POST,(int)$u['id'],$estado);
            if($r['duplicado']){http_response_code(409);echo json_encode(['success'=>false,'duplicado'=>true,'cantidad'=>$r['cantidad'],'message'=>'El teléfono coincide con otro cliente.']);return;}
            echo json_encode(['success'=>true,'message'=>'Cliente actualizado correctamente.']);
        }catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}
        catch(Throwable $e){error_log('[Clientes] Error de operación: '.get_class($e));http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo guardar el cliente.']);}
    }
}
