<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('stock.remitos');

require_once '../../../config/database.php';
require_once '_comun.php';

$database = new Database();
$db = $database->getConnection();

$id = (int)($_GET['id'] ?? 0);
$remito = obtenerRemito($db, $id);

if(!$remito) {
    header("Location: index.php?error=" . urlencode("Remito no encontrado"));
    exit();
}
if($remito['estado'] == 'borrador') {
    header("Location: editar.php?id=$id");
    exit();
}

$error = $_GET['error'] ?? '';
$mensaje = $_GET['msg'] ?? '';
$numero = numeroRemito($remito['punto_venta'], $remito['numero']);

// ============================================
// CONFIRMAR: se sube el remito firmado y recién ahí se descuenta el stock
// ============================================
if($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['accion'] ?? '') == 'confirmar' && $remito['estado'] == 'emitido') {
    $archivo_guardado = null;
    try {
        $f = $_FILES['archivo'] ?? null;
        if(!$f || $f['error'] == UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException("Seleccione el archivo del remito firmado");
        }
        if($f['error'] == UPLOAD_ERR_INI_SIZE || $f['error'] == UPLOAD_ERR_FORM_SIZE || $f['size'] > REMITO_MAX_BYTES) {
            throw new RuntimeException("El archivo supera los 5 MB");
        }
        if($f['error'] != UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            throw new RuntimeException("No se pudo recibir el archivo. Intente nuevamente");
        }

        // El tipo se determina por el CONTENIDO del archivo, no por su nombre ni por lo que dice el navegador
        $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $tipos = REMITO_TIPOS;
        if(!isset($tipos[$tipo])) {
            throw new RuntimeException("Formato no permitido: suba un PDF, JPG o PNG");
        }

        // Nombre aleatorio: no se puede adivinar ni pisa otro archivo
        $archivo_guardado = 'remito_' . $remito['id_remito'] . '_' . bin2hex(random_bytes(16)) . '.' . $tipos[$tipo];
        if(!is_dir(REMITOS_DIR) || !move_uploaded_file($f['tmp_name'], REMITOS_DIR . $archivo_guardado)) {
            $archivo_guardado = null;
            throw new RuntimeException("No se pudo guardar el archivo en el servidor. Avise al administrador");
        }

        $db->beginTransaction();

        $usuario = usuarioActual();
        $items = itemsRemito($db, $id);

        $stmt_mat = $db->prepare("SELECT stock_actual FROM material WHERE id_material = :id FOR UPDATE");
        $stmt_lote = $db->prepare("SELECT cantidad_actual FROM lotes_material WHERE id_lote = :id FOR UPDATE");
        $stmt_upd_lote = $db->prepare("UPDATE lotes_material SET cantidad_actual = cantidad_actual - :cant WHERE id_lote = :id");
        // El trigger de movimiento_stock actualiza material.stock_actual con stock_posterior
        $stmt_mov = $db->prepare("INSERT INTO movimiento_stock (
                id_material, tipo_movimiento, cantidad, stock_anterior, stock_posterior,
                fecha, hora, lote, id_lote, motivo, id_personal
            ) VALUES (
                :material, :tipo_mov, :cant, :ant, :post, CURDATE(), CURTIME(), :lote, :id_lote, :motivo, :usuario
            )");

        foreach($items as $it) {
            $stmt_lote->execute([':id' => $it['id_lote']]);
            $en_lote = (int)$stmt_lote->fetchColumn();
            if($en_lote < (int)$it['cantidad']) {
                throw new RuntimeException("El lote " . $it['lote'] . " tiene ahora $en_lote unidades y el remito dice " . $it['cantidad'] . ". Revise el stock antes de confirmar");
            }

            $stmt_mat->execute([':id' => $it['id_material']]);
            $stock = (int)$stmt_mat->fetchColumn();
            $descuento = min((int)$it['cantidad'], $stock);   // nunca dejar el stock negativo

            $stmt_upd_lote->execute([':cant' => $it['cantidad'], ':id' => $it['id_lote']]);
            $stmt_mov->execute([
                ':material' => $it['id_material'], ':cant' => $descuento,
                ':ant' => $stock, ':post' => $stock - $descuento,
                ':lote' => $it['lote'], ':id_lote' => $it['id_lote'],
                // Vencidos: 'vencimiento' | No conformes: 'devolucion_proveedor'
                ':tipo_mov' => $remito['tipo'] == 'no_conformidad' ? 'devolucion_proveedor' : 'vencimiento',
                ':motivo' => ($remito['tipo'] == 'no_conformidad' ? "Devolución por no conformidad" : "Devolución por vencimiento")
                           . " - Remito $numero a " . $remito['proveedor'],
                ':usuario' => $usuario
            ]);
        }

        $stmt = $db->prepare("UPDATE remito_devolucion SET estado = 'confirmado', archivo_firmado = :arch,
                              usuario_confirmacion = :usuario, fecha_confirmacion = NOW()
                              WHERE id_remito = :id AND estado = 'emitido'");
        $stmt->execute([':arch' => $archivo_guardado, ':usuario' => $usuario, ':id' => $id]);
        if($stmt->rowCount() != 1) {
            throw new RuntimeException("El remito cambió de estado mientras tanto");
        }

        $db->commit();
        header("Location: ver.php?id=$id&msg=" . urlencode("Remito $numero confirmado: se registró el remito firmado y se descontó el stock"));
        exit();
    } catch(Exception $e) {
        if($db->inTransaction()) $db->rollBack();
        // Si no se confirmó, el archivo subido no queda huérfano en el servidor
        if($archivo_guardado && is_file(REMITOS_DIR . $archivo_guardado)) {
            unlink(REMITOS_DIR . $archivo_guardado);
        }
        if($e instanceof PDOException) {
            error_log("GESIFAR remitos/confirmar: " . $e->getMessage());
            $error = "No se pudo confirmar el remito. Intente nuevamente y, si el problema sigue, avise al administrador";
        } else {
            $error = $e->getMessage();
        }
    }
}

// ============================================
// ANULAR: un remito emitido que no salió. El número queda usado (no se reutiliza)
// ============================================
if($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['accion'] ?? '') == 'anular' && $remito['estado'] == 'emitido') {
    $motivo = trim($_POST['motivo_anulacion'] ?? '');
    if(mb_strlen($motivo) < 5) {
        $error = "Indique el motivo de la anulación (al menos 5 caracteres)";
    } else {
        $stmt = $db->prepare("UPDATE remito_devolucion SET estado = 'anulado', usuario_anulacion = :usuario,
                              fecha_anulacion = NOW(), motivo_anulacion = :motivo
                              WHERE id_remito = :id AND estado = 'emitido'");
        $stmt->execute([':usuario' => usuarioActual(), ':motivo' => mb_substr($motivo, 0, 255), ':id' => $id]);
        header("Location: ver.php?id=$id&msg=" . urlencode("Remito $numero anulado. Sus lotes quedan libres para otro remito"));
        exit();
    }
}

$remito = obtenerRemito($db, $id);
$items = itemsRemito($db, $id);
$total = array_sum(array_column($items, 'cantidad'));
$est = estadoRemito($remito['estado']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Remito <?php echo $numero; ?></title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/remitos.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>🚚 Remito <?php echo $numero; ?></h1>
                    <p><span class="estado-remito <?php echo $est['clase']; ?>"><?php echo $est['texto']; ?></span> · <?php echo tipoRemito($remito['tipo'])['texto']; ?></p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">← Volver a Remitos</a>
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
                <div class="detail-row"><span class="detail-label">Destinatario:</span><span class="detail-value"><?php echo htmlspecialchars($remito['proveedor']); ?></span></div>
                <div class="detail-row"><span class="detail-label">Emisión:</span><span class="detail-value"><?php echo date('d/m/Y H:i', strtotime($remito['fecha_emision'])); ?> (<?php echo htmlspecialchars($remito['usuario_emision'] ?? ''); ?>)</span></div>
                <div class="detail-row"><span class="detail-label">Transportista:</span><span class="detail-value"><?php echo htmlspecialchars($remito['transportista'] ?? '') ?: '-'; ?></span></div>
                <div class="detail-row"><span class="detail-label">Bultos / Precintos:</span><span class="detail-value"><?php echo htmlspecialchars(($remito['bultos'] ?? '-') . ' / ' . ($remito['precintos'] ?? '-')); ?></span></div>
                <?php if($remito['estado'] == 'confirmado'): ?>
                    <div class="detail-row"><span class="detail-label">Confirmado:</span><span class="detail-value"><?php echo date('d/m/Y H:i', strtotime($remito['fecha_confirmacion'])); ?> (<?php echo htmlspecialchars($remito['usuario_confirmacion'] ?? ''); ?>)</span></div>
                <?php endif; ?>
                <?php if($remito['estado'] == 'anulado'): ?>
                    <div class="detail-row"><span class="detail-label">Anulado:</span><span class="detail-value"><?php echo date('d/m/Y H:i', strtotime($remito['fecha_anulacion'])); ?> (<?php echo htmlspecialchars($remito['usuario_anulacion'] ?? ''); ?>): <?php echo htmlspecialchars($remito['motivo_anulacion'] ?? ''); ?></span></div>
                <?php endif; ?>
            </div>
            <?php if($remito['detalle']): ?>
                <p class="mt-10"><strong>Motivo de la no conformidad:</strong><br><?php echo nl2br(htmlspecialchars($remito['detalle'])); ?></p>
            <?php endif; ?>
            <?php if($remito['observaciones']): ?>
                <p class="mt-10"><strong>Observaciones:</strong> <?php echo nl2br(htmlspecialchars($remito['observaciones'])); ?></p>
            <?php endif; ?>
        </div>

        <div class="table-container mb-20">
            <table>
                <thead>
                    <tr><th>#</th><th>Descripción</th><th>GTIN</th><th>Lote</th><th>Vencim.</th><th>Cant.</th><th>Ref. origen</th></tr>
                </thead>
                <tbody>
                    <?php foreach($items as $i => $it): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo htmlspecialchars($it['descripcion'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($it['gtin'] ?? '') ?: '-'; ?></td>
                            <td><?php echo htmlspecialchars($it['lote'] ?? ''); ?></td>
                            <td><?php echo $it['fecha_vencimiento'] ? date('m/Y', strtotime($it['fecha_vencimiento'])) : '-'; ?></td>
                            <td><strong><?php echo (int)$it['cantidad']; ?></strong></td>
                            <td><?php echo htmlspecialchars($it['referencia_origen'] ?? '') ?: '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="fila-total"><td colspan="5">Total de unidades devueltas</td><td><strong><?php echo $total; ?></strong></td><td></td></tr>
                </tbody>
            </table>
        </div>

        <div class="remito-acciones mb-20">
            <a target="_blank" rel="noopener" href="pdf.php?id=<?php echo $id; ?>" class="btn btn-primary">📄 Descargar PDF</a>
            <?php if($remito['estado'] == 'confirmado' && $remito['archivo_firmado']): ?>
                <a target="_blank" rel="noopener" href="archivo.php?id=<?php echo $id; ?>" class="btn btn-success">✍️ Ver remito firmado</a>
            <?php endif; ?>
        </div>

        <?php if($remito['estado'] == 'emitido'): ?>
            <div class="form-container remito-form">
                <h3 class="section-title">✍️ Confirmar con el remito firmado</h3>
                <p>Cuando el transportista retire la mercadería y el remito esté firmado, escanéelo o fotografíelo y súbalo.
                   <strong>Al confirmar se descuenta el stock</strong> de los lotes del remito.</p>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="MAX_FILE_SIZE" value="<?php echo REMITO_MAX_BYTES; ?>">
                    <div class="form-group">
                        <label>Remito firmado (PDF, JPG o PNG, hasta 5 MB) <span class="required">*</span></label>
                        <input type="file" name="archivo" required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                    </div>
                    <button type="submit" name="accion" value="confirmar" class="btn btn-success"
                            onclick="return confirm('Se registrará el remito firmado y se descontará el stock. ¿Confirmar?')">✅ Subir y confirmar</button>
                </form>
            </div>

            <div class="form-container remito-form">
                <h3 class="section-title">Anular remito</h3>
                <p class="text-muted">Solo si el envío no se realizó. El número <?php echo $numero; ?> queda usado y los lotes vuelven a estar disponibles.</p>
                <form method="POST">
                    <div class="form-group">
                        <label>Motivo <span class="required">*</span></label>
                        <input type="text" name="motivo_anulacion" required minlength="5" maxlength="255" placeholder="Ej: El proveedor no retiró la mercadería">
                    </div>
                    <button type="submit" name="accion" value="anular" class="btn btn-danger"
                            onclick="return confirm('¿Anular el remito <?php echo $numero; ?>?')">✗ Anular</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
