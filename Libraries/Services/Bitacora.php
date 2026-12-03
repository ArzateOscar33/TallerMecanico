<?php
final class Bitacora
{
    private static function limpiar(array $datos): array
    {
        // Lista positiva: nunca registrar contraseñas, tokens, credenciales ni cuerpos arbitrarios.
        $permitidos = ['id','id_rol','nombre','usuario','activo','id_estatus','precio','cantidad','costo_unitario','precio_venta_unitario','fecha_finalizacion','fecha_programada','estatus','id_cliente','id_vehiculo','permisos_ids','id_marca','precio_sugerido','intervalo_cantidad','intervalo_unidad','color','codigo','sucursal','id_orden','id_servicio','id_compra','id_compra_detalle','id_orden_detalle','tipo_garantia','garantia_cantidad','garantia_unidad','tipo_mime','tamanio_bytes'];
        $salida = [];
        foreach ($datos as $k => $v) {
            if (in_array($k, $permitidos, true) && (is_scalar($v) || $v === null)) $salida[$k] = $v;
        }
        return $salida;
    }
    public static function registrar(PDO $pdo, ?int $usuario, string $modulo, string $accion, ?string $entidad = null, ?int $registro = null, ?string $descripcion = null, ?array $anteriores = null, ?array $nuevos = null): void
    {
        $json = static function (?array $datos): ?string {
            return $datos === null ? null : json_encode(self::limpiar($datos), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        };
        $ip = PHP_SAPI === 'cli' ? null : ($_SERVER['REMOTE_ADDR'] ?? null);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) $ip = null;
        $s = $pdo->prepare('INSERT INTO bitacora (id_usuario,modulo,accion,entidad,id_registro,descripcion,datos_anteriores,datos_nuevos,direccion_ip) VALUES (?,?,?,?,?,?,?,?,?)');
        $s->execute([$usuario,$modulo,$accion,$entidad,$registro,$descripcion,$json($anteriores),$json($nuevos),$ip]);
    }
}
