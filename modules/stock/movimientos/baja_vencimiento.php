<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('stock.ajuste');

require_once '../../../config/database.php';

$database = new Database();
$db = $database->getConnection();

// ============================================
// Baja por vencimiento de UN lote.
// La registra una persona cuando retira físicamente las unidades vencidas del estante:
// indica cuántas retiró de verdad, y recién ahí se descuenta del lote y del stock.
// Si encontró menos unidades que las registradas, la diferencia es un faltante
// y se corrige aparte con un ajuste (no se mezcla con el vencimiento).
// ============================================

$id_lote = isset($_GET['id_lote']) ? (int)$_GET['id_lote'] : 0;

$stmt = $db->prepare("SELECT l.*, m.nombre, m.codigo, m.stock_actual,
                             DATEDIFF(CURDATE(), l.fecha_vencimiento) AS dias_vencido
                      FROM lotes_material l
                      JOIN material m ON m.id_material = l.id_material
                      WHERE l.id_lote = :id");
$stmt->execute([':id' => $id_lote]);
$lote = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$lote) {
    header("Location: ../alertas.php?tipo=VENCIDO");
    exit();
}

// Solo lotes vencidos y con unidades
if(!$lote['fecha_vencimiento'] || $lote['dias_vencido'] <= 0 || $lote['cantidad_actual'] <= 0) {
    header("Location: ../ver.php?id=" . $lote['id_material'] . "&error=" . urlencode("Ese lote no está vencido o ya no tiene unidades"));
    exit();
}

$error = '';
$cantidad = (int)$lote['cantidad_actual'];
$observaciones = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $cantidad = (int)($_POST['cantidad'] ?? 0);
    $observaciones = trim($_POST['observaciones'] ?? '');

    if($cantidad < 1 || $cantidad > (int)$lote['cantidad_actual']) {
        $error = "La cantidad retirada debe estar entre 1 y " . (int)$lote['cantidad_actual'];
    } else {
        try {
            $db->beginTransaction();

            // Se bloquean material y lote, y se vuelve a leer: otro usuario pudo cambiarlos
            $stmt = $db->prepare("SELECT stock_actual FROM material WHERE id_material = :id FOR UPDATE");
            $stmt->execute([':id' => $lote['id_material']]);
            $stock = (int)$stmt->fetchColumn();

            $stmt = $db->prepare("SELECT cantidad_actual FROM lotes_material WHERE id_lote = :id FOR UPDATE");
            $stmt->execute([':id' => $id_lote]);
            $en_lote = (int)$stmt->fetchColumn();

            if($cantidad > $en_lote) {
                throw new RuntimeException("El lote cambió mientras tanto: ahora tiene $en_lote unidades");
            }

            // No dejar el stock negativo si el total y los lotes no coinciden
            $descuento = min($cantidad, $stock);

            $stmt = $db->prepare("UPDATE lotes_material SET cantidad_actual = cantidad_actual - :cant WHERE id_lote = :id");
            $stmt->execute([':cant' => $cantidad, ':id' => $id_lote]);

            // El trigger de movimiento_stock actualiza material.stock_actual con stock_posterior
            $usuario = $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];
            $motivo = "Baja por vencimiento del lote " . $lote['lote']
                    . " (venció el " . date('d/m/Y', strtotime($lote['fecha_vencimiento'])) . ")"
                    . ($observaciones !== '' ? ". $observaciones" : "");

            $stmt = $db->prepare("INSERT INTO movimiento_stock (
                    id_material, tipo_movimiento, cantidad, stock_anterior, stock_posterior,
                    fecha, hora, lote, id_lote, motivo, id_personal
                ) VALUES (
                    :material, 'vencimiento', :cant, :ant, :post,
                    CURDATE(), CURTIME(), :lote, :id_lote, :motivo, :usuario
                )");
            $stmt->execute([
                ':material' => $lote['id_material'],
                ':cant' => $descuento,
                ':ant' => $stock,
                ':post' => $stock - $descuento,
                ':lote' => $lote['lote'],
                ':id_lote' => $id_lote,
                ':motivo' => $motivo,
                ':usuario' => $usuario
            ]);

            $db->commit();
            header("Location: ../ver.php?id=" . $lote['id_material'] . "&msg="
                . urlencode("Baja por vencimiento registrada: $cantidad unidades del lote " . $lote['lote']));
            exit();
        } catch(PDOException $e) {
            // Va primero: PDOException hereda de RuntimeException
            if($db->inTransaction()) $db->rollBack();
            error_log("GESIFAR stock/baja_vencimiento: " . $e->getMessage());
            $error = "No se pudo registrar la baja. Intente nuevamente y, si el problema sigue, avise al administrador";
        } catch(RuntimeException $e) {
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
    <title>GESIFAR - Baja por Vencimiento</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>

    <div class="container">
        <div class="confirm-container">
            <div class="icon-warning">💀</div>
            <h1>Baja por vencimiento</h1>

            <?php if($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <div class="entity-info">
                <p><strong>Material:</strong> <?php echo htmlspecialchars(($lote['codigo'] ?? '') . ' - ' . $lote['nombre']); ?></p>
                <p><strong>Lote:</strong> <?php echo htmlspecialchars($lote['lote'] ?? ''); ?></p>
                <p><strong>Venció:</strong> <?php echo date('d/m/Y', strtotime($lote['fecha_vencimiento'])); ?>
                   <span class="text-danger">(hace <?php echo (int)$lote['dias_vencido']; ?> días)</span></p>
                <p><strong>Unidades registradas en el lote:</strong> <?php echo (int)$lote['cantidad_actual']; ?></p>
            </div>

            <div class="warning-box">
                <strong>Registre esto cuando haya retirado físicamente las unidades del estante.</strong>
                Indique cuántas retiró de verdad. Si encontró menos de las registradas,
                la diferencia es un faltante: corríjala aparte con un ajuste de stock.
            </div>

            <form method="POST" action="">
                <div class="form-group">
                    <label>Unidades retiradas <span class="required">*</span></label>
                    <input type="number" name="cantidad" required min="1" max="<?php echo (int)$lote['cantidad_actual']; ?>" step="1"
                           value="<?php echo (int)$cantidad; ?>" class="maxw-140">
                </div>

                <div class="form-group">
                    <label>Observaciones</label>
                    <textarea name="observaciones" rows="2" maxlength="300"
                              placeholder="Ej: Enviado a destrucción, acta N° 123"><?php echo htmlspecialchars($observaciones); ?></textarea>
                </div>

                <div class="actions">
                    <a href="../ver.php?id=<?php echo (int)$lote['id_material']; ?>" class="btn btn-secondary btn-lg">← Cancelar</a>
                    <button type="submit" class="btn btn-danger btn-lg">💀 Registrar Baja</button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
