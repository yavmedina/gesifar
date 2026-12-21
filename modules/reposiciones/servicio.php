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

// Plan mensual de un servicio: qué materiales recibe y cuántos por mes.
// No lleva lote ni marca: es un pedido fijo ("4 cajas de guantes M por mes").

$database = new Database();
$db = $database->getConnection();

$id_area = (int)($_GET['id_area'] ?? 0);
$stmt = $db->prepare("SELECT rs.*, a.descripcion AS area FROM reposicion_servicio rs JOIN area a ON a.id_area = rs.id_area WHERE rs.id_area = :id");
$stmt->execute([':id' => $id_area]);
$servicio = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$servicio) {
    header("Location: index.php?error=" . urlencode("El servicio no está en las reposiciones"));
    exit();
}

$error = '';
$mensaje = $_GET['msg'] ?? '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $accion = $_POST['accion'] ?? '';
    try {
        if($accion == 'agregar') {
            // El valor elegido es "id_material:id_presentacion_material" (la presentación es opcional)
            list($id_material, $id_pres) = array_map('intval', explode(':', ($_POST['material'] ?? '') . ':'));
            $cantidad = (int)($_POST['cantidad'] ?? 0);

            $stmt = $db->prepare("SELECT nombre FROM material WHERE id_material = :id AND activo = 1");
            $stmt->execute([':id' => $id_material]);
            $nombre = $stmt->fetchColumn();
            if(!$nombre) {
                throw new RuntimeException("Seleccione un material");
            }
            if($id_pres) {
                $stmt = $db->prepare("SELECT COUNT(*) FROM presentacion_material WHERE id_presentacion_material = :p AND id_material = :m AND activo = 1");
                $stmt->execute([':p' => $id_pres, ':m' => $id_material]);
                if($stmt->fetchColumn() == 0) throw new RuntimeException("Presentación no válida para $nombre");
            }
            if($cantidad < 1 || $cantidad > 99999) {
                throw new RuntimeException("La cantidad por mes debe estar entre 1 y 99999");
            }
            $stmt = $db->prepare("SELECT COUNT(*) FROM reposicion_item WHERE id_area = :a AND id_material = :m");
            $stmt->execute([':a' => $id_area, ':m' => $id_material]);
            if($stmt->fetchColumn() > 0) {
                throw new RuntimeException("$nombre ya está en el plan de este servicio: cambie su cantidad en la tabla");
            }
            $db->prepare("INSERT INTO reposicion_item (id_area, id_material, id_presentacion_material, cantidad) VALUES (:a, :m, :p, :c)")
               ->execute([':a' => $id_area, ':m' => $id_material, ':p' => $id_pres ?: null, ':c' => $cantidad]);
            header("Location: servicio.php?id_area=$id_area&msg=" . urlencode("$nombre agregado"));
            exit();
        }

        if($accion == 'cantidad') {
            $cantidad = (int)($_POST['cantidad'] ?? 0);
            if($cantidad < 1 || $cantidad > 99999) {
                throw new RuntimeException("La cantidad por mes debe estar entre 1 y 99999");
            }
            $db->prepare("UPDATE reposicion_item SET cantidad = :c WHERE id_item = :i AND id_area = :a")
               ->execute([':c' => $cantidad, ':i' => (int)($_POST['id_item'] ?? 0), ':a' => $id_area]);
            header("Location: servicio.php?id_area=$id_area&msg=" . urlencode("Cantidad actualizada"));
            exit();
        }

        if($accion == 'quitar') {
            $db->prepare("DELETE FROM reposicion_item WHERE id_item = :i AND id_area = :a")
               ->execute([':i' => (int)($_POST['id_item'] ?? 0), ':a' => $id_area]);
            header("Location: servicio.php?id_area=$id_area&msg=" . urlencode("Material quitado del plan"));
            exit();
        }

        if($accion == 'quitar_servicio') {
            // Sale del plan (con sus ítems). Las entregas ya hechas quedan en el historial.
            // Los que estaban debajo suben un lugar para que la prioridad siga sin huecos.
            $db->beginTransaction();
            $db->prepare("DELETE FROM reposicion_servicio WHERE id_area = :a")->execute([':a' => $id_area]);
            $db->prepare("UPDATE reposicion_servicio SET prioridad = prioridad - 1 WHERE prioridad > :p ORDER BY prioridad ASC")
               ->execute([':p' => $servicio['prioridad']]);
            $db->commit();
            header("Location: index.php?msg=" . urlencode($servicio['area'] . " ya no tiene reposición mensual"));
            exit();
        }
    } catch(PDOException $e) {
        if($db->inTransaction()) $db->rollBack();
        error_log("GESIFAR reposiciones/servicio: " . $e->getMessage());
        $error = "No se pudo completar la operación. Intente nuevamente y, si el problema sigue, avise al administrador";
    } catch(RuntimeException $e) {
        if($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }
}

$items = itemsServicio($db, $id_area, periodoActual());
$cargados = array_column($items, 'id_material');

// Opciones: cada material con cada una de sus presentaciones (o sin presentación)
$opciones = $db->query("SELECT m.id_material, m.codigo, m.nombre, m.tipo, pm.id_presentacion_material, p.descripcion AS presentacion
                        FROM material m
                        LEFT JOIN presentacion_material pm ON pm.id_material = m.id_material AND pm.activo = 1
                        LEFT JOIN presentaciones p ON p.id_presentacion = pm.id_presentacion
                        WHERE m.activo = 1
                        ORDER BY m.tipo, m.nombre, p.descripcion")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Reposición de <?php echo htmlspecialchars($servicio['area']); ?></title>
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
                    <h1>✏️ <?php echo htmlspecialchars($servicio['area']); ?> <span class="rep-prioridad">prioridad <?php echo (int)$servicio['prioridad']; ?></span></h1>
                    <p>Materiales que recibe por mes. La prioridad se cambia con las flechas ▲▼ del listado</p>
                </div>
                <a href="index.php" class="btn btn-secondary">← Volver</a>
            </div>
        </div>

        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="form-container rep-bloque">
            <?php if(count($items) > 0): ?>
                <div class="table-container mb-20">
                    <table>
                        <thead>
                            <tr><th>Material</th><th>Presentación</th><th>Cantidad por mes</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($items as $it): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($it['codigo'] . ' - ' . $it['nombre']); ?></td>
                                    <td><?php echo htmlspecialchars($it['presentacion'] ?? '-'); ?></td>
                                    <td>
                                        <form method="POST" class="rep-cantidad">
                                            <input type="hidden" name="id_item" value="<?php echo $it['id_item']; ?>">
                                            <input type="number" name="cantidad" value="<?php echo (int)$it['cantidad']; ?>" min="1" max="99999" step="1" required>
                                            <button type="submit" name="accion" value="cantidad" class="btn btn-sm btn-secondary" title="Guardar cantidad">💾</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Quitar este material del plan?')">
                                            <input type="hidden" name="id_item" value="<?php echo $it['id_item']; ?>">
                                            <button type="submit" name="accion" value="quitar" class="btn btn-sm btn-danger" title="Quitar">✗</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">Todavía no hay materiales en el plan.</p>
            <?php endif; ?>

            <form method="POST" class="rep-agregar-item">
                <div class="form-group">
                    <label>Material <span class="required">*</span></label>
                    <select name="material" required>
                        <option value="">Seleccione...</option>
                        <?php foreach($opciones as $o): if(in_array($o['id_material'], $cargados)) continue; ?>
                            <option value="<?php echo $o['id_material'] . ':' . (int)$o['id_presentacion_material']; ?>">
                                <?php echo htmlspecialchars($o['codigo'] . ' - ' . $o['nombre'] . ($o['presentacion'] ? ' · ' . $o['presentacion'] : '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Cantidad por mes <span class="required">*</span></label>
                    <input type="number" name="cantidad" min="1" max="99999" step="1" required>
                </div>
                <div class="form-group">
                    <label>&nbsp;</label>
                    <button type="submit" name="accion" value="agregar" class="btn btn-primary">➕ Agregar</button>
                </div>
            </form>
            <small class="text-muted">Sin lote ni marca: es lo que el servicio recibe todos los meses. El lote lo elige el sistema al entregar (FIFO).</small>
        </div>

        <div class="form-container rep-bloque">
            <h3 class="section-title">Quitar el servicio de las reposiciones</h3>
            <p class="text-muted">Deja de figurar en la reposición mensual. Las entregas ya hechas quedan registradas.</p>
            <form method="POST" onsubmit="return confirm('¿Quitar <?php echo htmlspecialchars($servicio['area'], ENT_QUOTES); ?> de las reposiciones?')">
                <button type="submit" name="accion" value="quitar_servicio" class="btn btn-danger">🗑️ Quitar servicio</button>
            </form>
        </div>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
