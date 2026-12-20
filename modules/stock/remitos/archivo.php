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

// Entrega el remito firmado. El archivo no se sirve por URL directa: solo a través de esta página,
// que controla la sesión y el permiso.

$database = new Database();
$db = $database->getConnection();

$remito = obtenerRemito($db, (int)($_GET['id'] ?? 0));
$archivo = $remito['archivo_firmado'] ?? '';

// basename: el nombre viene de la base, pero igual se impide cualquier ruta (../)
$ruta = REMITOS_DIR . basename($archivo);
if(!$archivo || !is_file($ruta)) {
    header("Location: index.php?error=" . urlencode("No se encontró el remito firmado"));
    exit();
}

$tipo = (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
$ext = REMITO_TIPOS[$tipo] ?? 'bin';
$nombre_descarga = 'Remito_' . numeroRemito($remito['punto_venta'], $remito['numero']) . '_firmado.' . $ext;

header('Content-Type: ' . $tipo);
header('Content-Length: ' . filesize($ruta));
header('Content-Disposition: inline; filename="' . $nombre_descarga . '"');
header('X-Content-Type-Options: nosniff');
readfile($ruta);
exit();
