<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('config.ver');

require_once '../../../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Solo por POST: un link (GET) podría borrar con solo abrirlo
if($_SERVER['REQUEST_METHOD'] != 'POST') {
    header("Location: index.php");
    exit();
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if($id > 0) {
    // Se vuelve a comprobar en el servidor: el botón se oculta en el listado, pero eso no alcanza
    $stmt = $db->prepare("SELECT COUNT(*) FROM profesional_solicitante WHERE id_profesion = :id");
    $stmt->execute([':id' => $id]);

    if($stmt->fetchColumn() > 0) {
        header("Location: index.php?error=" . urlencode("No se puede eliminar: hay solicitantes con esta profesión"));
        exit();
    }

    $stmt = $db->prepare("DELETE FROM profesion WHERE id_profesion = :id");
    $stmt->execute([':id' => $id]);
}

header("Location: index.php?msg=" . urlencode("Profesión eliminada"));
exit();
