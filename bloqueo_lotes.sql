-- ============================================
-- GESIFAR - Bloqueo de lotes por no conformidad, devolución desde las áreas
-- y tipo de remito (Vencimiento / No conformidad)
-- Correr UNA vez, después de remitos.sql
-- ============================================
SET NAMES utf8mb4;


-- 1) Bloqueo de lote: un lote bloqueado no cuenta como stock utilizable y no se entrega
ALTER TABLE `lotes_material`
    ADD COLUMN `bloqueado` tinyint(1) NOT NULL DEFAULT 0 AFTER `activo`,
    ADD COLUMN `bloqueo_detalle` text NULL DEFAULT NULL AFTER `bloqueado`,
    ADD COLUMN `bloqueo_fecha` datetime NULL DEFAULT NULL AFTER `bloqueo_detalle`,
    ADD COLUMN `bloqueo_usuario` varchar(100) NULL DEFAULT NULL AFTER `bloqueo_fecha`;

-- 2) Movimientos: devolución al proveedor (salida) separada de la devolución desde un área (entrada)
--    y el área de cada entrega / devolución, para saber dónde está cada lote
ALTER TABLE `movimiento_stock`
    MODIFY `tipo_movimiento` enum('ingreso','egreso','ajuste_positivo','ajuste_negativo','devolucion','vencimiento','devolucion_proveedor') NOT NULL,
    ADD COLUMN `id_area` int(11) NULL DEFAULT NULL AFTER `id_solicitud`,
    ADD KEY `idx_id_area` (`id_area`),
    ADD CONSTRAINT `fk_movimiento_area` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`);

-- Entregas ya registradas: el área sale del egreso de la solicitud
UPDATE `movimiento_stock` ms
JOIN `solicitud` s ON s.id_solicitud = ms.id_solicitud
JOIN `egreso_stock` e ON e.id_egreso = s.id_egreso
SET ms.id_area = e.id_area_destino
WHERE ms.tipo_movimiento = 'egreso' AND ms.id_area IS NULL;

-- 3) Tipo de remito. El detalle se completa al emitir con el motivo de bloqueo de los lotes
ALTER TABLE `remito_devolucion`
    ADD COLUMN `tipo` enum('vencimiento','no_conformidad') NOT NULL DEFAULT 'vencimiento' AFTER `estado`,
    ADD COLUMN `detalle` text NULL DEFAULT NULL AFTER `tipo`;

-- 4) Retiro de un lote bloqueado en cada área: aviso, devolución y cierre
CREATE TABLE `lote_retiro_area` (
    `id_retiro` int(11) NOT NULL AUTO_INCREMENT,
    `id_lote` int(11) NOT NULL,
    `id_area` int(11) NOT NULL,
    `fecha_aviso` datetime NULL DEFAULT NULL,
    `avisado_a` varchar(100) NULL DEFAULT NULL,
    `usuario_aviso` varchar(100) NULL DEFAULT NULL,
    `cerrado` tinyint(1) NOT NULL DEFAULT 0,
    `fecha_cierre` datetime NULL DEFAULT NULL,
    `usuario_cierre` varchar(100) NULL DEFAULT NULL,
    PRIMARY KEY (`id_retiro`),
    UNIQUE KEY `uk_lote_area` (`id_lote`, `id_area`),
    KEY `id_area` (`id_area`),
    CONSTRAINT `fk_retiro_lote` FOREIGN KEY (`id_lote`) REFERENCES `lotes_material` (`id_lote`),
    CONSTRAINT `fk_retiro_area` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
