-- ============================================
-- GESIFAR - Remitos de devolución de medicamentos vencidos
-- Correr en Laragon y en la Raspberry (base gesifar)
-- ============================================
SET NAMES utf8mb4;

-- Datos de la institución (emisor del remito) y numeración propia del talonario
CREATE TABLE `institucion` (
  `id` tinyint NOT NULL DEFAULT 1,
  `razon_social` varchar(150) NOT NULL,
  `cuit` varchar(20) DEFAULT NULL,
  `domicilio` varchar(255) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `condicion_iva` varchar(50) DEFAULT NULL,
  `ingresos_brutos` varchar(50) DEFAULT NULL,
  `gln` varchar(13) DEFAULT NULL,
  `remito_punto_venta` int NOT NULL DEFAULT 1,
  `remito_proximo_numero` int NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `institucion` (`id`, `razon_social`) VALUES (1, 'Completar en Configuración');

-- Datos de trazabilidad que pide el remito
ALTER TABLE `proveedor` ADD COLUMN `gln` varchar(13) NULL DEFAULT NULL AFTER `cuit`;
ALTER TABLE `material`  ADD COLUMN `gtin` varchar(14) NULL DEFAULT NULL AFTER `codigo`;

-- Encabezado del remito
CREATE TABLE `remito_devolucion` (
  `id_remito` int NOT NULL AUTO_INCREMENT,
  `punto_venta` int NOT NULL,
  `numero` int DEFAULT NULL,                       -- se asigna al emitir
  `id_proveedor` int NOT NULL,                     -- destinatario
  `estado` enum('borrador','emitido','confirmado','anulado') NOT NULL DEFAULT 'borrador',
  `transportista` varchar(150) DEFAULT NULL,
  `bultos` int DEFAULT NULL,
  `precintos` varchar(100) DEFAULT NULL,
  `observaciones` text,
  `archivo_firmado` varchar(100) DEFAULT NULL,     -- nombre interno del archivo subido
  `usuario_creacion` varchar(50) DEFAULT NULL,
  `fecha_creacion` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `usuario_emision` varchar(50) DEFAULT NULL,
  `fecha_emision` datetime DEFAULT NULL,
  `usuario_confirmacion` varchar(50) DEFAULT NULL,
  `fecha_confirmacion` datetime DEFAULT NULL,
  `usuario_anulacion` varchar(50) DEFAULT NULL,
  `fecha_anulacion` datetime DEFAULT NULL,
  `motivo_anulacion` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_remito`),
  UNIQUE KEY `uk_remito_numero` (`punto_venta`, `numero`),
  KEY `id_proveedor` (`id_proveedor`),
  CONSTRAINT `remito_devolucion_ibfk_1` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id_proveedor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ítems: un lote vencido por fila. Descripción, lote, vencimiento, GTIN y referencia se guardan
-- como estaban al emitir, para que el remito no cambie si después se edita el material.
CREATE TABLE `remito_devolucion_detalle` (
  `id_detalle` int NOT NULL AUTO_INCREMENT,
  `id_remito` int NOT NULL,
  `id_lote` int NOT NULL,
  `id_material` int NOT NULL,
  `cantidad` int NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `gtin` varchar(14) DEFAULT NULL,
  `lote` varchar(50) DEFAULT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `referencia_origen` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id_detalle`),
  UNIQUE KEY `uk_remito_lote` (`id_remito`, `id_lote`),
  KEY `id_lote` (`id_lote`),
  KEY `id_material` (`id_material`),
  CONSTRAINT `remito_detalle_ibfk_1` FOREIGN KEY (`id_remito`) REFERENCES `remito_devolucion` (`id_remito`) ON DELETE CASCADE,
  CONSTRAINT `remito_detalle_ibfk_2` FOREIGN KEY (`id_lote`) REFERENCES `lotes_material` (`id_lote`),
  CONSTRAINT `remito_detalle_ibfk_3` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permiso para armar, emitir, confirmar y anular remitos de devolución
INSERT INTO permisos (nombre, descripcion, modulo)
VALUES ('stock.remitos', 'Remitos de devolución de vencidos (armar, emitir, confirmar, anular)', 'stock');

INSERT INTO rol_permisos (rol, id_permiso)
SELECT r.rol, p.id_permiso
FROM permisos p
JOIN (SELECT 'admin' AS rol UNION ALL SELECT 'farmaceutico_jefe'
      UNION ALL SELECT 'farmaceutico' UNION ALL SELECT 'responsable_stock') r
WHERE p.nombre = 'stock.remitos';
