<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('stock.remitos');

require_once '../../../config/database.php';

// ============================================
// Bloqueo de un lote por NO CONFORMIDAD (retiro de lote, producto distinto al rotulado, etc.)
//
// 1. Bloquear: el lote deja de contar como stock utilizable y no se entrega más.
// 2. Por cada área que recibió unidades de ESTE lote: registrar el aviso, las devoluciones
//    (vuelven a farmacia, al mismo lote bloqueado) y cerrar lo que se consumió.
// 3. Lo que está en farmacia sale con un remito de devolución tipo No conformidad.
// ============================================

$database = new Database();
$db = $database->getConnection();

$id_lote = (int)($_GET['id_lote'] ?? 0);
$usuario = $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];

function obtenerLote($db, $id_lote) {
    $stmt = $db->prepare("SELECT l.*, m.nombre AS material, m.codigo, m.id_material, p.razon_social AS proveedor,
                                 (l.fecha_vencimiento < CURDATE()) AS vencido
                          FROM lotes_material l
                          JOIN material m ON m.id_material = l.id_material
                          LEFT JOIN proveedor p ON p.id_proveedor = l.id_proveedor
                          WHERE l.id_lote = :id");
    $stmt->execute([':id' => $id_lote]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Unidades de este lote entregadas a cada área y devueltas desde cada área
function trazabilidadAreas($db, $id_lote) {
    $stmt = $db->prepare("SELECT a.id_area, a.descripcion AS area,
                                 SUM(CASE WHEN ms.tipo_movimiento = 'egreso' THEN ms.cantidad ELSE 0 END) AS entregado,
                                 SUM(CASE WHEN ms.tipo_movimiento = 'devolucion' THEN ms.cantidad ELSE 0 END) AS devuelto,
                                 r.id_retiro, r.fecha_aviso, r.avisado_a, r.usuario_aviso, r.cerrado, r.fecha_cierre, r.usuario_cierre
                          FROM movimiento_stock ms
                          JOIN area a ON a.id_area = ms.id_area
                          LEFT JOIN lote_retiro_area r ON r.id_lote = ms.id_lote AND r.id_area = ms.id_area
                          WHERE ms.id_lote = :id AND ms.id_area IS NOT NULL
                            AND ms.tipo_movimiento IN ('egreso', 'devolucion')
                          GROUP BY a.id_area, a.descripcion, r.id_retiro, r.fecha_aviso, r.avisado_a, r.usuario_aviso,
                                   r.cerrado, r.fecha_cierre, r.usuario_cierre
                          ORDER BY a.descripcion");
    $stmt->execute([':id' => $id_lote]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Remito en borrador o emitido que ya incluye este lote (no se arma otro)
function remitoActivo($db, $id_lote) {
    $stmt = $db->prepare("SELECT r.id_remito, r.estado, r.punto_venta, r.numero
                          FROM remito_devolucion r
                          JOIN remito_devolucion_detalle d ON d.id_remito = r.id_remito
                          WHERE d.id_lote = :id AND r.estado IN ('borrador', 'emitido')
                          LIMIT 1");
    $stmt->execute([':id' => $id_lote]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Áreas con el retiro todavía abierto (sin cerrar)
function retirosAbiertos($db, $id_lote) {
    $stmt = $db->prepare("SELECT a.descripcion FROM lote_retiro_area r JOIN area a ON a.id_area = r.id_area
                          WHERE r.id_lote = :id AND r.cerrado = 0 ORDER BY a.descripcion");
    $stmt->execute([':id' => $id_lote]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

$lote = obtenerLote($db, $id_lote);
if(!$lote) {
    header("Location: ../index.php?error=" . urlencode("Lote no encontrado"));
    exit();
}

$volver = "../ver.php?id=" . $lote['id_material'];
$error = '';
$mensaje = $_GET['msg'] ?? '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $accion = $_POST['accion'] ?? '';
    $id_area = (int)($_POST['id_area'] ?? 0);

    try {
        // ---------- Bloquear ----------
        if($accion == 'bloquear') {
            $detalle = trim($_POST['detalle'] ?? '');
            if(mb_strlen($detalle) < 10 || mb_strlen($detalle) > 1000) {
                throw new RuntimeException("Indique el motivo del bloqueo (entre 10 y 1000 caracteres)");
            }

            $db->beginTransaction();
            $stmt = $db->prepare("UPDATE lotes_material SET bloqueado = 1, bloqueo_detalle = :det, bloqueo_fecha = NOW(), bloqueo_usuario = :usuario
                                  WHERE id_lote = :id AND bloqueado = 0");
            $stmt->execute([':det' => $detalle, ':usuario' => $usuario, ':id' => $id_lote]);
            if($stmt->rowCount() != 1) {
                throw new RuntimeException("El lote ya está bloqueado");
            }

            // Un retiro abierto por cada área que todavía tiene unidades de este lote
            $stmt_ret = $db->prepare("INSERT INTO lote_retiro_area (id_lote, id_area) VALUES (:lote, :area)
                                      ON DUPLICATE KEY UPDATE cerrado = 0, fecha_aviso = NULL, avisado_a = NULL, usuario_aviso = NULL,
                                                              fecha_cierre = NULL, usuario_cierre = NULL");
            $areas_con_unidades = 0;
            foreach(trazabilidadAreas($db, $id_lote) as $a) {
                if($a['entregado'] - $a['devuelto'] > 0) {
                    $stmt_ret->execute([':lote' => $id_lote, ':area' => $a['id_area']]);
                    $areas_con_unidades++;
                }
            }
            $db->commit();

            $msg = "Lote bloqueado: ya no se entrega."
                 . ($areas_con_unidades ? " Hay $areas_con_unidades área(s) con unidades de este lote: avíseles y registre las devoluciones." : "");
            header("Location: index.php?id_lote=$id_lote&msg=" . urlencode($msg));
            exit();
        }

        // ---------- Desbloquear (por ejemplo, el proveedor confirma que se pueden usar) ----------
        if($accion == 'desbloquear') {
            $motivo = trim($_POST['motivo'] ?? '');
            if(mb_strlen($motivo) < 10 || mb_strlen($motivo) > 500) {
                throw new RuntimeException("Indique el motivo del desbloqueo (entre 10 y 500 caracteres)");
            }
            $stmt = $db->prepare("SELECT COUNT(*) FROM remito_devolucion_detalle d
                                  JOIN remito_devolucion r ON r.id_remito = d.id_remito
                                  WHERE d.id_lote = :id AND r.estado IN ('borrador', 'emitido')");
            $stmt->execute([':id' => $id_lote]);
            if($stmt->fetchColumn() > 0) {
                throw new RuntimeException("El lote está en un remito en borrador o emitido. Quítelo o anule el remito antes de desbloquear");
            }

            $db->beginTransaction();
            // El motivo original queda registrado junto con el desbloqueo
            $stmt = $db->prepare("UPDATE lotes_material
                                  SET bloqueado = 0,
                                      bloqueo_detalle = CONCAT(COALESCE(bloqueo_detalle, ''), '\n[', DATE_FORMAT(NOW(), '%d/%m/%Y %H:%i'), '] Desbloqueado por ', :usuario, ': ', :motivo)
                                  WHERE id_lote = :id AND bloqueado = 1");
            $stmt->execute([':usuario' => $usuario, ':motivo' => $motivo, ':id' => $id_lote]);
            if($stmt->rowCount() != 1) {
                throw new RuntimeException("El lote no está bloqueado");
            }
            $db->prepare("UPDATE lote_retiro_area SET cerrado = 1, fecha_cierre = NOW(), usuario_cierre = :usuario
                          WHERE id_lote = :id AND cerrado = 0")->execute([':usuario' => $usuario, ':id' => $id_lote]);
            $db->commit();

            header("Location: $volver&msg=" . urlencode("Lote " . $lote['lote'] . " desbloqueado: vuelve a estar disponible"));
            exit();
        }

        // ---------- Armar el remito de devolución de este lote (cuando todas las áreas están cerradas) ----------
        if($accion == 'armar_remito') {
            if(!$lote['bloqueado'] || $lote['cantidad_actual'] <= 0) {
                throw new RuntimeException("El lote no está bloqueado o no tiene unidades en farmacia");
            }
            $abiertas = retirosAbiertos($db, $id_lote);
            if($abiertas) {
                throw new RuntimeException("Primero cierre el retiro de: " . implode(', ', $abiertas));
            }
            if(remitoActivo($db, $id_lote)) {
                throw new RuntimeException("El lote ya está en un remito en borrador o emitido");
            }

            // Destinatario: el proveedor del lote (se puede cambiar en el borrador)
            $stmt = $db->prepare("SELECT id_proveedor FROM proveedor WHERE id_proveedor = :id AND activo = 1");
            $stmt->execute([':id' => (int)$lote['id_proveedor']]);
            $id_prov = $stmt->fetchColumn()
                    ?: $db->query("SELECT id_proveedor FROM proveedor WHERE activo = 1 ORDER BY razon_social LIMIT 1")->fetchColumn();
            if(!$id_prov) {
                throw new RuntimeException("No hay proveedores activos para usar como destinatario");
            }
            $pv = (int)$db->query("SELECT remito_punto_venta FROM institucion WHERE id = 1")->fetchColumn();

            $db->beginTransaction();
            $db->prepare("INSERT INTO remito_devolucion (punto_venta, id_proveedor, estado, tipo, usuario_creacion)
                          VALUES (:pv, :prov, 'borrador', 'no_conformidad', :usuario)")
               ->execute([':pv' => $pv ?: 1, ':prov' => $id_prov, ':usuario' => $usuario]);
            $id_remito = $db->lastInsertId();
            $db->prepare("INSERT INTO remito_devolucion_detalle (id_remito, id_lote, id_material, cantidad)
                          VALUES (:remito, :lote, :material, :cant)")
               ->execute([':remito' => $id_remito, ':lote' => $id_lote, ':material' => $lote['id_material'], ':cant' => (int)$lote['cantidad_actual']]);
            $db->commit();

            header("Location: ../remitos/editar.php?id=$id_remito&msg=" . urlencode("Remito armado con las " . (int)$lote['cantidad_actual'] . " unidades del lote " . $lote['lote'] . ". Revise los datos del traslado y emítalo"));
            exit();
        }

        // Las acciones por área solo valen con el lote bloqueado y un retiro abierto en esa área
        if(in_array($accion, ['aviso', 'devolucion', 'cerrar'])) {
            if(!$lote['bloqueado']) {
                throw new RuntimeException("El lote no está bloqueado");
            }
            $stmt = $db->prepare("SELECT * FROM lote_retiro_area WHERE id_lote = :lote AND id_area = :area AND cerrado = 0");
            $stmt->execute([':lote' => $id_lote, ':area' => $id_area]);
            if(!$stmt->fetch()) {
                throw new RuntimeException("No hay un retiro abierto para esa área");
            }
        }

        // ---------- Aviso al área ----------
        if($accion == 'aviso') {
            $avisado_a = trim($_POST['avisado_a'] ?? '');
            if(mb_strlen($avisado_a) < 3 || mb_strlen($avisado_a) > 100) {
                throw new RuntimeException("Indique a quién se le avisó (entre 3 y 100 caracteres)");
            }
            $stmt = $db->prepare("UPDATE lote_retiro_area SET fecha_aviso = NOW(), avisado_a = :avisado, usuario_aviso = :usuario
                                  WHERE id_lote = :lote AND id_area = :area AND cerrado = 0");
            $stmt->execute([':avisado' => $avisado_a, ':usuario' => $usuario, ':lote' => $id_lote, ':area' => $id_area]);
            header("Location: index.php?id_lote=$id_lote&msg=" . urlencode("Aviso registrado"));
            exit();
        }

        // ---------- Devolución desde el área: las unidades vuelven al lote (bloqueado) ----------
        if($accion == 'devolucion') {
            $cantidad = (int)($_POST['cantidad'] ?? 0);

            $db->beginTransaction();
            // Se bloquean el retiro, el lote y el material hasta terminar
            $db->prepare("SELECT id_retiro FROM lote_retiro_area WHERE id_lote = :lote AND id_area = :area FOR UPDATE")
               ->execute([':lote' => $id_lote, ':area' => $id_area]);
            $db->prepare("SELECT id_lote FROM lotes_material WHERE id_lote = :id FOR UPDATE")->execute([':id' => $id_lote]);
            $stmt = $db->prepare("SELECT stock_actual FROM material WHERE id_material = :id FOR UPDATE");
            $stmt->execute([':id' => $lote['id_material']]);
            $stock = (int)$stmt->fetchColumn();

            $area = null;
            foreach(trazabilidadAreas($db, $id_lote) as $a) {
                if((int)$a['id_area'] === $id_area) $area = $a;
            }
            $pendiente = $area ? (int)$area['entregado'] - (int)$area['devuelto'] : 0;
            if($cantidad < 1 || $cantidad > $pendiente) {
                throw new RuntimeException("La cantidad devuelta debe estar entre 1 y $pendiente");
            }

            // Solicitud de la última entrega de este lote a esa área (para el historial)
            $stmt = $db->prepare("SELECT id_solicitud FROM movimiento_stock
                                  WHERE id_lote = :lote AND id_area = :area AND tipo_movimiento = 'egreso'
                                  ORDER BY id_movimiento DESC LIMIT 1");
            $stmt->execute([':lote' => $id_lote, ':area' => $id_area]);
            $id_solicitud = $stmt->fetchColumn() ?: null;

            $db->prepare("UPDATE lotes_material SET cantidad_actual = cantidad_actual + :cant WHERE id_lote = :id")
               ->execute([':cant' => $cantidad, ':id' => $id_lote]);

            // El trigger de movimiento_stock actualiza material.stock_actual con stock_posterior
            $stmt = $db->prepare("INSERT INTO movimiento_stock (
                    id_material, tipo_movimiento, cantidad, stock_anterior, stock_posterior,
                    fecha, hora, lote, id_lote, motivo, id_personal, id_solicitud, id_area
                ) VALUES (
                    :material, 'devolucion', :cant, :ant, :post, CURDATE(), CURTIME(), :lote, :id_lote, :motivo, :usuario, :solicitud, :area
                )");
            $stmt->execute([
                ':material' => $lote['id_material'], ':cant' => $cantidad, ':ant' => $stock, ':post' => $stock + $cantidad,
                ':lote' => $lote['lote'], ':id_lote' => $id_lote,
                ':motivo' => "Devolución de " . $area['area'] . " por bloqueo del lote " . $lote['lote'],
                ':usuario' => $usuario, ':solicitud' => $id_solicitud, ':area' => $id_area
            ]);

            $db->prepare("UPDATE stock_area SET cantidad = GREATEST(cantidad - :cant, 0) WHERE id_material = :material AND id_area = :area")
               ->execute([':cant' => $cantidad, ':material' => $lote['id_material'], ':area' => $id_area]);

            // Si volvió todo lo entregado, el retiro de esa área queda cerrado
            if($cantidad == $pendiente) {
                $db->prepare("UPDATE lote_retiro_area SET cerrado = 1, fecha_cierre = NOW(), usuario_cierre = :usuario
                              WHERE id_lote = :lote AND id_area = :area")
                   ->execute([':usuario' => $usuario, ':lote' => $id_lote, ':area' => $id_area]);
            }
            $db->commit();

            header("Location: index.php?id_lote=$id_lote&msg=" . urlencode("Devolución registrada: $cantidad unidad(es) de " . $area['area'] . " volvieron a farmacia (bloqueadas)"));
            exit();
        }

        // ---------- Cerrar: lo que no volvió se considera consumido ----------
        if($accion == 'cerrar') {
            $stmt = $db->prepare("UPDATE lote_retiro_area SET cerrado = 1, fecha_cierre = NOW(), usuario_cierre = :usuario
                                  WHERE id_lote = :lote AND id_area = :area AND cerrado = 0");
            $stmt->execute([':usuario' => $usuario, ':lote' => $id_lote, ':area' => $id_area]);
            header("Location: index.php?id_lote=$id_lote&msg=" . urlencode("Retiro del área cerrado: las unidades que no volvieron quedan como consumidas"));
            exit();
        }
    } catch(PDOException $e) {
        // Va primero: PDOException hereda de RuntimeException
        if($db->inTransaction()) $db->rollBack();
        error_log("GESIFAR bloqueo de lote: " . $e->getMessage());
        $error = "No se pudo completar la operación. Intente nuevamente y, si el problema sigue, avise al administrador";
    } catch(RuntimeException $e) {
        if($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }

    $lote = obtenerLote($db, $id_lote);
}

$areas = trazabilidadAreas($db, $id_lote);
$abiertas = retirosAbiertos($db, $id_lote);
$remito_activo = remitoActivo($db, $id_lote);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Bloqueo de Lote <?php echo htmlspecialchars($lote['lote']); ?></title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/bloqueo.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>🚫 Lote <?php echo htmlspecialchars($lote['lote']); ?></h1>
                    <p><?php echo htmlspecialchars($lote['codigo'] . ' - ' . $lote['material']); ?></p>
                </div>
                <div>
                    <a href="<?php echo $volver; ?>" class="btn btn-secondary">← Volver a la ficha</a>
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
                <div class="detail-row"><span class="detail-label">En farmacia:</span><span class="detail-value"><strong><?php echo (int)$lote['cantidad_actual']; ?></strong> unidades</span></div>
                <div class="detail-row"><span class="detail-label">Vencimiento:</span><span class="detail-value"><?php echo $lote['fecha_vencimiento'] ? date('d/m/Y', strtotime($lote['fecha_vencimiento'])) : '-'; ?><?php echo $lote['vencido'] ? ' <span class="text-danger fw-bold">(vencido)</span>' : ''; ?></span></div>
                <div class="detail-row"><span class="detail-label">Proveedor:</span><span class="detail-value"><?php echo htmlspecialchars($lote['proveedor'] ?? '-'); ?></span></div>
                <div class="detail-row"><span class="detail-label">Estado:</span><span class="detail-value">
                    <?php if($lote['bloqueado']): ?>
                        <span class="lote-bloqueado">🚫 Bloqueado</span> desde <?php echo date('d/m/Y H:i', strtotime($lote['bloqueo_fecha'])); ?> (<?php echo htmlspecialchars($lote['bloqueo_usuario'] ?? ''); ?>)
                    <?php else: ?>
                        <span class="text-success fw-bold">✓ Disponible</span>
                    <?php endif; ?>
                </span></div>
            </div>
            <?php if($lote['bloqueo_detalle']): ?>
                <p class="mt-10"><strong>Motivo:</strong><br><?php echo nl2br(htmlspecialchars($lote['bloqueo_detalle'])); ?></p>
            <?php endif; ?>
        </div>

        <?php if(!$lote['bloqueado']): ?>
            <!-- ========== Bloquear ========== -->
            <div class="form-container bloqueo-form">
                <h3 class="section-title">Bloquear por no conformidad</h3>
                <p>El lote deja de contar como stock utilizable y no se entrega más. Las unidades que están en las áreas se recuperan desde esta misma pantalla.</p>
                <form method="POST">
                    <div class="form-group">
                        <label>Motivo <span class="required">*</span></label>
                        <textarea name="detalle" rows="3" required minlength="10" maxlength="1000"
                                  placeholder="Ej: Aviso del proveedor del 20/12: llegaron talle S rotulados como M"></textarea>
                    </div>
                    <button type="submit" name="accion" value="bloquear" class="btn btn-danger"
                            onclick="return confirm('¿Bloquear el lote <?php echo htmlspecialchars($lote['lote'], ENT_QUOTES); ?>? No se podrá entregar.')">🚫 Bloquear lote</button>
                </form>
            </div>
        <?php endif; ?>

        <!-- ========== Dónde está el lote ========== -->
        <div class="form-container bloqueo-form">
            <h3 class="section-title">Unidades entregadas a las áreas</h3>
            <?php if(count($areas) == 0): ?>
                <p class="text-muted">No se entregaron unidades de este lote a ninguna área.</p>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr><th>Área</th><th>Entregado</th><th>Recibido</th><th>Pendiente</th><th>Aviso</th><th>Acciones</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($areas as $a):
                                $pendiente = (int)$a['entregado'] - (int)$a['devuelto'];
                                $abierto = $lote['bloqueado'] && $a['id_retiro'] && !$a['cerrado'];
                            ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($a['area']); ?></strong></td>
                                    <td><?php echo (int)$a['entregado']; ?></td>
                                    <td><?php echo (int)$a['devuelto']; ?></td>
                                    <td>
                                        <?php if($a['cerrado'] && $pendiente > 0): ?>
                                            <span class="text-muted"><?php echo $pendiente; ?> consumidas</span>
                                        <?php else: ?>
                                            <strong class="<?php echo $abierto && $pendiente > 0 ? 'text-danger' : ''; ?>"><?php echo $pendiente; ?></strong>
                                        <?php endif; ?>
                                    </td>
                                    <td class="aviso-celda">
                                        <?php if($a['fecha_aviso']): ?>
                                            <?php echo date('d/m/Y H:i', strtotime($a['fecha_aviso'])); ?><br>
                                            <small>Avisado a: <?php echo htmlspecialchars($a['avisado_a']); ?> (por <?php echo htmlspecialchars($a['usuario_aviso']); ?>)</small>
                                        <?php elseif($abierto): ?>
                                            <span class="text-warning fw-bold">Sin avisar</span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                        <?php if($a['cerrado']): ?>
                                            <br><small class="text-success">✓ Cerrado <?php echo date('d/m/Y', strtotime($a['fecha_cierre'])); ?> (<?php echo htmlspecialchars($a['usuario_cierre']); ?>)</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($abierto): ?>
                                            <form method="POST" class="accion-area">
                                                <input type="hidden" name="id_area" value="<?php echo $a['id_area']; ?>">
                                                <input type="text" name="avisado_a" required minlength="3" maxlength="100" placeholder="Avisado a (nombre)">
                                                <button type="submit" name="accion" value="aviso" class="btn btn-sm btn-secondary">📣 Aviso</button>
                                            </form>
                                            <form method="POST" class="accion-area">
                                                <input type="hidden" name="id_area" value="<?php echo $a['id_area']; ?>">
                                                <input type="number" name="cantidad" required min="1" max="<?php echo $pendiente; ?>" step="1" placeholder="Unidades">
                                                <button type="submit" name="accion" value="devolucion" class="btn btn-sm btn-primary">📥 Recibidas</button>
                                            </form>
                                            <form method="POST" class="accion-area accion-area-cerrar" onsubmit="return confirm('Las <?php echo $pendiente; ?> unidades que no volvieron quedan como consumidas. ¿Cerrar?')">
                                                <input type="hidden" name="id_area" value="<?php echo $a['id_area']; ?>">
                                                <button type="submit" name="accion" value="cerrar" class="btn btn-sm btn-success">✓ Cerrar (resto consumido)</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <small class="text-muted">Solo se cuentan las unidades de ESTE lote. Al devolver, el área debe entregar las cajas con este número de lote.</small>
            <?php endif; ?>
        </div>

        <?php if($lote['bloqueado']): ?>
            <!-- El remito se arma desde acá, cuando ya no queda ninguna área por recuperar -->
            <div class="remito-acciones mb-20">
                <?php if($remito_activo): ?>
                    <a href="../remitos/<?php echo $remito_activo['estado'] == 'borrador' ? 'editar' : 'ver'; ?>.php?id=<?php echo $remito_activo['id_remito']; ?>" class="btn btn-primary">
                        🚚 Ver remito <?php echo $remito_activo['numero'] ? sprintf('%04d-%08d', $remito_activo['punto_venta'], $remito_activo['numero']) : '(borrador)'; ?>
                    </a>
                <?php elseif($lote['cantidad_actual'] > 0): ?>
                    <form method="POST" class="remito-armar">
                        <button type="submit" name="accion" value="armar_remito" class="btn btn-primary" <?php echo $abiertas ? 'disabled' : ''; ?>>
                            🚚 Armar remito de devolución (<?php echo (int)$lote['cantidad_actual']; ?> unidades)
                        </button>
                        <?php if($abiertas): ?>
                            <small class="text-muted">Se habilita al cerrar el retiro de: <?php echo htmlspecialchars(implode(', ', $abiertas)); ?></small>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>

            <!-- ========== Desbloquear ========== -->
            <div class="form-container bloqueo-form">
                <h3 class="section-title">Desbloquear</h3>
                <p class="text-muted">Solo si el lote finalmente se puede usar (por ejemplo, el proveedor lo confirma). Vuelve a estar disponible para entregar.</p>
                <form method="POST">
                    <div class="form-group">
                        <label>Motivo <span class="required">*</span></label>
                        <input type="text" name="motivo" required minlength="10" maxlength="500" placeholder="Ej: El proveedor confirmó que el lote no está afectado">
                    </div>
                    <button type="submit" name="accion" value="desbloquear" class="btn btn-secondary"
                            onclick="return confirm('¿Desbloquear el lote? Vuelve a estar disponible.')">🔓 Desbloquear</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
