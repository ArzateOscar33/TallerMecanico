<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../Config/App/Autoload.php';
require_once __DIR__ . '/../Config/Helpers.php';
require_once __DIR__ . '/../Controllers/Home.php';
function verificar($condicion, $mensaje) {
    if (!$condicion) { fwrite(STDERR, "[ERROR] $mensaje\n"); exit(1); }
    echo "[OK] $mensaje\n";
}
verificar(mvcRuta('home/index') === ['Home','index',''], 'Ruta principal');
verificar(mvcRuta('home/index/12/34') === ['Home','index','12,34'], 'Parámetros compatibles');
foreach (['../home', 'home/../index', 'home/index/..', 'home/__construct', ['home'], 'home/index/a.php'] as $ruta) {
    verificar(mvcRuta($ruta) === null, 'Ruta inválida rechazada');
}
$clase = new ReflectionClass(Home::class);
verificar(mvcAccionPermitida($clase,'index'), 'Acción permitida');
verificar(!mvcAccionPermitida($clase,'cargarModel'), 'Método heredado bloqueado');
verificar(!mvcAccionPermitida($clase,'__construct'), 'Constructor bloqueado');
verificar(escaparHtml('<script>') === '&lt;script&gt;', 'Escape HTML');
echo "[OK] Diagnóstico de rutas completado sin modificar MySQL.\n";
