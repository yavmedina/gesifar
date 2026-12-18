-- phpMyAdmin SQL Dump
-- version 6.0.0-dev+20260301.d4cbd06f1d
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 15, 2026 at 03:34 AM
-- Server version: 8.4.3
-- PHP Version: 8.3.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `gesifar`
--

-- --------------------------------------------------------

--
-- Table structure for table `area`
--

DROP TABLE IF EXISTS `area`;
CREATE TABLE `area` (
  `id_area` int NOT NULL,
  `descripcion` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `activo` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `area`
--

INSERT INTO `area` (`id_area`, `descripcion`, `activo`) VALUES
(1, 'Emergencias', 1),
(2, 'Terapia Intensiva', 1),
(3, 'Clínica Médica', 1),
(4, 'Quirófano', 1),
(5, 'Pediatría', 1),
(6, 'Neonatología', 1),
(7, 'Laboratorio', 1),
(8, 'Farmacia Central', 0),
(9, 'Consultorios Externos', 1),
(10, 'Cardiología', 1);

-- --------------------------------------------------------

--
-- Table structure for table `barrio`
--

DROP TABLE IF EXISTS `barrio`;
CREATE TABLE `barrio` (
  `id_barrio` int NOT NULL,
  `nombre` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_localidad` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `barrio`
--

INSERT INTO `barrio` (`id_barrio`, `nombre`, `id_localidad`) VALUES
(1, 'Centro', 1),
(2, 'Norte', 1),
(3, 'Sur', 2);

-- --------------------------------------------------------

--
-- Table structure for table `detalle_egreso_stock`
--

DROP TABLE IF EXISTS `detalle_egreso_stock`;
CREATE TABLE `detalle_egreso_stock` (
  `id_detalle_egreso` int NOT NULL,
  `id_egreso` int NOT NULL,
  `id_material` int NOT NULL,
  `id_presentacion_material` int DEFAULT NULL,
  `cantidad_unidades` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `detalle_ingreso_stock`
--

DROP TABLE IF EXISTS `detalle_ingreso_stock`;
CREATE TABLE `detalle_ingreso_stock` (
  `id_detalle_ingreso` int NOT NULL,
  `id_ingreso` int NOT NULL,
  `id_material` int NOT NULL,
  `id_presentacion_material` int DEFAULT NULL,
  `lote` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `cantidad_unidades` int NOT NULL,
  `precio_unitario` decimal(10,2) DEFAULT '0.00',
  `id_lote_generado` int DEFAULT NULL COMMENT 'Referencia al lote creado en lotes_material'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `detalle_orden_compra`
--

DROP TABLE IF EXISTS `detalle_orden_compra`;
CREATE TABLE `detalle_orden_compra` (
  `id_detalle` int NOT NULL,
  `id_orden_compra` int NOT NULL,
  `id_material` int NOT NULL,
  `cantidad_solicitada` int NOT NULL,
  `cantidad_recibida` int DEFAULT '0',
  `precio_unitario` decimal(10,2) DEFAULT '0.00',
  `subtotal` decimal(10,2) DEFAULT '0.00',
  `lote_recibido` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vencimiento_recibido` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `detalle_solicitud`
--

DROP TABLE IF EXISTS `detalle_solicitud`;
CREATE TABLE `detalle_solicitud` (
  `id_detalle` int NOT NULL,
  `id_solicitud` int NOT NULL,
  `numero_item` int NOT NULL,
  `nombre_solicitado` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_material` int DEFAULT NULL,
  `cantidad_solicitada` int NOT NULL,
  `cantidad_aprobada` int DEFAULT NULL,
  `aprobado` tinyint(1) DEFAULT NULL,
  `cantidad_entregada` int DEFAULT '0',
  `motivo_rechazo` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `domicilio`
--

DROP TABLE IF EXISTS `domicilio`;
CREATE TABLE `domicilio` (
  `id_domicilio` int NOT NULL,
  `calle` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `numero` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `piso` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `departamento` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `codigo_postal` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `id_barrio` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `egreso_stock`
--

DROP TABLE IF EXISTS `egreso_stock`;
CREATE TABLE `egreso_stock` (
  `id_egreso` int NOT NULL,
  `codigo_egreso` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fecha_egreso` date NOT NULL,
  `id_area_destino` int NOT NULL,
  `observaciones` text COLLATE utf8mb4_unicode_ci,
  `total_items` int DEFAULT '0',
  `usuario_registro` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `estado`
--

DROP TABLE IF EXISTS `estado`;
CREATE TABLE `estado` (
  `id_estado` int NOT NULL,
  `descripcion` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tipo` enum('solicitud','orden_compra','material') COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `estado`
--

INSERT INTO `estado` (`id_estado`, `descripcion`, `tipo`) VALUES
(1, 'Pendiente', 'solicitud'),
(2, 'Validada', 'solicitud'),
(3, 'Entregada', 'solicitud'),
(4, 'Cancelada', 'solicitud'),
(5, 'Rechazada', 'solicitud'),
(6, 'Registrada', 'orden_compra'),
(7, 'Confirmada', 'orden_compra'),
(8, 'Recibida Parcial', 'orden_compra'),
(9, 'Recibida Completa', 'orden_compra'),
(10, 'Cancelada', 'orden_compra');

-- --------------------------------------------------------

--
-- Table structure for table `estado_solicitud`
--

DROP TABLE IF EXISTS `estado_solicitud`;
CREATE TABLE `estado_solicitud` (
  `id_estado` int NOT NULL,
  `descripcion` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `estado_solicitud`
--

INSERT INTO `estado_solicitud` (`id_estado`, `descripcion`) VALUES
(1, 'Pendiente'),
(2, 'Aprobada Total'),
(3, 'Aprobada Parcial'),
(4, 'Rechazada'),
(5, 'Entregada Total'),
(6, 'Entregada Parcial');

-- --------------------------------------------------------

--
-- Table structure for table `forma_farmaceutica`
--

DROP TABLE IF EXISTS `forma_farmaceutica`;
CREATE TABLE `forma_farmaceutica` (
  `id_forma_farmaceutica` int NOT NULL,
  `descripcion` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `activo` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `forma_farmaceutica`
--

INSERT INTO `forma_farmaceutica` (`id_forma_farmaceutica`, `descripcion`, `activo`) VALUES
(1, 'Comprimido', 1),
(2, 'Comprimido Recubierto', 1),
(3, 'Cápsula', 1),
(4, 'Jarabe', 1),
(5, 'Suspensión', 1),
(6, 'Solución', 1),
(7, 'Inyectable', 1),
(8, 'Ampolla', 1),
(9, 'Vial', 1),
(10, 'Crema', 1),
(11, 'Ungüento', 1),
(12, 'Gel', 1),
(13, 'Aerosol', 1),
(14, 'Gotas', 1),
(15, 'Supositorio', 1),
(16, 'Óvulo', 1);

-- --------------------------------------------------------

--
-- Table structure for table `franja_horaria`
--

DROP TABLE IF EXISTS `franja_horaria`;
CREATE TABLE `franja_horaria` (
  `id_franja_horaria` int NOT NULL,
  `descripcion` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `franja_horaria`
--

INSERT INTO `franja_horaria` (`id_franja_horaria`, `descripcion`, `hora_inicio`, `hora_fin`) VALUES
(1, 'Mañana', '06:00:00', '14:00:00'),
(2, 'Tarde', '14:00:00', '22:00:00'),
(3, 'Noche', '22:00:00', '06:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `ingreso_stock`
--

DROP TABLE IF EXISTS `ingreso_stock`;
CREATE TABLE `ingreso_stock` (
  `id_ingreso` int NOT NULL,
  `codigo_ingreso` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fecha_ingreso` date NOT NULL,
  `id_proveedor` int NOT NULL,
  `remito_factura` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `observaciones` text COLLATE utf8mb4_unicode_ci,
  `total_items` int DEFAULT '0',
  `usuario_registro` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `localidad`
--

DROP TABLE IF EXISTS `localidad`;
CREATE TABLE `localidad` (
  `id_localidad` int NOT NULL,
  `nombre` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_provincia` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `localidad`
--

INSERT INTO `localidad` (`id_localidad`, `nombre`, `id_provincia`) VALUES
(1, 'La Plata', 1),
(2, 'Mar del Plata', 1),
(3, 'Córdoba Capital', 6),
(4, 'Rosario', 21);

-- --------------------------------------------------------

--
-- Table structure for table `lotes_material`
--

DROP TABLE IF EXISTS `lotes_material`;
CREATE TABLE `lotes_material` (
  `id_lote` int NOT NULL,
  `id_material` int NOT NULL,
  `lote` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `cantidad_inicial` int NOT NULL,
  `cantidad_actual` int DEFAULT '0',
  `cantidad_cajas` int DEFAULT '0',
  `cantidad_unidades_totales` int DEFAULT '0',
  `precio_unitario` decimal(10,2) DEFAULT '0.00',
  `id_proveedor` int DEFAULT NULL,
  `id_presentacion_material` int DEFAULT NULL,
  `id_orden_compra` int DEFAULT NULL,
  `fecha_ingreso` date NOT NULL,
  `activo` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `material`
--

DROP TABLE IF EXISTS `material`;
CREATE TABLE `material` (
  `id_material` int NOT NULL,
  `codigo` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nombre` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nombre_comercial` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `descripcion` text COLLATE utf8mb4_unicode_ci,
  `principio_activo` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concentracion` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `stock_actual` int DEFAULT '0',
  `stock_minimo` int DEFAULT '0',
  `stock_maximo` int DEFAULT '0',
  `punto_pedido` int DEFAULT '0',
  `clasificacion_abc` enum('A','B','C') COLLATE utf8mb4_unicode_ci DEFAULT 'C',
  `lote` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `estado_stock` enum('activo','obsoleto','vencido','proximo_vencer','discontinuado') COLLATE utf8mb4_unicode_ci DEFAULT 'activo',
  `requiere_receta` tinyint(1) DEFAULT '0',
  `psicofarmacos` tinyint(1) DEFAULT '0',
  `controlado` tinyint(1) DEFAULT '0',
  `requiere_vencimiento` tinyint(1) DEFAULT '1',
  `precio_unitario` decimal(10,2) DEFAULT '0.00',
  `fecha_registro` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `activo` tinyint(1) DEFAULT '1',
  `id_forma_farmaceutica` int DEFAULT NULL,
  `id_presentacion` int DEFAULT NULL,
  `tipo` enum('medicamento','insumo') COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `material`
--
DROP TRIGGER IF EXISTS `verificar_vencimiento`;
DELIMITER $$
CREATE TRIGGER `verificar_vencimiento` BEFORE UPDATE ON `material` FOR EACH ROW BEGIN
    IF NEW.fecha_vencimiento IS NOT NULL THEN
        IF DATEDIFF(NEW.fecha_vencimiento, CURDATE()) <= 30 
           AND DATEDIFF(NEW.fecha_vencimiento, CURDATE()) >= 0 THEN
            SET NEW.estado_stock = 'proximo_vencer';
        ELSEIF NEW.fecha_vencimiento < CURDATE() THEN
            SET NEW.estado_stock = 'vencido';
        ELSEIF NEW.estado_stock IN ('vencido', 'proximo_vencer') THEN
            SET NEW.estado_stock = 'activo';
        END IF;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `movimiento_stock`
--

DROP TABLE IF EXISTS `movimiento_stock`;
CREATE TABLE `movimiento_stock` (
  `id_movimiento` int NOT NULL,
  `id_material` int NOT NULL,
  `tipo_movimiento` enum('ingreso','egreso','ajuste_positivo','ajuste_negativo','devolucion','vencimiento') COLLATE utf8mb4_unicode_ci NOT NULL,
  `cantidad` int NOT NULL,
  `stock_anterior` int NOT NULL,
  `stock_posterior` int NOT NULL,
  `fecha` date NOT NULL,
  `hora` time NOT NULL,
  `lote` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `id_lote` int DEFAULT NULL,
  `motivo` text COLLATE utf8mb4_unicode_ci,
  `id_personal` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `id_solicitud` int DEFAULT NULL,
  `id_orden_compra` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `movimiento_stock`
--
DROP TRIGGER IF EXISTS `actualizar_stock_after_insert`;
DELIMITER $$
CREATE TRIGGER `actualizar_stock_after_insert` AFTER INSERT ON `movimiento_stock` FOR EACH ROW BEGIN
    IF NEW.tipo_movimiento = 'ingreso' OR NEW.tipo_movimiento = 'ajuste_positivo' THEN
        UPDATE material 
        SET stock_actual = NEW.stock_posterior
        WHERE id_material = NEW.id_material;
    ELSEIF NEW.tipo_movimiento = 'egreso' OR NEW.tipo_movimiento = 'ajuste_negativo' OR NEW.tipo_movimiento = 'baja' THEN
        UPDATE material 
        SET stock_actual = NEW.stock_posterior
        WHERE id_material = NEW.id_material;
    END IF;
END
$$
DELIMITER ;
DROP TRIGGER IF EXISTS `actualizar_stock_movimiento`;
DELIMITER $$
CREATE TRIGGER `actualizar_stock_movimiento` AFTER INSERT ON `movimiento_stock` FOR EACH ROW BEGIN
    UPDATE material 
    SET stock_actual = NEW.stock_posterior
    WHERE id_material = NEW.id_material;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `orden_compra`
--

DROP TABLE IF EXISTS `orden_compra`;
CREATE TABLE `orden_compra` (
  `id_orden_compra` int NOT NULL,
  `numero_orden` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fecha_emision` date NOT NULL,
  `fecha_entrega_esperada` date DEFAULT NULL,
  `fecha_entrega_real` date DEFAULT NULL,
  `total_estimado` decimal(10,2) DEFAULT '0.00',
  `total_real` decimal(10,2) DEFAULT '0.00',
  `observaciones` text COLLATE utf8mb4_unicode_ci,
  `id_proveedor` int NOT NULL,
  `id_estado` int NOT NULL,
  `solicitada_por` int NOT NULL,
  `aprobada_por` int DEFAULT NULL,
  `recibida_por` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `permisos`
--

DROP TABLE IF EXISTS `permisos`;
CREATE TABLE `permisos` (
  `id_permiso` int NOT NULL,
  `nombre` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `descripcion` text COLLATE utf8mb4_unicode_ci,
  `modulo` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `permisos`
--

INSERT INTO `permisos` (`id_permiso`, `nombre`, `descripcion`, `modulo`, `created_at`) VALUES
(1, 'usuarios.gestionar', 'Crear/editar/eliminar usuarios del sistema', 'usuarios', '2026-02-25 16:12:53'),
(2, 'stock.ver', 'Ver listado de stock y materiales', 'stock', '2026-02-25 16:12:53'),
(3, 'stock.alta', 'Dar de alta nuevos materiales', 'stock', '2026-02-25 16:12:53'),
(4, 'stock.editar', 'Editar ficha técnica de materiales', 'stock', '2026-02-25 16:12:53'),
(5, 'stock.eliminar', 'Eliminar materiales del sistema', 'stock', '2026-02-25 16:12:53'),
(6, 'stock.ingreso', 'Registrar ingresos masivos de stock', 'stock', '2026-02-25 16:12:53'),
(7, 'stock.egreso', 'Registrar egresos masivos a áreas', 'stock', '2026-02-25 16:12:53'),
(8, 'stock.ajuste', 'Realizar ajustes de inventario', 'stock', '2026-02-25 16:12:53'),
(9, 'solicitudes.ver', 'Ver solicitudes de materiales', 'solicitudes', '2026-02-25 16:12:53'),
(10, 'solicitudes.validar', 'Validar y aprobar solicitudes', 'solicitudes', '2026-02-25 16:12:53'),
(11, 'solicitudes.entregar', 'Registrar entregas a áreas', 'solicitudes', '2026-02-25 16:12:53'),
(12, 'reposiciones.ver', 'Ver reposiciones programadas', 'reposiciones', '2026-02-25 16:12:53'),
(13, 'reposiciones.gestionar', 'Crear/editar reposiciones programadas', 'reposiciones', '2026-02-25 16:12:53'),
(14, 'reportes.basicos', 'Ver reportes básicos', 'reportes', '2026-02-25 16:12:53'),
(15, 'reportes.avanzados', 'Ver reportes avanzados', 'reportes', '2026-02-25 16:12:53'),
(16, 'reportes.exportar', 'Exportar reportes a PDF/Excel', 'reportes', '2026-02-25 16:12:53'),
(17, 'profesionales.gestionar', 'ABM de profesionales solicitantes', 'profesionales', '2026-02-25 16:12:53'),
(35, 'stock.ajuste_individual', 'Ajuste individual de materiales (correcciones)', 'stock', '2026-02-27 00:33:31'),
(37, 'config.ver', 'Ver y gestionar configuración del sistema', 'configuracion', '2026-02-28 05:14:25'),
(38, 'profesionales.ver', 'Ver listado y ficha de profesionales solicitantes', 'profesionales', '2026-12-15 03:11:26');

-- --------------------------------------------------------

--
-- Table structure for table `personal`
--

DROP TABLE IF EXISTS `personal`;
CREATE TABLE `personal` (
  `dni_personal` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nombre` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `apellido` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `telefono` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `id_turno` int NOT NULL,
  `activo` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `presentaciones`
--

DROP TABLE IF EXISTS `presentaciones`;
CREATE TABLE `presentaciones` (
  `id_presentacion` int NOT NULL,
  `descripcion` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tipo` enum('medicamento','insumo','ambos') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ambos',
  `activo` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `presentaciones`
--

INSERT INTO `presentaciones` (`id_presentacion`, `descripcion`, `tipo`, `activo`, `created_at`) VALUES
(1, 'Caja x 10 comprimidos', 'medicamento', 1, '2026-02-28 00:23:33'),
(2, 'Caja x 20 comprimidos', 'medicamento', 1, '2026-02-28 00:23:33'),
(3, 'Caja x 30 comprimidos', 'medicamento', 1, '2026-02-28 00:23:33'),
(4, 'Caja x 50 comprimidos', 'medicamento', 1, '2026-02-28 00:23:33'),
(5, 'Blister x 10 comprimidos', 'medicamento', 1, '2026-02-28 00:23:33'),
(6, 'Frasco x 100ml', 'medicamento', 1, '2026-02-28 00:23:33'),
(7, 'Frasco x 120ml', 'medicamento', 1, '2026-02-28 00:23:33'),
(8, 'Caja x 10 amp x 2 ml', 'medicamento', 1, '2026-02-28 00:23:33'),
(9, 'Caja x 10 amp x 1 ml', 'medicamento', 1, '2026-02-28 00:23:33'),
(10, 'Tubo x 30g', 'medicamento', 1, '2026-02-28 00:23:33'),
(11, 'Caja x 50 guantes', 'insumo', 1, '2026-02-28 00:23:33'),
(12, 'Caja x 100 guantes', 'insumo', 1, '2026-02-28 00:23:33'),
(13, 'Paquete x 100 gasas', 'insumo', 1, '2026-02-28 00:23:33'),
(14, 'Caja x 100 jeringas', 'insumo', 1, '2026-02-28 00:23:33'),
(15, 'Rollo x 5 metros', 'insumo', 1, '2026-02-28 00:23:33'),
(16, 'Caja x 10 unidades', 'insumo', 1, '2026-02-28 00:23:33'),
(17, 'Unidad', 'ambos', 1, '2026-02-28 00:23:33'),
(18, 'Caja x 1 unidad', 'ambos', 1, '2026-02-28 00:23:33'),
(19, 'Caja x 100 comprimidos', 'medicamento', 1, '2026-02-28 03:04:35'),
(20, 'Caja x 8 unidades', 'insumo', 1, '2026-03-02 00:51:02');

-- --------------------------------------------------------

--
-- Table structure for table `presentacion_material`
--

DROP TABLE IF EXISTS `presentacion_material`;
CREATE TABLE `presentacion_material` (
  `id_presentacion_material` int NOT NULL,
  `id_material` int NOT NULL,
  `id_presentacion` int NOT NULL,
  `activo` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `profesion`
--

DROP TABLE IF EXISTS `profesion`;
CREATE TABLE `profesion` (
  `id_profesion` int NOT NULL,
  `descripcion` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `profesion`
--

INSERT INTO `profesion` (`id_profesion`, `descripcion`) VALUES
(1, 'Médico/a'),
(2, 'Médico/a Especialista'),
(3, 'Enfermero/a'),
(4, 'Licenciado/a en Enfermería'),
(5, 'Farmacéutico/a'),
(6, 'Bioquímico/a'),
(7, 'Técnico/a'),
(8, 'Administrativo/a');

-- --------------------------------------------------------

--
-- Table structure for table `profesional_area`
--

DROP TABLE IF EXISTS `profesional_area`;
CREATE TABLE `profesional_area` (
  `dni_profesional_solicitante` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_area` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `profesional_solicitante`
--

DROP TABLE IF EXISTS `profesional_solicitante`;
CREATE TABLE `profesional_solicitante` (
  `dni_profesional_solicitante` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nombre` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `apellido` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `matricula` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `id_profesion` int NOT NULL,
  `activo` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `proveedor`
--

DROP TABLE IF EXISTS `proveedor`;
CREATE TABLE `proveedor` (
  `id_proveedor` int NOT NULL,
  `razon_social` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cuit` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `direccion` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contacto` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `telefono` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `activo` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `proveedor`
--

INSERT INTO `proveedor` (`id_proveedor`, `razon_social`, `cuit`, `direccion`, `email`, `contacto`, `telefono`, `activo`) VALUES
(1, 'Droguería Farmacéutica S.A.', '30-12345678-9', 'Tte. Gregorio Pomar 4099 PB CABA', 'info@afsadrogueria.com', '', '11 4924-1202', 1),
(2, 'Hospimed', '30-71469615-3', 'Av Juan Alberdi 7331 CABA', 'info@hospimed.com.ar', '', '11-2235-8302', 1),
(3, 'Farmatodo', '30-71622733-9', 'Calle Paraguay 733 piso 7 CABA', 'atencion@farmatodo.com', '', '', 1),
(4, 'C&C Medicals', '30-70717470-2', 'San Blas 1859, (1416) CABA', 'consultasweb@ccmedicals.com.ar', '', '11-5263-0065', 1),
(5, 'Biotenk', '30-61130663-2', 'Zuviría 5747, CABA', 'atencion.clientes@biotenk.com.ar', '', '11-2844 6371', 1),
(6, 'Farmacia del Sud SA', '30-69756087-0', 'Av Italia 1302, Rio Cuarto, Córdoba', 'consultas@farmaciasdelsud.com.ar', '', '358-4182934', 1);

-- --------------------------------------------------------

--
-- Table structure for table `provincia`
--

DROP TABLE IF EXISTS `provincia`;
CREATE TABLE `provincia` (
  `id_provincia` int NOT NULL,
  `nombre` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `provincia`
--

INSERT INTO `provincia` (`id_provincia`, `nombre`) VALUES
(1, 'Buenos Aires'),
(2, 'CABA'),
(3, 'Catamarca'),
(4, 'Chaco'),
(5, 'Chubut'),
(6, 'Córdoba'),
(7, 'Corrientes'),
(8, 'Entre Ríos'),
(9, 'Formosa'),
(10, 'Jujuy'),
(11, 'La Pampa'),
(12, 'La Rioja'),
(13, 'Mendoza'),
(14, 'Misiones'),
(15, 'Neuquén'),
(16, 'Río Negro'),
(17, 'Salta'),
(18, 'San Juan'),
(19, 'San Luis'),
(20, 'Santa Cruz'),
(21, 'Santa Fe'),
(22, 'Santiago del Estero'),
(23, 'Tierra del Fuego'),
(24, 'Tucumán');

-- --------------------------------------------------------

--
-- Table structure for table `rol_permisos`
--

DROP TABLE IF EXISTS `rol_permisos`;
CREATE TABLE `rol_permisos` (
  `id_rol_permiso` int NOT NULL,
  `rol` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_permiso` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rol_permisos`
--

INSERT INTO `rol_permisos` (`id_rol_permiso`, `rol`, `id_permiso`, `created_at`) VALUES
(1, 'admin', 17, '2026-02-25 16:12:53'),
(2, 'admin', 15, '2026-02-25 16:12:53'),
(3, 'admin', 14, '2026-02-25 16:12:53'),
(4, 'admin', 16, '2026-02-25 16:12:53'),
(5, 'admin', 13, '2026-02-25 16:12:53'),
(6, 'admin', 12, '2026-02-25 16:12:53'),
(7, 'admin', 11, '2026-02-25 16:12:53'),
(8, 'admin', 10, '2026-02-25 16:12:53'),
(9, 'admin', 9, '2026-02-25 16:12:53'),
(10, 'admin', 8, '2026-02-25 16:12:53'),
(11, 'admin', 3, '2026-02-25 16:12:53'),
(12, 'admin', 4, '2026-02-25 16:12:53'),
(13, 'admin', 7, '2026-02-25 16:12:53'),
(14, 'admin', 5, '2026-02-25 16:12:53'),
(15, 'admin', 6, '2026-02-25 16:12:53'),
(16, 'admin', 2, '2026-02-25 16:12:53'),
(17, 'admin', 1, '2026-02-25 16:12:53'),
(32, 'farmaceutico_jefe', 17, '2026-02-25 16:12:53'),
(33, 'farmaceutico_jefe', 15, '2026-02-25 16:12:53'),
(34, 'farmaceutico_jefe', 14, '2026-02-25 16:12:53'),
(35, 'farmaceutico_jefe', 16, '2026-02-25 16:12:53'),
(36, 'farmaceutico_jefe', 13, '2026-02-25 16:12:53'),
(37, 'farmaceutico_jefe', 12, '2026-02-25 16:12:53'),
(38, 'farmaceutico_jefe', 11, '2026-02-25 16:12:53'),
(39, 'farmaceutico_jefe', 10, '2026-02-25 16:12:53'),
(40, 'farmaceutico_jefe', 9, '2026-02-25 16:12:53'),
(41, 'farmaceutico_jefe', 8, '2026-02-25 16:12:53'),
(42, 'farmaceutico_jefe', 3, '2026-02-25 16:12:53'),
(43, 'farmaceutico_jefe', 4, '2026-02-25 16:12:53'),
(44, 'farmaceutico_jefe', 7, '2026-02-25 16:12:53'),
(45, 'farmaceutico_jefe', 5, '2026-02-25 16:12:53'),
(46, 'farmaceutico_jefe', 6, '2026-02-25 16:12:53'),
(47, 'farmaceutico_jefe', 2, '2026-02-25 16:12:53'),
(48, 'farmaceutico_jefe', 1, '2026-02-25 16:12:53'),
(64, 'farmaceutico', 15, '2026-02-25 16:12:53'),
(65, 'farmaceutico', 14, '2026-02-25 16:12:53'),
(66, 'farmaceutico', 16, '2026-02-25 16:12:53'),
(67, 'farmaceutico', 13, '2026-02-25 16:12:53'),
(68, 'farmaceutico', 12, '2026-02-25 16:12:53'),
(69, 'farmaceutico', 11, '2026-02-25 16:12:53'),
(70, 'farmaceutico', 10, '2026-02-25 16:12:53'),
(71, 'farmaceutico', 9, '2026-02-25 16:12:53'),
(72, 'farmaceutico', 8, '2026-02-25 16:12:53'),
(73, 'farmaceutico', 3, '2026-02-25 16:12:53'),
(74, 'farmaceutico', 4, '2026-02-25 16:12:53'),
(75, 'farmaceutico', 7, '2026-02-25 16:12:53'),
(76, 'farmaceutico', 5, '2026-02-25 16:12:53'),
(77, 'farmaceutico', 6, '2026-02-25 16:12:53'),
(78, 'farmaceutico', 2, '2026-02-25 16:12:53'),
(94, 'auxiliar_farmacia', 2, '2026-02-25 16:14:16'),
(95, 'auxiliar_farmacia', 7, '2026-02-25 16:14:16'),
(96, 'auxiliar_farmacia', 9, '2026-02-25 16:14:16'),
(97, 'auxiliar_farmacia', 11, '2026-02-25 16:14:16'),
(98, 'auxiliar_farmacia', 12, '2026-02-25 16:14:16'),
(99, 'auxiliar_farmacia', 14, '2026-02-25 16:14:16'),
(100, 'auxiliar_farmacia', 16, '2026-02-25 16:14:16'),
(101, 'responsable_stock', 2, '2026-02-25 16:14:16'),
(102, 'responsable_stock', 6, '2026-02-25 16:14:16'),
(103, 'responsable_stock', 7, '2026-02-25 16:14:16'),
(104, 'responsable_stock', 8, '2026-02-25 16:14:16'),
(105, 'responsable_stock', 9, '2026-02-25 16:14:16'),
(106, 'responsable_stock', 11, '2026-02-25 16:14:16'),
(107, 'responsable_stock', 12, '2026-02-25 16:14:16'),
(108, 'responsable_stock', 14, '2026-02-25 16:14:16'),
(109, 'responsable_stock', 15, '2026-02-25 16:14:16'),
(110, 'responsable_stock', 16, '2026-02-25 16:14:16'),
(114, 'admin', 35, '2026-02-27 00:33:31'),
(115, 'farmaceutico_jefe', 35, '2026-02-27 00:33:31'),
(116, 'farmaceutico', 35, '2026-02-27 00:33:31'),
(117, 'auxiliar_farmacia', 6, '2026-02-27 00:33:31'),
(123, 'admin', 37, '2026-02-28 05:14:25'),
(124, 'farmaceutico_jefe', 37, '2026-02-28 05:14:25'),
(125, 'farmaceutico', 37, '2026-02-28 05:14:25'),
(126, 'admin', 38, '2026-12-15 03:11:26'),
(127, 'farmaceutico_jefe', 38, '2026-12-15 03:11:26'),
(128, 'farmaceutico', 38, '2026-12-15 03:11:26'),
(129, 'auxiliar_farmacia', 38, '2026-12-15 03:11:26'),
(130, 'responsable_stock', 38, '2026-12-15 03:11:26');

-- --------------------------------------------------------

--
-- Table structure for table `solicitud`
--

DROP TABLE IF EXISTS `solicitud`;
CREATE TABLE `solicitud` (
  `id_solicitud` int NOT NULL,
  `codigo_solicitud` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fecha_solicitud` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `dni_profesional` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_profesional` int DEFAULT NULL,
  `nombre_profesional` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `servicio` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `id_estado` int NOT NULL DEFAULT '1',
  `observaciones_profesional` text COLLATE utf8mb4_unicode_ci,
  `observaciones_farmacia` text COLLATE utf8mb4_unicode_ci,
  `usuario_aprobador` int DEFAULT NULL,
  `fecha_aprobacion` datetime DEFAULT NULL,
  `id_egreso` int DEFAULT NULL,
  `fecha_entrega` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_area`
--

DROP TABLE IF EXISTS `stock_area`;
CREATE TABLE `stock_area` (
  `id_stock_area` int NOT NULL,
  `id_material` int NOT NULL,
  `id_area` int NOT NULL,
  `cantidad` int NOT NULL DEFAULT '0',
  `fecha_ultimo_movimiento` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tipo_material`
--

DROP TABLE IF EXISTS `tipo_material`;
CREATE TABLE `tipo_material` (
  `id_tipo_material` int NOT NULL,
  `descripcion` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `categoria` enum('medicamento','insumo_medico','descartable','otro') COLLATE utf8mb4_unicode_ci DEFAULT 'medicamento'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tipo_material`
--

INSERT INTO `tipo_material` (`id_tipo_material`, `descripcion`, `categoria`) VALUES
(1, 'Medicamento', 'medicamento'),
(2, 'Insumo', 'insumo_medico'),
(3, 'Medicamento Genérico', 'medicamento'),
(4, 'Medicamento Original', 'medicamento'),
(5, 'Insumo Descartable', 'insumo_medico'),
(6, 'Material Quirúrgico', 'insumo_medico'),
(7, 'Reactivo de Laboratorio', 'otro');

-- --------------------------------------------------------

--
-- Table structure for table `turno`
--

DROP TABLE IF EXISTS `turno`;
CREATE TABLE `turno` (
  `id_turno` int NOT NULL,
  `descripcion` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_franja_horaria` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `turno`
--

INSERT INTO `turno` (`id_turno`, `descripcion`, `id_franja_horaria`) VALUES
(1, 'Turno Mañana', 1),
(2, 'Turno Tarde', 2),
(3, 'Turno Noche', 3);

-- --------------------------------------------------------

--
-- Table structure for table `usuarios`
--

DROP TABLE IF EXISTS `usuarios`;
CREATE TABLE `usuarios` (
  `id_usuario` int NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nombre` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rol` enum('admin','farmaceutico_jefe','farmaceutico','auxiliar_farmacia','responsable_stock','responsable_compras') COLLATE utf8mb4_unicode_ci NOT NULL,
  `activo` tinyint(1) DEFAULT '1',
  `fecha_creacion` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ultimo_acceso` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `usuarios`
--

INSERT INTO `usuarios` (`id_usuario`, `username`, `password`, `nombre`, `email`, `rol`, `activo`, `fecha_creacion`, `ultimo_acceso`) VALUES
(1, 'admin', '$2y$10$Uhwj/MWFJ6C7CuEvbCxSj.OYKTo4D93Ey61pWLgeqhAlA6fy9LcnO', 'Administrador del Sistema', 'admin@gesifar.com', 'admin', 1, '2026-02-24 22:03:50', '2026-03-06 14:43:54'),
(2, 'farmaceutico', '$2y$10$Uhwj/MWFJ6C7CuEvbCxSj.OYKTo4D93Ey61pWLgeqhAlA6fy9LcnO', 'Farmacéutico Jefe', 'farmacia@gesifar.com', 'farmaceutico_jefe', 1, '2026-02-24 22:03:50', NULL),
(3, 'javier', '$2y$10$Uhwj/MWFJ6C7CuEvbCxSj.OYKTo4D93Ey61pWLgeqhAlA6fy9LcnO', 'Javier Medina', 'javn.medina@yahoo.com.ar', 'admin', 1, '2026-02-24 22:03:50', '2026-12-10 02:29:31'),
(4, 'laura', '$2y$10$Uhwj/MWFJ6C7CuEvbCxSj.OYKTo4D93Ey61pWLgeqhAlA6fy9LcnO', 'Laura Schell', 'lauraschell@gmail.com', 'admin', 1, '2026-02-24 22:03:50', '2026-03-01 06:16:07'),
(5, 'jdoe', '$2y$10$6uC9w0gBzrA7aSCdoFW9Yu/KByPC3WmSJ8gnIZUEf3xCd90p2mZNK', 'Jhon Doe', 'jdoe@gesifar.com', 'responsable_stock', 1, '2026-02-28 05:29:55', '2026-03-02 17:41:06');

-- --------------------------------------------------------

--
-- Stand-in structure for view `vista_materiales_abc`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vista_materiales_abc`;
CREATE TABLE `vista_materiales_abc` (
`clasificacion_abc` enum('A','B','C')
,`cantidad_items` bigint
,`valor_total_stock` decimal(42,2)
,`porcentaje_valor` decimal(48,2)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vista_movimientos_stock`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vista_movimientos_stock`;
CREATE TABLE `vista_movimientos_stock` (
`id_movimiento` int
,`fecha` date
,`hora` time
,`codigo` varchar(50)
,`material` varchar(100)
,`tipo_movimiento` enum('ingreso','egreso','ajuste_positivo','ajuste_negativo','devolucion','vencimiento')
,`cantidad` int
,`stock_anterior` int
,`stock_posterior` int
,`lote` varchar(50)
,`motivo` text
,`responsable` varchar(102)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vista_stock_alertas`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vista_stock_alertas`;
CREATE TABLE `vista_stock_alertas` (
`id_material` int
,`codigo` varchar(50)
,`nombre` varchar(100)
,`nombre_comercial` varchar(100)
,`tipo` enum('medicamento','insumo')
,`stock_actual` int
,`stock_minimo` int
,`stock_maximo` int
,`punto_pedido` int
,`clasificacion_abc` enum('A','B','C')
,`fecha_vencimiento` date
,`dias_vencimiento` int
,`tipo_alerta` varchar(14)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vista_stock_consolidado`
-- (See below for the actual view)
--
DROP VIEW IF EXISTS `vista_stock_consolidado`;
CREATE TABLE `vista_stock_consolidado` (
`id_material` int
,`codigo` varchar(50)
,`nombre` varchar(100)
,`nombre_comercial` varchar(100)
,`tipo` enum('medicamento','insumo')
,`stock_actual` int
,`total_presentaciones` bigint
,`total_lotes_activos` bigint
,`proxima_vencimiento` date
,`dias_vencimiento` int
);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `area`
--
ALTER TABLE `area`
  ADD PRIMARY KEY (`id_area`);

--
-- Indexes for table `barrio`
--
ALTER TABLE `barrio`
  ADD PRIMARY KEY (`id_barrio`),
  ADD KEY `id_localidad` (`id_localidad`);

--
-- Indexes for table `detalle_egreso_stock`
--
ALTER TABLE `detalle_egreso_stock`
  ADD PRIMARY KEY (`id_detalle_egreso`),
  ADD KEY `idx_egreso` (`id_egreso`),
  ADD KEY `idx_material` (`id_material`),
  ADD KEY `id_presentacion_material` (`id_presentacion_material`);

--
-- Indexes for table `detalle_ingreso_stock`
--
ALTER TABLE `detalle_ingreso_stock`
  ADD PRIMARY KEY (`id_detalle_ingreso`),
  ADD KEY `idx_ingreso` (`id_ingreso`),
  ADD KEY `idx_material` (`id_material`),
  ADD KEY `id_presentacion_material` (`id_presentacion_material`);

--
-- Indexes for table `detalle_orden_compra`
--
ALTER TABLE `detalle_orden_compra`
  ADD PRIMARY KEY (`id_detalle`),
  ADD KEY `id_orden_compra` (`id_orden_compra`),
  ADD KEY `id_material` (`id_material`);

--
-- Indexes for table `detalle_solicitud`
--
ALTER TABLE `detalle_solicitud`
  ADD PRIMARY KEY (`id_detalle`),
  ADD KEY `id_solicitud` (`id_solicitud`),
  ADD KEY `id_material` (`id_material`);

--
-- Indexes for table `domicilio`
--
ALTER TABLE `domicilio`
  ADD PRIMARY KEY (`id_domicilio`),
  ADD KEY `id_barrio` (`id_barrio`);

--
-- Indexes for table `egreso_stock`
--
ALTER TABLE `egreso_stock`
  ADD PRIMARY KEY (`id_egreso`),
  ADD UNIQUE KEY `codigo_egreso` (`codigo_egreso`),
  ADD KEY `idx_fecha` (`fecha_egreso`),
  ADD KEY `idx_codigo` (`codigo_egreso`),
  ADD KEY `idx_area` (`id_area_destino`);

--
-- Indexes for table `estado`
--
ALTER TABLE `estado`
  ADD PRIMARY KEY (`id_estado`);

--
-- Indexes for table `estado_solicitud`
--
ALTER TABLE `estado_solicitud`
  ADD PRIMARY KEY (`id_estado`);

--
-- Indexes for table `forma_farmaceutica`
--
ALTER TABLE `forma_farmaceutica`
  ADD PRIMARY KEY (`id_forma_farmaceutica`);

--
-- Indexes for table `franja_horaria`
--
ALTER TABLE `franja_horaria`
  ADD PRIMARY KEY (`id_franja_horaria`);

--
-- Indexes for table `ingreso_stock`
--
ALTER TABLE `ingreso_stock`
  ADD PRIMARY KEY (`id_ingreso`),
  ADD UNIQUE KEY `codigo_ingreso` (`codigo_ingreso`),
  ADD KEY `id_proveedor` (`id_proveedor`),
  ADD KEY `idx_fecha` (`fecha_ingreso`),
  ADD KEY `idx_codigo` (`codigo_ingreso`);

--
-- Indexes for table `localidad`
--
ALTER TABLE `localidad`
  ADD PRIMARY KEY (`id_localidad`),
  ADD KEY `id_provincia` (`id_provincia`);

--
-- Indexes for table `lotes_material`
--
ALTER TABLE `lotes_material`
  ADD PRIMARY KEY (`id_lote`),
  ADD KEY `id_proveedor` (`id_proveedor`),
  ADD KEY `idx_material_lote` (`id_material`,`lote`),
  ADD KEY `idx_vencimiento` (`fecha_vencimiento`),
  ADD KEY `id_presentacion_material` (`id_presentacion_material`);

--
-- Indexes for table `material`
--
ALTER TABLE `material`
  ADD PRIMARY KEY (`id_material`),
  ADD UNIQUE KEY `codigo` (`codigo`),
  ADD KEY `id_forma_farmaceutica` (`id_forma_farmaceutica`),
  ADD KEY `fk_material_presentacion` (`id_presentacion`);

--
-- Indexes for table `movimiento_stock`
--
ALTER TABLE `movimiento_stock`
  ADD PRIMARY KEY (`id_movimiento`),
  ADD KEY `id_material` (`id_material`),
  ADD KEY `id_personal` (`id_personal`),
  ADD KEY `idx_id_lote` (`id_lote`);

--
-- Indexes for table `orden_compra`
--
ALTER TABLE `orden_compra`
  ADD PRIMARY KEY (`id_orden_compra`),
  ADD UNIQUE KEY `numero_orden` (`numero_orden`),
  ADD KEY `id_proveedor` (`id_proveedor`),
  ADD KEY `id_estado` (`id_estado`),
  ADD KEY `solicitada_por` (`solicitada_por`),
  ADD KEY `aprobada_por` (`aprobada_por`),
  ADD KEY `recibida_por` (`recibida_por`);

--
-- Indexes for table `permisos`
--
ALTER TABLE `permisos`
  ADD PRIMARY KEY (`id_permiso`),
  ADD UNIQUE KEY `nombre` (`nombre`);

--
-- Indexes for table `personal`
--
ALTER TABLE `personal`
  ADD PRIMARY KEY (`dni_personal`),
  ADD KEY `id_turno` (`id_turno`);

--
-- Indexes for table `presentaciones`
--
ALTER TABLE `presentaciones`
  ADD PRIMARY KEY (`id_presentacion`),
  ADD KEY `idx_tipo` (`tipo`),
  ADD KEY `idx_activo` (`activo`);

--
-- Indexes for table `presentacion_material`
--
ALTER TABLE `presentacion_material`
  ADD PRIMARY KEY (`id_presentacion_material`),
  ADD UNIQUE KEY `unique_material_presentacion` (`id_material`,`id_presentacion`),
  ADD KEY `id_presentacion` (`id_presentacion`);

--
-- Indexes for table `profesion`
--
ALTER TABLE `profesion`
  ADD PRIMARY KEY (`id_profesion`);

--
-- Indexes for table `profesional_area`
--
ALTER TABLE `profesional_area`
  ADD PRIMARY KEY (`dni_profesional_solicitante`,`id_area`),
  ADD KEY `id_area` (`id_area`);

--
-- Indexes for table `profesional_solicitante`
--
ALTER TABLE `profesional_solicitante`
  ADD PRIMARY KEY (`dni_profesional_solicitante`),
  ADD KEY `id_profesion` (`id_profesion`);

--
-- Indexes for table `proveedor`
--
ALTER TABLE `proveedor`
  ADD PRIMARY KEY (`id_proveedor`),
  ADD UNIQUE KEY `cuit` (`cuit`);

--
-- Indexes for table `provincia`
--
ALTER TABLE `provincia`
  ADD PRIMARY KEY (`id_provincia`);

--
-- Indexes for table `rol_permisos`
--
ALTER TABLE `rol_permisos`
  ADD PRIMARY KEY (`id_rol_permiso`),
  ADD UNIQUE KEY `unique_rol_permiso` (`rol`,`id_permiso`),
  ADD KEY `id_permiso` (`id_permiso`);

--
-- Indexes for table `solicitud`
--
ALTER TABLE `solicitud`
  ADD PRIMARY KEY (`id_solicitud`),
  ADD UNIQUE KEY `codigo_solicitud` (`codigo_solicitud`),
  ADD KEY `id_estado` (`id_estado`);

--
-- Indexes for table `stock_area`
--
ALTER TABLE `stock_area`
  ADD PRIMARY KEY (`id_stock_area`),
  ADD UNIQUE KEY `unique_material_area` (`id_material`,`id_area`),
  ADD KEY `id_area` (`id_area`);

--
-- Indexes for table `tipo_material`
--
ALTER TABLE `tipo_material`
  ADD PRIMARY KEY (`id_tipo_material`);

--
-- Indexes for table `turno`
--
ALTER TABLE `turno`
  ADD PRIMARY KEY (`id_turno`),
  ADD KEY `id_franja_horaria` (`id_franja_horaria`);

--
-- Indexes for table `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id_usuario`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `area`
--
ALTER TABLE `area`
  MODIFY `id_area` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `barrio`
--
ALTER TABLE `barrio`
  MODIFY `id_barrio` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `detalle_egreso_stock`
--
ALTER TABLE `detalle_egreso_stock`
  MODIFY `id_detalle_egreso` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `detalle_ingreso_stock`
--
ALTER TABLE `detalle_ingreso_stock`
  MODIFY `id_detalle_ingreso` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `detalle_orden_compra`
--
ALTER TABLE `detalle_orden_compra`
  MODIFY `id_detalle` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `detalle_solicitud`
--
ALTER TABLE `detalle_solicitud`
  MODIFY `id_detalle` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `domicilio`
--
ALTER TABLE `domicilio`
  MODIFY `id_domicilio` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `egreso_stock`
--
ALTER TABLE `egreso_stock`
  MODIFY `id_egreso` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `estado`
--
ALTER TABLE `estado`
  MODIFY `id_estado` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `estado_solicitud`
--
ALTER TABLE `estado_solicitud`
  MODIFY `id_estado` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `forma_farmaceutica`
--
ALTER TABLE `forma_farmaceutica`
  MODIFY `id_forma_farmaceutica` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `franja_horaria`
--
ALTER TABLE `franja_horaria`
  MODIFY `id_franja_horaria` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `ingreso_stock`
--
ALTER TABLE `ingreso_stock`
  MODIFY `id_ingreso` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `localidad`
--
ALTER TABLE `localidad`
  MODIFY `id_localidad` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `lotes_material`
--
ALTER TABLE `lotes_material`
  MODIFY `id_lote` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `material`
--
ALTER TABLE `material`
  MODIFY `id_material` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `movimiento_stock`
--
ALTER TABLE `movimiento_stock`
  MODIFY `id_movimiento` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `orden_compra`
--
ALTER TABLE `orden_compra`
  MODIFY `id_orden_compra` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `permisos`
--
ALTER TABLE `permisos`
  MODIFY `id_permiso` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=39;

--
-- AUTO_INCREMENT for table `presentaciones`
--
ALTER TABLE `presentaciones`
  MODIFY `id_presentacion` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `presentacion_material`
--
ALTER TABLE `presentacion_material`
  MODIFY `id_presentacion_material` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `profesion`
--
ALTER TABLE `profesion`
  MODIFY `id_profesion` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `proveedor`
--
ALTER TABLE `proveedor`
  MODIFY `id_proveedor` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `provincia`
--
ALTER TABLE `provincia`
  MODIFY `id_provincia` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `rol_permisos`
--
ALTER TABLE `rol_permisos`
  MODIFY `id_rol_permiso` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=133;

--
-- AUTO_INCREMENT for table `solicitud`
--
ALTER TABLE `solicitud`
  MODIFY `id_solicitud` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_area`
--
ALTER TABLE `stock_area`
  MODIFY `id_stock_area` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tipo_material`
--
ALTER TABLE `tipo_material`
  MODIFY `id_tipo_material` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `turno`
--
ALTER TABLE `turno`
  MODIFY `id_turno` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id_usuario` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

-- --------------------------------------------------------

--
-- Structure for view `vista_materiales_abc`
--
DROP TABLE IF EXISTS `vista_materiales_abc`;

DROP VIEW IF EXISTS `vista_materiales_abc`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vista_materiales_abc`  AS SELECT `material`.`clasificacion_abc` AS `clasificacion_abc`, count(0) AS `cantidad_items`, ifnull(sum((`material`.`stock_actual` * `material`.`precio_unitario`)),0) AS `valor_total_stock`, round(((ifnull(sum((`material`.`stock_actual` * `material`.`precio_unitario`)),0) * 100) / nullif((select sum((`material`.`stock_actual` * `material`.`precio_unitario`)) from `material` where (`material`.`activo` = 1)),0)),2) AS `porcentaje_valor` FROM `material` WHERE (`material`.`activo` = 1) GROUP BY `material`.`clasificacion_abc` ;

-- --------------------------------------------------------

--
-- Structure for view `vista_movimientos_stock`
--
DROP TABLE IF EXISTS `vista_movimientos_stock`;

DROP VIEW IF EXISTS `vista_movimientos_stock`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vista_movimientos_stock`  AS SELECT `ms`.`id_movimiento` AS `id_movimiento`, `ms`.`fecha` AS `fecha`, `ms`.`hora` AS `hora`, `m`.`codigo` AS `codigo`, `m`.`nombre` AS `material`, `ms`.`tipo_movimiento` AS `tipo_movimiento`, `ms`.`cantidad` AS `cantidad`, `ms`.`stock_anterior` AS `stock_anterior`, `ms`.`stock_posterior` AS `stock_posterior`, `ms`.`lote` AS `lote`, `ms`.`motivo` AS `motivo`, concat(`p`.`apellido`,', ',`p`.`nombre`) AS `responsable` FROM ((`movimiento_stock` `ms` join `material` `m` on((`ms`.`id_material` = `m`.`id_material`))) left join `personal` `p` on((`ms`.`id_personal` = `p`.`dni_personal`))) ORDER BY `ms`.`fecha` DESC, `ms`.`hora` DESC ;

-- --------------------------------------------------------

--
-- Structure for view `vista_stock_alertas`
--
DROP TABLE IF EXISTS `vista_stock_alertas`;

DROP VIEW IF EXISTS `vista_stock_alertas`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vista_stock_alertas`  AS SELECT `m`.`id_material` AS `id_material`, `m`.`codigo` AS `codigo`, `m`.`nombre` AS `nombre`, `m`.`nombre_comercial` AS `nombre_comercial`, `m`.`tipo` AS `tipo`, `m`.`stock_actual` AS `stock_actual`, `m`.`stock_minimo` AS `stock_minimo`, `m`.`stock_maximo` AS `stock_maximo`, `m`.`punto_pedido` AS `punto_pedido`, `m`.`clasificacion_abc` AS `clasificacion_abc`, `m`.`fecha_vencimiento` AS `fecha_vencimiento`, (to_days(`m`.`fecha_vencimiento`) - to_days(curdate())) AS `dias_vencimiento`, (case when (`m`.`stock_actual` <= 0) then 'SIN_STOCK' when (`m`.`fecha_vencimiento` < curdate()) then 'VENCIDO' when (((to_days(`m`.`fecha_vencimiento`) - to_days(curdate())) <= 30) and ((to_days(`m`.`fecha_vencimiento`) - to_days(curdate())) >= 0)) then 'PROXIMO_VENCER' when (`m`.`stock_actual` <= `m`.`punto_pedido`) then 'PUNTO_PEDIDO' when (`m`.`stock_actual` <= `m`.`stock_minimo`) then 'STOCK_BAJO' when (`m`.`stock_actual` >= `m`.`stock_maximo`) then 'SOBRESTOCK' else 'OK' end) AS `tipo_alerta` FROM `material` AS `m` WHERE (`m`.`activo` = 1) HAVING (`tipo_alerta` <> 'OK') ORDER BY (case `tipo_alerta` when 'SIN_STOCK' then 1 when 'VENCIDO' then 2 when 'PROXIMO_VENCER' then 3 when 'PUNTO_PEDIDO' then 4 when 'STOCK_BAJO' then 5 when 'SOBRESTOCK' then 6 end) ASC ;

-- --------------------------------------------------------

--
-- Structure for view `vista_stock_consolidado`
--
DROP TABLE IF EXISTS `vista_stock_consolidado`;

DROP VIEW IF EXISTS `vista_stock_consolidado`;
CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vista_stock_consolidado`  AS SELECT `m`.`id_material` AS `id_material`, `m`.`codigo` AS `codigo`, `m`.`nombre` AS `nombre`, `m`.`nombre_comercial` AS `nombre_comercial`, `m`.`tipo` AS `tipo`, `m`.`stock_actual` AS `stock_actual`, count(distinct `pm`.`id_presentacion_material`) AS `total_presentaciones`, count(distinct `lm`.`id_lote`) AS `total_lotes_activos`, min(`lm`.`fecha_vencimiento`) AS `proxima_vencimiento`, (to_days(min(`lm`.`fecha_vencimiento`)) - to_days(curdate())) AS `dias_vencimiento` FROM ((`material` `m` left join `presentacion_material` `pm` on(((`m`.`id_material` = `pm`.`id_material`) and (`pm`.`activo` = 1)))) left join `lotes_material` `lm` on(((`m`.`id_material` = `lm`.`id_material`) and (`lm`.`activo` = 1)))) WHERE (`m`.`activo` = 1) GROUP BY `m`.`id_material` ;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `barrio`
--
ALTER TABLE `barrio`
  ADD CONSTRAINT `barrio_ibfk_1` FOREIGN KEY (`id_localidad`) REFERENCES `localidad` (`id_localidad`);

--
-- Constraints for table `detalle_egreso_stock`
--
ALTER TABLE `detalle_egreso_stock`
  ADD CONSTRAINT `detalle_egreso_stock_ibfk_1` FOREIGN KEY (`id_egreso`) REFERENCES `egreso_stock` (`id_egreso`) ON DELETE CASCADE,
  ADD CONSTRAINT `detalle_egreso_stock_ibfk_2` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  ADD CONSTRAINT `detalle_egreso_stock_ibfk_3` FOREIGN KEY (`id_presentacion_material`) REFERENCES `presentacion_material` (`id_presentacion_material`);

--
-- Constraints for table `detalle_ingreso_stock`
--
ALTER TABLE `detalle_ingreso_stock`
  ADD CONSTRAINT `detalle_ingreso_stock_ibfk_1` FOREIGN KEY (`id_ingreso`) REFERENCES `ingreso_stock` (`id_ingreso`) ON DELETE CASCADE,
  ADD CONSTRAINT `detalle_ingreso_stock_ibfk_2` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  ADD CONSTRAINT `detalle_ingreso_stock_ibfk_3` FOREIGN KEY (`id_presentacion_material`) REFERENCES `presentacion_material` (`id_presentacion_material`);

--
-- Constraints for table `detalle_orden_compra`
--
ALTER TABLE `detalle_orden_compra`
  ADD CONSTRAINT `detalle_orden_compra_ibfk_1` FOREIGN KEY (`id_orden_compra`) REFERENCES `orden_compra` (`id_orden_compra`) ON DELETE CASCADE,
  ADD CONSTRAINT `detalle_orden_compra_ibfk_2` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`);

--
-- Constraints for table `detalle_solicitud`
--
ALTER TABLE `detalle_solicitud`
  ADD CONSTRAINT `detalle_solicitud_ibfk_1` FOREIGN KEY (`id_solicitud`) REFERENCES `solicitud` (`id_solicitud`) ON DELETE CASCADE,
  ADD CONSTRAINT `detalle_solicitud_ibfk_2` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`);

--
-- Constraints for table `domicilio`
--
ALTER TABLE `domicilio`
  ADD CONSTRAINT `domicilio_ibfk_1` FOREIGN KEY (`id_barrio`) REFERENCES `barrio` (`id_barrio`);

--
-- Constraints for table `egreso_stock`
--
ALTER TABLE `egreso_stock`
  ADD CONSTRAINT `egreso_stock_ibfk_1` FOREIGN KEY (`id_area_destino`) REFERENCES `area` (`id_area`);

--
-- Constraints for table `ingreso_stock`
--
ALTER TABLE `ingreso_stock`
  ADD CONSTRAINT `ingreso_stock_ibfk_1` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id_proveedor`);

--
-- Constraints for table `localidad`
--
ALTER TABLE `localidad`
  ADD CONSTRAINT `localidad_ibfk_1` FOREIGN KEY (`id_provincia`) REFERENCES `provincia` (`id_provincia`);

--
-- Constraints for table `lotes_material`
--
ALTER TABLE `lotes_material`
  ADD CONSTRAINT `lotes_material_ibfk_1` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  ADD CONSTRAINT `lotes_material_ibfk_2` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id_proveedor`),
  ADD CONSTRAINT `lotes_material_ibfk_3` FOREIGN KEY (`id_presentacion_material`) REFERENCES `presentacion_material` (`id_presentacion_material`);

--
-- Constraints for table `material`
--
ALTER TABLE `material`
  ADD CONSTRAINT `fk_material_presentacion` FOREIGN KEY (`id_presentacion`) REFERENCES `presentaciones` (`id_presentacion`),
  ADD CONSTRAINT `material_ibfk_1` FOREIGN KEY (`id_forma_farmaceutica`) REFERENCES `forma_farmaceutica` (`id_forma_farmaceutica`);

--
-- Constraints for table `movimiento_stock`
--
ALTER TABLE `movimiento_stock`
  ADD CONSTRAINT `movimiento_stock_ibfk_1` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`);

--
-- Constraints for table `orden_compra`
--
ALTER TABLE `orden_compra`
  ADD CONSTRAINT `orden_compra_ibfk_1` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id_proveedor`),
  ADD CONSTRAINT `orden_compra_ibfk_2` FOREIGN KEY (`id_estado`) REFERENCES `estado` (`id_estado`),
  ADD CONSTRAINT `orden_compra_ibfk_3` FOREIGN KEY (`solicitada_por`) REFERENCES `usuarios` (`id_usuario`),
  ADD CONSTRAINT `orden_compra_ibfk_4` FOREIGN KEY (`aprobada_por`) REFERENCES `usuarios` (`id_usuario`),
  ADD CONSTRAINT `orden_compra_ibfk_5` FOREIGN KEY (`recibida_por`) REFERENCES `personal` (`dni_personal`);

--
-- Constraints for table `personal`
--
ALTER TABLE `personal`
  ADD CONSTRAINT `personal_ibfk_1` FOREIGN KEY (`id_turno`) REFERENCES `turno` (`id_turno`);

--
-- Constraints for table `presentacion_material`
--
ALTER TABLE `presentacion_material`
  ADD CONSTRAINT `presentacion_material_ibfk_1` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  ADD CONSTRAINT `presentacion_material_ibfk_2` FOREIGN KEY (`id_presentacion`) REFERENCES `presentaciones` (`id_presentacion`);

--
-- Constraints for table `profesional_area`
--
ALTER TABLE `profesional_area`
  ADD CONSTRAINT `profesional_area_ibfk_1` FOREIGN KEY (`dni_profesional_solicitante`) REFERENCES `profesional_solicitante` (`dni_profesional_solicitante`) ON DELETE CASCADE,
  ADD CONSTRAINT `profesional_area_ibfk_2` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`);

--
-- Constraints for table `profesional_solicitante`
--
ALTER TABLE `profesional_solicitante`
  ADD CONSTRAINT `profesional_solicitante_ibfk_1` FOREIGN KEY (`id_profesion`) REFERENCES `profesion` (`id_profesion`);

--
-- Constraints for table `rol_permisos`
--
ALTER TABLE `rol_permisos`
  ADD CONSTRAINT `rol_permisos_ibfk_1` FOREIGN KEY (`id_permiso`) REFERENCES `permisos` (`id_permiso`) ON DELETE CASCADE;

--
-- Constraints for table `solicitud`
--
ALTER TABLE `solicitud`
  ADD CONSTRAINT `solicitud_ibfk_1` FOREIGN KEY (`id_estado`) REFERENCES `estado_solicitud` (`id_estado`);

--
-- Constraints for table `stock_area`
--
ALTER TABLE `stock_area`
  ADD CONSTRAINT `stock_area_ibfk_1` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  ADD CONSTRAINT `stock_area_ibfk_2` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`);

--
-- Constraints for table `turno`
--
ALTER TABLE `turno`
  ADD CONSTRAINT `turno_ibfk_1` FOREIGN KEY (`id_franja_horaria`) REFERENCES `franja_horaria` (`id_franja_horaria`);
COMMIT;
SET FOREIGN_KEY_CHECKS = 1;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
