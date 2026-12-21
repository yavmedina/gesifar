<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('compras.ver');

require_once '../../config/database.php';
require_once '_comun.php';

$database = new Database();
$db = $database->getConnection();

$id = (int)($_GET['id'] ?? 0);
$sc = obtenerSC($db, $id);

if(!$sc) {
    header("Location: index.php?error=" . urlencode("Solicitud no encontrada"));
    exit();
}
if($sc['estado'] == 'borrador' && tienePermiso('compras.gestionar')) {
    header("Location: editar.php?id=$id");
    exit();
}

$error = $_GET['error'] ?? '';
$mensaje = $_GET['msg'] ?? '';
$numero = numeroSC($sc['numero']);

function ingresosAsociados($db, $id) {
    $stmt = $db->prepare("SELECT id_ingreso, codigo_ingreso, fecha_ingreso, total_items, usuario_registro
                          FROM ingreso_stock WHERE id_solicitud_compra = :id ORDER BY id_ingreso");
    $stmt->execute([':id' => $id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $accion = $_POST['accion'] ?? '';
    try {
        if(!tienePermiso('compras.gestionar')) {
            throw new RuntimeException("No tiene permiso para modificar solicitudes de compra");
        }
        $hay_ingresos = count(ingresosAsociados($db, $id)) > 0;

        // ---------- Registrar (o corregir) la OC que informó Compras ----------
        if($accion == 'registrar_oc') {
            if(!in_array($sc['estado'], ['enviada', 'con_oc']) || $hay_ingresos) {
                throw new RuntimeException("La OC solo se puede cargar o corregir antes de recibir mercadería");
            }
            $numero_oc = trim($_POST['numero_oc'] ?? '');
            $id_prov = (int)($_POST['id_proveedor_oc'] ?? 0);
            $fecha_oc = $_POST['fecha_oc'] ?? '';

            if(mb_strlen($numero_oc) < 1 || mb_strlen($numero_oc) > 50) {
                throw new RuntimeException("Ingrese el número de la Orden de Compra (hasta 50 caracteres)");
            }
            $stmt = $db->prepare("SELECT COUNT(*) FROM proveedor WHERE id_proveedor = :id AND activo = 1");
            $stmt->execute([':id' => $id_prov]);
            if($stmt->fetchColumn() == 0) {
                throw new RuntimeException("Seleccione el proveedor al que Compras le hizo la OC");
            }
            $f = DateTime::createFromFormat('Y-m-d', $fecha_oc);
            if(!$f || $f->format('Y-m-d') !== $fecha_oc || $fecha_oc > date('Y-m-d')) {
                throw new RuntimeException("Ingrese una fecha de OC válida (no posterior a hoy)");
            }

            $stmt = $db->prepare("UPDATE solicitud_compra SET estado = 'con_oc', numero_oc = :noc, id_proveedor_oc = :prov,
                                         fecha_oc = :fecha, usuario_oc = :usuario, fecha_carga_oc = NOW()
                                  WHERE id_sc = :id AND estado IN ('enviada', 'con_oc')");
            $stmt->execute([':noc' => $numero_oc, ':prov' => $id_prov, ':fecha' => $fecha_oc, ':usuario' => usuarioActual(), ':id' => $id]);
            header("Location: ver.php?id=$id&msg=" . urlencode("OC $numero_oc registrada. Al llegar la mercadería, asocie el Ingreso a $numero"));
            exit();
        }

        // ---------- Anular (antes de recibir) o cerrar con faltante (recibida en parte) ----------
        if($accion == 'anular' || $accion == 'cerrar') {
            $motivo = trim($_POST['motivo'] ?? '');
            if(mb_strlen($motivo) < 5 || mb_strlen($motivo) > 255) {
                throw new RuntimeException("Indique el motivo (entre 5 y 255 caracteres)");
            }
            if($accion == 'anular' && (!in_array($sc['estado'], ['enviada', 'con_oc']) || $hay_ingresos)) {
                throw new RuntimeException("Solo se puede anular una solicitud que todavía no recibió mercadería");
            }
            if($accion == 'cerrar' && $sc['estado'] != 'recibida_parcial') {
                throw new RuntimeException("Solo se cierra una solicitud recibida en parte");
            }
            $nuevo = $accion == 'anular' ? 'anulada' : 'cerrada';
            $stmt = $db->prepare("UPDATE solicitud_compra SET estado = :nuevo, usuario_cierre = :usuario, fecha_cierre = NOW(), motivo_cierre = :motivo
                                  WHERE id_sc = :id AND estado = :actual");
            $stmt->execute([':nuevo' => $nuevo, ':usuario' => usuarioActual(), ':motivo' => $motivo, ':id' => $id, ':actual' => $sc['estado']]);
            header("Location: ver.php?id=$id&msg=" . urlencode("$numero " . ($nuevo == 'anulada' ? 'anulada' : 'cerrada: lo pendiente ya no se espera')));
            exit();
        }
    } catch(PDOException $e) {
        error_log("GESIFAR compras/ver: " . $e->getMessage());
        $error = "No se pudo completar la operación. Intente nuevamente y, si el problema sigue, avise al administrador";
    } catch(RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$sc = obtenerSC($db, $id);
$items = itemsSC($db, $id);
$ingresos = ingresosAsociados($db, $id);
$est = estadoSC($sc['estado']);
$puede = tienePermiso('compras.gestionar');
$proveedores = $db->query("SELECT id_proveedor, razon_social FROM proveedor WHERE activo = 1 ORDER BY razon_social")->fetchAll(PDO::FETCH_ASSOC);

// Proveedor a preseleccionar en la OC: el de la OC, o el sugerido más repetido
$prov_preseleccion = $sc['id_proveedor_oc'];
if(!$prov_preseleccion) {
    $sugeridos = array_count_values(array_filter(array_column($items, 'id_proveedor_sugerido')));
    arsort($sugeridos);
    $prov_preseleccion = key($sugeridos);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - <?php echo $numero; ?></title>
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
                    <h1>🛒 Solicitud de Compra <?php echo $numero; ?></h1>
                    <p><span class="estado-sc <?php echo $est['clase']; ?>"><?php echo $est['texto']; ?></span></p>
                </div>
                <div class="flex-gap">
                    <?php if($sc['numero']): ?>
                        <a target="_blank" rel="noopener" href="pdf.php?id=<?php echo $id; ?>" class="btn btn-primary">📄 Descargar PDF</a>
                    <?php endif; ?>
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

        <div class="detail-card">
            <div class="detail-grid detail-grid-compact">
                <div class="detail-row"><span class="detail-label">Creada:</span><span class="detail-value"><?php echo date('d/m/Y H:i', strtotime($sc['fecha_creacion'])); ?> (<?php echo htmlspecialchars($sc['usuario_creacion'] ?? ''); ?>)</span></div>
                <div class="detail-row"><span class="detail-label">Enviada:</span><span class="detail-value"><?php echo $sc['fecha_envio'] ? date('d/m/Y H:i', strtotime($sc['fecha_envio'])) . ' (' . htmlspecialchars($sc['usuario_envio'] ?? '') . ')' : '-'; ?></span></div>
                <div class="detail-row"><span class="detail-label">Orden de Compra:</span><span class="detail-value">
                    <?php if($sc['numero_oc']): ?>
                        <strong><?php echo htmlspecialchars($sc['numero_oc']); ?></strong> del <?php echo date('d/m/Y', strtotime($sc['fecha_oc'])); ?> · <?php echo htmlspecialchars($sc['proveedor_oc'] ?? ''); ?>
                    <?php else: ?>
                        Pendiente de Compras
                    <?php endif; ?>
                </span></div>
                <?php if($sc['motivo_cierre']): ?>
                    <div class="detail-row"><span class="detail-label"><?php echo $sc['estado'] == 'anulada' ? 'Anulada' : 'Cerrada'; ?>:</span><span class="detail-value"><?php echo date('d/m/Y H:i', strtotime($sc['fecha_cierre'])); ?> (<?php echo htmlspecialchars($sc['usuario_cierre'] ?? ''); ?>): <?php echo htmlspecialchars($sc['motivo_cierre']); ?></span></div>
                <?php endif; ?>
            </div>
            <?php if($sc['observaciones']): ?>
                <p class="mt-10"><strong>Observaciones:</strong> <?php echo nl2br(htmlspecialchars($sc['observaciones'])); ?></p>
            <?php endif; ?>
        </div>

        <div class="table-container mb-20">
            <table>
                <thead>
                    <tr><th>Código</th><th>Material</th><th>Proveedor sugerido</th><th>Pedido</th><th>Recibido</th><th>Pendiente</th></tr>
                </thead>
                <tbody>
                    <?php foreach($items as $it): $pend = max(0, $it['cantidad'] - $it['recibido']); ?>
                        <tr>
                            <td><?php echo htmlspecialchars($it['codigo']); ?></td>
                            <td><?php echo htmlspecialchars($it['nombre']); ?></td>
                            <td><?php echo htmlspecialchars($it['proveedor_sugerido'] ?? '') ?: '-'; ?></td>
                            <td><?php echo (int)$it['cantidad']; ?></td>
                            <td class="text-primary fw-bold"><?php echo (int)$it['recibido']; ?></td>
                            <td class="<?php echo $pend > 0 ? 'text-danger fw-bold' : 'text-success'; ?>"><?php echo $pend > 0 ? $pend : '✓'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if(count($ingresos) > 0): ?>
            <div class="form-container sc-bloque">
                <h3 class="section-title">Ingresos asociados</h3>
                <ul class="sc-ingresos">
                    <?php foreach($ingresos as $ing): ?>
                        <li><strong><?php echo htmlspecialchars($ing['codigo_ingreso']); ?></strong> · <?php echo date('d/m/Y', strtotime($ing['fecha_ingreso'])); ?> · <?php echo (int)$ing['total_items']; ?> ítem(s) · <?php echo htmlspecialchars($ing['usuario_registro'] ?? ''); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if($puede && in_array($sc['estado'], ['enviada', 'con_oc']) && count($ingresos) == 0): ?>
            <!-- ========== OC informada por Compras ========== -->
            <div class="form-container sc-bloque">
                <h3 class="section-title">🧾 <?php echo $sc['numero_oc'] ? 'Corregir' : 'Registrar'; ?> la Orden de Compra</h3>
                <p class="text-muted">Cuando Compras responda con la OC aprobada, cargue sus datos. El proveedor puede ser distinto al sugerido.</p>
                <form method="POST">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>N° de OC <span class="required">*</span></label>
                            <input type="text" name="numero_oc" required maxlength="50" value="<?php echo htmlspecialchars($_POST['numero_oc'] ?? $sc['numero_oc'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label>Proveedor <span class="required">*</span></label>
                            <select name="id_proveedor_oc" required>
                                <option value="">Seleccione...</option>
                                <?php foreach($proveedores as $p): ?>
                                    <option value="<?php echo $p['id_proveedor']; ?>" <?php echo $p['id_proveedor'] == $prov_preseleccion ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['razon_social']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Fecha de la OC <span class="required">*</span></label>
                            <input type="date" name="fecha_oc" required max="<?php echo date('Y-m-d'); ?>" value="<?php echo htmlspecialchars($_POST['fecha_oc'] ?? $sc['fecha_oc'] ?? date('Y-m-d')); ?>">
                        </div>
                    </div>
                    <button type="submit" name="accion" value="registrar_oc" class="btn btn-success">💾 Guardar OC</button>
                </form>
            </div>

            <div class="form-container sc-bloque">
                <h3 class="section-title">Anular</h3>
                <form method="POST" class="sc-motivo">
                    <input type="text" name="motivo" required minlength="5" maxlength="255" placeholder="Ej: Compras informó que no se va a comprar">
                    <button type="submit" name="accion" value="anular" class="btn btn-danger" onclick="return confirm('¿Anular <?php echo $numero; ?>?')">✗ Anular</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if($puede && $sc['estado'] == 'recibida_parcial'): ?>
            <div class="form-container sc-bloque">
                <h3 class="section-title">🔒 Cerrar con faltante</h3>
                <p class="text-muted">Solo si lo pendiente ya no va a llegar. La solicitud deja de aparecer en el Ingreso.</p>
                <form method="POST" class="sc-motivo">
                    <input type="text" name="motivo" required minlength="5" maxlength="255" placeholder="Ej: El proveedor no tiene más stock">
                    <button type="submit" name="accion" value="cerrar" class="btn btn-warning" onclick="return confirm('¿Cerrar <?php echo $numero; ?> con faltante?')">🔒 Cerrar</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
