-- ============================================
-- GESIFAR - PDF guardados y permisos de Compras
-- 1) Los PDF de remitos y solicitudes de compra se guardan al emitir / enviar
--    (uploads/documentos/), para que siempre se vea el documento original.
-- 2) Las Solicitudes de Compra las ven y las hacen solo Administrador,
--    Farmacéutico Jefe y Farmacéutico.
-- Correr UNA vez, después de compras.sql
-- ============================================

SET NAMES utf8mb4;

ALTER TABLE `remito_devolucion`
    ADD COLUMN `archivo_pdf` varchar(100) NULL DEFAULT NULL AFTER `archivo_firmado`;

ALTER TABLE `solicitud_compra`
    ADD COLUMN `archivo_pdf` varchar(100) NULL DEFAULT NULL AFTER `observaciones`;

DELETE rp FROM `rol_permisos` rp
JOIN `permisos` p ON p.id_permiso = rp.id_permiso
WHERE p.nombre IN ('compras.ver', 'compras.gestionar')
  AND rp.rol NOT IN ('admin', 'farmaceutico_jefe', 'farmaceutico');
