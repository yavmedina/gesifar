-- ============================================
-- GESIFAR - Solicitudes de Compra (SC)
-- La farmacia pide a Compras lo que necesita (con proveedor sugerido).
-- Compras cotiza, aprueba y emite la Orden de Compra (OC) en su propio sistema;
-- en GESIFAR solo se registra el N° de OC, el proveedor final y la fecha.
-- El Ingreso puede asociarse (opcionalmente) a una SC para saber qué llegó.
-- Correr UNA vez, después de bloqueo_lotes.sql
-- ============================================

SET NAMES utf8mb4;

CREATE TABLE `solicitud_compra` (
    `id_sc` int(11) NOT NULL AUTO_INCREMENT,
    `numero` int(11) NULL DEFAULT NULL,                -- se asigna al enviar (el borrador no tiene número)
    `estado` enum('borrador','enviada','con_oc','recibida_parcial','recibida_total','cerrada','anulada') NOT NULL DEFAULT 'borrador',
    `observaciones` text NULL DEFAULT NULL,
    `numero_oc` varchar(50) NULL DEFAULT NULL,         -- datos de la OC que informa Compras
    `id_proveedor_oc` int(11) NULL DEFAULT NULL,
    `fecha_oc` date NULL DEFAULT NULL,
    `usuario_creacion` varchar(100) NULL DEFAULT NULL,
    `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
    `usuario_envio` varchar(100) NULL DEFAULT NULL,
    `fecha_envio` datetime NULL DEFAULT NULL,
    `usuario_oc` varchar(100) NULL DEFAULT NULL,
    `fecha_carga_oc` datetime NULL DEFAULT NULL,
    `usuario_cierre` varchar(100) NULL DEFAULT NULL,   -- anulación o cierre con faltante
    `fecha_cierre` datetime NULL DEFAULT NULL,
    `motivo_cierre` varchar(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id_sc`),
    UNIQUE KEY `uk_numero` (`numero`),
    KEY `idx_estado` (`estado`),
    KEY `id_proveedor_oc` (`id_proveedor_oc`),
    CONSTRAINT `fk_sc_proveedor_oc` FOREIGN KEY (`id_proveedor_oc`) REFERENCES `proveedor` (`id_proveedor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `solicitud_compra_detalle` (
    `id_detalle` int(11) NOT NULL AUTO_INCREMENT,
    `id_sc` int(11) NOT NULL,
    `id_material` int(11) NOT NULL,
    `cantidad` int(11) NOT NULL,
    `id_proveedor_sugerido` int(11) NULL DEFAULT NULL,
    PRIMARY KEY (`id_detalle`),
    UNIQUE KEY `uk_sc_material` (`id_sc`, `id_material`),
    KEY `id_material` (`id_material`),
    KEY `id_proveedor_sugerido` (`id_proveedor_sugerido`),
    CONSTRAINT `fk_scd_sc` FOREIGN KEY (`id_sc`) REFERENCES `solicitud_compra` (`id_sc`) ON DELETE CASCADE,
    CONSTRAINT `fk_scd_material` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
    CONSTRAINT `fk_scd_proveedor` FOREIGN KEY (`id_proveedor_sugerido`) REFERENCES `proveedor` (`id_proveedor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ingreso asociado (opcional) a una SC
ALTER TABLE `ingreso_stock`
    ADD COLUMN `id_solicitud_compra` int(11) NULL DEFAULT NULL AFTER `id_proveedor`,
    ADD KEY `idx_solicitud_compra` (`id_solicitud_compra`),
    ADD CONSTRAINT `fk_ingreso_sc` FOREIGN KEY (`id_solicitud_compra`) REFERENCES `solicitud_compra` (`id_sc`);

-- Permisos
INSERT INTO `permisos` (`nombre`, `descripcion`, `modulo`) VALUES
    ('compras.ver', 'Ver solicitudes de compra', 'compras'),
    ('compras.gestionar', 'Crear, enviar, registrar OC, anular y cerrar solicitudes de compra', 'compras');

INSERT INTO `rol_permisos` (`rol`, `id_permiso`)
SELECT r.rol, p.id_permiso
FROM (SELECT 'admin' AS rol UNION SELECT 'farmaceutico_jefe' UNION SELECT 'farmaceutico'
      UNION SELECT 'responsable_stock' UNION SELECT 'auxiliar_farmacia') r
JOIN `permisos` p ON p.nombre = 'compras.ver';

INSERT INTO `rol_permisos` (`rol`, `id_permiso`)
SELECT r.rol, p.id_permiso
FROM (SELECT 'admin' AS rol UNION SELECT 'farmaceutico_jefe' UNION SELECT 'farmaceutico'
      UNION SELECT 'responsable_stock') r
JOIN `permisos` p ON p.nombre = 'compras.gestionar';

-- Las tablas orden_compra y detalle_orden_compra del diseño original nunca se usaron
-- (ninguna pantalla las lee ni escribe). Si en tu base están vacías, podés borrarlas:
--   SELECT COUNT(*) FROM orden_compra;   -- tiene que dar 0
--   DROP TABLE detalle_orden_compra;
--   DROP TABLE orden_compra;
