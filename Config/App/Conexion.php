<?php
class Conexion
{
    private static $conect = null;

    public function __construct()
    {
        if (self::$conect !== null) { return; }
        $dsn = "mysql:host=" . HOST . ";dbname=" . DB . ";" . CHARSET;
        try {
            self::$conect = new PDO($dsn, USER, PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
            $stmt = self::$conect->prepare('SET time_zone = ?');
            $stmt->execute([date('P')]);
        } catch (PDOException $e) {
            self::$conect = null;
            error_log('[TallerMecanico] Error PDO: ' . $e->getMessage());
            throw new RuntimeException('No fue posible conectar con la base de datos.');
        }
    }
    public function conect()
    {
        return self::$conect;
    }
}
