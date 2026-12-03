<?php
final class ArchivoCompra {
    public const MAX_BYTES=10485760;
    public const TIPOS=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
    public static function directorio(): string {
        $proyecto=dirname(__DIR__,2);
        $ruta=dirname($proyecto,2).'/var/tallermecanico-documentos';
        $docRaw=$_SERVER['DOCUMENT_ROOT']??'';
        $doc=$docRaw!==''?realpath($docRaw):false;
        $real=realpath($ruta);
        if(!$doc||!$real||$real!==$ruta||!is_dir($real)||!is_readable($real)||!is_writable($real)||($real===$doc||str_starts_with($real,rtrim($doc,'/').'/'))||($real===$proyecto||str_starts_with($real,$proyecto.'/'))||((fileperms($real)&0077)!==0))throw new RuntimeException('Almacenamiento privado no disponible.');
        return $real;
    }
    public static function inspeccionar(string $ruta,string $nombre): array {
        $size=filesize($ruta);
        if(!$size||$size>self::MAX_BYTES)throw new InvalidArgumentException('El archivo debe pesar entre 1 byte y 10 MiB.');
        $nombre=basename(str_replace('\\','/',$nombre));
        if(!preg_match('//u',$nombre))throw new InvalidArgumentException('Nombre de archivo inválido.');
        $nombre=trim(preg_replace('/[\x00-\x1F\x7F]/u','',$nombre));
        if($nombre===''||strlen($nombre)>255)throw new InvalidArgumentException('Nombre de archivo inválido (máximo 255 bytes).');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($ruta);
        if(!isset(self::TIPOS[$mime]))throw new InvalidArgumentException('Solo se admiten JPEG, PNG, WebP y PDF.');
        if($mime==='application/pdf'){
            $h=fopen($ruta,'rb');if(!$h)throw new RuntimeException('No se pudo leer el archivo.');
            try{$inicio=fread($h,8);fseek($h,-min(2048,$size),SEEK_END);$final=stream_get_contents($h);if(!preg_match('/^%PDF-[12]\.[0-9]/',$inicio)||!preg_match('/%%EOF\s*\z/',$final))throw new InvalidArgumentException('El PDF parece incompleto o inválido.');}finally{fclose($h);}
        } else {
            $info=@getimagesize($ruta);if(!$info||($info['mime']??'')!==$mime||$info[0]<1||$info[1]<1||$info[0]>12000||$info[1]>12000||$info[0]*$info[1]>40000000)throw new InvalidArgumentException('Imagen inválida o demasiado grande (máximo 40 megapíxeles).');
        }
        $hash=hash_file('sha256',$ruta);if(!$hash)throw new RuntimeException('No se pudo verificar el archivo.');
        return ['nombre'=>$nombre,'mime'=>$mime,'bytes'=>$size,'hash'=>$hash];
    }
    public static function recibir(array $f): array {
        if(!isset($f['error'],$f['tmp_name'],$f['name'])||!is_int($f['error'])||!is_string($f['tmp_name'])||!is_string($f['name']))throw new InvalidArgumentException('Selecciona un archivo.');
        if($f['error']!==UPLOAD_ERR_OK)throw new InvalidArgumentException('No se recibió el archivo completo. Comprueba el tamaño permitido por PHP.');
        if(!is_uploaded_file($f['tmp_name']))throw new InvalidArgumentException('Carga inválida.');
        return self::inspeccionar($f['tmp_name'],$f['name']);
    }
    public static function guardar(string $tmp,array $meta): string {
        $dir=self::directorio();$clave=bin2hex(random_bytes(32)).'.bin';$dest=$dir.'/'.$clave;
        $h=fopen($dest,'xb');if(!$h)throw new RuntimeException('No se pudo reservar el archivo.');
        try {
            if(!chmod($dest,0600))throw new RuntimeException('No se pudo proteger el archivo.');
            $in=fopen($tmp,'rb');if(!$in)throw new RuntimeException('No se pudo leer la carga.');
            try{$n=stream_copy_to_stream($in,$h,self::MAX_BYTES+1);}finally{fclose($in);}
            if($n!==$meta['bytes']||!fflush($h))throw new RuntimeException('No se pudo guardar el archivo completo.');
            fclose($h);$h=null;
            if(!hash_equals($meta['hash'],hash_file('sha256',$dest)))throw new RuntimeException('Error de integridad del archivo.');
            return $clave;
        } catch(Throwable $e){if(is_resource($h))fclose($h);@unlink($dest);throw $e;}
    }
    public static function ruta(string $clave): string {
        if(!preg_match('/\A[a-f0-9]{64}\.bin\z/',$clave))throw new RuntimeException('Referencia de archivo inválida.');
        $ruta=self::directorio().'/'.$clave;
        if(is_link($ruta)||!is_file($ruta)||realpath($ruta)!==$ruta||!is_readable($ruta)||((fileperms($ruta)&0077)!==0))throw new RuntimeException('Archivo no disponible.');
        return $ruta;
    }
    /** Comprueba contenido y metadatos; no modifica el archivo. */
    public static function verificarContenido(string $ruta,array $d): void {
        clearstatcache(true,$ruta);
        if(is_link($ruta)||!is_file($ruta)||!is_readable($ruta)||((fileperms($ruta)&0077)!==0))throw new RuntimeException('Archivo no disponible o con permisos inseguros.');
        if(!isset($d['hash_sha256'],$d['tipo_mime'],$d['tamanio_bytes'],$d['nombre_original'])||!is_string($d['hash_sha256'])||!preg_match('/\A[a-f0-9]{64}\z/',$d['hash_sha256']))throw new RuntimeException('Metadatos inválidos.');
        if(filesize($ruta)!==(int)$d['tamanio_bytes'])throw new RuntimeException('Tamaño incorrecto.');
        $m=self::inspeccionar($ruta,$d['nombre_original']);
        if($m['mime']!==$d['tipo_mime']||!hash_equals($d['hash_sha256'],$m['hash']))throw new RuntimeException('Integridad inválida.');
    }
    public static function verificar(array $d): string {
        $ruta=self::ruta($d['ruta_archivo']);self::verificarContenido($ruta,$d);return $ruta;
    }
}
