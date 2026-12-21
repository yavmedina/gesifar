<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('reposiciones.gestionar');

require_once '../../config/database.php';
require_once '_comun.php';

// Entrega de la reposición del MES ACTUAL a un servicio.
// Propone lo pendiente (hasta donde alcance el stock utilizable); la farmacia decide cuánto entrega.
// Se puede entregar en partes: el servicio queda Parcial hasta completar el mes.

$database = new Database();
$db = $database->getConnection();

$id_area = (int)($_GET['id_area'] ?? 0);
$periodo = periodoActual();

$stmt = $db->prepare("SELECT rs.*, a.descripcion AS area FROM reposicion_servicio rs JOIN area a ON a.id_area = rs.id_area WHERE rs.id_area = :id");
$stmt->execute([':id' => $id_area]);
$servicio = $stmt->fetch(PDO::FETCH_ASSOC);
if(!$servicio) {
    header("Location: index.php?error=" . urlencode("El servicio no está en las reposiciones"));
    exit();
}

$items = itemsServicio($db, $id_area, $periodo);
$error = '';
$valores = $_POST['entregar'] ?? [];
$observaciones = trim($_POST['observaciones'] ?? '');

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        if(mb_strlen($observaciones) > 500) {
            throw new RuntimeException("Las observaciones no pueden superar los 500 caracteres");
        }
        $cantidades = [];
        foreach($items as $it) {
            $v = trim((string)($valores[$it['id_material']] ?? ''));
            if($v === '' || $v === '0') continue;
            if(!ctype_digit($v) || (int)$v > 99999) {
                throw new RuntimeException("Cantidad no válida para " . $it['nombre']);
            }
            $cantidades[$it['id_material']] = ['cantidad' => (int)$v, 'nombre' => $it['nombre'],
                                               'id_presentacion_material' => $it['id_presentacion_material']];
        }
        if(count($cantidades) == 0) {
            throw new RuntimeException("Indique al menos una cantidad a entregar");
        }

        $db->beginTransaction();
        $egreso = registrarEgresoReposicion($db, $id_area, $periodo, $cantidades, $observaciones);
        $db->commit();

        header("Location: index.php?comprobante=" . $egreso['id_egreso'] . "&msg=" . urlencode("Reposición entregada a " . $servicio['area'] . " (egreso " . $egreso['codigo'] . ")"));
        exit();
    } catch(PDOException $e) {
        if($db->inTransaction()) $db->rollBack();
        error_log("GESIFAR reposiciones/entregar: " . $e->getMessage());
        $error = "No se pudo registrar la entrega. Intente nuevamente y, si el problema sigue, avise al administrador";
    } catch(RuntimeException $e) {
        if($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }
    $items = itemsServicio($db, $id_area, $periodo);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Entregar reposición</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/reposiciones/reposiciones.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>🚚 Reposición de <?php echo nombrePeriodo($periodo); ?></h1>
                    <p><?php echo htmlspecialchars($servicio['area']); ?> · prioridad <?php echo (int)$servicio['prioridad']; ?></p>
                </div>
                <a href="index.php" class="btn btn-secondary">← Volver</a>
            </div>
        </div>

        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" class="form-container">
            <div class="info-box mb-20">
                Se propone lo pendiente del mes, hasta donde alcanza el stock utilizable. Puede cambiar las cantidades
                o dejar en 0 lo que no entrega ahora. Los lotes salen por FIFO, sin vencidos ni bloqueados.
            </div>

            <div class="table-container mb-20">
                <table>
                    <thead>
                        <tr><th>Material</th><th>Presentación</th><th>Por mes</th><th>Ya entregado</th><th>Pendiente</th><th>Stock utilizable</th><th>Entregar</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($items as $it):
                            $pendiente = max(0, $it['cantidad'] - $it['entregado']);
                            $propuesta = $valores[$it['id_material']] ?? min($pendiente, (int)$it['utilizable']);
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($it['codigo'] . ' - ' . $it['nombre']); ?></td>
                                <td><?php echo htmlspecialchars($it['presentacion'] ?? '-'); ?></td>
                                <td><?php echo (int)$it['cantidad']; ?></td>
                                <td><?php echo (int)$it['entregado']; ?></td>
                                <td class="<?php echo $pendiente > 0 ? 'fw-bold' : 'text-success'; ?>"><?php echo $pendiente > 0 ? $pendiente : '✓'; ?></td>
                                <td class="<?php echo $it['utilizable'] < $pendiente ? 'text-danger fw-bold' : ''; ?>"><?php echo (int)$it['utilizable']; ?></td>
                                <td>
                                    <input type="number" class="rep-input-entregar" name="entregar[<?php echo $it['id_material']; ?>]"
                                           value="<?php echo htmlspecialchars((string)$propuesta); ?>" min="0" max="<?php echo (int)$it['utilizable']; ?>" step="1">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="form-group">
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" maxlength="500" placeholder="Ej: Entregado a la jefa de enfermería"><?php echo htmlspecialchars($observaciones); ?></textarea>
            </div>

            <div class="form-actions">
                <a href="index.php" class="btn btn-secondary">Cancelar</a>
                <button type="submit" class="btn btn-success" onclick="return confirm('¿Registrar la entrega? Se descuenta del stock.')">🚚 Registrar entrega</button>
            </div>
        </form>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
