<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('solicitudes.aprobar');

require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if($id == 0) {
    header("Location: index.php");
    exit();
}

// Obtener solicitud
$query = "SELECT * FROM solicitud WHERE id_solicitud = :id AND id_estado = 1";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $id);
$stmt->execute();
$solicitud = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$solicitud) {
    header("Location: index.php?error=Solicitud no encontrada o ya procesada");
    exit();
}

// Obtener items
$query_items = "SELECT 
    d.*,
    m.nombre as material_nombre,
    m.stock_actual,
    m.id_material as mat_id
FROM detalle_solicitud d
LEFT JOIN material m ON d.id_material = m.id_material
WHERE d.id_solicitud = :id
ORDER BY d.numero_item";

$stmt_items = $db->prepare($query_items);
$stmt_items->bindParam(':id', $id);
$stmt_items->execute();
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

$error = '';

// Procesar revisión
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $observaciones_farmacia = trim($_POST['observaciones_farmacia']);
    $items_aprobados = 0;
    $items_rechazados = 0;
    
    try {
        $db->beginTransaction();
        
        // Procesar cada item
        foreach($items as $item) {
            // Un item que no se identificó con un material del sistema no se puede aprobar: no habría qué entregar
            $aprobado = (isset($_POST["aprobado_{$item['id_detalle']}"]) && !empty($item['id_material'])) ? 1 : 0;
            $motivo_rechazo = trim($_POST["motivo_{$item['id_detalle']}"] ?? '');
            if(!$aprobado && empty($item['id_material']) && $motivo_rechazo === '') {
                $motivo_rechazo = 'Material no identificado en el sistema';
            }
            
            if($aprobado) {
                $items_aprobados++;
            } else {
                $items_rechazados++;
            }
            
            $query_upd = "UPDATE detalle_solicitud 
                         SET aprobado = :aprobado, motivo_rechazo = :motivo
                         WHERE id_detalle = :id";
            $stmt_upd = $db->prepare($query_upd);
            $stmt_upd->bindParam(':aprobado', $aprobado);
            $stmt_upd->bindParam(':motivo', $motivo_rechazo);
            $stmt_upd->bindParam(':id', $item['id_detalle']);
            $stmt_upd->execute();
        }
        
        // Determinar estado de la solicitud
        $total_items = count($items);
        if($items_aprobados == $total_items) {
            $nuevo_estado = 2; // Aprobada Total
        } elseif($items_aprobados > 0) {
            $nuevo_estado = 3; // Aprobada Parcial
        } else {
            $nuevo_estado = 4; // Rechazada
        }
        
        // Actualizar solicitud
        $query_sol = "UPDATE solicitud 
                     SET id_estado = :estado,
                         observaciones_farmacia = :obs,
                         usuario_aprobador = :usuario,
                         fecha_aprobacion = NOW()
                     WHERE id_solicitud = :id";
        
        $stmt_sol = $db->prepare($query_sol);
        $stmt_sol->bindParam(':estado', $nuevo_estado);
        $stmt_sol->bindParam(':obs', $observaciones_farmacia);
        $stmt_sol->bindParam(':usuario', $_SESSION['usuario_id']);
        $stmt_sol->bindParam(':id', $id);
        $stmt_sol->execute();
        
        $db->commit();
        
        header("Location: ver.php?id=$id&msg=" . urlencode("Solicitud procesada correctamente"));
        exit();
    } catch(PDOException $e) {
        if($db->inTransaction()) $db->rollBack();
        error_log("GESIFAR solicitudes/revisar: " . $e->getMessage());
        $error = "No se pudo procesar la solicitud. Intente nuevamente y, si el problema sigue, avise al administrador";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Revisar Solicitud</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/solicitudes/solicitudes.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>📝 Revisar Solicitud</h1>
                    <p><?php echo htmlspecialchars($solicitud['codigo_solicitud']); ?> - <?php echo htmlspecialchars($solicitud['nombre_profesional']); ?></p>
                </div>
                <div>
                    <a href="ver.php?id=<?php echo $id; ?>" class="btn btn-secondary">← Volver</a>
                </div>
            </div>
        </div>
        
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="info-box mb-20">
            <strong>ℹ️ Instrucciones:</strong> Marque los items que aprueba. Los no marcados se considerarán rechazados. Indique el motivo de rechazo cuando corresponda.
        </div>
        
        <form method="POST">
            <!-- Items -->
            <?php foreach($items as $item): ?>
                <div class="item-revisar">
                    <div class="item-header">
                        <div>
                            <strong>Item <?php echo $item['numero_item']; ?>: <?php echo htmlspecialchars($item['nombre_solicitado']); ?></strong>
                            <?php if($item['material_nombre']): ?>
                                <br><small class="text-success">✓ <?php echo htmlspecialchars($item['material_nombre']); ?> | Stock: <?php echo $item['stock_actual']; ?></small>
                            <?php else: ?>
                                <br><small class="text-warning">⚠️ No identificado en sistema</small>
                            <?php endif; ?>
                        </div>
                        <div>
                            <strong class="fs-18">Cantidad: <?php echo $item['cantidad_solicitada']; ?></strong>
                        </div>
                    </div>
                    
                    <div class="checkbox-aprobar">
                        <input type="checkbox" name="aprobado_<?php echo $item['id_detalle']; ?>" id="aprobado_<?php echo $item['id_detalle']; ?>" 
                               <?php echo ($item['material_nombre'] && $item['stock_actual'] >= $item['cantidad_solicitada']) ? 'checked' : ''; ?>
                               <?php echo !$item['material_nombre'] ? 'disabled' : ''; ?>>
                        <label for="aprobado_<?php echo $item['id_detalle']; ?>">
                            ✓ Aprobar este item
                        </label>
                    </div>
                    
                    <div class="form-group mt-10">
                        <label>Motivo de rechazo (si no se aprueba)</label>
                        <input type="text" name="motivo_<?php echo $item['id_detalle']; ?>" 
                               placeholder="Ej: Sin stock, Incluido en reposición mensual, No corresponde al servicio">
                    </div>
                </div>
            <?php endforeach; ?>
            
            <!-- Observaciones generales -->
            <div class="form-container">
                <h3>💊 Observaciones de Farmacia</h3>
                <div class="form-group">
                    <textarea name="observaciones_farmacia" rows="3" placeholder="Observaciones generales sobre la solicitud (opcional)"></textarea>
                </div>
            </div>
            
            <!-- Botones -->
            <div class="form-actions mt-30">
                <a href="ver.php?id=<?php echo $id; ?>" class="btn btn-secondary">Cancelar</a>
                <button type="submit" class="btn btn-primary">✅ Confirmar Revisión</button>
            </div>
        </form>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
</body>
</html>