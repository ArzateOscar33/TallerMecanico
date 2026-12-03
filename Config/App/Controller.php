<?php
class Controller
{
    protected $views, $model;

    public function __construct()
    {
        $this->views = new Views();
        $this->cargarModel();
    }

    public function cargarModel()
    {
        $model = get_class($this) . 'Model';
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $model)) {
            throw new RuntimeException('Nombre de modelo inválido.');
        }
        $ruta = dirname(__DIR__, 2) . '/Models/' . $model . '.php';
        if (is_file($ruta)) {
            require_once $ruta;
            if (!class_exists($model, false)) {
                throw new RuntimeException('Modelo no disponible.');
            }
            $this->model = new $model();
        }
    }

    protected function json(array $data, int $status = 200): void
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo $body;
        exit;
    }
}
