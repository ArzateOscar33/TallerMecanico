<?php
final class Seguridad
{
    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        if (headers_sent()) throw new RuntimeException('No se puede iniciar la sesión.');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        $ruta = parse_url(BASE_URL, PHP_URL_PATH) ?: '/';
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_name('TALLERMECANICO');
        session_set_cookie_params(['lifetime'=>0,'path'=>$ruta,'secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
        if (!session_start()) throw new RuntimeException('No se pudo iniciar la sesión.');
        if (isset($_SESSION['tm_actividad']) && time() - (int) $_SESSION['tm_actividad'] > 1800) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['tm_actividad'] = time();
    }

    // Llamar exclusivamente después de verificar la contraseña en el futuro login.
    public static function autenticar(int $id, ?string $huella=null): void
    {
        self::iniciar();
        if ($id <= 0) throw new InvalidArgumentException('Usuario inválido.');
        $_SESSION = [];
        if (!session_regenerate_id(true)) throw new RuntimeException('No se pudo renovar la sesión.');
        $_SESSION['tm_usuario'] = $id;
        $_SESSION['tm_huella'] = $huella;
        $_SESSION['tm_actividad'] = time();
    }

    public static function cerrar(): void
    {
        self::iniciar();
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires'=>time()-3600,'path'=>$p['path'],'domain'=>$p['domain'],'secure'=>$p['secure'],'httponly'=>$p['httponly'],'samesite'=>'Lax']);
        session_destroy();
    }

    public static function token(): string
    {
        self::iniciar();
        if (!isset($_SESSION['tm_csrf'])) $_SESSION['tm_csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['tm_csrf'];
    }

    public static function csrfValido($token): bool
    {
        self::iniciar();
        return is_string($token) && isset($_SESSION['tm_csrf']) && hash_equals($_SESSION['tm_csrf'], $token);
    }

    public static function exigirCsrf(): void
    {
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['POST','PUT','PATCH','DELETE'], true)) self::rechazar(405);
        if (!self::csrfValido($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_csrf'] ?? null)) self::rechazar(403);
    }

    public static function usuario(): ?array
    {
        self::iniciar();
        $id = $_SESSION['tm_usuario'] ?? null;
        if (!is_int($id) || $id <= 0) return null;
        $pdo = (new Conexion())->conect();
        $s = $pdo->prepare('SELECT u.id,u.nombre,u.usuario,u.id_rol,u.contrasena,r.nombre AS rol FROM usuarios u JOIN roles r ON r.id=u.id_rol WHERE u.id=? AND u.activo=1 AND r.activo=1');
        $s->execute([$id]);
        $u = $s->fetch(PDO::FETCH_ASSOC);
        if (!$u || !is_string($_SESSION['tm_huella']??null) || !hash_equals(hash('sha256',$u['contrasena']),$_SESSION['tm_huella'])) { self::cerrar(); return null; }
        unset($u['contrasena']);
        return $u;
    }

    public static function permite(string $codigo): bool
    {
        $u = self::usuario();
        if (!$u) return false;
        $pdo = (new Conexion())->conect();
        $s = $pdo->prepare('SELECT 1 FROM usuarios u JOIN roles r ON r.id=u.id_rol JOIN roles_permisos rp ON rp.id_rol=r.id JOIN permisos p ON p.id=rp.id_permiso WHERE u.id=? AND u.activo=1 AND r.activo=1 AND p.activo=1 AND p.codigo=? AND (p.exclusivo_root=0 OR (r.id=1 AND r.protegido=1))');
        $s->execute([$u['id'], $codigo]);
        return (bool) $s->fetchColumn();
    }

    public static function exigirUsuario(): array
    {
        $u = self::usuario();
        if (!$u) self::rechazar(401);
        return $u;
    }

    public static function exigirPermiso(string $codigo): void
    {
        self::exigirUsuario();
        if (!self::permite($codigo)) self::rechazar(403);
    }

    private static function rechazar(int $estado): void
    {
        http_response_code($estado);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success'=>false,'message'=>[401=>'Sesión requerida.',403=>'Acceso denegado.',405=>'Método no permitido.'][$estado]]);
        exit;
    }
}
