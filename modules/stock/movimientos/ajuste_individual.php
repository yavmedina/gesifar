<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('stock.ajuste_individual');

require_once '../../../config/database.php';

// ============================================
// ARQUEO DE STOCK de un material: se cuenta lo que hay físicamente en cada lote
// y el sistema registra la diferencia como ajuste positivo o negativo, POR LOTE.
// Ingresos, egresos y bajas no se hacen acá: tienen su propio circuito
// (Ingreso, Egreso / Entrega de solicitudes, Remitos de devolución).
// ============================================

$database = new Database();
$db = $database->getConnection();

$id = (int)($_GET['id'] ?? 0);

function datosArqueo($db, $id, $bloquear = false) {
    $lock = $bloquear ? ' FOR UPDATE' : '';
    $stmt = $db->prepare("SELECT * FROM material WHERE id_material = :id" . $lock);
    $stmt->execute([':id' => $id]);
    $material = $stmt->fetch(PDO::FETCH_ASSOC);
    if(!$material) return [null, []];

    $stmt = $db->prepare("SELECT id_lote, lote, fecha_vencimiento, cantidad_actual, bloqueado,
                                 (fecha_vencimiento < CURDATE()) AS vencido
                          FROM lotes_material
                          WHERE id_material = :id AND cantidad_actual > 0
                          ORDER BY fecha_vencimiento ASC, id_lote ASC" . $lock);
    $stmt->execute([':id' => $id]);
    $lotes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Unidades que el sistema tiene sin lote asignado (stock cargado antes de manejar lotes)
    $sin_lote = (int)$material['stock_actual'] - array_sum(array_column($lotes, 'cantidad_actual'));
    if($sin_lote != 0) {
        $lotes[] = ['id_lote' => 0, 'lote' => null, 'fecha_vencimiento' => null,
                    'cantidad_actual' => $sin_lote, 'bloqueado' => 0, 'vencido' => 0];
    }
    return [$material, $lotes];
}

list($material, $lotes) = datosArqueo($db, $id);

if(!$material) {
    header("Location: ../index.php?error=" . urlencode("Material no encontrado"));
    exit();
}

$error = '';
$contados = $_POST['contado'] ?? [];
$motivo = trim($_POST['motivo'] ?? '');

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        if(mb_strlen($motivo) < 10 || mb_strlen($motivo) > 500) {
            throw new RuntimeException("Indique el motivo del arqueo (entre 10 y 500 caracteres)");
        }

        $db->beginTransaction();
        // Se vuelve a leer todo bloqueado: lo que se compara es el stock del sistema en este momento
        list($material, $lotes) = datosArqueo($db, $id, true);

        $stock = (int)$material['stock_actual'];
        $usuario = $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];
        $diferencias = 0;

        $stmt_lote = $db->prepare("UPDATE lotes_material SET cantidad_actual = :cant WHERE id_lote = :id");
        // El trigger de movimiento_stock actualiza material.stock_actual con stock_posterior
        $stmt_mov = $db->prepare("INSERT INTO movimiento_stock (
                id_material, tipo_movimiento, cantidad, stock_anterior, stock_posterior,
                fecha, hora, lote, id_lote, motivo, id_personal
            ) VALUES (
                :material, :tipo, :cant, :ant, :post, CURDATE(), CURTIME(), :lote, :id_lote, :motivo, :usuario
            )");

        foreach($lotes as $l) {
            $clave = (string)$l['id_lote'];
            $valor = trim((string)($contados[$clave] ?? ''));
            if($valor === '') continue;   // fila no contada: no se toca

            if(!ctype_digit($valor) || (int)$valor > 999999) {
                throw new RuntimeException("La cantidad contada debe ser un número entero de 0 en adelante"
                    . ($l['lote'] ? " (lote " . $l['lote'] . ")" : " (sin lote)"));
            }
            $contado = (int)$valor;
            $sistema = (int)$l['cantidad_actual'];
            $diferencia = $contado - $sistema;
            if($diferencia == 0) continue;

            if($l['id_lote'] > 0) {
                $stmt_lote->execute([':cant' => $contado, ':id' => $l['id_lote']]);
            }
            $stmt_mov->execute([
                ':material' => $id,
                ':tipo' => $diferencia > 0 ? 'ajuste_positivo' : 'ajuste_negativo',
                ':cant' => abs($diferencia),
                ':ant' => $stock,
                ':post' => $stock + $diferencia,
                ':lote' => $l['lote'],
                ':id_lote' => $l['id_lote'] ?: null,
                ':motivo' => mb_substr("Arqueo: $motivo (sistema $sistema, contado $contado)", 0, 500),
                ':usuario' => $usuario
            ]);
            $stock += $diferencia;
            $diferencias++;
        }

        if($stock < 0) {
            throw new RuntimeException("El arqueo dejaría el stock en negativo. Revise las cantidades");
        }
        if($diferencias == 0) {
            throw new RuntimeException("No hay diferencias entre lo contado y el sistema: no se registró ningún ajuste");
        }

        $db->commit();
        header("Location: ../ver.php?id=$id&msg=" . urlencode("Arqueo registrado: $diferencias ajuste(s). Stock actual: $stock unidades"));
        exit();
    } catch(PDOException $e) {
        // Va primero: PDOException hereda de RuntimeException
        if($db->inTransaction()) $db->rollBack();
        error_log("GESIFAR arqueo de stock: " . $e->getMessage());
        $error = "No se pudo registrar el arqueo. Intente nuevamente y, si el problema sigue, avise al administrador";
    } catch(RuntimeException $e) {
        if($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }
    list($material, $lotes) = datosArqueo($db, $id);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Arqueo de Stock</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock_arqueo.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>🔧 Arqueo de Stock</h1>
                    <p><?php echo htmlspecialchars($material['codigo'] . ' - ' . $material['nombre']); ?> · Stock en sistema: <strong><?php echo (int)$material['stock_actual']; ?></strong> unidades</p>
                </div>
                <div>
                    <a href="../ver.php?id=<?php echo $id; ?>" class="btn btn-secondary">← Volver a la ficha</a>
                </div>
            </div>
        </div>
        
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <div class="form-container">
            <div class="info-box mb-20">
                Cuente lo que hay físicamente en cada lote y cargue la cantidad. Las filas que deje vacías no se modifican.
                Cada diferencia se registra como <strong>ajuste positivo o negativo</strong> de ese lote.
                Para entregar, recibir o devolver material use Ingreso, Egreso o Remitos.
            </div>
            
            <?php if(count($lotes) == 0): ?>
                <p class="text-muted">Este material no tiene stock en el sistema.</p>
            <?php else: ?>
            <form method="POST">
                <div class="table-container mb-20">
                    <table class="tabla-arqueo">
                        <thead>
                            <tr><th>Lote</th><th>Vencimiento</th><th>Estado</th><th>Sistema</th><th>Contado</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($lotes as $l): $clave = (string)$l['id_lote']; ?>
                                <tr>
                                    <td><strong><?php echo $l['lote'] !== null ? htmlspecialchars($l['lote']) : '<em>Sin lote</em>'; ?></strong></td>
                                    <td><?php echo $l['fecha_vencimiento'] ? date('d/m/Y', strtotime($l['fecha_vencimiento'])) : '-'; ?></td>
                                    <td>
                                        <?php if($l['bloqueado']): ?><span class="text-danger fw-bold">🚫 Bloqueado</span>
                                        <?php elseif($l['vencido']): ?><span class="text-danger fw-bold">✗ Vencido</span>
                                        <?php elseif($l['id_lote'] == 0): ?><span class="text-muted">Stock cargado sin lote</span>
                                        <?php else: ?><span class="text-success">✓ Vigente</span><?php endif; ?>
                                    </td>
                                    <td><?php echo (int)$l['cantidad_actual']; ?></td>
                                    <td>
                                        <input type="number" name="contado[<?php echo $clave; ?>]" min="0" max="999999" step="1"
                                               class="input-contado" value="<?php echo htmlspecialchars($contados[$clave] ?? ''); ?>">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="form-group">
                    <label>Motivo <span class="required">*</span></label>
                    <textarea name="motivo" rows="3" required minlength="10" maxlength="500"
                              placeholder="Ej: Recuento mensual del 20/12 - una caja rota en el depósito"><?php echo htmlspecialchars($motivo); ?></textarea>
                </div>
                
                <div class="form-actions">
                    <a href="../ver.php?id=<?php echo $id; ?>" class="btn btn-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-warning">🔧 Registrar arqueo</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>
    
    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
