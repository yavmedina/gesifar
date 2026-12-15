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

$dni = isset($_GET['dni']) ? trim($_GET['dni']) : '';

if(empty($dni)) {
    header("Location: index.php");
    exit();
}

// Obtener datos del profesional
$query = "SELECT ps.*, p.descripcion AS profesion_nombre
          FROM profesional_solicitante ps
          JOIN profesion p ON ps.id_profesion = p.id_profesion
          WHERE ps.dni_profesional_solicitante = :dni";
$stmt = $db->prepare($query);
$stmt->bindParam(':dni', $dni);
$stmt->execute();
$profesional = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$profesional) {
    header("Location: index.php?error=" . urlencode("Profesional no encontrado"));
    exit();
}

// Si ya está inactivo no hay nada que hacer
if(!$profesional['activo']) {
    header("Location: index.php?error=" . urlencode("Ese profesional ya está inactivo"));
    exit();
}

$error = '';

// Verificar si tiene solicitudes
$query_sol = "SELECT COUNT(*) as total FROM solicitud WHERE dni_profesional = :dni";
$stmt_sol = $db->prepare($query_sol);
$stmt_sol->bindParam(':dni', $dni);
$stmt_sol->execute();
$tiene_solicitudes = $stmt_sol->fetch(PDO::FETCH_ASSOC)['total'] > 0;

// Procesar desactivación
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $confirmar = isset($_POST['confirmar']) ? $_POST['confirmar'] : '';
    
    if($confirmar == 'SI') {
        try {
            // Baja lógica: no se borra, queda inactivo (se reactiva con Activar)
            $query = "UPDATE profesional_solicitante SET activo = 0 WHERE dni_profesional_solicitante = :dni";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':dni', $dni);
            
            if($stmt->execute()) {
                header("Location: index.php?msg=" . urlencode("Profesional desactivado correctamente"));
                exit();
            }
        } catch(PDOException $e) {
            // El detalle técnico va al log del servidor, no a la pantalla
            error_log("GESIFAR profesionales/desactivar: " . $e->getMessage());
            $error = "No se pudo desactivar al profesional. Intente nuevamente y, si el problema sigue, avise al administrador";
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
    <title>GESIFAR - Desactivar Profesional</title>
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
            <h1>¿Desactivar este profesional?</h1>
            
            <?php if($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <div class="profesional-info">
                <h3>👨‍⚕️ <?php echo htmlspecialchars($profesional['apellido'] . ', ' . $profesional['nombre']); ?></h3>
                <p><strong>DNI:</strong> <span><?php echo htmlspecialchars($profesional['dni_profesional_solicitante']); ?></span></p>
                <p><strong>Profesión:</strong> <span><?php echo htmlspecialchars($profesional['profesion_nombre']); ?></span></p>
                <p><strong>Matrícula:</strong> <span><?php echo htmlspecialchars($profesional['matricula']) ?: 'N/A'; ?></span></p>
            </div>
            
            <?php if($tiene_solicitudes): ?>
                <div class="warning-box">
                    <strong>⚠️ Atención:</strong> Este profesional tiene solicitudes registradas. Se conservan en el historial.
                </div>
            <?php endif; ?>
            
            <div class="warning-box">
                <strong>Importante:</strong> El profesional quedará <strong>inactivo</strong> y no podrá ingresar al portal de solicitudes. Seguirá figurando en el listado como Inactivo, y se puede reactivar con el botón Activar.
            </div>
            
            <form method="POST" action="">
                <div class="actions">
                    <a href="index.php" class="btn btn-secondary btn-lg">
                        ← Cancelar
                    </a>
                    <button type="submit" name="confirmar" value="SI" class="btn btn-warning btn-lg">
                        ⏸️ Sí, Desactivar
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
</body>
</html>
