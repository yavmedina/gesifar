-- ============================================
-- GESIFAR - Comprobante de entrega (PDF) de cada egreso
-- Se genera y se guarda al registrar la entrega (uploads/documentos/egresos/).
-- Correr UNA vez, después de reposiciones.sql
-- ============================================

SET NAMES utf8mb4;

ALTER TABLE `egreso_stock`
    ADD COLUMN `archivo_pdf` varchar(100) NULL DEFAULT NULL AFTER `usuario_registro`;
