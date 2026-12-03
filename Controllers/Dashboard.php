<?php
class Dashboard extends Controller {
    public function __construct() { $this->views=new Views(); }
    public function index(): void {
        header('Cache-Control: no-store');
        $u=Seguridad::usuario();
        if (!$u) { header('Location: '.mvcEndpoint('Home/index')); return; }
        Seguridad::exigirPermiso('dashboard.ver');
        require_once dirname(__DIR__).'/Models/DashboardModel.php';
        $modelo = new DashboardModel();
        $data=['usuario'=>$u,'resumen'=>$modelo->resumen()]; $this->views->getView('dashboard','index',$data);
    }
}
