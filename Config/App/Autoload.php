<?php
spl_autoload_register(static function (string $class): void {
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $class)) {
        return;
    }
    $archivo = __DIR__ . '/' . $class . '.php';
    if (is_file($archivo)) {
        require_once $archivo;
    }
});
