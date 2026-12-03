<?php
class Catalogos extends Controller {
    public function __construct() { $this->views=new Views(); }
    public function index(): void {
        $u=Seguridad::usuario(); if(!$u){header('Location: '.mvcEndpoint('Home/index'));return;}
        $tipo=$_GET['tipo']??(Seguridad::permite('marcas.ver')?'marcas':(Seguridad::permite('modelos.ver')?'modelos':(Seguridad::permite('servicios.ver')?'servicios':(Seguridad::permite('proveedores.ver')?'proveedores':'estatus'))));
        if(!in_array($tipo,['marcas','modelos','servicios','proveedores','estatus'],true)){http_response_code(404);return;}
        Seguridad::exigirPermiso($tipo.'.ver'); require_once dirname(__DIR__).'/Models/CatalogosModel.php';
        $q=$_GET['q']??''; $q=is_string($q)&&strlen($q)<=400?trim($q):''; $estado=$_GET['estado']??''; if(!in_array($estado,['','0','1'],true))$estado='';
        $marca=filter_var($_GET['marca']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])?:0;
        $pagina=filter_var($_GET['pagina']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
        $limite=filter_var($_GET['limite']??20,FILTER_VALIDATE_INT); if(!in_array($limite,[20,50,100],true))$limite=20;
        $m=new CatalogosModel(); $catPaginacion=$m->paginar($tipo,$q,$estado,$marca,$pagina,$limite); $data=['usuario'=>$u,'tipo'=>$tipo,'q'=>$q,'estado'=>$estado,'marca'=>$marca,'registros'=>$catPaginacion['registros'],'paginacion'=>$catPaginacion,'marcas'=>$tipo==='modelos'?$m->listar('marcas'):[]];
        header('Cache-Control: no-store'); $this->views->getView('catalogos','index',$data);
    }
    public function guardar(): void {$this->mutar(false);}
    public function estado(): void {$this->mutar(true);}
    private function mutar(bool $estado): void {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['success'=>false,'message'=>'Método no permitido.']);return;}
        Seguridad::exigirCsrf();$u=Seguridad::exigirUsuario();
        try {
            $tipo=$_POST['tipo']??null;$id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$estado?1:0]]);
            if(!in_array($tipo,['marcas','modelos','servicios','proveedores','estatus'],true)||$id===false)throw new InvalidArgumentException('Solicitud inválida.');
            Seguridad::exigirPermiso($tipo.'.ver');if($tipo==='estatus'){if($estado||!$id)throw new InvalidArgumentException('Solo se permite editar nombre y color.'); Seguridad::exigirPermiso('estatus.administrar');}else Seguridad::exigirPermiso($tipo.'.'.($estado?'desactivar':($id?'editar':'crear')));
            require_once dirname(__DIR__).'/Models/CatalogosModel.php';require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
            (new CatalogosModel())->guardar($tipo,$id,$_POST,(int)$u['id'],$estado);echo json_encode(['success'=>true,'message'=>'Catálogo actualizado correctamente.']);
        }catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}
        catch(PDOException $e){if(($e->errorInfo[1]??0)==1062){http_response_code(409);echo json_encode(['success'=>false,'message'=>'Ya existe un registro con ese nombre.']);return;}error_log('[Catalogos] '.$e->getMessage());http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo guardar.']);}
        catch(Throwable $e){error_log('[Catalogos] '.$e->getMessage());http_response_code(500);echo json_encode(['success'=>false,'message'=>'No se pudo guardar.']);}
    }
}
