<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Obtener materiales SIN STOCK
$query = "SELECT 
    m.*,
    CASE 
        WHEN m.tipo = 'medicamento' THEN '💊'
        WHEN m.tipo = 'insumo' THEN '🔧'
        ELSE '📦'
    END as icono,
    -- Último lote recibido (los lotes están en lotes_material; material.lote es una columna vieja que no se usa)
    (SELECT l.lote FROM lotes_material l
      WHERE l.id_material = m.id_material
      ORDER BY l.fecha_ingreso DESC, l.id_lote DESC LIMIT 1) AS ultimo_lote,
    (SELECT l.fecha_vencimiento FROM lotes_material l
      WHERE l.id_material = m.id_material
      ORDER BY l.fecha_ingreso DESC, l.id_lote DESC LIMIT 1) AS ultimo_vencimiento
FROM material m
WHERE m.activo = 1 AND m.stock_actual = 0
ORDER BY m.tipo, m.nombre";

$stmt = $db->query($query);
$materiales = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($materiales);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Materiales Sin Stock</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>🚫 Materiales Sin Stock</h1>
                    <p>Materiales agotados que necesitan reposición</p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">← Volver al Stock</a>
                </div>
            </div>
        </div>
        
        <?php if(isset($_GET['msg'])): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($_GET['msg']); ?>
            </div>
        <?php endif; ?>
        
        <div class="alert alert-error">
            <strong>Total de materiales sin stock:</strong> <?php echo $total; ?>
        </div>
        
        <!-- Tabla -->
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Material</th>
                        <th>Tipo</th>
                        <th>Clasificación ABC</th>
                        <th>Último Lote</th>
                        <th>Vencimiento</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($materiales) > 0): ?>
                        <?php foreach($materiales as $material): ?>
                            <tr class="row-danger">
                                <td><strong><?php echo htmlspecialchars($material['codigo'] ?? ''); ?></strong></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($material['nombre'] ?? ''); ?></strong>
                                    <?php if(!empty($material['nombre_comercial'])): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($material['nombre_comercial'] ?? ''); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $material['icono']; ?> <?php echo ucfirst($material['tipo']); ?></td>
                                <td>
                                    <span class="clasificacion-<?php echo $material['clasificacion_abc']; ?>">
                                        <?php echo $material['clasificacion_abc']; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($material['ultimo_lote'] ?? '') ?: '-'; ?></td>
                                <td>
                                    <?php if($material['ultimo_vencimiento']): ?>
                                        <?php echo date('d/m/Y', strtotime($material['ultimo_vencimiento'])); ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="ver.php?id=<?php echo $material['id_material']; ?>" class="btn btn-sm btn-info" title="Ver">👁️ Ver</a>
                                        
                                        <?php if(tienePermiso('stock.ingreso')): ?>
                                            <a href="movimientos/ingreso.php?id_material=<?php echo $material['id_material']; ?>" class="btn btn-sm btn-primary" title="Ingresar Stock">📦 Ingresar</a>
                                        <?php endif; ?>
                                        
                                        <?php if(tienePermiso('stock.eliminar')): ?>
                                            <a href="alta/eliminar.php?id=<?php echo $material['id_material']; ?>" class="btn btn-sm btn-danger" title="Eliminar" onclick="return confirm('¿Desactivar este material?')">🗑️ Eliminar</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td class="empty-message" colspan="7">
                                ✅ ¡Excelente! No hay materiales sin stock
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <div class="mt-20">
            <a href="index.php" class="btn btn-secondary">← Volver al Stock</a>
        </div>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
</body>
</html>