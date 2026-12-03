<?php
/** Reintentos HTTP en la misma sesión PHP; no sustituye una clave persistente en MySQL. */
final class ReintentoOrden {
    public static function ejecutar($clave,string $accion,array $datos,callable $operacion): array {
        if(session_status()!==PHP_SESSION_ACTIVE)throw new RuntimeException('Sesión no disponible.');
        if(!is_string($clave)||!preg_match('/\A[a-f0-9]{32}\z/',$clave))throw new InvalidArgumentException('Recarga el formulario antes de guardar.');
        $ahora=time();$hist=$_SESSION['tm_reintentos_orden']??[];
        foreach($hist as $k=>$r)if($r['hasta']<=$ahora)unset($hist[$k]);
        $hash=hash('sha256',json_encode([$accion,$datos],JSON_THROW_ON_ERROR));
        if(isset($hist[$clave])){
            if(!hash_equals($hist[$clave]['hash'],$hash))throw new InvalidArgumentException('La operación ya fue utilizada. Recarga la pantalla antes de registrar otros datos.');
            return $hist[$clave]['resultado'];
        }
        $resultado=$operacion(); // solo memorizar operaciones confirmadas
        $hist[$clave]=['hash'=>$hash,'resultado'=>$resultado,'hasta'=>$ahora+7200];
        if(count($hist)>100)$hist=array_slice($hist,-100,null,true);
        $_SESSION['tm_reintentos_orden']=$hist;
        return $resultado;
    }
}
