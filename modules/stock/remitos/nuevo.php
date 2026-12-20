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

// Crea un remito en borrador para el destinatario y el tipo elegidos, y lleva a armarlo

if($_SERVER['REQUEST_METHOD'] != 'POST') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$id_proveedor = (int)($_POST['id_proveedor'] ?? 0);
$stmt = $db->prepare("SELECT COUNT(*) FROM proveedor WHERE id_proveedor = :id AND activo = 1");
$stmt->execute([':id' => $id_proveedor]);
if($stmt->fetchColumn() == 0) {
    header("Location: index.php?error=" . urlencode("Seleccione un destinatario válido"));
    exit();
}

$tipo = $_POST['tipo'] ?? '';
if(!in_array($tipo, ['vencimiento', 'no_conformidad'])) {
    header("Location: index.php?error=" . urlencode("Seleccione el tipo de remito"));
    exit();
}

$pv = (int)$db->query("SELECT remito_punto_venta FROM institucion WHERE id = 1")->fetchColumn();

$stmt = $db->prepare("INSERT INTO remito_devolucion (punto_venta, id_proveedor, estado, tipo, usuario_creacion)
                      VALUES (:pv, :prov, 'borrador', :tipo, :usuario)");
$stmt->execute([':pv' => $pv ?: 1, ':prov' => $id_proveedor, ':tipo' => $tipo, ':usuario' => usuarioActual()]);

header("Location: editar.php?id=" . $db->lastInsertId());
exit();
