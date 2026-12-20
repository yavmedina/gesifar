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

$mensaje = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';
$estado = (isset($_GET['estado']) && in_array($_GET['estado'], ['borrador', 'emitido', 'confirmado', 'anulado'])) ? $_GET['estado'] : '';

$sql = "SELECT r.*, p.razon_social AS proveedor,
               (SELECT COUNT(*) FROM remito_devolucion_detalle d WHERE d.id_remito = r.id_remito) AS items,
               (SELECT COALESCE(SUM(d.cantidad), 0) FROM remito_devolucion_detalle d WHERE d.id_remito = r.id_remito) AS unidades
        FROM remito_devolucion r
        JOIN proveedor p ON p.id_proveedor = r.id_proveedor"
     . ($estado ? " WHERE r.estado = :estado" : "")
     . " ORDER BY FIELD(r.estado, 'borrador', 'emitido', 'confirmado', 'anulado'), r.id_remito DESC";
$stmt = $db->prepare($sql);
$stmt->execute($estado ? [':estado' => $estado] : []);
$remitos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$proveedores = $db->query("SELECT id_proveedor, razon_social FROM proveedor WHERE activo = 1 ORDER BY razon_social")->fetchAll(PDO::FETCH_ASSOC);

// Cuántos lotes vencidos quedan sin remito (para el aviso de arriba)
$pendientes = count(lotesVencidosDisponibles($db, 0));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Remitos de Devolución</title>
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
                    <h1>🚚 Remitos de Devolución</h1>
                    <p>Devolución de medicamentos vencidos a droguerías, laboratorios u operadores</p>
                </div>
                <div>
                    <a href="../index.php" class="btn btn-secondary">← Volver a Stock</a>
                </div>
            </div>
        </div>

        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if($pendientes > 0): ?>
            <div class="warning-box mb-20">
                💀 Hay <strong><?php echo $pendientes; ?></strong> lote(s) vencido(s) con unidades que todavía no están en ningún remito.
            </div>
        <?php endif; ?>

        <!-- Nuevo remito: se elige el destinatario y se crea el borrador -->
        <form method="POST" action="nuevo.php" class="filters-bar">
            <div class="filter-group">
                <label>Nuevo remito: destinatario</label>
                <select name="id_proveedor" required>
                    <option value="">Seleccione droguería / laboratorio / operador...</option>
                    <?php foreach($proveedores as $p): ?>
                        <option value="<?php echo $p['id_proveedor']; ?>"><?php echo htmlspecialchars($p['razon_social']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group maxw-200">
                <label>&nbsp;</label>
                <button type="submit" class="btn btn-primary w-100">➕ Crear borrador</button>
            </div>
        </form>

        <div class="filtros-estado mb-20">
            Ver:
            <a href="index.php" class="<?php echo $estado == '' ? 'fw-bold' : ''; ?>">Todos</a> ·
            <?php foreach(['borrador', 'emitido', 'confirmado', 'anulado'] as $e): ?>
                <a href="?estado=<?php echo $e; ?>" class="<?php echo $estado == $e ? 'fw-bold' : ''; ?>"><?php echo estadoRemito($e)['texto']; ?></a>
                <?php echo $e != 'anulado' ? '·' : ''; ?>
            <?php endforeach; ?>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Destinatario</th>
                        <th>Ítems</th>
                        <th>Unidades</th>
                        <th>Emisión</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($remitos) == 0): ?>
                        <tr><td colspan="7" class="empty-message">No hay remitos<?php echo $estado ? ' en este estado' : ''; ?></td></tr>
                    <?php endif; ?>
                    <?php foreach($remitos as $r): $est = estadoRemito($r['estado']); ?>
                        <tr>
                            <td class="nowrap"><strong><?php echo numeroRemito($r['punto_venta'], $r['numero']); ?></strong></td>
                            <td><?php echo htmlspecialchars($r['proveedor']); ?></td>
                            <td><?php echo (int)$r['items']; ?></td>
                            <td><?php echo (int)$r['unidades']; ?></td>
                            <td class="nowrap"><?php echo $r['fecha_emision'] ? date('d/m/Y H:i', strtotime($r['fecha_emision'])) : '-'; ?></td>
                            <td><span class="estado-remito <?php echo $est['clase']; ?>"><?php echo $est['texto']; ?></span></td>
                            <td>
                                <div class="actions">
                                    <?php if($r['estado'] == 'borrador'): ?>
                                        <a href="editar.php?id=<?php echo $r['id_remito']; ?>" class="btn btn-sm btn-warning" title="Seguir armando">✏️</a>
                                    <?php else: ?>
                                        <a href="ver.php?id=<?php echo $r['id_remito']; ?>" class="btn btn-sm btn-info" title="Ver">👁️</a>
                                        <a href="pdf.php?id=<?php echo $r['id_remito']; ?>" class="btn btn-sm btn-secondary" title="Descargar PDF">📄</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
