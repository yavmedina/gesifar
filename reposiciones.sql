-- ============================================
-- GESIFAR - Reposiciones mensuales por servicio
-- Cada servicio (área) tiene un plan fijo: qué materiales y cuántos recibe por mes.
-- La prioridad (1, 2, 3... sin repetir) define el orden en pantalla.
-- Cada entrega genera un egreso normal (FIFO por lote, sin vencidos ni bloqueados)
-- y queda asociada al mes (periodo AAAA-MM).
-- Correr UNA vez, después de documentos_pdf.sql
-- ============================================

SET NAMES utf8mb4;

CREATE TABLE `reposicion_servicio` (
    `id_area` int(11) NOT NULL,
    `prioridad` int(11) NOT NULL,
    `fecha_alta` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id_area`),
    UNIQUE KEY `uk_prioridad` (`prioridad`),
    CONSTRAINT `fk_repserv_area` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reposicion_item` (
    `id_item` int(11) NOT NULL AUTO_INCREMENT,
    `id_area` int(11) NOT NULL,
    `id_material` int(11) NOT NULL,
    `id_presentacion_material` int(11) NULL DEFAULT NULL,   -- solo descriptivo: "4 · Caja x 100"
    `cantidad` int(11) NOT NULL,
    PRIMARY KEY (`id_item`),
    UNIQUE KEY `uk_area_material` (`id_area`, `id_material`),
    KEY `id_material` (`id_material`),
    KEY `id_presentacion_material` (`id_presentacion_material`),
    CONSTRAINT `fk_repitem_servicio` FOREIGN KEY (`id_area`) REFERENCES `reposicion_servicio` (`id_area`) ON DELETE CASCADE,
    CONSTRAINT `fk_repitem_material` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
    CONSTRAINT `fk_repitem_presentacion` FOREIGN KEY (`id_presentacion_material`) REFERENCES `presentacion_material` (`id_presentacion_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reposicion_entrega` (
    `id_entrega` int(11) NOT NULL AUTO_INCREMENT,
    `id_area` int(11) NOT NULL,
    `periodo` char(7) NOT NULL,                              -- AAAA-MM
    `id_egreso` int(11) NOT NULL,
    `usuario` varchar(100) NULL DEFAULT NULL,
    `fecha` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id_entrega`),
    KEY `idx_area_periodo` (`id_area`, `periodo`),
    KEY `id_egreso` (`id_egreso`),
    CONSTRAINT `fk_repent_area` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`),
    CONSTRAINT `fk_repent_egreso` FOREIGN KEY (`id_egreso`) REFERENCES `egreso_stock` (`id_egreso`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
