<?php
require_once __DIR__ . '/Config/Config.php';
require_once __DIR__ . '/Config/App/Autoload.php';
require_once __DIR__ . '/Config/Helpers.php';

require_once __DIR__ . "/Libraries/Security/Seguridad.php";

try {
    Seguridad::iniciar();
    $ruta = mvcRuta($_GET['url'] ?? 'home/index');
    if ($ruta === null) {
        mvcError(404);
        return;
    }
    [$nombre, $metodo, $parametro] = $ruta;
    $archivo = __DIR__ . '/Controllers/' . $nombre . '.php';
    if (!is_file($archivo) || is_link($archivo)) {
        mvcError(404);
        return;
    }
    require_once $archivo;
    if (!class_exists($nombre, false) || !is_subclass_of($nombre, Controller::class)) {
        mvcError(404);
        return;
    }
    $clase = new ReflectionClass($nombre);
    if (!$clase->isInstantiable() || !mvcAccionPermitida($clase, $metodo)) {
        mvcError(404);
        return;
    }
    $accion = $clase->getMethod($metodo);
    $controller = $clase->newInstance();
    if ($accion->getNumberOfParameters() === 0) {
        $accion->invoke($controller);
    } else {
        $accion->invoke($controller, $parametro);
    }
} catch (Throwable $e) {
    error_log('[TallerMecanico][Router] ' . $e->getMessage());
    mvcError(500);
}
