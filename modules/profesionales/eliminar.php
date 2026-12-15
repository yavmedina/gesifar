<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('profesionales.gestionar');

require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Borrado DEFINITIVO. Pensado para corregir errores de carga.
// Solo se permite si el profesional está inactivo y no tiene solicitudes:
// un profesional con historial se desactiva, nunca se borra.

$dni = isset($_GET['dni']) ? trim($_GET['dni']) : '';

if(empty($dni)) {
    header("Location: index.php");
    exit();
}

$query = "SELECT ps.*, p.descripcion AS profesion_nombre
          FROM profesional_solicitante ps
          JOIN profesion p ON ps.id_profesion = p.id_profesion
          WHERE ps.dni_profesional_solicitante = :dni";
$stmt = $db->prepare($query);
$stmt->execute([':dni' => $dni]);
$profesional = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$profesional) {
    header("Location: index.php?error=" . urlencode("Profesional no encontrado"));
    exit();
}

// Las dos condiciones se comprueban en el servidor: ocultar el botón no alcanza
if($profesional['activo']) {
    header("Location: index.php?error=" . urlencode("Para eliminar un profesional primero hay que desactivarlo"));
    exit();
}

$stmt = $db->prepare("SELECT COUNT(*) FROM solicitud WHERE dni_profesional = :dni");
$stmt->execute([':dni' => $dni]);
if($stmt->fetchColumn() > 0) {
    header("Location: index.php?error=" . urlencode("No se puede eliminar: el profesional tiene solicitudes registradas. Queda inactivo para conservar el historial"));
    exit();
}

$error = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(($_POST['confirmar'] ?? '') == 'SI') {
        try {
            // Sus áreas (profesional_area) se borran solas por ON DELETE CASCADE
            $stmt = $db->prepare("DELETE FROM profesional_solicitante WHERE dni_profesional_solicitante = :dni AND activo = 0");
            $stmt->execute([':dni' => $dni]);
            header("Location: index.php?msg=" . urlencode("Profesional eliminado definitivamente"));
            exit();
        } catch(PDOException $e) {
            error_log("GESIFAR profesionales/eliminar: " . $e->getMessage());
            $error = "No se pudo eliminar al profesional. Intente nuevamente y, si el problema sigue, avise al administrador";
        }
    } else {
        header("Location: index.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Eliminar Profesional</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/profesionales/profesionales_form.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>

    <div class="container">
        <div class="confirm-container">
            <div class="icon-warning">⚠️</div>
            <h1>¿Eliminar definitivamente este profesional?</h1>

            <?php if($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <div class="profesional-info">
                <h3>👨‍⚕️ <?php echo htmlspecialchars($profesional['apellido'] . ', ' . $profesional['nombre']); ?></h3>
                <p><strong>DNI:</strong> <span><?php echo htmlspecialchars($profesional['dni_profesional_solicitante']); ?></span></p>
                <p><strong>Profesión:</strong> <span><?php echo htmlspecialchars($profesional['profesion_nombre']); ?></span></p>
                <p><strong>Matrícula:</strong> <span><?php echo htmlspecialchars($profesional['matricula']) ?: 'N/A'; ?></span></p>
            </div>

            <div class="danger-box">
                <strong>🗑️ Esta acción no se puede deshacer.</strong> Se borran el profesional y sus áreas asignadas.
                Usela solo para corregir un error de carga. Si el profesional dejó de trabajar, alcanza con dejarlo inactivo.
            </div>

            <form method="POST" action="">
                <div class="actions">
                    <a href="index.php" class="btn btn-secondary btn-lg">← Cancelar</a>
                    <button type="submit" name="confirmar" value="SI" class="btn btn-danger btn-lg">
                        🗑️ Sí, Eliminar Definitivamente
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
