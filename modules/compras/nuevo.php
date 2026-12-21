<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('compras.gestionar');

require_once '../../config/database.php';
require_once '_comun.php';

// Crea una SC en borrador y lleva a cargar los ítems (solo por POST)
if($_SERVER['REQUEST_METHOD'] != 'POST') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$stmt = $db->prepare("INSERT INTO solicitud_compra (estado, usuario_creacion) VALUES ('borrador', :usuario)");
$stmt->execute([':usuario' => usuarioActual()]);

header("Location: editar.php?id=" . $db->lastInsertId());
exit();
