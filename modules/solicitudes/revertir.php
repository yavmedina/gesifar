<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('solicitudes.revertir');

require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Vuelve a Pendiente una solicitud revisada (Aprobada Total/Parcial o Rechazada) que todavía
// NO se entregó, para poder revisarla de nuevo. Una entregada no se revierte: ya descontó stock.

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $db->prepare("SELECT s.*, e.descripcion AS estado_desc
                      FROM solicitud s
                      JOIN estado_solicitud e ON s.id_estado = e.id_estado
                      WHERE s.id_solicitud = :id");
$stmt->execute([':id' => $id]);
$solicitud = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$solicitud) {
    header("Location: index.php?error=" . urlencode("Solicitud no encontrada"));
    exit();
}

if(!in_array($solicitud['id_estado'], [2, 3, 4]) || !empty($solicitud['id_egreso'])) {
    header("Location: ver.php?id=$id&error=" . urlencode("Solo se puede volver a Pendiente una solicitud revisada y no entregada"));
    exit();
}

$error = '';
$motivo = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $motivo = trim($_POST['motivo'] ?? '');

    if(mb_strlen($motivo) < 5) {
        $error = "Indique el motivo (al menos 5 caracteres)";
    } else {
        try {
            $db->beginTransaction();

            // Se borra la decisión de cada item para revisarlo de nuevo
            $stmt = $db->prepare("UPDATE detalle_solicitud
                                  SET aprobado = NULL, cantidad_aprobada = NULL, motivo_rechazo = NULL, cantidad_entregada = 0
                                  WHERE id_solicitud = :id");
            $stmt->execute([':id' => $id]);

            // Queda registrado quién, cuándo y por qué, en las observaciones de farmacia
            // Nombre completo para que se entienda, y el usuario entre paréntesis porque es único (auditoría)
            $usuario = $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];
            $quien = !empty($_SESSION['nombre']) ? $_SESSION['nombre'] . " ($usuario)" : $usuario;
            // La fecha la pone MySQL (NOW()), igual que el resto de las fechas de la solicitud
            $nota = "Vuelta a Pendiente por $quien (estaba: " . $solicitud['estado_desc'] . "). Motivo: $motivo";

            // La condición se repite en el UPDATE por si otro usuario la entregó mientras tanto
            $stmt = $db->prepare("UPDATE solicitud
                                  SET id_estado = 1, usuario_aprobador = NULL, fecha_aprobacion = NULL,
                                      observaciones_farmacia = CONCAT_WS('\n', NULLIF(observaciones_farmacia, ''),
                                                                         CONCAT('[', DATE_FORMAT(NOW(), '%d/%m/%Y %H:%i'), '] ', :nota))
                                  WHERE id_solicitud = :id AND id_estado IN (2, 3, 4) AND id_egreso IS NULL");
            $stmt->execute([':nota' => $nota, ':id' => $id]);

            if($stmt->rowCount() != 1) {
                $db->rollBack();
                header("Location: ver.php?id=$id&error=" . urlencode("La solicitud cambió de estado mientras tanto. Revise de nuevo"));
                exit();
            }

            $db->commit();
            header("Location: ver.php?id=$id&msg=" . urlencode("La solicitud volvió a Pendiente. Ya se puede revisar de nuevo"));
            exit();
        } catch(PDOException $e) {
            if($db->inTransaction()) $db->rollBack();
            error_log("GESIFAR solicitudes/revertir: " . $e->getMessage());
            $error = "No se pudo volver la solicitud a Pendiente. Intente nuevamente y, si el problema sigue, avise al administrador";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Volver a Pendiente</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/solicitudes/solicitudes.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>

    <div class="container">
        <div class="confirm-container">
            <div class="icon-warning">↩️</div>
            <h1>¿Volver a Pendiente la <?php echo htmlspecialchars($solicitud['codigo_solicitud']); ?>?</h1>

            <?php if($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <div class="entity-info">
                <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($solicitud['nombre_profesional'] ?? ''); ?></p>
                <p><strong>Área:</strong> <?php echo htmlspecialchars($solicitud['servicio'] ?? '-'); ?></p>
                <p><strong>Estado actual:</strong> <?php echo htmlspecialchars($solicitud['estado_desc']); ?></p>
            </div>

            <div class="warning-box">
                <strong>Importante:</strong> se borra la revisión de todos los items (aprobado, cantidad y motivo)
                y la solicitud vuelve a <strong>Pendiente</strong> para revisarla de nuevo.
                No modifica stock: la solicitud todavía no se entregó.
            </div>

            <form method="POST" action="">
                <div class="form-group">
                    <label>Motivo <span class="required">*</span></label>
                    <textarea name="motivo" rows="3" required minlength="5" maxlength="300"
                              placeholder="Ej: No hay stock suficiente, se revisa de nuevo con el stock actual"><?php echo htmlspecialchars($motivo); ?></textarea>
                    <small>Queda registrado en las observaciones de farmacia, con su usuario y la fecha</small>
                </div>

                <div class="actions">
                    <a href="ver.php?id=<?php echo $id; ?>" class="btn btn-secondary btn-lg">← Cancelar</a>
                    <button type="submit" class="btn btn-warning btn-lg">↩️ Sí, Volver a Pendiente</button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
