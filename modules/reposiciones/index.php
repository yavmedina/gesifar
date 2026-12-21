<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('reposiciones.ver');

require_once '../../config/database.php';
require_once '_comun.php';

// ============================================
// Reposiciones mensuales: total requerido del mes y servicios en orden de prioridad
// ============================================

$database = new Database();
$db = $database->getConnection();

$puede = tienePermiso('reposiciones.gestionar');
$mensaje = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';

// Período a ver: el mes actual por defecto. Solo se entrega en el mes actual
// El mes se elige con dos listas (mes y año) y el botón Ir.
// Los años arrancan en el de la primera reposición registrada (o el actual, si todavía no hay ninguna).
$anio_inicio = (int)($db->query("SELECT LEFT(MIN(periodo), 4) FROM reposicion_entrega")->fetchColumn() ?: date('Y'));
$anio_inicio = min($anio_inicio, (int)date('Y'));

$mes_sel = (int)($_GET['mes'] ?? date('n'));
$anio_sel = (int)($_GET['anio'] ?? date('Y'));
$aviso_periodo = '';
if($mes_sel < 1 || $mes_sel > 12 || $anio_sel < $anio_inicio || $anio_sel > (int)date('Y')) {
    $mes_sel = (int)date('n');
    $anio_sel = (int)date('Y');
}
$periodo = sprintf('%04d-%02d', $anio_sel, $mes_sel);
if($periodo > periodoActual()) {
    $aviso_periodo = nombrePeriodo($periodo) . " todavía no llegó: se muestra el mes actual";
    $periodo = periodoActual();
    $mes_sel = (int)date('n');
    $anio_sel = (int)date('Y');
}
// Compatibilidad con enlaces anteriores (?periodo=AAAA-MM)
if(isset($_GET['periodo']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['periodo']) && $_GET['periodo'] <= periodoActual()) {
    $periodo = $_GET['periodo'];
    $anio_sel = (int)substr($periodo, 0, 4);
    $mes_sel = (int)substr($periodo, 5, 2);
}
$es_actual = ($periodo == periodoActual());

if($_SERVER['REQUEST_METHOD'] == 'POST' && $puede) {
    $accion = $_POST['accion'] ?? '';
    $id_area = (int)($_POST['id_area'] ?? 0);
    try {
        if($accion == 'agregar_servicio') {
            $stmt = $db->prepare("SELECT descripcion FROM area WHERE id_area = :id AND activo = 1
                                    AND id_area NOT IN (SELECT id_area FROM reposicion_servicio)");
            $stmt->execute([':id' => $id_area]);
            $nombre = $stmt->fetchColumn();
            if(!$nombre) {
                throw new RuntimeException("Seleccione un área activa que todavía no esté en las reposiciones");
            }
            // Entra al final: la prioridad se acomoda después con las flechas
            $db->prepare("INSERT INTO reposicion_servicio (id_area, prioridad)
                          SELECT :id, COALESCE(MAX(prioridad), 0) + 1 FROM reposicion_servicio")->execute([':id' => $id_area]);
            header("Location: servicio.php?id_area=$id_area&msg=" . urlencode("$nombre agregado. Cargue los materiales que recibe por mes"));
            exit();
        }

        if($accion == 'subir' || $accion == 'bajar') {
            $db->beginTransaction();
            $stmt = $db->prepare("SELECT prioridad FROM reposicion_servicio WHERE id_area = :id FOR UPDATE");
            $stmt->execute([':id' => $id_area]);
            $prio = $stmt->fetchColumn();
            $stmt = $db->prepare("SELECT id_area, prioridad FROM reposicion_servicio
                                  WHERE prioridad " . ($accion == 'subir' ? "< :p ORDER BY prioridad DESC" : "> :p ORDER BY prioridad ASC") . " LIMIT 1 FOR UPDATE");
            $stmt->execute([':p' => $prio]);
            $vecino = $stmt->fetch(PDO::FETCH_ASSOC);
            if($prio !== false && $vecino) {
                // Intercambio de prioridades (el -1 transitorio evita chocar con la clave única)
                $upd = $db->prepare("UPDATE reposicion_servicio SET prioridad = :p WHERE id_area = :id");
                $upd->execute([':p' => -1, ':id' => $id_area]);
                $upd->execute([':p' => $prio, ':id' => $vecino['id_area']]);
                $upd->execute([':p' => $vecino['prioridad'], ':id' => $id_area]);
            }
            $db->commit();
            header("Location: index.php?mes=$mes_sel&anio=$anio_sel");
            exit();
        }
    } catch(PDOException $e) {
        if($db->inTransaction()) $db->rollBack();
        error_log("GESIFAR reposiciones: " . $e->getMessage());
        $error = "No se pudo completar la operación. Intente nuevamente y, si el problema sigue, avise al administrador";
    } catch(RuntimeException $e) {
        if($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }
}

// Servicios con sus ítems y el estado del mes
$servicios = serviciosPlan($db);
$total = [];   // id_material => sumatoria
foreach($servicios as &$s) {
    $s['items'] = itemsServicio($db, $s['id_area'], $periodo);
    $s['estado'] = estadoMes($s['items']);
    $s['entregas'] = entregasMes($db, $s['id_area'], $periodo);
    foreach($s['items'] as $it) {
        $id = $it['id_material'];
        if(!isset($total[$id])) {
            $total[$id] = ['codigo' => $it['codigo'], 'nombre' => $it['nombre'], 'requerido' => 0, 'entregado' => 0,
                           'utilizable' => (int)$it['utilizable'], 'presentaciones' => []];
        }
        $total[$id]['requerido'] += $it['cantidad'];
        $total[$id]['entregado'] += min($it['entregado'], $it['cantidad']);
        $total[$id]['presentaciones'][$it['presentacion'] ?? '-'] = true;
    }
}
unset($s);
uasort($total, function($a, $b) { return strcmp($a['nombre'], $b['nombre']); });

// Faltante: lo que todavía hay que entregar este mes y no alcanza el stock utilizable
$faltantes = 0;
$hay_pendiente = false;   // sin nada pendiente no hay hoja de carga para imprimir
foreach($total as &$t) {
    $t['pendiente'] = $t['requerido'] - $t['entregado'];
    if($t['pendiente'] > 0) $hay_pendiente = true;
    $t['faltante'] = max(0, $t['pendiente'] - $t['utilizable']);
    if($t['faltante'] > 0) $faltantes++;
}
unset($t);

$areas_libres = $db->query("SELECT id_area, descripcion FROM area WHERE activo = 1
                            AND id_area NOT IN (SELECT id_area FROM reposicion_servicio) ORDER BY descripcion")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Reposiciones Mensuales</title>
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
                    <h1>🔄 Reposiciones Mensuales</h1>
                    <p>Lo que recibe cada servicio por mes, en orden de prioridad</p>
                </div>
                <div class="flex-gap">
                <?php if($es_actual && $hay_pendiente): ?>
                    <a href="hoja.php" target="_blank" rel="noopener" class="btn btn-primary" title="Total para cargar el carrito y recorrido por servicio, para tildar a mano">🖨️ Hoja de carga y recorrido</a>
                <?php elseif($es_actual): ?>
                    <button type="button" class="btn btn-secondary rep-btn-inactivo" disabled title="Todos los servicios ya recibieron la reposición del mes, o todavía no tienen materiales">🖨️ Nada pendiente este mes</button>
                <?php endif; ?>
                <form method="GET" class="rep-periodo">
                    <select name="mes" aria-label="Mes">
                        <?php foreach(range(1, 12) as $m): ?>
                            <option value="<?php echo $m; ?>" <?php echo $m == $mes_sel ? 'selected' : ''; ?>><?php echo explode(' ', nombrePeriodo(sprintf('2000-%02d', $m)))[0]; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="anio" aria-label="Año">
                        <?php foreach(range((int)date('Y'), $anio_inicio) as $a): ?>
                            <option value="<?php echo $a; ?>" <?php echo $a == $anio_sel ? 'selected' : ''; ?>><?php echo $a; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-secondary">Ir</button>
                </form>
                </div>
            </div>
        </div>

        <?php if($mensaje): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($mensaje); ?>
                <?php if(!empty($_GET['comprobante'])): ?>
                    · <a href="../stock/movimientos/comprobante.php?id=<?php echo (int)$_GET['comprobante']; ?>" target="_blank" rel="noopener" class="fw-bold">📄 Imprimir comprobante de entrega para firmar</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if($aviso_periodo): ?>
            <div class="info-box mb-20"><?php echo htmlspecialchars($aviso_periodo); ?></div>
        <?php endif; ?>
        <?php if(!$es_actual): ?>
            <div class="info-box mb-20">Está viendo <?php echo nombrePeriodo($periodo); ?>: solo consulta. Las entregas se hacen en el mes actual.</div>
        <?php endif; ?>

        <!-- ========== Total requerido del mes ========== -->
        <details class="rep-total mb-20">
            <summary>
                <span>📦 <strong>Total requerido · <?php echo nombrePeriodo($periodo); ?></strong> · <?php echo count($total); ?> material(es)</span>
                <span>
                    <?php if($faltantes > 0): ?>
                        <span class="text-danger fw-bold">⚠️ <?php echo $faltantes; ?> con stock insuficiente</span> ·
                    <?php endif; ?>
                    <span class="text-muted">clic para ver</span>
                </span>
            </summary>
            <?php if(count($total) == 0): ?>
                <p class="text-muted">Todavía no hay materiales en las reposiciones.</p>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr><th>Código</th><th>Material</th><th>Presentación</th><th>Requerido</th><th>Entregado</th><th>Pendiente</th><th>Stock utilizable</th><th>Faltante</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($total as $t): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($t['codigo']); ?></td>
                                    <td><?php echo htmlspecialchars($t['nombre']); ?></td>
                                    <td><?php echo count($t['presentaciones']) == 1 ? htmlspecialchars(key($t['presentaciones'])) : 'Varias'; ?></td>
                                    <td><strong><?php echo $t['requerido']; ?></strong></td>
                                    <td><?php echo $t['entregado']; ?></td>
                                    <td><?php echo $t['pendiente']; ?></td>
                                    <td><?php echo $t['utilizable']; ?></td>
                                    <td class="<?php echo $t['faltante'] > 0 ? 'text-danger fw-bold' : 'text-success'; ?>"><?php echo $t['faltante'] > 0 ? $t['faltante'] : '✓'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <small class="text-muted">Faltante = lo pendiente de entregar este mes que no cubre el stock utilizable (sin vencidos ni bloqueados).</small>
            <?php endif; ?>
        </details>

        <?php if($puede && count($areas_libres) > 0): ?>
            <form method="POST" class="rep-agregar mb-20">
                <select name="id_area" required>
                    <option value="">Agregar un servicio a las reposiciones...</option>
                    <?php foreach($areas_libres as $a): ?>
                        <option value="<?php echo $a['id_area']; ?>"><?php echo htmlspecialchars($a['descripcion']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" name="accion" value="agregar_servicio" class="btn btn-primary">➕ Agregar servicio</button>
            </form>
        <?php endif; ?>

        <?php if(count($servicios) == 0): ?>
            <div class="empty-message">No hay servicios con reposición mensual. Agregue uno para empezar.</div>
        <?php endif; ?>

        <!-- ========== Servicios por prioridad ========== -->
        <?php foreach($servicios as $i => $s): $est = etiquetaEstadoMes($s['estado']); ?>
            <div class="rep-servicio">
                <div class="rep-servicio-header">
                    <div class="rep-servicio-titulo">
                        <?php if($puede): ?>
                            <form method="POST" class="rep-flechas">
                                <input type="hidden" name="id_area" value="<?php echo $s['id_area']; ?>">
                                <button type="submit" name="accion" value="subir" class="btn btn-sm btn-secondary" title="Subir prioridad" <?php echo $i == 0 ? 'disabled' : ''; ?>>▲</button>
                                <button type="submit" name="accion" value="bajar" class="btn btn-sm btn-secondary" title="Bajar prioridad" <?php echo $i == count($servicios) - 1 ? 'disabled' : ''; ?>>▼</button>
                            </form>
                        <?php endif; ?>
                        <h3><?php echo htmlspecialchars($s['area']); ?> <span class="rep-prioridad">prioridad <?php echo (int)$s['prioridad']; ?></span></h3>
                        <span class="estado-rep <?php echo $est['clase']; ?>"><?php echo $est['texto']; ?></span>
                    </div>
                    <?php if($puede): ?>
                        <div class="flex-gap">
                            <a href="servicio.php?id_area=<?php echo $s['id_area']; ?>" class="btn btn-sm btn-warning">✏️ Editar</a>
                            <?php if($es_actual && in_array($s['estado'], ['pendiente', 'parcial'])): ?>
                                <a href="entregar.php?id_area=<?php echo $s['id_area']; ?>" class="btn btn-sm btn-success">🚚 Entregar</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if(count($s['items']) == 0): ?>
                    <p class="text-muted rep-vacio">Sin materiales. Use ✏️ Editar para cargar lo que recibe por mes.</p>
                <?php else: ?>
                    <table class="rep-items">
                        <thead>
                            <tr><th>Material</th><th>Por mes</th><th>Presentación</th><th>Entregado en <?php echo nombrePeriodo($periodo); ?></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($s['items'] as $it): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($it['codigo'] . ' - ' . $it['nombre']); ?></td>
                                    <td><strong><?php echo (int)$it['cantidad']; ?></strong></td>
                                    <td><?php echo htmlspecialchars($it['presentacion'] ?? '-'); ?></td>
                                    <td class="<?php echo $it['entregado'] >= $it['cantidad'] ? 'text-success fw-bold' : ''; ?>"><?php echo (int)$it['entregado']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <?php if(count($s['entregas']) > 0): ?>
                    <div class="rep-comprobantes">
                        Comprobantes de <?php echo nombrePeriodo($periodo); ?>:
                        <?php foreach($s['entregas'] as $k => $e): ?>
                            <?php echo $k > 0 ? '·' : ''; ?>
                            <?php if($e['archivo_pdf']): ?>
                                <a href="../stock/movimientos/comprobante.php?id=<?php echo $e['id_egreso']; ?>" target="_blank" rel="noopener">📄 <?php echo htmlspecialchars($e['codigo_egreso']); ?></a>
                            <?php else: ?>
                                <?php echo htmlspecialchars($e['codigo_egreso']); ?>
                            <?php endif; ?>
                            <small class="text-muted">(<?php echo date('d/m H:i', strtotime($e['fecha'])); ?>)</small>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
