<?php
class DashboardModel {
    public function resumen(): array {
        $out=[];
        $consultas=[
            'clientes'=>['clientes.ver','SELECT COUNT(*) FROM clientes WHERE activo=1'],
            'ordenes'=>['ordenes.ver',"SELECT COUNT(*) FROM ordenes_servicio o JOIN estatus_ordenes e ON e.id=o.id_estatus WHERE e.codigo IN ('PENDIENTE','EN_PROCESO')"],
            'recordatorios'=>['recordatorios.ver','SELECT COUNT(*) FROM vw_recordatorios_pendientes WHERE fecha_efectiva <= CURDATE()']
        ];
        $pdo=(new Conexion())->conect();
        foreach($consultas as $clave=>[$permiso,$sql]) {
            if (!Seguridad::permite($permiso)) continue;
            try { $out[$clave]=(int)$pdo->query($sql)->fetchColumn(); }
            catch (PDOException $e) { error_log('[Dashboard] '.$e->getMessage()); $out[$clave]=null; }
        }
        return $out;
    }
}
