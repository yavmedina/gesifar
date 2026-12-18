<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Obtener materiales con alertas
$query = "SELECT 
    m.*,
    (SELECT MIN(fecha_vencimiento) FROM lotes_material 
     WHERE id_material = m.id_material AND cantidad_actual > 0) as fecha_vencimiento,
    DATEDIFF(
        (SELECT MIN(fecha_vencimiento) FROM lotes_material 
         WHERE id_material = m.id_material AND cantidad_actual > 0),
        CURDATE()
    ) as dias_vencimiento,
    CASE 
        WHEN (SELECT MIN(fecha_vencimiento) FROM lotes_material 
              WHERE id_material = m.id_material AND cantidad_actual > 0) < CURDATE() THEN 'VENCIDO'
        WHEN m.stock_actual <= 0 THEN 'SIN_STOCK'
        WHEN DATEDIFF(
            (SELECT MIN(fecha_vencimiento) FROM lotes_material 
             WHERE id_material = m.id_material AND cantidad_actual > 0),
            CURDATE()
        ) <= 30 THEN 'PROXIMO_VENCER'
        WHEN m.stock_actual <= m.punto_pedido THEN 'PUNTO_PEDIDO'
        WHEN m.stock_actual <= m.stock_minimo THEN 'STOCK_BAJO'
        WHEN m.stock_actual >= m.stock_maximo THEN 'SOBRESTOCK'
        ELSE 'OK'
    END as tipo_alerta
FROM material m
WHERE m.activo = 1
HAVING tipo_alerta != 'OK'
ORDER BY
    CASE tipo_alerta
        -- Mismo orden que las tarjetas (definido por farmacia)
        WHEN 'VENCIDO' THEN 1      -- material vencido en el estante: riesgo de dispensarlo
        WHEN 'PROXIMO_VENCER' THEN 2
        WHEN 'PUNTO_PEDIDO' THEN 3
        WHEN 'STOCK_BAJO' THEN 4
        WHEN 'SIN_STOCK' THEN 5
        WHEN 'SOBRESTOCK' THEN 6
        ELSE 7
    END,
    m.nombre ASC";

$stmt = $db->query($query);
$alertas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contar por tipo de alerta
$stats = [
    'sin_stock' => 0,
    'vencido' => 0,
    'proximo_vencer' => 0,
    'punto_pedido' => 0,
    'stock_bajo' => 0,
    'sobrestock' => 0
];

foreach($alertas as $alerta) {
    switch($alerta['tipo_alerta']) {
        case 'SIN_STOCK': $stats['sin_stock']++; break;
        case 'VENCIDO': $stats['vencido']++; break;
        case 'PROXIMO_VENCER': $stats['proximo_vencer']++; break;
        case 'PUNTO_PEDIDO': $stats['punto_pedido']++; break;
        case 'STOCK_BAJO': $stats['stock_bajo']++; break;
        case 'SOBRESTOCK': $stats['sobrestock']++; break;
    }
}

// Filtro por tipo de alerta (las tarjetas son links). Los totales de las tarjetas no se filtran.
// El orden de este array es el orden de las tarjetas (y coincide con el del listado)
$tipos_alerta = [
    'VENCIDO'        => ['clase' => 'stat-vencido',        'texto' => '💀 Vencidos',          'stat' => 'vencido'],
    'PROXIMO_VENCER' => ['clase' => 'stat-proximo-vencer', 'texto' => '⏰ Próximos a Vencer', 'stat' => 'proximo_vencer'],
    'PUNTO_PEDIDO'   => ['clase' => 'stat-punto-pedido',   'texto' => '🛒 Punto de Pedido',   'stat' => 'punto_pedido'],
    'STOCK_BAJO'     => ['clase' => 'stat-stock-bajo',     'texto' => '📉 Stock Bajo',        'stat' => 'stock_bajo'],
    'SIN_STOCK'      => ['clase' => 'stat-sin-stock',      'texto' => '🚨 Sin Stock',         'stat' => 'sin_stock'],
    'SOBRESTOCK'     => ['clase' => 'stat-sobrestock',     'texto' => '📈 Sobrestock',        'stat' => 'sobrestock'],
];
$filtro = (isset($_GET['tipo']) && isset($tipos_alerta[$_GET['tipo']])) ? $_GET['tipo'] : '';

$alertas_mostradas = $filtro
    ? array_values(array_filter($alertas, function($a) use ($filtro) { return $a['tipo_alerta'] === $filtro; }))
    : $alertas;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Alertas de Stock</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock_alertas.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>⚠️ Alertas de Stock</h1>
                    <p>Materiales que requieren atención inmediata</p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">← Volver al Stock</a>
                </div>
            </div>
        </div>
        
        <!-- Estadísticas de alertas: cada tarjeta filtra el listado por ese tipo -->
        <div class="alert-stats <?php echo $filtro ? 'filtrando' : ''; ?>">
            <?php foreach($tipos_alerta as $codigo => $ta): ?>
                <a href="?tipo=<?php echo $codigo; ?>"
                   class="alert-stat-card <?php echo $ta['clase']; ?> <?php echo $filtro === $codigo ? 'activa' : ''; ?>"
                   title="Mostrar solo: <?php echo htmlspecialchars($ta['texto']); ?>">
                    <h3><?php echo $stats[$ta['stat']]; ?></h3>
                    <p><?php echo $ta['texto']; ?></p>
                </a>
            <?php endforeach; ?>
        </div>
        
        <?php if($filtro): ?>
            <div class="filtro-activo">
                Mostrando solo: <strong><?php echo $tipos_alerta[$filtro]['texto']; ?></strong>
                (<?php echo count($alertas_mostradas); ?>)
                · <a href="alertas.php">Ver todas las alertas</a>
            </div>
        <?php endif; ?>
        
        <!-- Tabla de alertas -->
        <?php if(count($alertas_mostradas) > 0): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Material</th>
                            <th>Stock</th>
                            <th>ABC</th>
                            <th>Vencimiento</th>
                            <th>Alerta</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($alertas_mostradas as $mat): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($mat['codigo'] ?? ''); ?></strong></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($mat['nombre'] ?? ''); ?></strong><br>
                                    <small class="text-muted"><?php echo ucfirst($mat['tipo']); ?></small>
                                </td>
                                <td>
                                    <strong><?php echo $mat['stock_actual']; ?></strong> / <?php echo $mat['stock_maximo']; ?><br>
                                    <small class="text-muted">
                                        Mín: <?php echo $mat['stock_minimo']; ?> | 
                                        PP: <?php echo $mat['punto_pedido']; ?>
                                    </small>
                                </td>
                                <td class="clasificacion-<?php echo $mat['clasificacion_abc']; ?>">
                                    <?php echo $mat['clasificacion_abc']; ?>
                                </td>
                                <td>
                                    <?php if($mat['fecha_vencimiento']): ?>
                                        <?php echo date('d/m/Y', strtotime($mat['fecha_vencimiento'])); ?><br>
                                        <small class="<?php echo $mat['dias_vencimiento'] < 0 ? 'text-danger' : ($mat['dias_vencimiento'] <= 30 ? 'text-warning' : 'text-muted'); ?>">
                                            (<?php echo $mat['dias_vencimiento']; ?> días)
                                        </small>
                                    <?php else: ?>
                                        <small>N/A</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="alert-badge alert-<?php echo $mat['tipo_alerta']; ?>">
                                        <?php echo str_replace('_', ' ', $mat['tipo_alerta']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="ver.php?id=<?php echo $mat['id_material']; ?>" class="btn btn-sm btn-info" title="Ver">👁️</a>
                                        <a href="movimientos/ajuste_individual.php?id=<?php echo $mat['id_material']; ?>" class="btn btn-sm btn-success" title="Movimiento">📝</a>
                                        <?php if(tienePermiso('stock.editar')): ?>
                                            <a href="alta/editar.php?id=<?php echo $mat['id_material']; ?>" class="btn btn-sm btn-warning" title="Editar">✏️</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif($filtro): ?>
            <div class="table-container">
                <div class="empty-state">
                    <div class="empty-state-icon">✅</div>
                    <h2>Sin materiales en esta categoría</h2>
                    <p>No hay materiales con la alerta "<?php echo $tipos_alerta[$filtro]['texto']; ?>"</p>
                    <a href="alertas.php" class="btn btn-primary mt-20">Ver todas las alertas</a>
                </div>
            </div>
        <?php else: ?>
            <div class="table-container">
                <div class="empty-state">
                    <div class="empty-state-icon">✅</div>
                    <h2>¡Todo en orden!</h2>
                    <p>No hay materiales con alertas en este momento</p>
                    <a href="index.php" class="btn btn-primary mt-20">Ver Stock Completo</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
</body>
</html>