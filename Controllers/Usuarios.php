<?php
class Usuarios extends Controller {
    public function __construct() { $this->views = new Views(); }
    public function index(): void {
        header('Cache-Control: no-store');
        $u = Seguridad::usuario();
        if (!$u) { header('Location: '.mvcEndpoint('Home/index')); return; }
        Seguridad::exigirPermiso('usuarios.ver');
        $q = $_GET['q'] ?? ''; $q = is_string($q) ? trim($q) : '';
        if (strlen($q)>200) $q = '';
        $estado = $_GET['estado'] ?? ''; if (!in_array($estado,['','1','0'],true)) $estado='';
        $pagina = filter_var($_GET['pagina'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]) ?: 1;
        require_once dirname(__DIR__).'/Models/UsuariosModel.php';
        $modelo = new UsuariosModel();
        $data = ['roles'=>$modelo->roles(),'usuario'=>$u,'q'=>$q,'estado'=>$estado,'resultado'=>$modelo->listar($q,$estado,$pagina)];
        $this->views->getView('usuarios','index',$data);
    }
    public function guardar(): void {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        Seguridad::exigirCsrf();
        $actor=Seguridad::exigirUsuario();
        if ((int)$actor['id_rol']!==1) { http_response_code(403); echo json_encode(['success'=>false,'message'=>'Acceso denegado.']); return; }
        $id=filter_var($_POST['id'] ?? '0', FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if ($id===false) { http_response_code(422); echo json_encode(['success'=>false,'message'=>'Identificador inválido.']); return; }
        Seguridad::exigirPermiso($id ? 'usuarios.editar' : 'usuarios.crear');
        require_once dirname(__DIR__).'/Models/UsuariosModel.php';
        require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
        try {
            (new UsuariosModel())->guardar($id,$_POST,(int)$actor['id']);
            echo json_encode(['success'=>true,'message'=>'Usuario guardado correctamente.']);
        } catch (InvalidArgumentException $e) {
            http_response_code(422); echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0)==1062) { http_response_code(409); echo json_encode(['success'=>false,'message'=>'El nombre de usuario ya existe.']); return; }
            error_log('[Usuarios] '.$e->getMessage()); http_response_code(500); echo json_encode(['success'=>false,'message'=>'No fue posible guardar el usuario.']);
        } catch (Throwable $e) {
            error_log('[Usuarios] '.$e->getMessage()); http_response_code(500); echo json_encode(['success'=>false,'message'=>'No fue posible guardar el usuario.']);
        }
    }
    public function acceso(): void {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        Seguridad::exigirCsrf();
        $actor=Seguridad::exigirUsuario();
        if ((int)$actor['id_rol']!==1) { http_response_code(403); echo json_encode(['success'=>false,'message'=>'Acceso denegado.']); return; }
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { http_response_code(405); echo json_encode(['success'=>false,'message'=>'Método no permitido.']); return; }
        $accion=$_POST['accion']??null;
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id || !in_array($accion,['activar','desactivar','desbloquear','restablecer'],true)) { http_response_code(422); echo json_encode(['success'=>false,'message'=>'Acción inválida.']); return; }
        Seguridad::exigirPermiso(in_array($accion,['activar','desactivar'],true)?'usuarios.desactivar':'usuarios.editar');
        require_once dirname(__DIR__).'/Models/UsuariosModel.php';
        require_once dirname(__DIR__).'/Libraries/Services/Bitacora.php';
        try {
            (new UsuariosModel())->gestionarAcceso($id,$accion,$_POST,(int)$actor['id']);
            echo json_encode(['success'=>true,'message'=>'Acceso actualizado correctamente.']);
        } catch (InvalidArgumentException $e) {
            http_response_code(422); echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
        } catch (Throwable $e) {
            error_log('[Usuarios/acceso] '.$e->getMessage()); http_response_code(500); echo json_encode(['success'=>false,'message'=>'No fue posible actualizar el acceso.']);
        }
    }
}
