<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../Config/App/Autoload.php';
function comprobar($ok, $msg) {
    if (!$ok) { throw new RuntimeException($msg); }
    echo '[OK] ' . $msg . PHP_EOL;
}
try {
    chdir(sys_get_temp_dir());
    comprobar(class_exists('Controller') && class_exists('Views'), 'Autoload independiente del directorio actual');
    class DiagnosticoMvcF0203 extends Controller {}
    $controller = new DiagnosticoMvcF0203();
    comprobar($controller instanceof Controller, 'Controlador sin modelo opcional');
    $views = new Views();
    foreach (['../Config', 'Errors/../../Config'] as $ruta) {
        try { $views->getView($ruta, 'Config'); throw new LogicException('Ruta aceptada'); }
        catch (InvalidArgumentException $e) { comprobar(true, 'Ruta inválida rechazada'); }
    }
    try { $views->getView('home', 'vista_inexistente_f0203'); throw new LogicException('Vista aceptada'); }
    catch (RuntimeException $e) { comprobar(true, 'Vista inexistente controlada'); }
    echo "[OK] Diagnóstico MVC completado sin acceder a MySQL.\n";
} catch (Throwable $e) { fwrite(STDERR, '[ERROR] '.$e->getMessage().PHP_EOL); exit(1); }
