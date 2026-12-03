<?php
class Roles extends Controller {
    public function __construct() { $this->views = new Views(); }
    public function index(): void {
        header('Cache-Control: no-store');
        $u=Seguridad::usuario();
        if (!$u) { header('Location: '.mvcEndpoint('Home/index')); return; }
        Seguridad::exigirPermiso('roles.ver');
        require_once dirname(__DIR__).'/Models/RolesModel.php';
        $q=$_GET['q']??''; $q=is_string($q)&&strlen($q)<=240?trim($q):'';
        $estado=$_GET['estado']??''; if (!in_array($estado,['','1','0'],true)) $estado='';
        $data=['usuario'=>$u,'q'=>$q,'estado'=>$estado,'roles'=>(new RolesModel())->listar($q,$estado)];
        $this->views->getView('roles','index',$data);
    }
    private function exigirAdministradorPermisos(): array {
        $u=Seguridad::exigirUsuario();
        Seguridad::exigirPermiso('roles.ver');
        Seguridad::exigirPermiso('permisos.administrar');
        if ((int)$u['id_rol']!==1) { http_response_code(403); exit; }
        return $u;
    }
    public function permisos(): void {
        header('Cache-Control: no-store');
        $u=$this->exigirAdministradorPermisos();
        require_once dirname(__DIR__).'/Models/RolesModel.php';
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id) { http_response_code(404); echo 'Rol no encontrado.'; return; }
        try { $data=(new RolesModel())->consultarPermisos($id); }
        catch (InvalidArgumentException $e) { http_response_code(404); echo 'Rol no encontrado.'; return; }
        $data['usuario']=$u;
        $this->views->getView('roles','permisos',$data);
    }
    public function guardarPermisos(): void {
        header('Content-Type: application/json; charset=UTF-8'); header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { http_response_code(405); echo json_encode(['success'=>false,'message'=>'Método no permitido.']); return; }
        Seguridad::exigirCsrf(); $u=$this->exigirAdministradorPermisos();
        require_once dirname(__DIR__).'/Models/RolesModel.php'; require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
        try {
            $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $lista=$_POST['permisos']??[]; $version=$_POST['version']??null;
            if (!$id || !is_array($lista) || count($lista)>1000 || !is_string($version) || !preg_match('/^[a-f0-9]{64}$/D',$version) || ($_POST['completo']??null)!=='R1') throw new InvalidArgumentException('Solicitud inválida.');
            $ids=[]; foreach ($lista as $v) { if (!is_string($v) || !ctype_digit($v) || (int)$v<1 || (int)$v>4294967295) throw new InvalidArgumentException('Permiso inválido.'); $ids[]=(int)$v; }
            (new RolesModel())->guardarPermisos($id,$ids,$version,(int)$u['id']);
            echo json_encode(['success'=>true,'message'=>'Permisos guardados correctamente.']);
        } catch (InvalidArgumentException $e) { http_response_code(422); echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
        catch (Throwable $e) { error_log('[Permisos] '.$e->getMessage()); http_response_code(500); echo json_encode(['success'=>false,'message'=>'No se pudieron guardar los permisos.']); }
    }
    public function guardar(): void { $this->mutar(false); }
    public function estado(): void { $this->mutar(true); }
    private function mutar(bool $estado): void {
        header('Content-Type: application/json; charset=UTF-8'); header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { http_response_code(405); echo json_encode(['success'=>false,'message'=>'Método no permitido.']); return; }
        Seguridad::exigirCsrf(); $u=Seguridad::exigirUsuario(); Seguridad::exigirPermiso('roles.administrar');
        if ((int)$u['id_rol']!==1) { http_response_code(403); echo json_encode(['success'=>false,'message'=>'Acceso denegado.']); return; }
        require_once dirname(__DIR__).'/Models/RolesModel.php'; require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
        try {
            $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$estado?1:0]]);
            if ($id===false) throw new InvalidArgumentException('Identificador inválido.');
            (new RolesModel())->guardar($id,$_POST,(int)$u['id'],$estado);
            echo json_encode(['success'=>true,'message'=>'Rol actualizado correctamente.']);
        } catch (InvalidArgumentException $e) { http_response_code(422); echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
        catch (PDOException $e) { if (($e->errorInfo[1]??0)==1062) { http_response_code(409); echo json_encode(['success'=>false,'message'=>'Ya existe un rol con ese nombre.']); return; } error_log('[Roles] '.$e->getMessage()); http_response_code(500); echo json_encode(['success'=>false,'message'=>'No se pudo guardar el rol.']); }
        catch (Throwable $e) { error_log('[Roles] '.$e->getMessage()); http_response_code(500); echo json_encode(['success'=>false,'message'=>'No se pudo guardar el rol.']); }
    }
}
