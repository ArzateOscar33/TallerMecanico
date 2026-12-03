<?php
// Funciones del enrutador MVC; no sustituyen autenticación ni autorización.
function mvcRuta($ruta): ?array
{
    if (!is_string($ruta) || strlen($ruta) > 2048) {
        return null;
    }
    $ruta = trim($ruta, '/');
    if ($ruta === '') {
        $ruta = 'home/index';
    }
    $partes = explode('/', $ruta);
    $nombre = array_shift($partes);
    $metodo = array_shift($partes) ?? 'index';
    foreach ([$nombre, $metodo] as $segmento) {
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $segmento)) {
            return null;
        }
    }
    foreach ($partes as $segmento) {
        if (!preg_match('/\A[A-Za-z0-9_-]+\z/', $segmento)) {
            return null;
        }
    }
    return [ucfirst($nombre), $metodo, implode(',', $partes)];
}

function mvcAccionPermitida(ReflectionClass $clase, string $metodo): bool
{
    // Lista explícita: ampliar al incorporar cada controlador.
    $rutas = ['Home' => ['index'], 'Auth' => ['login', 'logout'], 'Dashboard' => ['index'], 'Usuarios' => ['index', 'guardar', 'acceso'], 'Roles' => ['index', 'guardar', 'estado', 'permisos', 'guardarPermisos'], 'Clientes' => ['index','obtener','guardar','estado','expediente'], 'Vehiculos' => ['index','obtener','guardar','estado','modelos','clientes','historial','transferir'], 'Ordenes' => ['index','clientes','vehiculos','guardar','servicios','agregarServicios','modificarServicio','estatus','cambiarEstatus','detalle','pdf'], 'Compras' => ['index','guardar','refacciones','agregarRefacciones','documentos','subirDocumento','descargarDocumento','asignaciones','asignarRefaccion','modificarAsignacion','modificarCosto','expediente'], 'Catalogos' => ['index', 'guardar', 'estado'], 'Errors' => ['index']];
    $nombre = $clase->getName();
    if (!in_array($metodo, $rutas[$nombre] ?? [], true)
        || !$clase->hasMethod($metodo)) {
        return false;
    }
    $accion = $clase->getMethod($metodo);
    return $accion->isPublic() && !$accion->isStatic()
        && $accion->getDeclaringClass()->getName() === $nombre
        && !$accion->isConstructor() && !$accion->isDestructor()
        && $accion->getNumberOfRequiredParameters() <= 1;
}

function mvcError(int $status): void
{
    http_response_code($status);
    if (!headers_sent()) {
        header('Content-Type: text/plain; charset=UTF-8');
    }
    echo $status === 404 ? 'Página no encontrada.' : 'Error interno del sistema.';
}

function escaparHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mvcLocal(string $ruta): string { return rtrim(parse_url(BASE_URL, PHP_URL_PATH) ?: '/', '/') . '/' . $ruta; }

// Las acciones MVC no dependen de mod_rewrite. Los recursos conservan mvcLocal().
function mvcEndpoint(string $ruta): string
{
    return mvcLocal('index.php') . '?url=' . rawurlencode($ruta);
}
