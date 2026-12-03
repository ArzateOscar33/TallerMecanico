<?php
require_once __DIR__.'/ImporteOrden.php';
/** PDF carta, fuentes estándar PDF, sin dependencias externas. */
final class ComprobanteOrden {
    private array $pages=[]; private string $stream=''; private int $y=0; private int $folio=0;
    private function text(string $s,int $x,int $y,int $size=10,bool $bold=false,string $color='0.12 0.16 0.23'): void {
        $s=preg_replace('/[\x00-\x1F\x7F]/u',' ',$s)??'';
        $s=iconv('UTF-8','Windows-1252//TRANSLIT',$s);if($s===false)$s='?';
        $s=strtr($s,['\\'=>'\\\\','('=>'\\(',')'=>'\\)']);
        $this->stream.="BT /".($bold?'F2':'F1')." $size Tf $color rg 1 0 0 1 $x $y Tm ($s) Tj ET\n";
    }
    private function page(): void {
        if($this->stream!=='')$this->finish();
        $this->stream="0.059 0.161 0.259 rg 36 718 540 46 re f\n1 1 1 RG 2 w 48 736 m 74 736 l 70 747 l 54 747 l 48 736 l 48 729 l 74 729 l 74 736 l S\n0.976 0.451 0.086 rg 51 732 5 3 re f 66 732 5 3 re f\n";
        $this->text('TallerMecanico',86,736,19,true,'1 1 1');
        $this->text('ORDEN #'.$this->folio,432,736,12,true,'1 1 1');$this->y=692;
    }
    private function finish(): void {
        $this->stream.="0.85 0.88 0.92 RG 36 42 m 576 42 l S\n";
        $this->text('Comprobante de servicio | No es factura fiscal',36,27,9);
        $this->text('Página '.(count($this->pages)+1),510,27,9);
        $this->pages[]=$this->stream;$this->stream='';
    }
    private function ensure(int $height): void {if($this->y-$height<62)$this->page();}
    private function lines(string $s,int $n=52): array {
        $out=[];foreach(preg_split('/\R/u',$s)?:[''] as $p){
            while(iconv_strlen($p,"UTF-8")>$n){$chunk=iconv_substr($p,0,$n,"UTF-8");$cut=iconv_strrpos($chunk,' ',"UTF-8");if($cut===false||$cut<1)$cut=$n;$out[]=iconv_substr($p,0,$cut,"UTF-8");$p=ltrim(iconv_substr($p,$cut,null,"UTF-8"));} $out[]=$p;
        }return $out;
    }
    private function paragraph(string $s,bool $bold=false): void {foreach($this->lines($s) as $line){$this->ensure(15);$this->text($line,40,$this->y,10,$bold);$this->y-=15;}}
    private function title(string $s): void {$this->ensure(53);$this->y-=8;$this->stream.="0.94 0.96 0.98 rg 36 ".($this->y-5)." 540 21 re f\n";$this->text($s,40,$this->y,12,true);$this->y-=29;}
    public static function generar(array $exp,array $cfg): string {
        $p=new self();$o=$exp['orden'];$p->folio=(int)$o['id'];$p->page();
        $p->paragraph((string)($cfg['nombre_taller']??'TallerMecanico'),true);
        foreach(['telefono'=>'Tel.','correo'=>'Correo','direccion'=>'Dirección'] as $k=>$label)if(!empty($cfg[$k]))$p->paragraph($label.': '.$cfg[$k]);
        $p->title('COMPROBANTE DE SERVICIO FINALIZADO');
        $p->paragraph('Cliente: '.$o['cliente']);$p->paragraph('Vehículo: '.$o['marca'].' '.$o['modelo'].' '.$o['anio']);$p->paragraph('Placas: '.($o['placas']?:'No registradas'));
        $p->paragraph('Fecha de orden: '.$o['fecha_orden']);$p->paragraph('Finalización: '.$o['fecha_finalizacion']);
        $p->ensure(110);$p->title('SERVICIOS REALIZADOS / MXN');
        foreach($exp['detalles'] as $i=>$d){$p->ensure(60);$p->paragraph(($i+1).'. '.$d['nombre_servicio'],true);$p->paragraph('Importe: $'.ImporteOrden::formato($d['precio']).' MXN');
            if(!empty($d['intervalo_cantidad']))$p->paragraph('Mantenimiento sugerido: '.$d['intervalo_cantidad'].' '.(['DIAS'=>'días','MESES'=>'meses','ANIOS'=>'años'][$d['intervalo_unidad']]??''));
            $p->y-=8;
        }
        $p->ensure(155);$p->title('REFACCIONES INSTALADAS / MXN');
        if(!$exp['refacciones'])$p->paragraph('Sin refacciones registradas en esta orden.');
        foreach($exp['refacciones'] as $i=>$r){
            $p->ensure(15*(count($p->lines(($i+1).'. '.$r['nombre']))+count($p->lines('Servicio: '.$r['nombre_servicio']))+(!empty($r['marca'])?count($p->lines('Marca: '.$r['marca'])):0)+(!empty($r['numero_parte'])?count($p->lines('Núm. de parte: '.$r['numero_parte'])):0)+3)+8);$p->paragraph(($i+1).'. '.$r['nombre'],true);
            if(!empty($r['marca']))$p->paragraph('Marca: '.$r['marca']);
            if(!empty($r['numero_parte']))$p->paragraph('Núm. de parte: '.$r['numero_parte']);
            $p->paragraph('Servicio: '.$r['nombre_servicio']);
            $p->paragraph('Cantidad: '.$r['cantidad']);
            $p->paragraph('Precio unitario: $'.ImporteOrden::formato($r['precio_venta_unitario']).' MXN');
            $p->paragraph('Subtotal: $'.ImporteOrden::formato($r['subtotal']).' MXN',true);$p->y-=8;
        }
        $p->ensure(135);$p->title('RESUMEN DE IMPORTES');
        $p->paragraph('Servicios: $'.ImporteOrden::formato($exp['resumen']['total']).' MXN');
        $p->paragraph('Refacciones: $'.ImporteOrden::formato($exp['resumen']['total_refacciones']).' MXN');
        $p->paragraph('TOTAL GENERAL: $'.ImporteOrden::formato($exp['resumen']['total_general']).' MXN',true);
        $p->paragraph('Importes del trabajo; no acredita el pago.');
        $p->paragraph('Intervalos de mantenimiento a partir de la finalización.');
        if(!empty($cfg['mensaje_pie_pdf'])){$p->title('MENSAJE DEL TALLER');$p->paragraph((string)$cfg['mensaje_pie_pdf']);}
        $p->finish();return $p->serialize();
    }
    private function serialize(): string {
        $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];$kids=[];
        foreach($this->pages as $i=>$s){$a=5+2*$i;$b=$a+1;$kids[]="$a 0 R";$objects[$a]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $b 0 R >>";$objects[$b]='<< /Length '.strlen($s)." >>\nstream\n".$s."endstream";}
        $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';ksort($objects);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offset=[0];foreach($objects as $i=>$o){$offset[$i]=strlen($pdf);$pdf.="$i 0 obj\n$o\nendobj\n";}$xref=strlen($pdf);$pdf.='xref' . "\n0 ".count($offset)."\n0000000000 65535 f \n";foreach(array_slice($offset,1) as $pos)$pdf.=sprintf("%010d 00000 n \n",$pos);return $pdf.'trailer'."\n<< /Size ".count($offset)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
