<?php
require_once __DIR__.'/../Libraries/Services/Bitacora.php';
require_once __DIR__.'/../Models/AuthModel.php';
class Auth extends Controller {
    public function __construct() {}
    public function login(): void {
        header('Cache-Control: no-store');
        Seguridad::exigirCsrf();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); return; }
        header('Content-Type: application/json; charset=UTF-8');
        $u=$_POST['usuario']??null; $p=$_POST['contrasena']??null;
        if (!is_string($u)||!is_string($p)||!preg_match('/^[A-Za-z0-9_.-]{3,60}$/D',trim($u))||strlen($p)<1||strlen($p)>72||strpos($p,"\0")!==false) { http_response_code(400); echo json_encode(['success'=>false,'message'=>'Credenciales inválidas.']); return; }
        try {
            $modelo=new AuthModel(); $id=$modelo->verificar(trim($u),$p);
            if (!$id) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Credenciales inválidas o acceso temporalmente bloqueado.']); return; }
            Seguridad::autenticar($id,$modelo->huella());
            echo json_encode(['success'=>true,'redirect'=>mvcEndpoint('Dashboard/index')]);
        } catch (Throwable $e) { error_log('[TallerMecanico][Auth] '.$e->getMessage()); http_response_code(500); echo json_encode(['success'=>false,'message'=>'No fue posible iniciar sesión.']); }
    }
    public function logout(): void {
        Seguridad::exigirCsrf();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); return; }
        $u=Seguridad::usuario();
        try { if ($u) Bitacora::registrar((new Conexion())->conect(),(int)$u['id'],'auth','LOGOUT','usuarios',(int)$u['id'],'Cierre de sesión'); }
        finally { if (session_status()===PHP_SESSION_ACTIVE) Seguridad::cerrar(); }
        header('Location: '.mvcEndpoint('Home/index'),true,303);
    }
}
