<?php
class Vehiculos extends Controller {
    public function __construct(){$this->views=new Views();}
    private function modelo(): VehiculosModel {require_once dirname(__DIR__).'/Models/VehiculosModel.php';return new VehiculosModel();}
    private function texto($v): string {return is_string($v)&&strlen($v)<=600?trim($v):'';}
    private function entero($v,int $min=1): int {$n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]);if($n===false)throw new InvalidArgumentException('Identificador inválido.');return $n;}
    public function index(): void {$u=Seguridad::usuario();if(!$u){header('Location: '.mvcEndpoint('Home/index'));return;}Seguridad::exigirPermiso('vehiculos.ver');header('Cache-Control: no-store');$q=$this->texto($_GET['q']??'');$estado=$_GET['estado']??'1';if(!in_array($estado,['','0','1'],true))$estado='1';$marca=max(0,(int)filter_var($_GET['marca']??0,FILTER_VALIDATE_INT));$pagina=max(1,(int)filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT));$limite=filter_var($_GET['limite']??20,FILTER_VALIDATE_INT);if(!in_array($limite,[20,50,100],true))$limite=20;$m=$this->modelo();$vehCliente=null;if(isset($_GET['cliente'])){Seguridad::exigirPermiso('clientes.ver');try{$vehCliente=$m->clienteContexto($this->entero($_GET['cliente']));}catch(InvalidArgumentException $e){http_response_code(404);echo 'Cliente no encontrado.';return;}}$this->views->getView('vehiculos','index',['usuario'=>$u,'q'=>$q,'estado'=>$estado,'marca'=>$marca,'marcas'=>$m->marcas(),'clienteContexto'=>$vehCliente,'paginacion'=>$m->paginar($q,$estado,$marca,$pagina,$limite,(int)($vehCliente['id']??0))]);}
    private function responderVehiculos(callable $fn): void {header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');Seguridad::exigirPermiso('vehiculos.ver');try{echo json_encode(['success'=>true]+$fn(),JSON_THROW_ON_ERROR);}catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}catch(Throwable $e){error_log('[Vehiculos] '.get_class($e));http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo completar la operación.']);}}
    public function obtener(): void {$this->responderVehiculos(function(){Seguridad::exigirPermiso('vehiculos.editar');return ['registro'=>$this->modelo()->obtener($this->entero($_GET['id']??null))];});}
    public function modelos(): void {$this->responderVehiculos(function(){return ['registros'=>$this->modelo()->modelos($this->entero($_GET['marca']??null))];});}
    public function clientes(): void {$this->responderVehiculos(function(){if(!Seguridad::permite('vehiculos.crear'))Seguridad::exigirPermiso('vehiculos.transferir');Seguridad::exigirPermiso('clientes.ver');$q=$this->texto($_GET['q']??'');return ['registros'=>mb_strlen($q)>=2?$this->modelo()->clientes($q):[]];});}
    public function guardar(): void {$this->mutar(false);}
    public function estado(): void {$this->mutar(true);}
    private function mutar(bool $estado): void {$this->responderVehiculos(function()use($estado){if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){throw new InvalidArgumentException('Método no permitido.');}Seguridad::exigirCsrf();$u=Seguridad::exigirUsuario();$id=$this->entero($_POST['id']??null,$estado?1:0);if($estado&&!in_array($_POST['activo']??null,['0','1'],true))throw new InvalidArgumentException('Estado inválido.');Seguridad::exigirPermiso('vehiculos.'.($estado?($_POST['activo']==='1'?'restaurar':'eliminar'):($id?'editar':'crear')));if(!$id)Seguridad::exigirPermiso('clientes.ver');require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';$this->modelo()->guardar($id,$_POST,(int)$u['id'],$estado);return ['message'=>'Vehículo actualizado correctamente.'];});}
    public function historial(): void {
        Seguridad::exigirPermiso('vehiculos.ver'); Seguridad::exigirPermiso('clientes.ver'); header('Cache-Control: no-store');
        try {$id=$this->entero($_GET['id']??null);$m=$this->modelo();$veh=$m->obtener($id);$hist=$m->historial($id,max(1,(int)filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT)));}
        catch(InvalidArgumentException $e){http_response_code(404);echo 'Vehículo no encontrado.';return;}
        $this->views->getView('vehiculos','historial',['usuario'=>Seguridad::exigirUsuario(),'vehiculo'=>$veh,'historial'=>$hist]);
    }
    public function transferir(): void {$this->responderVehiculos(function(){
        Seguridad::exigirPermiso('vehiculos.transferir'); Seguridad::exigirPermiso('clientes.ver');
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new InvalidArgumentException('Método no permitido.');
        Seguridad::exigirCsrf();$u=Seguridad::exigirUsuario();require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
        $this->modelo()->transferir($this->entero($_POST['id']??null),$this->entero($_POST['propiedad']??null),$this->entero($_POST['id_cliente']??null),$_POST['motivo']??null,(int)$u['id']);return ['message'=>'Transferencia registrada correctamente.'];
    });}
}
