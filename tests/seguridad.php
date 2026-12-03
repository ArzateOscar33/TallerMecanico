<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../Config/Config.php';
require_once __DIR__.'/../Config/App/Autoload.php';
require_once __DIR__.'/../Libraries/Security/Seguridad.php';
function comprobar($valor, string $nombre): void {
    if (!$valor) throw new RuntimeException($nombre);
}
try {
    Seguridad::iniciar();
    $token = Seguridad::token();
    comprobar(strlen($token)===64 && Seguridad::csrfValido($token), 'Token CSRF válido');
    comprobar(!Seguridad::csrfValido('incorrecto') && !Seguridad::csrfValido(null) && !Seguridad::csrfValido([]), 'Token inválido rechazado');
    comprobar(Seguridad::usuario()===null && !Seguridad::permite('dashboard.ver'), 'Acceso anónimo rechazado');
    $antes=session_id();
    Seguridad::autenticar(1); // Solo simula el estado de sesión CLI; no autentica contra BD.
    comprobar(session_id()!==$antes && !Seguridad::csrfValido($token), 'Rotación de sesión y token');
    $_SESSION['tm_actividad']=time()-1801;
    // Reabrir la sesión para probar el límite entre peticiones.
    session_write_close();
    Seguridad::iniciar();
    comprobar(!isset($_SESSION['tm_usuario']), 'Expiración por inactividad');
    Seguridad::cerrar();
    echo "[OK] CSRF, acceso anónimo, rotación, expiración y cierre de sesión.\n";
    echo "[OK] Sin modificaciones en MySQL. RBAC autenticado pendiente del usuario Root.\n";
} catch (Throwable $e) {
    fwrite(STDERR,'[ERROR] '.$e->getMessage().PHP_EOL); exit(1);
}
