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

$mensaje = $_GET['msg'] ?? '';
$error = $_GET['error'] ?? '';

$estados_validos = ['borrador', 'enviada', 'con_oc', 'recibida_parcial', 'recibida_total', 'cerrada', 'anulada'];
$estado = in_array($_GET['estado'] ?? '', $estados_validos) ? $_GET['estado'] : '';

$sql = "SELECT sc.*, p.razon_social AS proveedor_oc,
               (SELECT COUNT(*) FROM solicitud_compra_detalle d WHERE d.id_sc = sc.id_sc) AS items
        FROM solicitud_compra sc
        LEFT JOIN proveedor p ON p.id_proveedor = sc.id_proveedor_oc"
     . ($estado ? " WHERE sc.estado = :estado" : "")
     . " ORDER BY FIELD(sc.estado, 'borrador', 'enviada', 'con_oc', 'recibida_parcial', 'recibida_total', 'cerrada', 'anulada'), sc.id_sc DESC";
$stmt = $db->prepare($sql);
$stmt->execute($estado ? [':estado' => $estado] : []);
$solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Solicitudes de Compra</title>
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
                    <h1>🛒 Solicitudes de Compra</h1>
                    <p>Pedidos de farmacia a Compras. La Orden de Compra la emite Compras en su sistema</p>
                </div>
                <?php if(tienePermiso('compras.gestionar')): ?>
                    <form method="POST" action="nuevo.php">
                        <button type="submit" class="btn btn-primary">➕ Nueva Solicitud</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="filtros-estado mb-20">
            Estado:
            <a href="index.php" class="<?php echo $estado == '' ? 'fw-bold' : ''; ?>">Todas</a>
            <?php foreach($estados_validos as $e): ?>
                · <a href="?estado=<?php echo $e; ?>" class="<?php echo $estado == $e ? 'fw-bold' : ''; ?>"><?php echo estadoSC($e)['texto']; ?></a>
            <?php endforeach; ?>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>N°</th>
                        <th>Creada</th>
                        <th>Ítems</th>
                        <th>Estado</th>
                        <th>Orden de Compra</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($solicitudes) == 0): ?>
                        <tr><td colspan="6" class="empty-message">No hay solicitudes de compra<?php echo $estado ? ' en este estado' : ''; ?></td></tr>
                    <?php endif; ?>
                    <?php foreach($solicitudes as $sc): $est = estadoSC($sc['estado']); ?>
                        <tr>
                            <td><strong><?php echo numeroSC($sc['numero']); ?></strong></td>
                            <td><?php echo date('d/m/Y', strtotime($sc['fecha_creacion'])); ?></td>
                            <td><?php echo (int)$sc['items']; ?></td>
                            <td><span class="estado-sc <?php echo $est['clase']; ?>"><?php echo $est['texto']; ?></span></td>
                            <td>
                                <?php if($sc['numero_oc']): ?>
                                    <?php echo htmlspecialchars($sc['numero_oc']); ?><br>
                                    <small><?php echo htmlspecialchars($sc['proveedor_oc'] ?? ''); ?></small>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($sc['estado'] == 'borrador' && tienePermiso('compras.gestionar')): ?>
                                    <a href="editar.php?id=<?php echo $sc['id_sc']; ?>" class="btn btn-sm btn-warning">✏️ Editar</a>
                                <?php else: ?>
                                    <a href="ver.php?id=<?php echo $sc['id_sc']; ?>" class="btn btn-sm btn-info">👁️ Ver</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
