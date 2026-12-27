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
require_once '_pdf.php';
require_once '../../../includes/institucion.php';

$database = new Database();
$db = $database->getConnection();

// Armado de un remito en BORRADOR: datos del traslado y lotes vencidos que se devuelven.
// Al emitir recibe número y ya no se puede modificar.

$id = (int)($_GET['id'] ?? 0);
$remito = obtenerRemito($db, $id);

if(!$remito) {
    header("Location: index.php?error=" . urlencode("Remito no encontrado"));
    exit();
}
if($remito['estado'] != 'borrador') {
    header("Location: ver.php?id=$id");
    exit();
}

$error = '';
$mensaje = $_GET['msg'] ?? '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $accion = $_POST['accion'] ?? '';

    try {
        if($accion == 'guardar_datos' || $accion == 'emitir') {
            $id_proveedor = (int)($_POST['id_proveedor'] ?? 0);
            $transportista = trim($_POST['transportista'] ?? '');
            $bultos = ($_POST['bultos'] ?? '') === '' ? null : (int)$_POST['bultos'];
            $precintos = trim($_POST['precintos'] ?? '');
            $observaciones = trim($_POST['observaciones'] ?? '');

            $stmt = $db->prepare("SELECT COUNT(*) FROM proveedor WHERE id_proveedor = :id AND activo = 1");
            $stmt->execute([':id' => $id_proveedor]);
            if($stmt->fetchColumn() == 0) {
                throw new RuntimeException("Seleccione un destinatario válido");
            }
            if($bultos !== null && ($bultos < 1 || $bultos > 9999)) {
                throw new RuntimeException("La cantidad de bultos debe estar entre 1 y 9999");
            }

            $stmt = $db->prepare("UPDATE remito_devolucion SET id_proveedor = :prov, transportista = :transp,
                                  bultos = :bultos, precintos = :prec, observaciones = :obs
                                  WHERE id_remito = :id AND estado = 'borrador'");
            $stmt->execute([':prov' => $id_proveedor, ':transp' => $transportista ?: null,
                            ':bultos' => $bultos, ':prec' => $precintos ?: null,
                            ':obs' => $observaciones ?: null, ':id' => $id]);
        }

        if($accion == 'guardar_datos') {
            header("Location: editar.php?id=$id&msg=" . urlencode("Datos guardados"));
            exit();
        }

        if($accion == 'agregar') {
            $id_lote = (int)($_POST['id_lote'] ?? 0);
            $cantidad = (int)($_POST['cantidad'] ?? 0);

            // El lote tiene que estar vencido y con unidades libres (no reservadas en otro remito)
            $disponibles = lotesDisponiblesRemito($db, $id, $remito['tipo']);
            $lote = null;
            foreach($disponibles as $l) {
                if((int)$l['id_lote'] === $id_lote) $lote = $l;
            }
            if(!$lote) {
                throw new RuntimeException($remito['tipo'] == 'no_conformidad' ? "Seleccione un lote bloqueado disponible" : "Seleccione un lote vencido disponible");
            }
            if($cantidad < 1 || $cantidad > (int)$lote['disponible']) {
                throw new RuntimeException("La cantidad debe estar entre 1 y " . (int)$lote['disponible']);
            }

            $stmt = $db->prepare("INSERT INTO remito_devolucion_detalle (id_remito, id_lote, id_material, cantidad)
                                  VALUES (:remito, :lote, :material, :cant)");
            $stmt->execute([':remito' => $id, ':lote' => $id_lote, ':material' => $lote['id_material'], ':cant' => $cantidad]);

            header("Location: editar.php?id=$id&msg=" . urlencode("Lote agregado al remito"));
            exit();
        }

        if($accion == 'quitar') {
            $stmt = $db->prepare("DELETE FROM remito_devolucion_detalle WHERE id_detalle = :det AND id_remito = :id");
            $stmt->execute([':det' => (int)($_POST['id_detalle'] ?? 0), ':id' => $id]);
            header("Location: editar.php?id=$id&msg=" . urlencode("Ítem quitado"));
            exit();
        }

        if($accion == 'eliminar') {
            // Un borrador no tiene número: se puede eliminar sin dejar huecos en la numeración
            $stmt = $db->prepare("DELETE FROM remito_devolucion WHERE id_remito = :id AND estado = 'borrador'");
            $stmt->execute([':id' => $id]);
            header("Location: index.php?msg=" . urlencode("Borrador eliminado"));
            exit();
        }

        if($accion == 'emitir') {
            // Sin razón social y CUIT de la institución el remito no identifica a su emisor
            $faltan = datosInstitucionFaltantes($db);
            if($faltan) {
                throw new RuntimeException("Antes de emitir, complete " . implode(' y ', $faltan) . " de la institución en Configuración → Institución");
            }

            $db->beginTransaction();

            // Numeración: se bloquea la fila de la institución para que dos emisiones simultáneas
            // no tomen el mismo número
            $inst = $db->query("SELECT * FROM institucion WHERE id = 1 FOR UPDATE")->fetch(PDO::FETCH_ASSOC);

            // Se vuelve a validar cada ítem: el lote pudo cambiar desde que se agregó
            $reservado = sqlReservadoEnOtrosRemitos('l', $id);
            $condicion = sqlCondicionTipo('l', $remito['tipo']);
            $stmt = $db->prepare("SELECT d.id_detalle, d.cantidad, l.id_lote, l.lote, l.fecha_vencimiento, l.bloqueo_detalle,
                                         l.cantidad_actual - $reservado AS disponible,
                                         ($condicion) AS corresponde_tipo,
                                         m.nombre, m.nombre_comercial, m.gtin,
                                         pres.descripcion AS presentacion,
                                         (SELECT COALESCE(NULLIF(i.remito_factura, ''), i.codigo_ingreso)
                                            FROM detalle_ingreso_stock di
                                            JOIN ingreso_stock i ON i.id_ingreso = di.id_ingreso
                                           WHERE di.id_lote_generado = l.id_lote
                                           ORDER BY di.id_detalle_ingreso LIMIT 1) AS referencia
                                  FROM remito_devolucion_detalle d
                                  JOIN lotes_material l ON l.id_lote = d.id_lote
                                  JOIN material m ON m.id_material = d.id_material
                                  LEFT JOIN presentacion_material pm ON pm.id_presentacion_material = l.id_presentacion_material
                                  LEFT JOIN presentaciones pres ON pres.id_presentacion = pm.id_presentacion
                                  WHERE d.id_remito = :id
                                  FOR UPDATE");
            $stmt->execute([':id' => $id]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if(count($items) == 0) {
                throw new RuntimeException("Agregue al menos un lote antes de emitir");
            }

            $stmt_snap = $db->prepare("UPDATE remito_devolucion_detalle SET descripcion = :desc, gtin = :gtin,
                                       lote = :lote, fecha_vencimiento = :venc, referencia_origen = :ref
                                       WHERE id_detalle = :det");
            $detalles = [];
            foreach($items as $it) {
                if(!$it['corresponde_tipo']) {
                    throw new RuntimeException("El lote " . $it['lote'] . ($remito['tipo'] == 'no_conformidad'
                        ? " ya no está bloqueado" : " ya no corresponde a un remito por vencimiento") . ". Quítelo del remito");
                }
                if($remito['tipo'] == 'no_conformidad') {
                    $detalles[] = "Lote " . $it['lote'] . ": " . $it['bloqueo_detalle'];
                }
                if((int)$it['cantidad'] > (int)$it['disponible']) {
                    throw new RuntimeException("El lote " . $it['lote'] . " ya no tiene " . $it['cantidad'] . " unidades disponibles. Quite o corrija el ítem");
                }
                // Descripción: nombre (comercial) - presentación. Se guarda tal como se imprime
                $desc = $it['nombre']
                      . ($it['nombre_comercial'] ? ' (' . $it['nombre_comercial'] . ')' : '')
                      . ($it['presentacion'] ? ' - ' . $it['presentacion'] : '');
                $stmt_snap->execute([':desc' => mb_substr($desc, 0, 255), ':gtin' => $it['gtin'],
                                     ':lote' => $it['lote'], ':venc' => $it['fecha_vencimiento'],
                                     ':ref' => $it['referencia'], ':det' => $it['id_detalle']]);
            }

            $numero = (int)$inst['remito_proximo_numero'];
            $stmt = $db->prepare("UPDATE remito_devolucion
                                  SET estado = 'emitido', punto_venta = :pv, numero = :num, detalle = :detalle,
                                      usuario_emision = :usuario, fecha_emision = NOW()
                                  WHERE id_remito = :id AND estado = 'borrador'");
            // No conformidad: el motivo de bloqueo de cada lote queda en el remito (se imprime en el PDF)
            $stmt->execute([':pv' => $inst['remito_punto_venta'], ':num' => $numero,
                            ':detalle' => $detalles ? implode("\n", array_unique($detalles)) : null,
                            ':usuario' => usuarioActual(), ':id' => $id]);
            if($stmt->rowCount() != 1) {
                throw new RuntimeException("El remito ya no está en borrador");
            }

            $db->prepare("UPDATE institucion SET remito_proximo_numero = remito_proximo_numero + 1 WHERE id = 1")->execute();

            // El PDF se genera y se guarda AHORA, con los datos de este momento: es el documento original
            guardarPdfsRemito($db, $id);
            $db->commit();

            header("Location: ver.php?id=$id&msg=" . urlencode("Remito " . numeroRemito($inst['remito_punto_venta'], $numero) . " emitido. Descargue el PDF, imprímalo y hágalo firmar"));
            exit();
        }
    } catch(PDOException $e) {
        // Va primero: PDOException hereda de RuntimeException
        if($db->inTransaction()) $db->rollBack();
        error_log("GESIFAR remitos/editar: " . $e->getMessage());
        $error = "No se pudo completar la operación. Intente nuevamente y, si el problema sigue, avise al administrador";
    } catch(RuntimeException $e) {
        if($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }

    $remito = obtenerRemito($db, $id);
}

$items = itemsRemito($db, $id);
$disponibles = lotesDisponiblesRemito($db, $id, $remito['tipo']);
$es_nc = ($remito['tipo'] == 'no_conformidad');
$proveedores = $db->query("SELECT id_proveedor, razon_social FROM proveedor WHERE activo = 1 ORDER BY razon_social")->fetchAll(PDO::FETCH_ASSOC);
$total_unidades = array_sum(array_column($items, 'cantidad'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Armar Remito de Devolución</title>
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
                    <h1>📝 Remito de Devolución (borrador)</h1>
                    <p><?php echo tipoRemito($remito['tipo'])['texto']; ?> · Agregue los lotes <?php echo $es_nc ? 'bloqueados' : 'vencidos'; ?> que se devuelven y emita el remito</p>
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

        <form method="POST" id="form-remito">
            <div class="form-container remito-form">
                <h3 class="section-title">Destinatario y traslado</h3>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Destinatario <span class="required">*</span></label>
                        <select name="id_proveedor" required>
                            <?php foreach($proveedores as $p): ?>
                                <option value="<?php echo $p['id_proveedor']; ?>" <?php echo $p['id_proveedor'] == $remito['id_proveedor'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($p['razon_social']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Transportista / Chofer</label>
                        <input type="text" name="transportista" maxlength="150" value="<?php echo htmlspecialchars($remito['transportista'] ?? ''); ?>"
                               placeholder="Nombre, DNI y patente (o completar a mano)">
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Cantidad de bultos / cajas cerradas</label>
                        <input type="number" name="bultos" min="1" max="9999" value="<?php echo htmlspecialchars($remito['bultos'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>N° de precinto(s)</label>
                        <input type="text" name="precintos" maxlength="100" value="<?php echo htmlspecialchars($remito['precintos'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Observaciones (detallar tamaño de la caja)</label>
                    <textarea name="observaciones" rows="2" maxlength="500" placeholder="Ej: 2 cajas de 40 x 30 x 25 cm"><?php echo htmlspecialchars($remito['observaciones'] ?? ''); ?></textarea>
                </div>

                <button type="submit" name="accion" value="guardar_datos" class="btn btn-secondary">💾 Guardar datos</button>
            </div>
        </form>

        <div class="form-container remito-form">
            <h3 class="section-title">Ítems del remito</h3>

            <?php if(count($items) > 0): ?>
                <table>
                    <thead>
                        <tr><th>#</th><th>Material</th><th>Lote</th><th>Vencimiento</th><th>Cantidad</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($items as $i => $it): ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><?php echo htmlspecialchars($it['material_nombre']); ?></td>
                                <td><?php echo htmlspecialchars($it['lote_actual']); ?></td>
                                <td><?php echo $it['vencimiento_actual'] ? date('m/Y', strtotime($it['vencimiento_actual'])) : '-'; ?></td>
                                <td><strong><?php echo (int)$it['cantidad']; ?></strong></td>
                                <td>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="id_detalle" value="<?php echo $it['id_detalle']; ?>">
                                        <button type="submit" name="accion" value="quitar" class="btn btn-sm btn-danger" title="Quitar del remito">✗</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="fila-total">
                            <td colspan="4">Total de unidades devueltas</td>
                            <td><strong><?php echo $total_unidades; ?></strong></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-muted">Todavía no hay ítems. Agregue los lotes <?php echo $es_nc ? 'bloqueados' : 'vencidos'; ?> que se devuelven.</p>
            <?php endif; ?>

            <?php if(count($disponibles) > 0): ?>
                <form method="POST" class="agregar-lote">
                    <div class="form-group">
                        <label><?php echo $es_nc ? 'Lote bloqueado' : 'Lote vencido'; ?></label>
                        <select name="id_lote" required>
                            <option value="">Seleccione...</option>
                            <?php foreach($disponibles as $l): ?>
                                <option value="<?php echo $l['id_lote']; ?>">
                                    <?php echo htmlspecialchars($l['nombre'] . ' — Lote ' . $l['lote']
                                        . ($es_nc
                                            ? ' — ' . mb_strimwidth($l['bloqueo_detalle'] ?? '', 0, 50, '…')
                                            : ' — Venció ' . date('d/m/Y', strtotime($l['fecha_vencimiento'])))
                                        . ' — Disponible: ' . $l['disponible']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Cantidad</label>
                        <input type="number" name="cantidad" required min="1" step="1" placeholder="Unidades">
                    </div>
                    <div class="form-group">
                        <label>&nbsp;</label>
                        <button type="submit" name="accion" value="agregar" class="btn btn-primary">➕ Agregar</button>
                    </div>
                </form>
                <small class="text-muted">Indique las unidades que realmente van en el envío (las que retiró del estante).</small>
            <?php else: ?>
                <p class="text-muted mt-10">No hay más lotes <?php echo $es_nc ? 'bloqueados' : 'vencidos'; ?> disponibles para agregar.</p>
            <?php endif; ?>
        </div>

        <div class="remito-acciones">
            <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este borrador?')">
                <button type="submit" name="accion" value="eliminar" class="btn btn-secondary">🗑️ Eliminar borrador</button>
            </form>
            <?php $faltan_institucion = datosInstitucionFaltantes($db); ?>
            <?php if(count($items) > 0 && $faltan_institucion): ?>
                <div class="warning-box">
                    ⚠️ Para emitir falta completar <?php echo implode(' y ', $faltan_institucion); ?> de la institución.
                    <?php if(tienePermiso('config.ver')): ?>
                        <a href="../../config/institucion/index.php">Ir a Configuración → Institución</a>
                    <?php else: ?>
                        Avise al administrador.
                    <?php endif; ?>
                </div>
            <?php elseif(count($items) > 0): ?>
                <!-- Emitir guarda también los datos del traslado (usa el formulario de arriba) -->
                <button type="submit" form="form-remito" name="accion" value="emitir" class="btn btn-success btn-lg"
                        onclick="return confirm('Al emitir, el remito recibe número y ya no se puede modificar. ¿Continuar?')">
                    📄 Emitir remito
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
