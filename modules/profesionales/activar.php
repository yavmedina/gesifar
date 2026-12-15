<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('profesionales.gestionar');

require_once '../../config/database.php';

// Solo por POST: un link (GET) podría cambiar datos con solo abrirlo
if($_SERVER['REQUEST_METHOD'] != 'POST') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$dni = isset($_POST['dni']) ? trim($_POST['dni']) : '';

// Volver a donde estaba el usuario (listado o ficha)
$volver = (isset($_POST['volver']) && $_POST['volver'] === 'ver')
    ? "ver.php?dni=" . urlencode($dni) . "&"
    : "index.php?";

try {
    $stmt = $db->prepare("UPDATE profesional_solicitante SET activo = 1
                          WHERE dni_profesional_solicitante = :dni AND activo = 0");
    $stmt->execute([':dni' => $dni]);

    if($stmt->rowCount() == 1) {
        header("Location: " . $volver . "msg=" . urlencode("Profesional activado correctamente"));
    } else {
        header("Location: index.php?error=" . urlencode("El profesional no existe o ya estaba activo"));
    }
} catch(PDOException $e) {
    error_log("GESIFAR profesionales/activar: " . $e->getMessage());
    header("Location: index.php?error=" . urlencode("No se pudo activar al profesional. Intente nuevamente y, si el problema sigue, avise al administrador"));
}
exit();
