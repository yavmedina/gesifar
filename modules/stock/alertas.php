<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../config/database.php';
require_once '../../includes/stock.php';

$database = new Database();
$db = $database->getConnection();

// Obtener materiales con alertas.
// Cada condición se calcula POR SEPARADO (un material puede tener varias: por ejemplo,
// un lote vencido y además estar bajo su punto de pedido). Las tarjetas cuentan cada
// condición; el listado completo muestra cada material una vez, con su alerta más grave.
// Punto de pedido y stock bajo se miden con el stock UTILIZABLE (sin unidades vencidas ni bloqueadas).
$vencidas   = sqlUnidadesVencidas('m');
$bloqueadas = sqlUnidadesBloqueadas('m');
$utilizable = sqlStockUtilizable('m');

$query = "SELECT * FROM (
    SELECT 
        m.*,
        $vencidas AS unidades_vencidas,
        $bloqueadas AS unidades_bloqueadas,
        $utilizable AS stock_utilizable,
        (SELECT MIN(fecha_vencimiento) FROM lotes_material 
          WHERE id_material = m.id_material AND cantidad_actual > 0) AS vencimiento_lote,  -- (m.* ya trae una fecha_vencimiento vieja)
        DATEDIFF(
            (SELECT MIN(fecha_vencimiento) FROM lotes_material 
              WHERE id_material = m.id_material AND cantidad_actual > 0),
            CURDATE()
        ) AS dias_vencimiento,
        -- Lote bloqueado con unidades en farmacia o todavía en alguna área sin cerrar
        EXISTS (SELECT 1 FROM lotes_material lb
                 WHERE lb.id_material = m.id_material AND lb.bloqueado = 1
                   AND (lb.cantidad_actual > 0
                        OR EXISTS (SELECT 1 FROM lote_retiro_area r WHERE r.id_lote = lb.id_lote AND r.cerrado = 0))) AS c_bloqueado,
        ($vencidas > 0) AS c_vencido,
        EXISTS (SELECT 1 FROM lotes_material lp
                 WHERE lp.id_material = m.id_material AND lp.cantidad_actual > 0
                   AND lp.fecha_vencimiento >= CURDATE()
                   AND lp.fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS c_proximo_vencer,
        (m.stock_actual > 0 AND $utilizable <= m.punto_pedido) AS c_punto_pedido,
        (m.stock_actual > 0 AND $utilizable > m.punto_pedido AND $utilizable <= m.stock_minimo) AS c_stock_bajo,
        (m.stock_actual <= 0) AS c_sin_stock,
        (m.stock_maximo > 0 AND m.stock_actual >= m.stock_maximo) AS c_sobrestock
    FROM material m
    WHERE m.activo = 1
) x
WHERE c_bloqueado OR c_vencido OR c_proximo_vencer OR c_punto_pedido OR c_stock_bajo OR c_sin_stock OR c_sobrestock
ORDER BY
    -- Orden de gravedad definido por farmacia (el mismo de las tarjetas)
    CASE
        WHEN c_bloqueado THEN 0        -- lote no conforme: hay que recuperarlo de las áreas
        WHEN c_vencido THEN 1          -- material vencido en el estante: riesgo de dispensarlo
        WHEN c_proximo_vencer THEN 2
        WHEN c_punto_pedido THEN 3
        WHEN c_stock_bajo THEN 4
        WHEN c_sin_stock THEN 5
        ELSE 6                         -- sobrestock
    END,
    nombre ASC";

$stmt = $db->query($query);
$alertas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Columna de cada condición, en orden de gravedad
$condiciones = [
    'BLOQUEADO'      => 'c_bloqueado',
    'VENCIDO'        => 'c_vencido',
    'PROXIMO_VENCER' => 'c_proximo_vencer',
    'PUNTO_PEDIDO'   => 'c_punto_pedido',
    'STOCK_BAJO'     => 'c_stock_bajo',
    'SIN_STOCK'      => 'c_sin_stock',
    'SOBRESTOCK'     => 'c_sobrestock',
];

// Etiqueta del listado = la condición más grave; las tarjetas cuentan cada condición
$stats = ['bloqueado' => 0, 'vencido' => 0, 'proximo_vencer' => 0, 'punto_pedido' => 0,
          'stock_bajo' => 0, 'sin_stock' => 0, 'sobrestock' => 0];
foreach($alertas as $i => $a) {
    $alertas[$i]['tipo_alerta'] = null;
    foreach($condiciones as $codigo => $col) {
        if($a[$col]) {
            $stats[strtolower($codigo)]++;
            if($alertas[$i]['tipo_alerta'] === null) {
                $alertas[$i]['tipo_alerta'] = $codigo;
            }
        }
    }
}

// Filtro por tipo de alerta (las tarjetas son links). Los totales de las tarjetas no se filtran.
// El orden de este array es el orden de las tarjetas (y coincide con el del listado)
$tipos_alerta = [
    'BLOQUEADO'      => ['clase' => 'stat-bloqueado',      'texto' => '🚫 Lotes Bloqueados',  'stat' => 'bloqueado'],
    'VENCIDO'        => ['clase' => 'stat-vencido',        'texto' => '💀 Vencidos',          'stat' => 'vencido'],
    'PROXIMO_VENCER' => ['clase' => 'stat-proximo-vencer', 'texto' => '⏰ Próximos a Vencer', 'stat' => 'proximo_vencer'],
    'PUNTO_PEDIDO'   => ['clase' => 'stat-punto-pedido',   'texto' => '🛒 Punto de Pedido',   'stat' => 'punto_pedido'],
    'STOCK_BAJO'     => ['clase' => 'stat-stock-bajo',     'texto' => '📉 Stock Bajo',        'stat' => 'stock_bajo'],
    'SIN_STOCK'      => ['clase' => 'stat-sin-stock',      'texto' => '🚨 Sin Stock',         'stat' => 'sin_stock'],
    'SOBRESTOCK'     => ['clase' => 'stat-sobrestock',     'texto' => '📈 Sobrestock',        'stat' => 'sobrestock'],
];
$filtro = (isset($_GET['tipo']) && isset($tipos_alerta[$_GET['tipo']])) ? $_GET['tipo'] : '';

// Con filtro se muestran TODOS los que cumplen esa condición (aunque tengan otra más grave)
$alertas_mostradas = $filtro
    ? array_values(array_filter($alertas, function($a) use ($filtro, $condiciones) { return (bool)$a[$condiciones[$filtro]]; }))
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
                <div class="flex-gap flex-wrap">
                    <?php if(($stats['vencido'] > 0 || $stats['bloqueado'] > 0) && tienePermiso('stock.remitos')): ?>
                        <a href="remitos/index.php" class="btn btn-danger">🚚 Remitos de Devolución</a>
                    <?php endif; ?>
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
            <!-- Quita el filtro: vuelve a mostrar todos los materiales con alguna alerta -->
            <a href="alertas.php"
               class="alert-stat-card stat-todas <?php echo $filtro ? '' : 'activa'; ?>"
               title="Mostrar todas las alertas">
                <h3><?php echo count($alertas); ?></h3>
                <p>📋 Todas las alertas</p>
            </a>
        </div>
        
        <?php if($filtro): ?>
            <div class="filtro-activo">
                Mostrando solo: <strong><?php echo $tipos_alerta[$filtro]['texto']; ?></strong>
                (<?php echo count($alertas_mostradas); ?>)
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
                                    <?php if($mat['unidades_vencidas'] > 0): ?>
                                        <small class="text-danger">💀 <?php echo (int)$mat['unidades_vencidas']; ?> vencidas · <?php echo (int)$mat['stock_utilizable']; ?> utilizables</small><br>
                                    <?php endif; ?>
                                    <?php if($mat['c_bloqueado']): ?>
                                        <small class="text-danger">🚫 <?php echo (int)$mat['unidades_bloqueadas']; ?> bloqueadas en farmacia · ver lotes en la ficha</small><br>
                                    <?php endif; ?>
                                    <small class="text-muted">
                                        Mín: <?php echo $mat['stock_minimo']; ?> | 
                                        PP: <?php echo $mat['punto_pedido']; ?>
                                    </small>
                                </td>
                                <td class="clasificacion-<?php echo $mat['clasificacion_abc']; ?>">
                                    <?php echo $mat['clasificacion_abc']; ?>
                                </td>
                                <td>
                                    <?php if($mat['vencimiento_lote']): ?>
                                        <?php echo date('d/m/Y', strtotime($mat['vencimiento_lote'])); ?><br>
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
                                        <?php if(tienePermiso('stock.ajuste_individual')): ?>
                                            <a href="movimientos/ajuste_individual.php?id=<?php echo $mat['id_material']; ?>" class="btn btn-sm btn-success" title="Arqueo">🔧</a>
                                        <?php endif; ?>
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