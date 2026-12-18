<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('solicitudes.ver');

require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if($id == 0) {
    header("Location: index.php");
    exit();
}

// Obtener solicitud
$query = "SELECT 
    s.*,
    e.descripcion as estado_desc,
    u.nombre as aprobador_nombre
FROM solicitud s
JOIN estado_solicitud e ON s.id_estado = e.id_estado
LEFT JOIN usuarios u ON s.usuario_aprobador = u.id_usuario
WHERE s.id_solicitud = :id";

$stmt = $db->prepare($query);
$stmt->bindParam(':id', $id);
$stmt->execute();
$solicitud = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$solicitud) {
    header("Location: index.php?error=" . urlencode("Solicitud no encontrada"));
    exit();
}

// Obtener items
$query_items = "SELECT 
    d.*,
    m.nombre as material_nombre,
    m.stock_actual
FROM detalle_solicitud d
LEFT JOIN material m ON d.id_material = m.id_material
WHERE d.id_solicitud = :id
ORDER BY d.numero_item";

$stmt_items = $db->prepare($query_items);
$stmt_items->bindParam(':id', $id);
$stmt_items->execute();
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Detalle Solicitud</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/solicitudes/solicitudes.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock_detail.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>📋 <?php echo htmlspecialchars($solicitud['codigo_solicitud']); ?></h1>
                    <p>Detalle completo de la solicitud</p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">← Volver</a>
                </div>
            </div>
        </div>
        
        <?php if(!empty($_GET['msg'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_GET['msg']); ?></div>
        <?php endif; ?>
        <?php if(!empty($_GET['error'])): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($_GET['error']); ?></div>
        <?php endif; ?>
        
        <!-- Estado -->
        <div class="mb-20">
            <?php
            $color = 'estado-sol-otro';
            if($solicitud['id_estado'] == 1) $color = 'estado-sol-pendiente';
            if($solicitud['id_estado'] == 2 || $solicitud['id_estado'] == 3) $color = 'estado-sol-aprobada';
            if($solicitud['id_estado'] == 4) $color = 'estado-sol-rechazada';
            if($solicitud['id_estado'] == 5 || $solicitud['id_estado'] == 6) $color = 'estado-sol-entregada';
            ?>
            <span class="estado-sol-badge <?php echo $color; ?>">
                <?php echo htmlspecialchars($solicitud['estado_desc']); ?>
            </span>
        </div>
        
        <!-- Grid de información -->
        <div class="detail-grid">
            <!-- Profesional -->
            <div class="detail-card">
                <h3>👨‍⚕️ Profesional Solicitante</h3>
                <div class="detail-row">
                    <span class="detail-label">Nombre:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($solicitud['nombre_profesional']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">DNI:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($solicitud['dni_profesional']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Servicio:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($solicitud['servicio']); ?></span>
                </div>
            </div>
            
            <!-- Datos de la solicitud -->
            <div class="detail-card">
                <h3>📅 Datos de la Solicitud</h3>
                <div class="detail-row">
                    <span class="detail-label">Fecha:</span>
                    <span class="detail-value"><?php echo date('d/m/Y H:i', strtotime($solicitud['fecha_solicitud'])); ?></span>
                </div>
                <?php if($solicitud['fecha_aprobacion']): ?>
                    <div class="detail-row">
                        <span class="detail-label">Aprobada por:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($solicitud['aprobador_nombre']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Fecha aprobación:</span>
                        <span class="detail-value"><?php echo date('d/m/Y H:i', strtotime($solicitud['fecha_aprobacion'])); ?></span>
                    </div>
                <?php endif; ?>
                <?php if($solicitud['fecha_entrega']): ?>
                    <div class="detail-row">
                        <span class="detail-label">Fecha entrega:</span>
                        <span class="detail-value"><?php echo date('d/m/Y H:i', strtotime($solicitud['fecha_entrega'])); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Observaciones -->
        <?php if($solicitud['observaciones_profesional']): ?>
            <div class="detail-card">
                <h3>📝 Observaciones del Profesional</h3>
                <p><?php echo nl2br(htmlspecialchars($solicitud['observaciones_profesional'])); ?></p>
            </div>
        <?php endif; ?>
        
        <?php if($solicitud['observaciones_farmacia']): ?>
            <div class="detail-card">
                <h3>💊 Observaciones de Farmacia</h3>
                <p><?php echo nl2br(htmlspecialchars($solicitud['observaciones_farmacia'])); ?></p>
            </div>
        <?php endif; ?>
        
        <!-- Items solicitados -->
        <div class="detail-card">
            <h3>📦 Items Solicitados</h3>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Material</th>
                        <th>Pedido</th>
                        <th>Estado</th>
                        <th>Aprobado</th>
                        <th>Entregado</th>
                        <th>Motivo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($items as $item): ?>
                        <tr>
                            <td><?php echo $item['numero_item']; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($item['nombre_solicitado']); ?></strong>
                                <?php if($item['material_nombre']): ?>
                                    <br><small class="text-success">✓ Identificado: <?php echo htmlspecialchars($item['material_nombre']); ?></small>
                                    <br><small class="text-muted">Stock: <?php echo $item['stock_actual']; ?></small>
                                <?php else: ?>
                                    <br><small class="text-warning">⚠️ No identificado en sistema</small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $item['cantidad_solicitada']; ?></td>
                            <td>
                                <?php if($item['aprobado'] === null): ?>
                                    <span class="text-warning">⏳ Pendiente</span>
                                <?php elseif($item['aprobado'] == 1): ?>
                                    <span class="text-success">✓ Aprobado</span>
                                <?php else: ?>
                                    <span class="text-danger">✗ Rechazado</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $item['aprobado'] == 1 ? (int)($item['cantidad_aprobada'] ?? $item['cantidad_solicitada']) : '-'; ?></td>
                            <td>
                                <?php if($item['cantidad_entregada'] > 0): ?>
                                    <strong><?php echo $item['cantidad_entregada']; ?></strong>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($item['motivo_rechazo']): ?>
                                    <small><?php echo htmlspecialchars($item['motivo_rechazo']); ?></small>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Acciones -->
        <div class="actions-bar">
            <?php if($solicitud['id_estado'] == 1 && tienePermiso('solicitudes.validar')): ?>
                <a href="revisar.php?id=<?php echo $id; ?>" class="btn btn-warning">📝 Revisar y Aprobar</a>
            <?php endif; ?>
            
            <?php if(($solicitud['id_estado'] == 2 || $solicitud['id_estado'] == 3) && tienePermiso('solicitudes.entregar')): ?>
                <a href="entregar.php?id=<?php echo $id; ?>" class="btn btn-success">📦 Generar Entrega</a>
            <?php endif; ?>
            
            <?php // Revisada pero no entregada: se puede volver a Pendiente (solo jefe de farmacia / admin) ?>
            <?php if(in_array($solicitud['id_estado'], [2, 3, 4]) && empty($solicitud['id_egreso']) && tienePermiso('solicitudes.revertir')): ?>
                <a href="revertir.php?id=<?php echo $id; ?>" class="btn btn-secondary">↩️ Volver a Pendiente</a>
            <?php endif; ?>
            
            <a href="index.php" class="btn btn-secondary">← Volver</a>
        </div>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
</body>
</html>