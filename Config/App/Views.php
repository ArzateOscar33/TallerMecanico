<?php
class Views
{
    public function getView($ruta, $vista, $data = '')
    {
        if (!is_string($ruta) || !is_string($vista)
            || !preg_match('/\A[A-Za-z0-9_-]+\z/', $ruta)
            || !preg_match('/\A[A-Za-z0-9_-]+\z/', $vista)) {
            throw new InvalidArgumentException('Ruta de vista inválida.');
        }
        $base = realpath(dirname(__DIR__, 2) . '/Views');
        if ($base !== false && $ruta !== 'home' && !is_dir($base . '/' . $ruta)) {
            $matches = array_values(array_filter(scandir($base), static function ($name) use ($ruta, $base) {
                return strcasecmp($name, $ruta) === 0 && is_dir($base . '/' . $name);
            }));
            if (count($matches) === 1) { $ruta = $matches[0]; }
        }
        $archivo = $base . '/' . ($ruta === 'home' ? '' : $ruta . '/') . $vista . '.php';
        $real = realpath($archivo);
        if ($base === false || $real === false || !is_file($real)
            || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) {
            throw new RuntimeException('Vista no disponible.');
        }
        require $real;
    }
}
