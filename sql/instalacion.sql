-- =====================================================================
-- GESIFAR - Instalación desde cero
-- Estructura completa, triggers, vistas, roles y permisos, y catálogos básicos
-- (formas farmacéuticas, presentaciones, profesiones, estados, provincias).
-- No trae datos de ninguna institución: áreas, proveedores, materiales,
-- profesionales y stock se cargan desde el sistema.
--
-- Usuario inicial:  admin   /   Gesifar.2027
-- CAMBIAR LA CONTRASEÑA EN EL PRIMER INGRESO (menú: clic en el nombre -> Mi perfil)
--
-- Uso: crear una base vacía (utf8mb4_unicode_ci), seleccionarla e importar este archivo.
-- Probado en MariaDB 10.11.
-- =====================================================================


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `area`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `area` (
  `id_area` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(50) NOT NULL,
  `activo` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id_area`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `area` WRITE;
/*!40000 ALTER TABLE `area` DISABLE KEYS */;
/*!40000 ALTER TABLE `area` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `barrio`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `barrio` (
  `id_barrio` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  `id_localidad` int(11) NOT NULL,
  PRIMARY KEY (`id_barrio`),
  KEY `id_localidad` (`id_localidad`),
  CONSTRAINT `barrio_ibfk_1` FOREIGN KEY (`id_localidad`) REFERENCES `localidad` (`id_localidad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `barrio` WRITE;
/*!40000 ALTER TABLE `barrio` DISABLE KEYS */;
INSERT INTO `barrio` VALUES
(1,'Centro',1),
(2,'Norte',1),
(3,'Sur',2);
/*!40000 ALTER TABLE `barrio` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `detalle_egreso_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `detalle_egreso_stock` (
  `id_detalle_egreso` int(11) NOT NULL AUTO_INCREMENT,
  `id_egreso` int(11) NOT NULL,
  `id_material` int(11) NOT NULL,
  `id_presentacion_material` int(11) DEFAULT NULL,
  `cantidad_unidades` int(11) NOT NULL,
  PRIMARY KEY (`id_detalle_egreso`),
  KEY `idx_egreso` (`id_egreso`),
  KEY `idx_material` (`id_material`),
  KEY `id_presentacion_material` (`id_presentacion_material`),
  CONSTRAINT `detalle_egreso_stock_ibfk_1` FOREIGN KEY (`id_egreso`) REFERENCES `egreso_stock` (`id_egreso`) ON DELETE CASCADE,
  CONSTRAINT `detalle_egreso_stock_ibfk_2` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  CONSTRAINT `detalle_egreso_stock_ibfk_3` FOREIGN KEY (`id_presentacion_material`) REFERENCES `presentacion_material` (`id_presentacion_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `detalle_egreso_stock` WRITE;
/*!40000 ALTER TABLE `detalle_egreso_stock` DISABLE KEYS */;
/*!40000 ALTER TABLE `detalle_egreso_stock` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `detalle_ingreso_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `detalle_ingreso_stock` (
  `id_detalle_ingreso` int(11) NOT NULL AUTO_INCREMENT,
  `id_ingreso` int(11) NOT NULL,
  `id_material` int(11) NOT NULL,
  `id_presentacion_material` int(11) DEFAULT NULL,
  `lote` varchar(50) NOT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `cantidad_unidades` int(11) NOT NULL,
  `precio_unitario` decimal(10,2) DEFAULT 0.00,
  `id_lote_generado` int(11) DEFAULT NULL COMMENT 'Referencia al lote creado en lotes_material',
  PRIMARY KEY (`id_detalle_ingreso`),
  KEY `idx_ingreso` (`id_ingreso`),
  KEY `idx_material` (`id_material`),
  KEY `id_presentacion_material` (`id_presentacion_material`),
  CONSTRAINT `detalle_ingreso_stock_ibfk_1` FOREIGN KEY (`id_ingreso`) REFERENCES `ingreso_stock` (`id_ingreso`) ON DELETE CASCADE,
  CONSTRAINT `detalle_ingreso_stock_ibfk_2` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  CONSTRAINT `detalle_ingreso_stock_ibfk_3` FOREIGN KEY (`id_presentacion_material`) REFERENCES `presentacion_material` (`id_presentacion_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `detalle_ingreso_stock` WRITE;
/*!40000 ALTER TABLE `detalle_ingreso_stock` DISABLE KEYS */;
/*!40000 ALTER TABLE `detalle_ingreso_stock` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `detalle_orden_compra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `detalle_orden_compra` (
  `id_detalle` int(11) NOT NULL AUTO_INCREMENT,
  `id_orden_compra` int(11) NOT NULL,
  `id_material` int(11) NOT NULL,
  `cantidad_solicitada` int(11) NOT NULL,
  `cantidad_recibida` int(11) DEFAULT 0,
  `precio_unitario` decimal(10,2) DEFAULT 0.00,
  `subtotal` decimal(10,2) DEFAULT 0.00,
  `lote_recibido` varchar(50) DEFAULT NULL,
  `vencimiento_recibido` date DEFAULT NULL,
  PRIMARY KEY (`id_detalle`),
  KEY `id_orden_compra` (`id_orden_compra`),
  KEY `id_material` (`id_material`),
  CONSTRAINT `detalle_orden_compra_ibfk_1` FOREIGN KEY (`id_orden_compra`) REFERENCES `orden_compra` (`id_orden_compra`) ON DELETE CASCADE,
  CONSTRAINT `detalle_orden_compra_ibfk_2` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `detalle_orden_compra` WRITE;
/*!40000 ALTER TABLE `detalle_orden_compra` DISABLE KEYS */;
/*!40000 ALTER TABLE `detalle_orden_compra` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `detalle_solicitud`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `detalle_solicitud` (
  `id_detalle` int(11) NOT NULL AUTO_INCREMENT,
  `id_solicitud` int(11) NOT NULL,
  `numero_item` int(11) NOT NULL,
  `nombre_solicitado` varchar(200) NOT NULL,
  `id_material` int(11) DEFAULT NULL,
  `cantidad_solicitada` int(11) NOT NULL,
  `cantidad_aprobada` int(11) DEFAULT NULL,
  `aprobado` tinyint(1) DEFAULT NULL,
  `cantidad_entregada` int(11) DEFAULT 0,
  `motivo_rechazo` varchar(200) DEFAULT NULL,
  PRIMARY KEY (`id_detalle`),
  KEY `id_solicitud` (`id_solicitud`),
  KEY `id_material` (`id_material`),
  CONSTRAINT `detalle_solicitud_ibfk_1` FOREIGN KEY (`id_solicitud`) REFERENCES `solicitud` (`id_solicitud`) ON DELETE CASCADE,
  CONSTRAINT `detalle_solicitud_ibfk_2` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `detalle_solicitud` WRITE;
/*!40000 ALTER TABLE `detalle_solicitud` DISABLE KEYS */;
/*!40000 ALTER TABLE `detalle_solicitud` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `domicilio`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `domicilio` (
  `id_domicilio` int(11) NOT NULL AUTO_INCREMENT,
  `calle` varchar(50) NOT NULL,
  `numero` varchar(50) NOT NULL,
  `piso` varchar(10) DEFAULT NULL,
  `departamento` varchar(10) DEFAULT NULL,
  `codigo_postal` varchar(10) DEFAULT NULL,
  `id_barrio` int(11) NOT NULL,
  PRIMARY KEY (`id_domicilio`),
  KEY `id_barrio` (`id_barrio`),
  CONSTRAINT `domicilio_ibfk_1` FOREIGN KEY (`id_barrio`) REFERENCES `barrio` (`id_barrio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `domicilio` WRITE;
/*!40000 ALTER TABLE `domicilio` DISABLE KEYS */;
/*!40000 ALTER TABLE `domicilio` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `egreso_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `egreso_stock` (
  `id_egreso` int(11) NOT NULL AUTO_INCREMENT,
  `codigo_egreso` varchar(50) NOT NULL,
  `fecha_egreso` date NOT NULL,
  `id_area_destino` int(11) NOT NULL,
  `observaciones` text DEFAULT NULL,
  `total_items` int(11) DEFAULT 0,
  `usuario_registro` varchar(50) DEFAULT NULL,
  `archivo_pdf` varchar(100) DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_egreso`),
  UNIQUE KEY `codigo_egreso` (`codigo_egreso`),
  KEY `idx_fecha` (`fecha_egreso`),
  KEY `idx_codigo` (`codigo_egreso`),
  KEY `idx_area` (`id_area_destino`),
  CONSTRAINT `egreso_stock_ibfk_1` FOREIGN KEY (`id_area_destino`) REFERENCES `area` (`id_area`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `egreso_stock` WRITE;
/*!40000 ALTER TABLE `egreso_stock` DISABLE KEYS */;
/*!40000 ALTER TABLE `egreso_stock` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `estado`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `estado` (
  `id_estado` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(50) NOT NULL,
  `tipo` enum('solicitud','orden_compra','material') NOT NULL,
  PRIMARY KEY (`id_estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `estado` WRITE;
/*!40000 ALTER TABLE `estado` DISABLE KEYS */;
INSERT INTO `estado` VALUES
(1,'Pendiente','solicitud'),
(2,'Validada','solicitud'),
(3,'Entregada','solicitud'),
(4,'Cancelada','solicitud'),
(5,'Rechazada','solicitud'),
(6,'Registrada','orden_compra'),
(7,'Confirmada','orden_compra'),
(8,'Recibida Parcial','orden_compra'),
(9,'Recibida Completa','orden_compra'),
(10,'Cancelada','orden_compra');
/*!40000 ALTER TABLE `estado` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `estado_solicitud`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `estado_solicitud` (
  `id_estado` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(50) NOT NULL,
  PRIMARY KEY (`id_estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `estado_solicitud` WRITE;
/*!40000 ALTER TABLE `estado_solicitud` DISABLE KEYS */;
INSERT INTO `estado_solicitud` VALUES
(1,'Pendiente'),
(2,'Aprobada Total'),
(3,'Aprobada Parcial'),
(4,'Rechazada'),
(5,'Entregada Total'),
(6,'Entregada Parcial');
/*!40000 ALTER TABLE `estado_solicitud` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `forma_farmaceutica`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `forma_farmaceutica` (
  `id_forma_farmaceutica` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(50) NOT NULL,
  `activo` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id_forma_farmaceutica`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `forma_farmaceutica` WRITE;
/*!40000 ALTER TABLE `forma_farmaceutica` DISABLE KEYS */;
INSERT INTO `forma_farmaceutica` VALUES
(1,'Comprimido',1),
(2,'Comprimido Recubierto',1),
(3,'Cápsula',1),
(4,'Jarabe',1),
(5,'Suspensión',1),
(6,'Solución',1),
(7,'Inyectable',1),
(8,'Ampolla',1),
(9,'Vial',1),
(10,'Crema',1),
(11,'Ungüento',1),
(12,'Gel',1),
(13,'Aerosol',1),
(14,'Gotas',1),
(15,'Supositorio',1),
(16,'Óvulo',1);
/*!40000 ALTER TABLE `forma_farmaceutica` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `franja_horaria`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `franja_horaria` (
  `id_franja_horaria` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(50) NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  PRIMARY KEY (`id_franja_horaria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `franja_horaria` WRITE;
/*!40000 ALTER TABLE `franja_horaria` DISABLE KEYS */;
INSERT INTO `franja_horaria` VALUES
(1,'Mañana','06:00:00','14:00:00'),
(2,'Tarde','14:00:00','22:00:00'),
(3,'Noche','22:00:00','06:00:00');
/*!40000 ALTER TABLE `franja_horaria` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `ingreso_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ingreso_stock` (
  `id_ingreso` int(11) NOT NULL AUTO_INCREMENT,
  `codigo_ingreso` varchar(50) NOT NULL,
  `fecha_ingreso` date NOT NULL,
  `id_proveedor` int(11) NOT NULL,
  `id_solicitud_compra` int(11) DEFAULT NULL,
  `remito_factura` varchar(100) DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `total_items` int(11) DEFAULT 0,
  `usuario_registro` varchar(50) DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_ingreso`),
  UNIQUE KEY `codigo_ingreso` (`codigo_ingreso`),
  KEY `id_proveedor` (`id_proveedor`),
  KEY `idx_fecha` (`fecha_ingreso`),
  KEY `idx_codigo` (`codigo_ingreso`),
  KEY `idx_solicitud_compra` (`id_solicitud_compra`),
  CONSTRAINT `fk_ingreso_sc` FOREIGN KEY (`id_solicitud_compra`) REFERENCES `solicitud_compra` (`id_sc`),
  CONSTRAINT `ingreso_stock_ibfk_1` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id_proveedor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ingreso_stock` WRITE;
/*!40000 ALTER TABLE `ingreso_stock` DISABLE KEYS */;
/*!40000 ALTER TABLE `ingreso_stock` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `institucion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `institucion` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `razon_social` varchar(150) NOT NULL,
  `cuit` varchar(20) DEFAULT NULL,
  `domicilio` varchar(255) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `condicion_iva` varchar(50) DEFAULT NULL,
  `ingresos_brutos` varchar(50) DEFAULT NULL,
  `gln` varchar(13) DEFAULT NULL,
  `remito_punto_venta` int(11) NOT NULL DEFAULT 1,
  `remito_proximo_numero` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `institucion` WRITE;
/*!40000 ALTER TABLE `institucion` DISABLE KEYS */;
INSERT INTO `institucion` VALUES
(1,'Completar en Configuración',NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,1);
/*!40000 ALTER TABLE `institucion` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `localidad`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `localidad` (
  `id_localidad` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  `id_provincia` int(11) NOT NULL,
  PRIMARY KEY (`id_localidad`),
  KEY `id_provincia` (`id_provincia`),
  CONSTRAINT `localidad_ibfk_1` FOREIGN KEY (`id_provincia`) REFERENCES `provincia` (`id_provincia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `localidad` WRITE;
/*!40000 ALTER TABLE `localidad` DISABLE KEYS */;
INSERT INTO `localidad` VALUES
(1,'La Plata',1),
(2,'Mar del Plata',1),
(3,'Córdoba Capital',6),
(4,'Rosario',21);
/*!40000 ALTER TABLE `localidad` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `lote_retiro_area`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `lote_retiro_area` (
  `id_retiro` int(11) NOT NULL AUTO_INCREMENT,
  `id_lote` int(11) NOT NULL,
  `id_area` int(11) NOT NULL,
  `fecha_aviso` datetime DEFAULT NULL,
  `avisado_a` varchar(100) DEFAULT NULL,
  `usuario_aviso` varchar(100) DEFAULT NULL,
  `cerrado` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_cierre` datetime DEFAULT NULL,
  `usuario_cierre` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id_retiro`),
  UNIQUE KEY `uk_lote_area` (`id_lote`,`id_area`),
  KEY `id_area` (`id_area`),
  CONSTRAINT `fk_retiro_area` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`),
  CONSTRAINT `fk_retiro_lote` FOREIGN KEY (`id_lote`) REFERENCES `lotes_material` (`id_lote`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `lote_retiro_area` WRITE;
/*!40000 ALTER TABLE `lote_retiro_area` DISABLE KEYS */;
/*!40000 ALTER TABLE `lote_retiro_area` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `lotes_material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `lotes_material` (
  `id_lote` int(11) NOT NULL AUTO_INCREMENT,
  `id_material` int(11) NOT NULL,
  `lote` varchar(50) NOT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `cantidad_inicial` int(11) NOT NULL,
  `cantidad_actual` int(11) DEFAULT 0,
  `cantidad_cajas` int(11) DEFAULT 0,
  `cantidad_unidades_totales` int(11) DEFAULT 0,
  `precio_unitario` decimal(10,2) DEFAULT 0.00,
  `id_proveedor` int(11) DEFAULT NULL,
  `id_presentacion_material` int(11) DEFAULT NULL,
  `id_orden_compra` int(11) DEFAULT NULL,
  `fecha_ingreso` date NOT NULL,
  `activo` tinyint(1) DEFAULT 1,
  `bloqueado` tinyint(1) NOT NULL DEFAULT 0,
  `bloqueo_detalle` text DEFAULT NULL,
  `bloqueo_fecha` datetime DEFAULT NULL,
  `bloqueo_usuario` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_lote`),
  KEY `id_proveedor` (`id_proveedor`),
  KEY `idx_material_lote` (`id_material`,`lote`),
  KEY `idx_vencimiento` (`fecha_vencimiento`),
  KEY `id_presentacion_material` (`id_presentacion_material`),
  CONSTRAINT `lotes_material_ibfk_1` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  CONSTRAINT `lotes_material_ibfk_2` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id_proveedor`),
  CONSTRAINT `lotes_material_ibfk_3` FOREIGN KEY (`id_presentacion_material`) REFERENCES `presentacion_material` (`id_presentacion_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `lotes_material` WRITE;
/*!40000 ALTER TABLE `lotes_material` DISABLE KEYS */;
/*!40000 ALTER TABLE `lotes_material` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `material` (
  `id_material` int(11) NOT NULL AUTO_INCREMENT,
  `codigo` varchar(50) DEFAULT NULL,
  `gtin` varchar(14) DEFAULT NULL,
  `nombre` varchar(100) NOT NULL,
  `nombre_comercial` varchar(100) DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `principio_activo` varchar(100) DEFAULT NULL,
  `concentracion` varchar(50) DEFAULT NULL,
  `stock_actual` int(11) DEFAULT 0,
  `stock_minimo` int(11) DEFAULT 0,
  `stock_maximo` int(11) DEFAULT 0,
  `punto_pedido` int(11) DEFAULT 0,
  `clasificacion_abc` enum('A','B','C') DEFAULT 'C',
  `lote` varchar(50) DEFAULT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `estado_stock` enum('activo','obsoleto','vencido','proximo_vencer','discontinuado') DEFAULT 'activo',
  `requiere_receta` tinyint(1) DEFAULT 0,
  `psicofarmacos` tinyint(1) DEFAULT 0,
  `controlado` tinyint(1) DEFAULT 0,
  `requiere_vencimiento` tinyint(1) DEFAULT 1,
  `precio_unitario` decimal(10,2) DEFAULT 0.00,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp(),
  `activo` tinyint(1) DEFAULT 1,
  `id_forma_farmaceutica` int(11) DEFAULT NULL,
  `id_presentacion` int(11) DEFAULT NULL,
  `tipo` enum('medicamento','insumo') NOT NULL,
  PRIMARY KEY (`id_material`),
  UNIQUE KEY `codigo` (`codigo`),
  KEY `id_forma_farmaceutica` (`id_forma_farmaceutica`),
  KEY `fk_material_presentacion` (`id_presentacion`),
  CONSTRAINT `fk_material_presentacion` FOREIGN KEY (`id_presentacion`) REFERENCES `presentaciones` (`id_presentacion`),
  CONSTRAINT `material_ibfk_1` FOREIGN KEY (`id_forma_farmaceutica`) REFERENCES `forma_farmaceutica` (`id_forma_farmaceutica`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `material` WRITE;
/*!40000 ALTER TABLE `material` DISABLE KEYS */;
/*!40000 ALTER TABLE `material` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `verificar_vencimiento` BEFORE UPDATE ON `material` FOR EACH ROW BEGIN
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
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `movimiento_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `movimiento_stock` (
  `id_movimiento` int(11) NOT NULL AUTO_INCREMENT,
  `id_material` int(11) NOT NULL,
  `tipo_movimiento` enum('ingreso','egreso','ajuste_positivo','ajuste_negativo','devolucion','vencimiento','devolucion_proveedor') NOT NULL,
  `cantidad` int(11) NOT NULL,
  `stock_anterior` int(11) NOT NULL,
  `stock_posterior` int(11) NOT NULL,
  `fecha` date NOT NULL,
  `hora` time NOT NULL,
  `lote` varchar(50) DEFAULT NULL,
  `id_lote` int(11) DEFAULT NULL,
  `motivo` text DEFAULT NULL,
  `id_personal` varchar(50) DEFAULT NULL,
  `id_solicitud` int(11) DEFAULT NULL,
  `id_area` int(11) DEFAULT NULL,
  `id_orden_compra` int(11) DEFAULT NULL,
  PRIMARY KEY (`id_movimiento`),
  KEY `id_material` (`id_material`),
  KEY `id_personal` (`id_personal`),
  KEY `idx_id_lote` (`id_lote`),
  KEY `idx_id_area` (`id_area`),
  CONSTRAINT `fk_movimiento_area` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`),
  CONSTRAINT `movimiento_stock_ibfk_1` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `movimiento_stock` WRITE;
/*!40000 ALTER TABLE `movimiento_stock` DISABLE KEYS */;
/*!40000 ALTER TABLE `movimiento_stock` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `actualizar_stock_after_insert` AFTER INSERT ON `movimiento_stock` FOR EACH ROW BEGIN
    IF NEW.tipo_movimiento = 'ingreso' OR NEW.tipo_movimiento = 'ajuste_positivo' THEN
        UPDATE material 
        SET stock_actual = NEW.stock_posterior
        WHERE id_material = NEW.id_material;
    ELSEIF NEW.tipo_movimiento = 'egreso' OR NEW.tipo_movimiento = 'ajuste_negativo' OR NEW.tipo_movimiento = 'baja' THEN
        UPDATE material 
        SET stock_actual = NEW.stock_posterior
        WHERE id_material = NEW.id_material;
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `actualizar_stock_movimiento` AFTER INSERT ON `movimiento_stock` FOR EACH ROW BEGIN
    UPDATE material 
    SET stock_actual = NEW.stock_posterior
    WHERE id_material = NEW.id_material;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `orden_compra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `orden_compra` (
  `id_orden_compra` int(11) NOT NULL AUTO_INCREMENT,
  `numero_orden` varchar(50) NOT NULL,
  `fecha_emision` date NOT NULL,
  `fecha_entrega_esperada` date DEFAULT NULL,
  `fecha_entrega_real` date DEFAULT NULL,
  `total_estimado` decimal(10,2) DEFAULT 0.00,
  `total_real` decimal(10,2) DEFAULT 0.00,
  `observaciones` text DEFAULT NULL,
  `id_proveedor` int(11) NOT NULL,
  `id_estado` int(11) NOT NULL,
  `solicitada_por` int(11) NOT NULL,
  `aprobada_por` int(11) DEFAULT NULL,
  `recibida_por` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id_orden_compra`),
  UNIQUE KEY `numero_orden` (`numero_orden`),
  KEY `id_proveedor` (`id_proveedor`),
  KEY `id_estado` (`id_estado`),
  KEY `solicitada_por` (`solicitada_por`),
  KEY `aprobada_por` (`aprobada_por`),
  KEY `recibida_por` (`recibida_por`),
  CONSTRAINT `orden_compra_ibfk_1` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id_proveedor`),
  CONSTRAINT `orden_compra_ibfk_2` FOREIGN KEY (`id_estado`) REFERENCES `estado` (`id_estado`),
  CONSTRAINT `orden_compra_ibfk_3` FOREIGN KEY (`solicitada_por`) REFERENCES `usuarios` (`id_usuario`),
  CONSTRAINT `orden_compra_ibfk_4` FOREIGN KEY (`aprobada_por`) REFERENCES `usuarios` (`id_usuario`),
  CONSTRAINT `orden_compra_ibfk_5` FOREIGN KEY (`recibida_por`) REFERENCES `personal` (`dni_personal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `orden_compra` WRITE;
/*!40000 ALTER TABLE `orden_compra` DISABLE KEYS */;
/*!40000 ALTER TABLE `orden_compra` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `permisos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `permisos` (
  `id_permiso` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `modulo` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_permiso`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `permisos` WRITE;
/*!40000 ALTER TABLE `permisos` DISABLE KEYS */;
INSERT INTO `permisos` VALUES
(1,'usuarios.gestionar','Crear/editar/eliminar usuarios del sistema','usuarios','2026-02-25 16:12:53'),
(2,'stock.ver','Ver listado de stock y materiales','stock','2026-02-25 16:12:53'),
(3,'stock.alta','Dar de alta nuevos materiales','stock','2026-02-25 16:12:53'),
(4,'stock.editar','Editar ficha técnica de materiales','stock','2026-02-25 16:12:53'),
(5,'stock.eliminar','Eliminar materiales del sistema','stock','2026-02-25 16:12:53'),
(6,'stock.ingreso','Registrar ingresos masivos de stock','stock','2026-02-25 16:12:53'),
(7,'stock.egreso','Registrar egresos masivos a áreas','stock','2026-02-25 16:12:53'),
(8,'stock.ajuste','Realizar ajustes de inventario','stock','2026-02-25 16:12:53'),
(9,'solicitudes.ver','Ver solicitudes de materiales','solicitudes','2026-02-25 16:12:53'),
(10,'solicitudes.validar','Validar y aprobar solicitudes','solicitudes','2026-02-25 16:12:53'),
(11,'solicitudes.entregar','Registrar entregas a áreas','solicitudes','2026-02-25 16:12:53'),
(12,'reposiciones.ver','Ver reposiciones programadas','reposiciones','2026-02-25 16:12:53'),
(13,'reposiciones.gestionar','Crear/editar reposiciones programadas','reposiciones','2026-02-25 16:12:53'),
(14,'reportes.basicos','Ver reportes básicos','reportes','2026-02-25 16:12:53'),
(15,'reportes.avanzados','Ver reportes avanzados','reportes','2026-02-25 16:12:53'),
(16,'reportes.exportar','Exportar reportes a PDF/Excel','reportes','2026-02-25 16:12:53'),
(17,'profesionales.gestionar','ABM de profesionales solicitantes','profesionales','2026-02-25 16:12:53'),
(35,'stock.ajuste_individual','Ajuste individual de materiales (correcciones)','stock','2026-02-27 00:33:31'),
(37,'config.ver','Ver y gestionar configuración del sistema','configuracion','2026-02-28 05:14:25'),
(38,'profesionales.ver','Ver listado y ficha de profesionales solicitantes','profesionales','2026-12-15 03:11:47'),
(39,'solicitudes.revertir','Volver a Pendiente una solicitud revisada y no entregada','solicitudes','2026-12-18 05:19:58'),
(40,'stock.remitos','Remitos de devolución de vencidos (armar, emitir, confirmar, anular)','stock','2026-12-20 00:50:47'),
(41,'compras.ver','Ver solicitudes de compra','compras','2026-12-21 05:48:35'),
(42,'compras.gestionar','Crear, enviar, registrar OC, anular y cerrar solicitudes de compra','compras','2026-12-21 05:48:35');
/*!40000 ALTER TABLE `permisos` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `personal`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `personal` (
  `dni_personal` varchar(50) NOT NULL,
  `nombre` varchar(50) NOT NULL,
  `apellido` varchar(50) NOT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `id_turno` int(11) NOT NULL,
  `activo` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`dni_personal`),
  KEY `id_turno` (`id_turno`),
  CONSTRAINT `personal_ibfk_1` FOREIGN KEY (`id_turno`) REFERENCES `turno` (`id_turno`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `personal` WRITE;
/*!40000 ALTER TABLE `personal` DISABLE KEYS */;
/*!40000 ALTER TABLE `personal` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `presentacion_material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `presentacion_material` (
  `id_presentacion_material` int(11) NOT NULL AUTO_INCREMENT,
  `id_material` int(11) NOT NULL,
  `id_presentacion` int(11) NOT NULL,
  `activo` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id_presentacion_material`),
  UNIQUE KEY `unique_material_presentacion` (`id_material`,`id_presentacion`),
  KEY `id_presentacion` (`id_presentacion`),
  CONSTRAINT `presentacion_material_ibfk_1` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  CONSTRAINT `presentacion_material_ibfk_2` FOREIGN KEY (`id_presentacion`) REFERENCES `presentaciones` (`id_presentacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `presentacion_material` WRITE;
/*!40000 ALTER TABLE `presentacion_material` DISABLE KEYS */;
/*!40000 ALTER TABLE `presentacion_material` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `presentaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `presentaciones` (
  `id_presentacion` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(100) NOT NULL,
  `tipo` enum('medicamento','insumo','ambos') NOT NULL DEFAULT 'ambos',
  `activo` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_presentacion`),
  KEY `idx_tipo` (`tipo`),
  KEY `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `presentaciones` WRITE;
/*!40000 ALTER TABLE `presentaciones` DISABLE KEYS */;
INSERT INTO `presentaciones` VALUES
(1,'Caja x 10 comprimidos','medicamento',1,'2026-02-28 00:23:33'),
(2,'Caja x 20 comprimidos','medicamento',1,'2026-02-28 00:23:33'),
(3,'Caja x 30 comprimidos','medicamento',1,'2026-02-28 00:23:33'),
(4,'Caja x 50 comprimidos','medicamento',1,'2026-02-28 00:23:33'),
(5,'Blister x 10 comprimidos','medicamento',1,'2026-02-28 00:23:33'),
(6,'Frasco x 100ml','medicamento',1,'2026-02-28 00:23:33'),
(7,'Frasco x 120ml','medicamento',1,'2026-02-28 00:23:33'),
(8,'Caja x 10 amp x 2 ml','medicamento',1,'2026-02-28 00:23:33'),
(9,'Caja x 10 amp x 1 ml','medicamento',1,'2026-02-28 00:23:33'),
(10,'Tubo x 30g','medicamento',1,'2026-02-28 00:23:33'),
(11,'Caja x 50 unidades','insumo',1,'2026-02-28 00:23:33'),
(12,'Caja x 100 unidades','insumo',1,'2026-02-28 00:23:33'),
(13,'Paquete x 100 gasas','insumo',1,'2026-02-28 00:23:33'),
(14,'Caja x 100 jeringas','insumo',1,'2026-02-28 00:23:33'),
(15,'Rollo x 5 metros','insumo',1,'2026-02-28 00:23:33'),
(16,'Caja x 10 unidades','insumo',1,'2026-02-28 00:23:33'),
(17,'Unidad','ambos',1,'2026-02-28 00:23:33'),
(18,'Caja x 1 unidad','ambos',1,'2026-02-28 00:23:33'),
(19,'Caja x 100 comprimidos','medicamento',1,'2026-02-28 03:04:35'),
(20,'Caja x 8 unidades','insumo',1,'2026-03-02 00:51:02'),
(21,'Frasco laboratorio','insumo',1,'2026-11-06 23:49:34');
/*!40000 ALTER TABLE `presentaciones` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `profesion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `profesion` (
  `id_profesion` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(50) NOT NULL,
  PRIMARY KEY (`id_profesion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `profesion` WRITE;
/*!40000 ALTER TABLE `profesion` DISABLE KEYS */;
INSERT INTO `profesion` VALUES
(1,'Médico/a'),
(3,'Enfermero/a'),
(4,'Licenciado/a en Enfermería'),
(5,'Farmacéutico/a'),
(6,'Bioquímico/a'),
(8,'Administrativo/a');
/*!40000 ALTER TABLE `profesion` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `profesional_area`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `profesional_area` (
  `dni_profesional_solicitante` varchar(50) NOT NULL,
  `id_area` int(11) NOT NULL,
  PRIMARY KEY (`dni_profesional_solicitante`,`id_area`),
  KEY `id_area` (`id_area`),
  CONSTRAINT `profesional_area_ibfk_1` FOREIGN KEY (`dni_profesional_solicitante`) REFERENCES `profesional_solicitante` (`dni_profesional_solicitante`) ON DELETE CASCADE,
  CONSTRAINT `profesional_area_ibfk_2` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `profesional_area` WRITE;
/*!40000 ALTER TABLE `profesional_area` DISABLE KEYS */;
/*!40000 ALTER TABLE `profesional_area` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `profesional_solicitante`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `profesional_solicitante` (
  `dni_profesional_solicitante` varchar(50) NOT NULL,
  `nombre` varchar(50) NOT NULL,
  `apellido` varchar(50) NOT NULL,
  `matricula` varchar(50) DEFAULT NULL,
  `id_profesion` int(11) NOT NULL,
  `activo` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`dni_profesional_solicitante`),
  KEY `id_profesion` (`id_profesion`),
  CONSTRAINT `profesional_solicitante_ibfk_1` FOREIGN KEY (`id_profesion`) REFERENCES `profesion` (`id_profesion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `profesional_solicitante` WRITE;
/*!40000 ALTER TABLE `profesional_solicitante` DISABLE KEYS */;
/*!40000 ALTER TABLE `profesional_solicitante` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `proveedor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `proveedor` (
  `id_proveedor` int(11) NOT NULL AUTO_INCREMENT,
  `razon_social` varchar(100) NOT NULL,
  `cuit` varchar(50) NOT NULL,
  `gln` varchar(13) DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `contacto` varchar(100) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `activo` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id_proveedor`),
  UNIQUE KEY `cuit` (`cuit`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `proveedor` WRITE;
/*!40000 ALTER TABLE `proveedor` DISABLE KEYS */;
/*!40000 ALTER TABLE `proveedor` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `provincia`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `provincia` (
  `id_provincia` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  PRIMARY KEY (`id_provincia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `provincia` WRITE;
/*!40000 ALTER TABLE `provincia` DISABLE KEYS */;
INSERT INTO `provincia` VALUES
(1,'Buenos Aires'),
(2,'CABA'),
(3,'Catamarca'),
(4,'Chaco'),
(5,'Chubut'),
(6,'Córdoba'),
(7,'Corrientes'),
(8,'Entre Ríos'),
(9,'Formosa'),
(10,'Jujuy'),
(11,'La Pampa'),
(12,'La Rioja'),
(13,'Mendoza'),
(14,'Misiones'),
(15,'Neuquén'),
(16,'Río Negro'),
(17,'Salta'),
(18,'San Juan'),
(19,'San Luis'),
(20,'Santa Cruz'),
(21,'Santa Fe'),
(22,'Santiago del Estero'),
(23,'Tierra del Fuego'),
(24,'Tucumán');
/*!40000 ALTER TABLE `provincia` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `remito_devolucion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `remito_devolucion` (
  `id_remito` int(11) NOT NULL AUTO_INCREMENT,
  `punto_venta` int(11) NOT NULL,
  `numero` int(11) DEFAULT NULL,
  `id_proveedor` int(11) NOT NULL,
  `estado` enum('borrador','emitido','confirmado','anulado') NOT NULL DEFAULT 'borrador',
  `tipo` enum('vencimiento','no_conformidad') NOT NULL DEFAULT 'vencimiento',
  `detalle` text DEFAULT NULL,
  `transportista` varchar(150) DEFAULT NULL,
  `bultos` int(11) DEFAULT NULL,
  `precintos` varchar(100) DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `archivo_firmado` varchar(100) DEFAULT NULL,
  `archivo_pdf` varchar(100) DEFAULT NULL,
  `usuario_creacion` varchar(50) DEFAULT NULL,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `usuario_emision` varchar(50) DEFAULT NULL,
  `fecha_emision` datetime DEFAULT NULL,
  `usuario_confirmacion` varchar(50) DEFAULT NULL,
  `fecha_confirmacion` datetime DEFAULT NULL,
  `usuario_anulacion` varchar(50) DEFAULT NULL,
  `fecha_anulacion` datetime DEFAULT NULL,
  `motivo_anulacion` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_remito`),
  UNIQUE KEY `uk_remito_numero` (`punto_venta`,`numero`),
  KEY `id_proveedor` (`id_proveedor`),
  CONSTRAINT `remito_devolucion_ibfk_1` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id_proveedor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `remito_devolucion` WRITE;
/*!40000 ALTER TABLE `remito_devolucion` DISABLE KEYS */;
/*!40000 ALTER TABLE `remito_devolucion` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `remito_devolucion_detalle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `remito_devolucion_detalle` (
  `id_detalle` int(11) NOT NULL AUTO_INCREMENT,
  `id_remito` int(11) NOT NULL,
  `id_lote` int(11) NOT NULL,
  `id_material` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `gtin` varchar(14) DEFAULT NULL,
  `lote` varchar(50) DEFAULT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `referencia_origen` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id_detalle`),
  UNIQUE KEY `uk_remito_lote` (`id_remito`,`id_lote`),
  KEY `id_lote` (`id_lote`),
  KEY `id_material` (`id_material`),
  CONSTRAINT `remito_detalle_ibfk_1` FOREIGN KEY (`id_remito`) REFERENCES `remito_devolucion` (`id_remito`) ON DELETE CASCADE,
  CONSTRAINT `remito_detalle_ibfk_2` FOREIGN KEY (`id_lote`) REFERENCES `lotes_material` (`id_lote`),
  CONSTRAINT `remito_detalle_ibfk_3` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `remito_devolucion_detalle` WRITE;
/*!40000 ALTER TABLE `remito_devolucion_detalle` DISABLE KEYS */;
/*!40000 ALTER TABLE `remito_devolucion_detalle` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reposicion_entrega`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reposicion_entrega` (
  `id_entrega` int(11) NOT NULL AUTO_INCREMENT,
  `id_area` int(11) NOT NULL,
  `periodo` char(7) NOT NULL,
  `id_egreso` int(11) NOT NULL,
  `usuario` varchar(100) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_entrega`),
  KEY `idx_area_periodo` (`id_area`,`periodo`),
  KEY `id_egreso` (`id_egreso`),
  CONSTRAINT `fk_repent_area` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`),
  CONSTRAINT `fk_repent_egreso` FOREIGN KEY (`id_egreso`) REFERENCES `egreso_stock` (`id_egreso`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reposicion_entrega` WRITE;
/*!40000 ALTER TABLE `reposicion_entrega` DISABLE KEYS */;
/*!40000 ALTER TABLE `reposicion_entrega` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reposicion_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reposicion_item` (
  `id_item` int(11) NOT NULL AUTO_INCREMENT,
  `id_area` int(11) NOT NULL,
  `id_material` int(11) NOT NULL,
  `id_presentacion_material` int(11) DEFAULT NULL,
  `cantidad` int(11) NOT NULL,
  PRIMARY KEY (`id_item`),
  UNIQUE KEY `uk_area_material` (`id_area`,`id_material`),
  KEY `id_material` (`id_material`),
  KEY `id_presentacion_material` (`id_presentacion_material`),
  CONSTRAINT `fk_repitem_material` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  CONSTRAINT `fk_repitem_presentacion` FOREIGN KEY (`id_presentacion_material`) REFERENCES `presentacion_material` (`id_presentacion_material`),
  CONSTRAINT `fk_repitem_servicio` FOREIGN KEY (`id_area`) REFERENCES `reposicion_servicio` (`id_area`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reposicion_item` WRITE;
/*!40000 ALTER TABLE `reposicion_item` DISABLE KEYS */;
/*!40000 ALTER TABLE `reposicion_item` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reposicion_servicio`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reposicion_servicio` (
  `id_area` int(11) NOT NULL,
  `prioridad` int(11) NOT NULL,
  `fecha_alta` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_area`),
  UNIQUE KEY `uk_prioridad` (`prioridad`),
  CONSTRAINT `fk_repserv_area` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reposicion_servicio` WRITE;
/*!40000 ALTER TABLE `reposicion_servicio` DISABLE KEYS */;
/*!40000 ALTER TABLE `reposicion_servicio` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `rol_permisos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rol_permisos` (
  `id_rol_permiso` int(11) NOT NULL AUTO_INCREMENT,
  `rol` varchar(50) NOT NULL,
  `id_permiso` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_rol_permiso`),
  UNIQUE KEY `unique_rol_permiso` (`rol`,`id_permiso`),
  KEY `id_permiso` (`id_permiso`),
  CONSTRAINT `rol_permisos_ibfk_1` FOREIGN KEY (`id_permiso`) REFERENCES `permisos` (`id_permiso`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `rol_permisos` WRITE;
/*!40000 ALTER TABLE `rol_permisos` DISABLE KEYS */;
INSERT INTO `rol_permisos` VALUES
(1,'admin',17,'2026-02-25 16:12:53'),
(2,'admin',15,'2026-02-25 16:12:53'),
(3,'admin',14,'2026-02-25 16:12:53'),
(4,'admin',16,'2026-02-25 16:12:53'),
(5,'admin',13,'2026-02-25 16:12:53'),
(6,'admin',12,'2026-02-25 16:12:53'),
(7,'admin',11,'2026-02-25 16:12:53'),
(8,'admin',10,'2026-02-25 16:12:53'),
(9,'admin',9,'2026-02-25 16:12:53'),
(10,'admin',8,'2026-02-25 16:12:53'),
(11,'admin',3,'2026-02-25 16:12:53'),
(12,'admin',4,'2026-02-25 16:12:53'),
(13,'admin',7,'2026-02-25 16:12:53'),
(14,'admin',5,'2026-02-25 16:12:53'),
(15,'admin',6,'2026-02-25 16:12:53'),
(16,'admin',2,'2026-02-25 16:12:53'),
(17,'admin',1,'2026-02-25 16:12:53'),
(32,'farmaceutico_jefe',17,'2026-02-25 16:12:53'),
(33,'farmaceutico_jefe',15,'2026-02-25 16:12:53'),
(34,'farmaceutico_jefe',14,'2026-02-25 16:12:53'),
(35,'farmaceutico_jefe',16,'2026-02-25 16:12:53'),
(36,'farmaceutico_jefe',13,'2026-02-25 16:12:53'),
(37,'farmaceutico_jefe',12,'2026-02-25 16:12:53'),
(38,'farmaceutico_jefe',11,'2026-02-25 16:12:53'),
(39,'farmaceutico_jefe',10,'2026-02-25 16:12:53'),
(40,'farmaceutico_jefe',9,'2026-02-25 16:12:53'),
(41,'farmaceutico_jefe',8,'2026-02-25 16:12:53'),
(42,'farmaceutico_jefe',3,'2026-02-25 16:12:53'),
(43,'farmaceutico_jefe',4,'2026-02-25 16:12:53'),
(44,'farmaceutico_jefe',7,'2026-02-25 16:12:53'),
(45,'farmaceutico_jefe',5,'2026-02-25 16:12:53'),
(46,'farmaceutico_jefe',6,'2026-02-25 16:12:53'),
(47,'farmaceutico_jefe',2,'2026-02-25 16:12:53'),
(48,'farmaceutico_jefe',1,'2026-02-25 16:12:53'),
(64,'farmaceutico',15,'2026-02-25 16:12:53'),
(65,'farmaceutico',14,'2026-02-25 16:12:53'),
(66,'farmaceutico',16,'2026-02-25 16:12:53'),
(67,'farmaceutico',13,'2026-02-25 16:12:53'),
(68,'farmaceutico',12,'2026-02-25 16:12:53'),
(69,'farmaceutico',11,'2026-02-25 16:12:53'),
(70,'farmaceutico',10,'2026-02-25 16:12:53'),
(71,'farmaceutico',9,'2026-02-25 16:12:53'),
(72,'farmaceutico',8,'2026-02-25 16:12:53'),
(73,'farmaceutico',3,'2026-02-25 16:12:53'),
(74,'farmaceutico',4,'2026-02-25 16:12:53'),
(75,'farmaceutico',7,'2026-02-25 16:12:53'),
(76,'farmaceutico',5,'2026-02-25 16:12:53'),
(77,'farmaceutico',6,'2026-02-25 16:12:53'),
(78,'farmaceutico',2,'2026-02-25 16:12:53'),
(94,'auxiliar_farmacia',2,'2026-02-25 16:14:16'),
(95,'auxiliar_farmacia',7,'2026-02-25 16:14:16'),
(96,'auxiliar_farmacia',9,'2026-02-25 16:14:16'),
(97,'auxiliar_farmacia',11,'2026-02-25 16:14:16'),
(98,'auxiliar_farmacia',12,'2026-02-25 16:14:16'),
(99,'auxiliar_farmacia',14,'2026-02-25 16:14:16'),
(100,'auxiliar_farmacia',16,'2026-02-25 16:14:16'),
(101,'responsable_stock',2,'2026-02-25 16:14:16'),
(102,'responsable_stock',6,'2026-02-25 16:14:16'),
(103,'responsable_stock',7,'2026-02-25 16:14:16'),
(104,'responsable_stock',8,'2026-02-25 16:14:16'),
(105,'responsable_stock',9,'2026-02-25 16:14:16'),
(106,'responsable_stock',11,'2026-02-25 16:14:16'),
(107,'responsable_stock',12,'2026-02-25 16:14:16'),
(108,'responsable_stock',14,'2026-02-25 16:14:16'),
(109,'responsable_stock',15,'2026-02-25 16:14:16'),
(110,'responsable_stock',16,'2026-02-25 16:14:16'),
(114,'admin',35,'2026-02-27 00:33:31'),
(115,'farmaceutico_jefe',35,'2026-02-27 00:33:31'),
(116,'farmaceutico',35,'2026-02-27 00:33:31'),
(117,'auxiliar_farmacia',6,'2026-02-27 00:33:31'),
(123,'admin',37,'2026-02-28 05:14:25'),
(124,'farmaceutico_jefe',37,'2026-02-28 05:14:25'),
(125,'farmaceutico',37,'2026-02-28 05:14:25'),
(126,'admin',38,'2026-12-15 03:11:47'),
(127,'farmaceutico_jefe',38,'2026-12-15 03:11:47'),
(128,'farmaceutico',38,'2026-12-15 03:11:47'),
(129,'auxiliar_farmacia',38,'2026-12-15 03:11:47'),
(130,'responsable_stock',38,'2026-12-15 03:11:47'),
(133,'admin',39,'2026-12-18 05:19:58'),
(134,'farmaceutico_jefe',39,'2026-12-18 05:19:58'),
(136,'admin',40,'2026-12-20 00:50:47'),
(137,'farmaceutico_jefe',40,'2026-12-20 00:50:47'),
(138,'farmaceutico',40,'2026-12-20 00:50:47'),
(139,'responsable_stock',40,'2026-12-20 00:50:47'),
(140,'admin',41,'2026-12-21 05:48:35'),
(141,'farmaceutico_jefe',41,'2026-12-21 05:48:35'),
(142,'farmaceutico',41,'2026-12-21 05:48:35'),
(147,'admin',42,'2026-12-21 05:48:35'),
(148,'farmaceutico_jefe',42,'2026-12-21 05:48:35'),
(149,'farmaceutico',42,'2026-12-21 05:48:35');
/*!40000 ALTER TABLE `rol_permisos` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `solicitud`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `solicitud` (
  `id_solicitud` int(11) NOT NULL AUTO_INCREMENT,
  `codigo_solicitud` varchar(20) NOT NULL,
  `fecha_solicitud` datetime NOT NULL DEFAULT current_timestamp(),
  `dni_profesional` varchar(20) NOT NULL,
  `id_profesional` int(11) DEFAULT NULL,
  `nombre_profesional` varchar(100) DEFAULT NULL,
  `servicio` varchar(100) DEFAULT NULL,
  `id_estado` int(11) NOT NULL DEFAULT 1,
  `observaciones_profesional` text DEFAULT NULL,
  `observaciones_farmacia` text DEFAULT NULL,
  `usuario_aprobador` int(11) DEFAULT NULL,
  `fecha_aprobacion` datetime DEFAULT NULL,
  `id_egreso` int(11) DEFAULT NULL,
  `fecha_entrega` datetime DEFAULT NULL,
  PRIMARY KEY (`id_solicitud`),
  UNIQUE KEY `codigo_solicitud` (`codigo_solicitud`),
  KEY `id_estado` (`id_estado`),
  CONSTRAINT `solicitud_ibfk_1` FOREIGN KEY (`id_estado`) REFERENCES `estado_solicitud` (`id_estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `solicitud` WRITE;
/*!40000 ALTER TABLE `solicitud` DISABLE KEYS */;
/*!40000 ALTER TABLE `solicitud` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `solicitud_compra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `solicitud_compra` (
  `id_sc` int(11) NOT NULL AUTO_INCREMENT,
  `numero` int(11) DEFAULT NULL,
  `estado` enum('borrador','enviada','con_oc','recibida_parcial','recibida_total','cerrada','anulada') NOT NULL DEFAULT 'borrador',
  `observaciones` text DEFAULT NULL,
  `archivo_pdf` varchar(100) DEFAULT NULL,
  `numero_oc` varchar(50) DEFAULT NULL,
  `id_proveedor_oc` int(11) DEFAULT NULL,
  `fecha_oc` date DEFAULT NULL,
  `usuario_creacion` varchar(100) DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `usuario_envio` varchar(100) DEFAULT NULL,
  `fecha_envio` datetime DEFAULT NULL,
  `usuario_oc` varchar(100) DEFAULT NULL,
  `fecha_carga_oc` datetime DEFAULT NULL,
  `usuario_cierre` varchar(100) DEFAULT NULL,
  `fecha_cierre` datetime DEFAULT NULL,
  `motivo_cierre` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_sc`),
  UNIQUE KEY `uk_numero` (`numero`),
  KEY `idx_estado` (`estado`),
  KEY `id_proveedor_oc` (`id_proveedor_oc`),
  CONSTRAINT `fk_sc_proveedor_oc` FOREIGN KEY (`id_proveedor_oc`) REFERENCES `proveedor` (`id_proveedor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `solicitud_compra` WRITE;
/*!40000 ALTER TABLE `solicitud_compra` DISABLE KEYS */;
/*!40000 ALTER TABLE `solicitud_compra` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `solicitud_compra_detalle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `solicitud_compra_detalle` (
  `id_detalle` int(11) NOT NULL AUTO_INCREMENT,
  `id_sc` int(11) NOT NULL,
  `id_material` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `id_proveedor_sugerido` int(11) DEFAULT NULL,
  PRIMARY KEY (`id_detalle`),
  UNIQUE KEY `uk_sc_material` (`id_sc`,`id_material`),
  KEY `id_material` (`id_material`),
  KEY `id_proveedor_sugerido` (`id_proveedor_sugerido`),
  CONSTRAINT `fk_scd_material` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  CONSTRAINT `fk_scd_proveedor` FOREIGN KEY (`id_proveedor_sugerido`) REFERENCES `proveedor` (`id_proveedor`),
  CONSTRAINT `fk_scd_sc` FOREIGN KEY (`id_sc`) REFERENCES `solicitud_compra` (`id_sc`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `solicitud_compra_detalle` WRITE;
/*!40000 ALTER TABLE `solicitud_compra_detalle` DISABLE KEYS */;
/*!40000 ALTER TABLE `solicitud_compra_detalle` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `stock_area`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_area` (
  `id_stock_area` int(11) NOT NULL AUTO_INCREMENT,
  `id_material` int(11) NOT NULL,
  `id_area` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 0,
  `fecha_ultimo_movimiento` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_stock_area`),
  UNIQUE KEY `unique_material_area` (`id_material`,`id_area`),
  KEY `id_area` (`id_area`),
  CONSTRAINT `stock_area_ibfk_1` FOREIGN KEY (`id_material`) REFERENCES `material` (`id_material`),
  CONSTRAINT `stock_area_ibfk_2` FOREIGN KEY (`id_area`) REFERENCES `area` (`id_area`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_area` WRITE;
/*!40000 ALTER TABLE `stock_area` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_area` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `tipo_material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tipo_material` (
  `id_tipo_material` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(50) NOT NULL,
  `categoria` enum('medicamento','insumo_medico','descartable','otro') DEFAULT 'medicamento',
  PRIMARY KEY (`id_tipo_material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `tipo_material` WRITE;
/*!40000 ALTER TABLE `tipo_material` DISABLE KEYS */;
INSERT INTO `tipo_material` VALUES
(1,'Medicamento','medicamento'),
(2,'Insumo','insumo_medico'),
(3,'Medicamento Genérico','medicamento'),
(4,'Medicamento Original','medicamento'),
(5,'Insumo Descartable','insumo_medico'),
(6,'Material Quirúrgico','insumo_medico'),
(7,'Reactivo de Laboratorio','otro');
/*!40000 ALTER TABLE `tipo_material` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `turno`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `turno` (
  `id_turno` int(11) NOT NULL AUTO_INCREMENT,
  `descripcion` varchar(50) NOT NULL,
  `id_franja_horaria` int(11) NOT NULL,
  PRIMARY KEY (`id_turno`),
  KEY `id_franja_horaria` (`id_franja_horaria`),
  CONSTRAINT `turno_ibfk_1` FOREIGN KEY (`id_franja_horaria`) REFERENCES `franja_horaria` (`id_franja_horaria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `turno` WRITE;
/*!40000 ALTER TABLE `turno` DISABLE KEYS */;
INSERT INTO `turno` VALUES
(1,'Turno Mañana',1),
(2,'Turno Tarde',2),
(3,'Turno Noche',3);
/*!40000 ALTER TABLE `turno` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `usuarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `usuarios` (
  `id_usuario` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `rol` enum('admin','farmaceutico_jefe','farmaceutico','auxiliar_farmacia','responsable_stock','responsable_compras') NOT NULL,
  `activo` tinyint(1) DEFAULT 1,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `ultimo_acceso` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `usuarios` WRITE;
/*!40000 ALTER TABLE `usuarios` DISABLE KEYS */;
INSERT INTO `usuarios` VALUES
(1,'admin','$2y$10$AWunWXjKDm7y3j22NDFYHOH6K96bWhXbvUDy1YPhbmN4vuhsDKKSS','Administrador',NULL,'admin',1,'2026-12-21 20:30:41',NULL);
/*!40000 ALTER TABLE `usuarios` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `vista_materiales_abc`;
/*!50001 DROP VIEW IF EXISTS `vista_materiales_abc`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `vista_materiales_abc` AS SELECT
 1 AS `clasificacion_abc`,
  1 AS `cantidad_items`,
  1 AS `valor_total_stock`,
  1 AS `porcentaje_valor` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `vista_movimientos_stock`;
/*!50001 DROP VIEW IF EXISTS `vista_movimientos_stock`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `vista_movimientos_stock` AS SELECT
 1 AS `id_movimiento`,
  1 AS `fecha`,
  1 AS `hora`,
  1 AS `codigo`,
  1 AS `material`,
  1 AS `tipo_movimiento`,
  1 AS `cantidad`,
  1 AS `stock_anterior`,
  1 AS `stock_posterior`,
  1 AS `lote`,
  1 AS `motivo`,
  1 AS `responsable` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `vista_stock_alertas`;
/*!50001 DROP VIEW IF EXISTS `vista_stock_alertas`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `vista_stock_alertas` AS SELECT
 1 AS `id_material`,
  1 AS `codigo`,
  1 AS `nombre`,
  1 AS `nombre_comercial`,
  1 AS `tipo`,
  1 AS `stock_actual`,
  1 AS `stock_minimo`,
  1 AS `stock_maximo`,
  1 AS `punto_pedido`,
  1 AS `clasificacion_abc`,
  1 AS `fecha_vencimiento`,
  1 AS `dias_vencimiento`,
  1 AS `tipo_alerta` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `vista_stock_consolidado`;
/*!50001 DROP VIEW IF EXISTS `vista_stock_consolidado`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `vista_stock_consolidado` AS SELECT
 1 AS `id_material`,
  1 AS `codigo`,
  1 AS `nombre`,
  1 AS `nombre_comercial`,
  1 AS `tipo`,
  1 AS `stock_actual`,
  1 AS `total_presentaciones`,
  1 AS `total_lotes_activos`,
  1 AS `proxima_vencimiento`,
  1 AS `dias_vencimiento` */;
SET character_set_client = @saved_cs_client;
/*!50001 DROP VIEW IF EXISTS `vista_materiales_abc`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50001 VIEW `vista_materiales_abc` AS select `material`.`clasificacion_abc` AS `clasificacion_abc`,count(0) AS `cantidad_items`,ifnull(sum(`material`.`stock_actual` * `material`.`precio_unitario`),0) AS `valor_total_stock`,round(ifnull(sum(`material`.`stock_actual` * `material`.`precio_unitario`),0) * 100 / nullif((select sum(`material`.`stock_actual` * `material`.`precio_unitario`) from `material` where `material`.`activo` = 1),0),2) AS `porcentaje_valor` from `material` where `material`.`activo` = 1 group by `material`.`clasificacion_abc` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `vista_movimientos_stock`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50001 VIEW `vista_movimientos_stock` AS select `ms`.`id_movimiento` AS `id_movimiento`,`ms`.`fecha` AS `fecha`,`ms`.`hora` AS `hora`,`m`.`codigo` AS `codigo`,`m`.`nombre` AS `material`,`ms`.`tipo_movimiento` AS `tipo_movimiento`,`ms`.`cantidad` AS `cantidad`,`ms`.`stock_anterior` AS `stock_anterior`,`ms`.`stock_posterior` AS `stock_posterior`,`ms`.`lote` AS `lote`,`ms`.`motivo` AS `motivo`,concat(`p`.`apellido`,', ',`p`.`nombre`) AS `responsable` from ((`movimiento_stock` `ms` join `material` `m` on(`ms`.`id_material` = `m`.`id_material`)) left join `personal` `p` on(`ms`.`id_personal` = `p`.`dni_personal`)) order by `ms`.`fecha` desc,`ms`.`hora` desc */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `vista_stock_alertas`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50001 VIEW `vista_stock_alertas` AS select `m`.`id_material` AS `id_material`,`m`.`codigo` AS `codigo`,`m`.`nombre` AS `nombre`,`m`.`nombre_comercial` AS `nombre_comercial`,`m`.`tipo` AS `tipo`,`m`.`stock_actual` AS `stock_actual`,`m`.`stock_minimo` AS `stock_minimo`,`m`.`stock_maximo` AS `stock_maximo`,`m`.`punto_pedido` AS `punto_pedido`,`m`.`clasificacion_abc` AS `clasificacion_abc`,`m`.`fecha_vencimiento` AS `fecha_vencimiento`,to_days(`m`.`fecha_vencimiento`) - to_days(curdate()) AS `dias_vencimiento`,case when `m`.`stock_actual` <= 0 then 'SIN_STOCK' when `m`.`fecha_vencimiento` < curdate() then 'VENCIDO' when to_days(`m`.`fecha_vencimiento`) - to_days(curdate()) <= 30 and to_days(`m`.`fecha_vencimiento`) - to_days(curdate()) >= 0 then 'PROXIMO_VENCER' when `m`.`stock_actual` <= `m`.`punto_pedido` then 'PUNTO_PEDIDO' when `m`.`stock_actual` <= `m`.`stock_minimo` then 'STOCK_BAJO' when `m`.`stock_actual` >= `m`.`stock_maximo` then 'SOBRESTOCK' else 'OK' end AS `tipo_alerta` from `material` `m` where `m`.`activo` = 1 having `tipo_alerta` <> 'OK' order by case `tipo_alerta` when 'SIN_STOCK' then 1 when 'VENCIDO' then 2 when 'PROXIMO_VENCER' then 3 when 'PUNTO_PEDIDO' then 4 when 'STOCK_BAJO' then 5 when 'SOBRESTOCK' then 6 end */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `vista_stock_consolidado`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50001 VIEW `vista_stock_consolidado` AS select `m`.`id_material` AS `id_material`,`m`.`codigo` AS `codigo`,`m`.`nombre` AS `nombre`,`m`.`nombre_comercial` AS `nombre_comercial`,`m`.`tipo` AS `tipo`,`m`.`stock_actual` AS `stock_actual`,count(distinct `pm`.`id_presentacion_material`) AS `total_presentaciones`,count(distinct `lm`.`id_lote`) AS `total_lotes_activos`,min(`lm`.`fecha_vencimiento`) AS `proxima_vencimiento`,to_days(min(`lm`.`fecha_vencimiento`)) - to_days(curdate()) AS `dias_vencimiento` from ((`material` `m` left join `presentacion_material` `pm` on(`m`.`id_material` = `pm`.`id_material` and `pm`.`activo` = 1)) left join `lotes_material` `lm` on(`m`.`id_material` = `lm`.`id_material` and `lm`.`activo` = 1)) where `m`.`activo` = 1 group by `m`.`id_material` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

