<?php
session_start();

// Verificar si está logueado
if(!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'config/database.php';

// Obtener estadísticas básicas
$database = new Database();
$db = $database->getConnection();

// Contar solicitudes pendientes
$query = "SELECT COUNT(*) as total FROM solicitud WHERE id_estado = 1";
$stmt = $db->query($query);
$solicitudes_pendientes = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Materiales bajo punto de pedido: activos, con stock, y stock UTILIZABLE <= punto de pedido
// ("¿qué tengo que pedir?"). Mismo criterio que la tarjeta "Punto de Pedido" de Alertas.
// Los de stock 0 no entran: tienen su propia tarjeta (Sin Stock) en el módulo Stock.
require_once 'includes/stock.php';
$query = "SELECT COUNT(*) as total FROM material m
          WHERE m.activo = 1 AND m.stock_actual > 0 AND " . sqlStockUtilizable('m') . " <= m.punto_pedido";
$stmt = $db->query($query);
$bajo_punto_pedido = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Contar materiales próximos a vencer (30 días). Los vencimientos están en lotes_material:
// material.fecha_vencimiento es una columna vieja que no se llena (por eso antes siempre daba 0)
$query = "SELECT COUNT(DISTINCT l.id_material) as total
          FROM lotes_material l
          JOIN material m ON m.id_material = l.id_material
          WHERE m.activo = 1
            AND l.cantidad_actual > 0
            AND l.fecha_vencimiento >= CURDATE()
            AND l.fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
$stmt = $db->query($query);
$materiales_por_vencer = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Instalación nueva: avisa a quien administra la configuración que faltan los datos de la institución
require_once 'includes/institucion.php';
$faltan_institucion = datosInstitucionFaltantes($db);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Dashboard</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/components.css">
    <link rel="stylesheet" href="assets/css/utilities.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Dashboard</h1>
            <p>Bienvenido, <?php echo htmlspecialchars($_SESSION['nombre'] ?? ''); ?></p>
        </div>

        <?php if($faltan_institucion && tienePermiso('config.ver')): ?>
            <div class="warning-box">
                <strong>⚠️ Faltan datos de la institución:</strong> <?php echo implode(' y ', $faltan_institucion); ?>.
                Son obligatorios para emitir remitos de devolución.
                <a href="modules/config/institucion/index.php">Completarlos en Configuración → Institución</a>
            </div>
        <?php endif; ?>
        
        <?php
        // Cada tarjeta es un link solo si el usuario puede entrar a esa pantalla
        $tarjetas = [
            ['📋', $solicitudes_pendientes, 'Solicitudes Pendientes', 'modules/solicitudes/?estado=1', 'solicitudes.ver'],
            ['🛒', $bajo_punto_pedido, 'Bajo Punto de Pedido', 'modules/stock/alertas.php', 'stock.ver'],
            ['⏰', $materiales_por_vencer, 'Próximos a Vencer (30d)', 'modules/stock/prox_vencer.php', 'stock.ver'],
        ];
        ?>
        <div class="stats-grid">
            <?php foreach($tarjetas as [$icono, $numero, $texto, $link, $permiso]): ?>
                <?php if(tienePermiso($permiso)): ?><a class="link-plain" href="<?php echo $link; ?>"><?php endif; ?>
                    <div class="stat-card">
                        <div class="stat-icon"><?php echo $icono; ?></div>
                        <div class="stat-content">
                            <h3><?php echo (int)$numero; ?></h3>
                            <p><?php echo $texto; ?></p>
                        </div>
                    </div>
                <?php if(tienePermiso($permiso)): ?></a><?php endif; ?>
            <?php endforeach; ?>
        </div>
        
        <div class="modules-grid">
            <a href="modules/stock/" class="module-card">
                <div class="module-icon">📦</div>
                <h3>Gestión de Stock</h3>
                <p>Administrar materiales, medicamentos e insumos</p>
            </a>
            
            <a href="modules/solicitudes/" class="module-card">
                <div class="module-icon">📝</div>
                <h3>Solicitudes</h3>
                <p>Gestionar solicitudes de material</p>
            </a>
            
            <!-- "Solicitantes" = Profesionales Solicitantes (modules/profesionales). Ver comentario en includes/header.php -->
            <a href="modules/profesionales/" class="module-card">
                <div class="module-icon">👨‍⚕️</div>
                <h3>Solicitantes</h3>
                <p>Administrar profesionales solicitantes</p>
            </a>
            
            <?php if(tienePermiso('compras.ver')): ?>
                <a href="modules/compras/" class="module-card">
                    <div class="module-icon">🛒</div>
                    <h3>Solicitudes de Compra</h3>
                    <p>Pedidos de farmacia a Compras</p>
                </a>
            <?php endif; ?>
        </div>
    </div>
    
    <?php include 'includes/footer.php'; ?>
    
    <script src="assets/js/main.js"></script>
</body>
</html>