<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('compras.gestionar');

require_once '../../config/database.php';
require_once '_comun.php';
require_once '_pdf.php';

// Armado de una SC en BORRADOR: materiales del catálogo, cantidad y proveedor sugerido.
// Al enviarla recibe número y ya no se modifica.

$database = new Database();
$db = $database->getConnection();

$id = (int)($_GET['id'] ?? 0);
$sc = obtenerSC($db, $id);

if(!$sc) {
    header("Location: index.php?error=" . urlencode("Solicitud no encontrada"));
    exit();
}
if($sc['estado'] != 'borrador') {
    header("Location: ver.php?id=$id");
    exit();
}

$error = '';
$mensaje = $_GET['msg'] ?? '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $accion = $_POST['accion'] ?? '';
    try {
        if($accion == 'agregar') {
            $id_material = (int)($_POST['id_material'] ?? 0);
            $cantidad = (int)($_POST['cantidad'] ?? 0);
            $id_prov = (int)($_POST['id_proveedor_sugerido'] ?? 0) ?: null;

            $stmt = $db->prepare("SELECT nombre FROM material WHERE id_material = :id AND activo = 1");
            $stmt->execute([':id' => $id_material]);
            $nombre = $stmt->fetchColumn();
            if(!$nombre) {
                throw new RuntimeException("Seleccione un material del catálogo. Si es nuevo, primero délo de alta en Stock");
            }
            if($cantidad < 1 || $cantidad > 999999) {
                throw new RuntimeException("La cantidad debe estar entre 1 y 999999");
            }
            if($id_prov) {
                $stmt = $db->prepare("SELECT COUNT(*) FROM proveedor WHERE id_proveedor = :id AND activo = 1");
                $stmt->execute([':id' => $id_prov]);
                if($stmt->fetchColumn() == 0) throw new RuntimeException("Proveedor sugerido no válido");
            }
            $stmt = $db->prepare("SELECT COUNT(*) FROM solicitud_compra_detalle WHERE id_sc = :sc AND id_material = :mat");
            $stmt->execute([':sc' => $id, ':mat' => $id_material]);
            if($stmt->fetchColumn() > 0) {
                throw new RuntimeException("$nombre ya está en la solicitud. Quítelo y vuelva a agregarlo para cambiar la cantidad");
            }

            $stmt = $db->prepare("INSERT INTO solicitud_compra_detalle (id_sc, id_material, cantidad, id_proveedor_sugerido)
                                  VALUES (:sc, :mat, :cant, :prov)");
            $stmt->execute([':sc' => $id, ':mat' => $id_material, ':cant' => $cantidad, ':prov' => $id_prov]);
            header("Location: editar.php?id=$id&msg=" . urlencode("$nombre agregado"));
            exit();
        }

        if($accion == 'quitar') {
            $stmt = $db->prepare("DELETE FROM solicitud_compra_detalle WHERE id_detalle = :det AND id_sc = :sc");
            $stmt->execute([':det' => (int)($_POST['id_detalle'] ?? 0), ':sc' => $id]);
            header("Location: editar.php?id=$id&msg=" . urlencode("Ítem quitado"));
            exit();
        }

        if($accion == 'eliminar') {
            // Un borrador no tiene número: se puede eliminar sin dejar huecos
            $db->prepare("DELETE FROM solicitud_compra WHERE id_sc = :id AND estado = 'borrador'")->execute([':id' => $id]);
            header("Location: index.php?msg=" . urlencode("Borrador eliminado"));
            exit();
        }

        if($accion == 'guardar' || $accion == 'enviar') {
            $observaciones = trim($_POST['observaciones'] ?? '');
            if(mb_strlen($observaciones) > 1000) {
                throw new RuntimeException("Las observaciones no pueden superar los 1000 caracteres");
            }
            $db->prepare("UPDATE solicitud_compra SET observaciones = :obs WHERE id_sc = :id AND estado = 'borrador'")
               ->execute([':obs' => $observaciones ?: null, ':id' => $id]);

            if($accion == 'guardar') {
                header("Location: editar.php?id=$id&msg=" . urlencode("Observaciones guardadas"));
                exit();
            }

            // Enviar: se asigna el próximo número. El FOR UPDATE evita que dos envíos tomen el mismo
            $db->beginTransaction();
            $stmt = $db->prepare("SELECT COUNT(*) FROM solicitud_compra_detalle WHERE id_sc = :id");
            $stmt->execute([':id' => $id]);
            if($stmt->fetchColumn() == 0) {
                throw new RuntimeException("Agregue al menos un material antes de enviar");
            }
            $numero = (int)$db->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM solicitud_compra FOR UPDATE")->fetchColumn();
            $stmt = $db->prepare("UPDATE solicitud_compra SET estado = 'enviada', numero = :num,
                                         usuario_envio = :usuario, fecha_envio = NOW()
                                  WHERE id_sc = :id AND estado = 'borrador'");
            $stmt->execute([':num' => $numero, ':usuario' => usuarioActual(), ':id' => $id]);
            if($stmt->rowCount() != 1) {
                throw new RuntimeException("La solicitud ya no está en borrador");
            }
            // El PDF se genera y se guarda AHORA, con los datos de este momento: es el documento original
            guardarPdfsSC($db, $id);
            $db->commit();

            header("Location: ver.php?id=$id&msg=" . urlencode(numeroSC($numero) . " enviada. Descargue el PDF y mándelo por mail a Compras"));
            exit();
        }
    } catch(PDOException $e) {
        // Va primero: PDOException hereda de RuntimeException
        if($db->inTransaction()) $db->rollBack();
        error_log("GESIFAR compras/editar: " . $e->getMessage());
        $error = "No se pudo completar la operación. Intente nuevamente y, si el problema sigue, avise al administrador";
    } catch(RuntimeException $e) {
        if($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }
    $sc = obtenerSC($db, $id);
}

$items = itemsSC($db, $id);
$materiales = $db->query("SELECT id_material, codigo, nombre, tipo, stock_actual, punto_pedido FROM material WHERE activo = 1 ORDER BY tipo, nombre")->fetchAll(PDO::FETCH_ASSOC);
$proveedores = $db->query("SELECT id_proveedor, razon_social FROM proveedor WHERE activo = 1 ORDER BY razon_social")->fetchAll(PDO::FETCH_ASSOC);
$ya_cargados = array_column($items, 'id_material');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Solicitud de Compra (borrador)</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/compras/compras.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>📝 Solicitud de Compra (borrador)</h1>
                    <p>Cargue los materiales que necesita. Compras decide el proveedor final</p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">← Volver</a>
                </div>
            </div>
        </div>

        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="form-container sc-bloque">
            <h3 class="section-title">Materiales</h3>

            <?php if(count($items) > 0): ?>
                <div class="table-container mb-20">
                    <table>
                        <thead>
                            <tr><th>Código</th><th>Material</th><th>Cantidad</th><th>Proveedor sugerido</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($items as $it): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($it['codigo']); ?></td>
                                    <td><?php echo htmlspecialchars($it['nombre']); ?></td>
                                    <td><strong><?php echo (int)$it['cantidad']; ?></strong></td>
                                    <td><?php echo htmlspecialchars($it['proveedor_sugerido'] ?? '') ?: '-'; ?></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="id_detalle" value="<?php echo $it['id_detalle']; ?>">
                                            <button type="submit" name="accion" value="quitar" class="btn btn-sm btn-danger" title="Quitar">✗</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">Todavía no hay materiales.</p>
            <?php endif; ?>

            <form method="POST" class="sc-agregar">
                <div class="form-group">
                    <label>Material <span class="required">*</span></label>
                    <select name="id_material" required>
                        <option value="">Seleccione...</option>
                        <?php foreach($materiales as $m): if(in_array($m['id_material'], $ya_cargados)) continue; ?>
                            <option value="<?php echo $m['id_material']; ?>">
                                <?php echo htmlspecialchars($m['codigo'] . ' - ' . $m['nombre'] . ' (stock ' . (int)$m['stock_actual'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Cantidad <span class="required">*</span></label>
                    <input type="number" name="cantidad" required min="1" max="999999" step="1">
                </div>
                <div class="form-group">
                    <label>Proveedor sugerido</label>
                    <select name="id_proveedor_sugerido">
                        <option value="">Sin sugerencia</option>
                        <?php foreach($proveedores as $p): ?>
                            <option value="<?php echo $p['id_proveedor']; ?>"><?php echo htmlspecialchars($p['razon_social']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>&nbsp;</label>
                    <button type="submit" name="accion" value="agregar" class="btn btn-primary">➕ Agregar</button>
                </div>
            </form>
            <small class="text-muted">¿El material no está en la lista? Primero délo de alta en Stock → Nuevo material.</small>
        </div>

        <form method="POST" id="form-sc">
            <div class="form-container sc-bloque">
                <h3 class="section-title">Observaciones para Compras</h3>
                <div class="form-group">
                    <textarea name="observaciones" rows="3" maxlength="1000" placeholder="Ej: Urgente, stock para 10 días"><?php echo htmlspecialchars($sc['observaciones'] ?? ''); ?></textarea>
                </div>
                <button type="submit" name="accion" value="guardar" class="btn btn-secondary">💾 Guardar observaciones</button>
            </div>
        </form>

        <div class="sc-acciones">
            <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este borrador?')">
                <button type="submit" name="accion" value="eliminar" class="btn btn-secondary">🗑️ Eliminar borrador</button>
            </form>
            <?php if(count($items) > 0): ?>
                <button type="submit" form="form-sc" name="accion" value="enviar" class="btn btn-success btn-lg"
                        onclick="return confirm('Al enviar, la solicitud recibe número y ya no se puede modificar. ¿Continuar?')">📤 Enviar a Compras</button>
            <?php endif; ?>
        </div>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
