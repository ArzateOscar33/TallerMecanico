<?php
class Home extends Controller
{
    public function __construct()
    {
        $this->views = new Views();
    }
    public function index()
    {
        header('Cache-Control: no-store');
        if (Seguridad::usuario()) { header('Location: ' . mvcEndpoint('Dashboard/index')); return; }
        $data = ['title' => 'Iniciar sesión | TallerMecanico'];
        $this->views->getView('home', 'index', $data);
    }
}
