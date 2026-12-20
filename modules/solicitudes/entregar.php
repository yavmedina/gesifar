<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('solicitudes.entregar');

require_once '../../config/database.php';
require_once '../../includes/stock.php';

$database = new Database();
$db = $database->getConnection();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if($id == 0) {
    header("Location: index.php");
    exit();
}

// Obtener solicitud aprobada
$query = "SELECT * FROM solicitud WHERE id_solicitud = :id AND id_estado IN (2,3)";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $id);
$stmt->execute();
$solicitud = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$solicitud) {
    header("Location: index.php?error=Solicitud no encontrada o no aprobada");
    exit();
}

// Obtener items aprobados
$query_items = "SELECT 
    d.*,
    m.nombre as material_nombre,
    m.stock_actual,
    " . sqlUnidadesVencidas('m') . " AS unidades_vencidas,
    " . sqlUnidadesBloqueadas('m') . " AS unidades_bloqueadas,
    " . sqlStockUtilizable('m') . " AS stock_utilizable
FROM detalle_solicitud d
JOIN material m ON d.id_material = m.id_material
WHERE d.id_solicitud = :id AND d.aprobado = 1
ORDER BY d.numero_item";

$stmt_items = $db->prepare($query_items);
$stmt_items->bindParam(':id', $id);
$stmt_items->execute();
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

if(count($items) == 0) {
    header("Location: ver.php?id=$id&error=" . urlencode("No hay items aprobados para entregar"));
    exit();
}

// Obtener áreas
$areas = $db->query("SELECT * FROM area WHERE activo = 1 ORDER BY descripcion")->fetchAll(PDO::FETCH_ASSOC);

$error = '';

// Procesar entrega
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id_area = (int)$_POST['id_area'];
    $observaciones = trim($_POST['observaciones']);
    
    if($id_area == 0) {
        $error = "Debe seleccionar un área destino";
    } else {
        try {
            $db->beginTransaction();
            
            // Generar código de egreso
            $query_last = "SELECT codigo_egreso FROM egreso_stock ORDER BY id_egreso DESC LIMIT 1";
            $stmt_last = $db->query($query_last);
            $last = $stmt_last->fetch(PDO::FETCH_ASSOC);
            
            if($last) {
                $num = (int)substr($last['codigo_egreso'], 4) + 1;
                $codigo = 'EGR-' . str_pad($num, 6, '0', STR_PAD_LEFT);
            } else {
                $codigo = 'EGR-000001';
            }
            
            // Insertar cabecera de egreso
            $obs_egreso = "Entrega SOLPED " . $solicitud['codigo_solicitud'];
            if($observaciones) $obs_egreso .= " - " . $observaciones;
            
            $query_egr = "INSERT INTO egreso_stock (
                codigo_egreso, fecha_egreso, id_area_destino, observaciones, total_items, usuario_registro
            ) VALUES (
                :codigo, CURDATE(), :area, :obs, :total, :usuario
            )";
            
            $total_items = count($items);
            $stmt_egr = $db->prepare($query_egr);
            $stmt_egr->bindParam(':codigo', $codigo);
            $stmt_egr->bindParam(':area', $id_area);
            $stmt_egr->bindParam(':obs', $obs_egreso);
            $stmt_egr->bindParam(':total', $total_items);
            $usuario_egreso = $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];
            $stmt_egr->bindParam(':usuario', $usuario_egreso);
            $stmt_egr->execute();
            
            $id_egreso = $db->lastInsertId();
            
            // Procesar cada item (mismo esquema que el módulo Egresos de stock:
            // el stock se descuenta registrando el movimiento; el trigger de movimiento_stock actualiza material.stock_actual)
            $usuario = $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];
            
            foreach($items as $item) {
                // Se entrega lo aprobado (si es una solicitud anterior a este cambio, lo pedido)
                $cantidad = (int)($item['cantidad_aprobada'] ?? $item['cantidad_solicitada']);
                
                // Stock actual, bloqueando la fila hasta terminar la transacción
                $stmt_stock = $db->prepare("SELECT stock_actual, " . sqlUnidadesVencidas('m') . " AS vencidas,
                                                   " . sqlUnidadesBloqueadas('m') . " AS bloqueadas
                                            FROM material m WHERE m.id_material = :id FOR UPDATE");
                $stmt_stock->execute([':id' => $item['id_material']]);
                $fila_stock = $stmt_stock->fetch(PDO::FETCH_ASSOC);
                $stock = (int)$fila_stock['stock_actual'];
                // Las unidades de lotes vencidos o bloqueados no se pueden entregar
                $utilizable = max(0, $stock - (int)$fila_stock['vencidas'] - (int)$fila_stock['bloqueadas']);
                
                if($utilizable < $cantidad) {
                    $no_entregables = [];
                    if((int)$fila_stock['vencidas'] > 0) $no_entregables[] = (int)$fila_stock['vencidas'] . " vencidas";
                    if((int)$fila_stock['bloqueadas'] > 0) $no_entregables[] = (int)$fila_stock['bloqueadas'] . " bloqueadas";
                    throw new RuntimeException("Stock insuficiente de " . $item['material_nombre'] . ": hay $utilizable utilizables"
                        . ($no_entregables ? " (" . implode(' y ', $no_entregables) . " no se entregan)" : "")
                        . " y se necesitan $cantidad");
                }
                
                // Detalle del egreso (la solicitud no indica presentación: queda NULL)
                $stmt_det = $db->prepare("INSERT INTO detalle_egreso_stock (id_egreso, id_material, id_presentacion_material, cantidad_unidades)
                                          VALUES (:egreso, :material, NULL, :cant)");
                $stmt_det->execute([':egreso' => $id_egreso, ':material' => $item['id_material'], ':cant' => $cantidad]);
                
                // Lotes FIFO: primero lo que vence antes
                // Lotes FIFO, SIN los vencidos ni los bloqueados: nunca se entrega un lote con fecha pasada o no conforme
                $stmt_lotes = $db->prepare("SELECT id_lote, lote, cantidad_actual FROM lotes_material
                                            WHERE id_material = :material AND cantidad_actual > 0 AND bloqueado = 0
                                              AND (fecha_vencimiento IS NULL OR fecha_vencimiento >= CURDATE())
                                            ORDER BY fecha_vencimiento ASC, id_lote ASC");
                $stmt_lotes->execute([':material' => $item['id_material']]);
                $lotes = $stmt_lotes->fetchAll(PDO::FETCH_ASSOC);
                
                // Cada porción sale de un lote: un movimiento por lote, con su stock anterior y posterior
                $porciones = [];
                $restante = $cantidad;
                foreach($lotes as $lote) {
                    if($restante <= 0) break;
                    $cant_lote = min($restante, (int)$lote['cantidad_actual']);
                    $porciones[] = ['id_lote' => $lote['id_lote'], 'lote' => $lote['lote'], 'cant' => $cant_lote];
                    $restante -= $cant_lote;
                }
                if($restante > 0) {
                    // El stock alcanza pero los lotes no lo cubren: sale sin lote asignado
                    $porciones[] = ['id_lote' => null, 'lote' => null, 'cant' => $restante];
                }
                
                $stmt_upd_lote = $db->prepare("UPDATE lotes_material SET cantidad_actual = cantidad_actual - :cant WHERE id_lote = :lote");
                $stmt_mov = $db->prepare("INSERT INTO movimiento_stock (
                        id_material, tipo_movimiento, cantidad, stock_anterior, stock_posterior,
                        fecha, hora, lote, id_lote, motivo, id_personal, id_solicitud, id_area
                    ) VALUES (
                        :material, 'egreso', :cant, :ant, :post,
                        CURDATE(), CURTIME(), :lote, :id_lote, :motivo, :usuario, :solicitud, :area
                    )");
                
                foreach($porciones as $por) {
                    if($por['id_lote'] !== null) {
                        $stmt_upd_lote->execute([':cant' => $por['cant'], ':lote' => $por['id_lote']]);
                    }
                    $stmt_mov->execute([
                        ':material' => $item['id_material'],
                        ':cant' => $por['cant'],
                        ':ant' => $stock,
                        ':post' => $stock - $por['cant'],
                        ':lote' => $por['lote'],
                        ':id_lote' => $por['id_lote'],
                        ':motivo' => "Entrega " . $solicitud['codigo_solicitud'] . " ($codigo)",
                        ':usuario' => $usuario,
                        ':solicitud' => $id,
                        ':area' => $id_area   // dónde quedó el lote (para un retiro posterior)
                    ]);
                    $stock -= $por['cant'];
                }
                
                // Stock del área destino
                $stmt_area = $db->prepare("INSERT INTO stock_area (id_material, id_area, cantidad) VALUES (:material, :area, :cant)
                                           ON DUPLICATE KEY UPDATE cantidad = cantidad + :cant2");
                $stmt_area->execute([':material' => $item['id_material'], ':area' => $id_area, ':cant' => $cantidad, ':cant2' => $cantidad]);
                
                // Item de la solicitud
                $stmt_upd_item = $db->prepare("UPDATE detalle_solicitud SET cantidad_entregada = :cant WHERE id_detalle = :id");
                $stmt_upd_item->execute([':cant' => $cantidad, ':id' => $item['id_detalle']]);
            }
            
            // Actualizar solicitud
            // Entregada Total solo si TODOS los items se entregaron por la cantidad pedida
            $stmt_falt = $db->prepare("SELECT COUNT(*) FROM detalle_solicitud
                                       WHERE id_solicitud = :id
                                         AND NOT (aprobado = 1 AND cantidad_entregada >= cantidad_solicitada)");
            $stmt_falt->execute([':id' => $id]);
            $items_incompletos = (int)$stmt_falt->fetchColumn();
            
            $nuevo_estado = ($items_incompletos == 0) ? 5 : 6; // 5=Entregada Total, 6=Entregada Parcial
            
            $query_upd_sol = "UPDATE solicitud 
                             SET id_estado = :estado, 
                                 id_egreso = :egreso,
                                 fecha_entrega = NOW()
                             WHERE id_solicitud = :id";
            $stmt_upd_sol = $db->prepare($query_upd_sol);
            $stmt_upd_sol->bindParam(':estado', $nuevo_estado);
            $stmt_upd_sol->bindParam(':egreso', $id_egreso);
            $stmt_upd_sol->bindParam(':id', $id);
            $stmt_upd_sol->execute();
            
            $db->commit();
            
            header("Location: ver.php?id=$id&msg=" . urlencode("Entrega realizada correctamente - Egreso: $codigo"));
            exit();
        } catch(PDOException $e) {
            // Va primero: PDOException hereda de RuntimeException
            if($db->inTransaction()) $db->rollBack();
            error_log("GESIFAR solicitudes/entregar: " . $e->getMessage());
            $error = "No se pudo registrar la entrega. Intente nuevamente y, si el problema sigue, avise al administrador";
        } catch(RuntimeException $e) {
            // Error esperable (por ejemplo, stock insuficiente): se muestra tal cual
            if($db->inTransaction()) $db->rollBack();
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Entregar Solicitud</title>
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
                    <h1>📦 Generar Entrega</h1>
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
        
        <!-- Items a entregar -->
        <div class="form-container">
            <h3>Items Aprobados para Entrega</h3>
            <table>
                <thead>
                    <tr>
                        <th>Material</th>
                        <th>Pedido</th>
                        <th>A entregar</th>
                        <th>Stock Disponible</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($items as $item): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($item['material_nombre']); ?></strong></td>
                            <?php $a_entregar = (int)($item['cantidad_aprobada'] ?? $item['cantidad_solicitada']); ?>
                            <td><?php echo $item['cantidad_solicitada']; ?></td>
                            <td><strong><?php echo $a_entregar; ?></strong></td>
                            <td>
                                <?php if($item['stock_utilizable'] >= $a_entregar): ?>
                                    <span class="text-success">✓ <?php echo (int)$item['stock_utilizable']; ?></span>
                                <?php else: ?>
                                    <span class="text-danger">⚠️ <?php echo (int)$item['stock_utilizable']; ?> (Insuficiente)</span>
                                <?php endif; ?>
                                <?php if($item['unidades_vencidas'] > 0): ?>
                                    <br><small class="text-danger">💀 <?php echo (int)$item['unidades_vencidas']; ?> vencidas, no se entregan</small>
                                <?php endif; ?>
                                <?php if($item['unidades_bloqueadas'] > 0): ?>
                                    <br><small class="text-danger">🚫 <?php echo (int)$item['unidades_bloqueadas']; ?> bloqueadas, no se entregan</small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Formulario de entrega -->
        <form method="POST" class="form-container">
            <h3>Datos de la Entrega</h3>
            
            <div class="form-group">
                <label>Área Destino <span class="required">*</span></label>
                <select name="id_area" required>
                    <option value="">Seleccione...</option>
                    <?php foreach($areas as $area): ?>
                        <option value="<?php echo $area['id_area']; ?>" <?php echo ($area['descripcion'] == $solicitud['servicio']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($area['descripcion']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Observaciones</label>
                <textarea name="observaciones" rows="3" placeholder="Información adicional sobre la entrega (opcional)"></textarea>
            </div>
            
            <div class="info-box">
                <strong>ℹ️ Nota:</strong> Se generará un egreso automático vinculado a esta solicitud. Los materiales se descontarán del stock usando el método FIFO (primero en vencer, primero en salir).
            </div>
            
            <div class="form-actions">
                <a href="ver.php?id=<?php echo $id; ?>" class="btn btn-secondary">Cancelar</a>
                <button type="submit" class="btn btn-success">✅ Generar Egreso y Entregar</button>
            </div>
        </form>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
</body>
</html>