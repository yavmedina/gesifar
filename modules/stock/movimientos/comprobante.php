<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('stock.ver');

require_once '../../../config/database.php';
require_once '../../../includes/pdf_egreso.php';

// Muestra el comprobante de entrega GUARDADO de un egreso (el original, firmado en papel)

$database = new Database();
$db = $database->getConnection();

$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT codigo_egreso, archivo_pdf FROM egreso_stock WHERE id_egreso = :id");
$stmt->execute([':id' => $id]);
$egreso = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$egreso || !$egreso['archivo_pdf'] || !is_file(rutaDocumento('egresos', $egreso['archivo_pdf']))) {
    header("Location: ../index.php?error=" . urlencode("Ese egreso no tiene comprobante de entrega"));
    exit();
}

servirDocumento(rutaDocumento('egresos', $egreso['archivo_pdf']), 'Comprobante_Entrega_' . $egreso['codigo_egreso'] . '.pdf');
