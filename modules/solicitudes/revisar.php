<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('solicitudes.validar');  // el permiso que existe en la tabla permisos

require_once '../../config/database.php';
require_once '../../includes/stock.php';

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
    " . sqlUnidadesVencidas('m') . " AS unidades_vencidas,
    " . sqlUnidadesBloqueadas('m') . " AS unidades_bloqueadas,
    " . sqlStockUtilizable('m') . " AS stock_utilizable,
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
    $items_reducidos = 0;
    
    // 1) Validar todo antes de grabar: cada item aprobado necesita una cantidad
    //    entre 1 y el menor valor entre lo pedido y el stock disponible
    $decisiones = [];
    foreach($items as $item) {
        $idd = $item['id_detalle'];
        // Un item que no se identificó con un material del sistema no se puede aprobar: no habría qué entregar
        $aprobado = (isset($_POST["aprobado_$idd"]) && !empty($item['id_material'])) ? 1 : 0;
        $motivo = trim($_POST["motivo_$idd"] ?? '');
        $cant_aprobada = null;
        
        if($aprobado) {
            $cant_aprobada = (int)($_POST["cantidad_aprobada_$idd"] ?? 0);
            // Tope por stock UTILIZABLE: las unidades de lotes vencidos no se pueden entregar
            $tope = min((int)$item['cantidad_solicitada'], (int)$item['stock_utilizable']);
            if($tope < 1) {
                $error = "Item " . $item['numero_item'] . ": no hay stock disponible, no se puede aprobar";
                break;
            }
            if($cant_aprobada < 1 || $cant_aprobada > $tope) {
                $error = "Item " . $item['numero_item'] . ": la cantidad aprobada debe estar entre 1 y " . $tope;
                break;
            }
            $items_aprobados++;
            if($cant_aprobada < (int)$item['cantidad_solicitada']) {
                $items_reducidos++;
            }
        } elseif(empty($item['id_material']) && $motivo === '') {
            $motivo = 'Material no identificado en el sistema';
        }
        
        $decisiones[] = ['id' => $idd, 'aprobado' => $aprobado, 'cantidad' => $cant_aprobada, 'motivo' => $motivo];
    }
    
    if(!$error) try {
        $db->beginTransaction();
        
        // 2) Grabar la decisión de cada item
        $stmt_upd = $db->prepare("UPDATE detalle_solicitud
                                  SET aprobado = :aprobado, cantidad_aprobada = :cantidad, motivo_rechazo = :motivo
                                  WHERE id_detalle = :id");
        foreach($decisiones as $d) {
            $stmt_upd->bindValue(':aprobado', $d['aprobado'], PDO::PARAM_INT);
            $stmt_upd->bindValue(':cantidad', $d['cantidad'], $d['cantidad'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt_upd->bindValue(':motivo', $d['motivo'] !== '' ? $d['motivo'] : null);
            $stmt_upd->bindValue(':id', $d['id'], PDO::PARAM_INT);
            $stmt_upd->execute();
        }
        
        // Estado: Total solo si se aprobó todo y por la cantidad pedida;
        // si se rechazó algún item o se aprobó menos cantidad, es Parcial
        $total_items = count($items);
        if($items_aprobados == $total_items && $items_reducidos == 0) {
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
        
        <?php if($solicitud['observaciones_profesional']): ?>
            <div class="warning-box mb-20">
                <strong>💬 Observaciones del solicitante:</strong><br>
                <?php echo nl2br(htmlspecialchars($solicitud['observaciones_profesional'])); ?>
            </div>
        <?php endif; ?>
        
        <div class="info-box mb-20">
            <strong>ℹ️ Instrucciones:</strong> Marque los items que aprueba e indique la cantidad a entregar (puede ser menor a la pedida). Los no marcados se consideran rechazados. Indique el motivo si rechaza o entrega menos.
        </div>
        
        <form method="POST">
            <!-- Items -->
            <?php foreach($items as $item): ?>
                <div class="item-revisar">
                    <div class="item-header">
                        <div>
                            <strong>Item <?php echo $item['numero_item']; ?>: <?php echo htmlspecialchars($item['nombre_solicitado']); ?></strong>
                            <?php if($item['material_nombre']): ?>
                                <br><small class="text-success">✓ <?php echo htmlspecialchars($item['material_nombre']); ?> | Stock utilizable: <?php echo (int)$item['stock_utilizable']; ?></small>
                                <?php if($item['unidades_vencidas'] > 0): ?>
                                    <br><small class="text-danger">💀 <?php echo (int)$item['unidades_vencidas']; ?> unidades vencidas en stock: no se pueden entregar</small>
                                <?php endif; ?>
                                <?php if($item['unidades_bloqueadas'] > 0): ?>
                                    <br><small class="text-danger">🚫 <?php echo (int)$item['unidades_bloqueadas']; ?> unidades bloqueadas en stock: no se pueden entregar</small>
                                <?php endif; ?>
                            <?php else: ?>
                                <br><small class="text-warning">⚠️ No identificado en sistema</small>
                            <?php endif; ?>
                        </div>
                        <div>
                            <strong class="fs-18">Cantidad: <?php echo $item['cantidad_solicitada']; ?></strong>
                        </div>
                    </div>
                    
                    <?php
                    // Tope: lo pedido, o el stock utilizable si no alcanza (sin unidades vencidas)
                    $stock_item = (int)$item['stock_utilizable'];
                    $tope = min((int)$item['cantidad_solicitada'], $stock_item);
                    $se_puede_aprobar = $item['material_nombre'] && $tope >= 1;
                    ?>
                    <div class="checkbox-aprobar">
                        <input type="checkbox" name="aprobado_<?php echo $item['id_detalle']; ?>" id="aprobado_<?php echo $item['id_detalle']; ?>" 
                               <?php echo $se_puede_aprobar ? 'checked' : 'disabled'; ?>>
                        <label for="aprobado_<?php echo $item['id_detalle']; ?>">
                            ✓ Aprobar este item
                        </label>
                    </div>
                    
                    <?php if($se_puede_aprobar): ?>
                        <div class="form-group mt-10">
                            <label>A entregar (stock disponible)</label>
                            <div class="cantidad-stock">
                                <input type="number" name="cantidad_aprobada_<?php echo $item['id_detalle']; ?>"
                                       min="1" max="<?php echo $tope; ?>" step="1" value="<?php echo $tope; ?>"
                                       title="Entre 1 y <?php echo $tope; ?>">
                                <?php if($stock_item >= (int)$item['cantidad_solicitada']): ?>
                                    <span class="text-muted">(<?php echo $stock_item; ?> disponibles)</span>
                                <?php else: ?>
                                    <span class="text-danger">(<?php echo $stock_item; ?> disponibles, insuficiente para esta solicitud)</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php elseif($item['material_nombre']): ?>
                        <p class="text-danger mt-10">Sin stock disponible: no se puede aprobar. Indique el motivo.</p>
                    <?php endif; ?>
                    
                    <div class="form-group mt-10">
                        <label>Motivo (si rechaza o entrega menos)</label>
                        <input type="text" name="motivo_<?php echo $item['id_detalle']; ?>" maxlength="200"
                               placeholder="Ej: Sin stock, Se entrega el resto en 5 días, No corresponde al servicio">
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