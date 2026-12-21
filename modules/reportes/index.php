<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('reportes.basicos');

require_once '../../config/database.php';
require_once '_comun.php';

// ============================================
// Reportes: movimientos generales, movimientos de un material y documentos PDF,
// para un mes, un trimestre o un año.
// ============================================

$database = new Database();
$db = $database->getConnection();

$vista = in_array($_GET['vista'] ?? '', ['movimientos', 'material', 'documentos']) ? $_GET['vista'] : 'movimientos';
$sentido = in_array($_GET['sentido'] ?? '', ['ingresos', 'egresos', 'todos']) ? $_GET['sentido'] : 'todos';
$id_material = (int)($_GET['id_material'] ?? 0);

$anio_inicio = anioInicio($db);
$per = leerPeriodo($anio_inicio);
$consultado = isset($_GET['ir']);   // los resultados se muestran al apretar "Ver reporte"

$materiales = $db->query("SELECT id_material, codigo, nombre, activo FROM material ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);

$movs = [];
$docs = [];
$material = null;
if($consultado && empty($per['error'])) {
    if($vista == 'movimientos') {
        $movs = movimientos($db, $per['desde'], $per['hasta'], $sentido);
    } elseif($vista == 'material' && $id_material) {
        foreach($materiales as $m) {
            if($m['id_material'] == $id_material) $material = $m;
        }
        if($material) {
            $movs = movimientos($db, $per['desde'], $per['hasta'], 'todos', $id_material);
            $stock_inicial = stockAl($db, $id_material, $per['desde']);
            $stock_final = count($movs) ? (int)end($movs)['stock_posterior'] : $stock_inicial;
        }
    } elseif($vista == 'documentos') {
        $docs = documentosPeriodo($db, $per['desde'], $per['hasta']);
    }
}
$tot = totalesMovimientos($movs);
$query = http_build_query(array_merge($_GET, ['ir' => 1]));
$nombres_sentido = ['todos' => 'Ingresos y egresos', 'ingresos' => 'Ingresos', 'egresos' => 'Egresos'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Reportes</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/reportes/reportes.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <h1>📊 Reportes</h1>
            <p>Movimientos de stock y documentos del sistema por mes, trimestre o año</p>
        </div>

        <!-- ========== Tipo de reporte ========== -->
        <div class="rep-tabs mb-20">
            <a href="?vista=movimientos" class="<?php echo $vista == 'movimientos' ? 'activa' : ''; ?>">📋 Movimientos generales</a>
            <a href="?vista=material" class="<?php echo $vista == 'material' ? 'activa' : ''; ?>">🔎 Por material</a>
            <a href="?vista=documentos" class="<?php echo $vista == 'documentos' ? 'activa' : ''; ?>">📄 Documentos PDF</a>
        </div>

        <!-- ========== Filtros ========== -->
        <form method="GET" class="form-container rep-filtros mb-20">
            <input type="hidden" name="vista" value="<?php echo $vista; ?>">
            <input type="hidden" name="ir" value="1">

            <?php if($vista == 'movimientos'): ?>
                <div class="form-group">
                    <label>Movimientos</label>
                    <select name="sentido">
                        <?php foreach($nombres_sentido as $k => $v): ?>
                            <option value="<?php echo $k; ?>" <?php echo $sentido == $k ? 'selected' : ''; ?>><?php echo $v; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php elseif($vista == 'material'): ?>
                <div class="form-group rep-filtro-material">
                    <label>Material <span class="required">*</span></label>
                    <select name="id_material" required>
                        <option value="">Seleccione...</option>
                        <?php foreach($materiales as $m): ?>
                            <option value="<?php echo $m['id_material']; ?>" <?php echo $id_material == $m['id_material'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($m['codigo'] . ' - ' . $m['nombre'] . ($m['activo'] ? '' : ' (inactivo)')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label>Período</label>
                <select name="periodo" id="rep-periodo">
                    <option value="mes" <?php echo ($per['tipo'] ?? 'mes') == 'mes' ? 'selected' : ''; ?>>Mes</option>
                    <option value="trimestre" <?php echo ($per['tipo'] ?? '') == 'trimestre' ? 'selected' : ''; ?>>Trimestre</option>
                    <option value="anio" <?php echo ($per['tipo'] ?? '') == 'anio' ? 'selected' : ''; ?>>Año</option>
                </select>
            </div>
            <div class="form-group" data-periodo="mes">
                <label>Mes</label>
                <select name="mes">
                    <?php foreach(range(1, 12) as $m): ?>
                        <option value="<?php echo $m; ?>" <?php echo ($per['mes'] ?? date('n')) == $m ? 'selected' : ''; ?>><?php echo nombreMes($m); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" data-periodo="trimestre">
                <label>Trimestre</label>
                <select name="trimestre">
                    <?php foreach([1 => 'Ene - Mar', 2 => 'Abr - Jun', 3 => 'Jul - Sep', 4 => 'Oct - Dic'] as $q => $txt): ?>
                        <option value="<?php echo $q; ?>" <?php echo ($per['trimestre'] ?? 1) == $q ? 'selected' : ''; ?>><?php echo "{$q}° ($txt)"; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Año</label>
                <select name="anio">
                    <?php foreach(range((int)date('Y'), $anio_inicio) as $a): ?>
                        <option value="<?php echo $a; ?>" <?php echo ($per['anio'] ?? date('Y')) == $a ? 'selected' : ''; ?>><?php echo $a; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>&nbsp;</label>
                <button type="submit" class="btn btn-primary">Ver reporte</button>
            </div>
        </form>

        <?php if($consultado && !empty($per['error'])): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($per['error']); ?></div>

        <?php elseif($consultado && ($vista != 'material' || $material)): ?>
            <div class="rep-resultado-header mb-20">
                <h2>
                    <?php if($vista == 'movimientos'): ?><?php echo $nombres_sentido[$sentido]; ?>
                    <?php elseif($vista == 'material'): ?><?php echo htmlspecialchars($material['codigo'] . ' - ' . $material['nombre']); ?>
                    <?php else: ?>Documentos PDF<?php endif; ?>
                    <span class="rep-periodo-etiqueta">· <?php echo htmlspecialchars($per['etiqueta']); ?></span>
                </h2>
                <?php if($vista != 'documentos' && count($movs) > 0 && tienePermiso('reportes.exportar')): ?>
                    <a href="pdf.php?<?php echo htmlspecialchars($query); ?>" target="_blank" rel="noopener" class="btn btn-primary">📄 Exportar PDF</a>
                <?php endif; ?>
            </div>

            <?php if($vista != 'documentos'): ?>
                <div class="stats-grid mb-20">
                    <?php if($vista == 'material'): ?>
                        <div class="stat-card"><div class="stat-content"><h3><?php echo $stock_inicial; ?></h3><p>Stock al inicio</p></div></div>
                    <?php endif; ?>
                    <?php if($sentido != 'egresos'): ?>
                        <div class="stat-card"><div class="stat-content"><h3 class="text-success">+<?php echo $tot['cant_entradas']; ?></h3><p>Unidades que entraron (<?php echo $tot['entradas']; ?> mov.)</p></div></div>
                    <?php endif; ?>
                    <?php if($sentido != 'ingresos'): ?>
                        <div class="stat-card"><div class="stat-content"><h3 class="text-danger">-<?php echo $tot['cant_salidas']; ?></h3><p>Unidades que salieron (<?php echo $tot['salidas']; ?> mov.)</p></div></div>
                    <?php endif; ?>
                    <?php if($vista == 'material'): ?>
                        <div class="stat-card"><div class="stat-content"><h3><?php echo $stock_final; ?></h3><p>Stock al final</p></div></div>
                    <?php endif; ?>
                </div>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th><th>Tipo</th>
                                <?php if($vista == 'movimientos'): ?><th>Material</th><?php endif; ?>
                                <th>Lote</th><th>Cantidad</th>
                                <?php if($vista == 'material'): ?><th>Stock</th><?php endif; ?>
                                <th>Área</th><th>Detalle</th><th>Usuario</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(count($movs) == 0): ?>
                                <tr><td colspan="9" class="empty-message">No hay movimientos en el período</td></tr>
                            <?php endif; ?>
                            <?php foreach($movs as $m): $entra = in_array($m['tipo_movimiento'], TIPOS_ENTRADA); ?>
                                <tr>
                                    <td class="nowrap"><?php echo date('d/m/Y', strtotime($m['fecha'])); ?> <small class="text-muted"><?php echo substr($m['hora'], 0, 5); ?></small></td>
                                    <td class="nowrap"><span class="mov-tipo <?php echo $entra ? 'mov-entrada' : 'mov-salida'; ?>"><?php echo nombreTipoMovimiento($m['tipo_movimiento']); ?></span></td>
                                    <?php if($vista == 'movimientos'): ?><td><?php echo htmlspecialchars($m['codigo'] . ' - ' . $m['nombre']); ?></td><?php endif; ?>
                                    <td><?php echo htmlspecialchars($m['lote'] ?? '') ?: '-'; ?></td>
                                    <td class="fw-bold <?php echo $entra ? 'text-success' : 'text-danger'; ?>"><?php echo ($entra ? '+' : '-') . (int)$m['cantidad']; ?></td>
                                    <?php if($vista == 'material'): ?><td><?php echo (int)$m['stock_posterior']; ?></td><?php endif; ?>
                                    <td><?php echo htmlspecialchars($m['area'] ?? '') ?: '-'; ?></td>
                                    <td class="rep-detalle"><?php echo htmlspecialchars($m['motivo'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($m['id_personal'] ?? ''); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr><th>Fecha</th><th>Documento</th><th>N°</th><th>Detalle</th><th>Abrir</th></tr>
                        </thead>
                        <tbody>
                            <?php if(count($docs) == 0): ?>
                                <tr><td colspan="5" class="empty-message">No hay documentos en el período</td></tr>
                            <?php endif; ?>
                            <?php foreach($docs as $d): ?>
                                <tr>
                                    <td class="nowrap"><?php echo date('d/m/Y H:i', strtotime($d['fecha'])); ?></td>
                                    <td><?php echo htmlspecialchars($d['tipo']); ?></td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($d['numero']); ?></td>
                                    <td><?php echo htmlspecialchars($d['detalle']); ?></td>
                                    <td class="nowrap">
                                        <a href="<?php echo $d['url']; ?>" target="_blank" rel="noopener" class="btn btn-sm btn-primary">📄 PDF</a>
                                        <?php if($d['url_firmado']): ?>
                                            <a href="<?php echo $d['url_firmado']; ?>" target="_blank" rel="noopener" class="btn btn-sm btn-success">✍️ Firmado</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php include '../../includes/footer.php'; ?>
    <script src="/gesifar/assets/js/modules/reportes/periodo.js"></script>
</body>
</html>
