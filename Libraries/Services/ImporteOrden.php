<?php
/** Presentación de importes DECIMAL de MySQL, sin conversión a float. */
final class ImporteOrden {
    public static function formato($valor): string {
        $s=(string)$valor;
        if(!preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/',$s,$m))throw new InvalidArgumentException('Importe decimal inválido.');
        $entero=ltrim($m[1],'0');if($entero==='')$entero='0';
        return preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/',',',$entero).'.'.str_pad($m[2]??'',2,'0');
    }
}
