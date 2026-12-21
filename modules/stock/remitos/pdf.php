<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('stock.remitos');

require_once '../../../config/database.php';
require_once '_pdf.php';

// ============================================
// Muestra el PDF GUARDADO al emitir el remito: es siempre el documento original.
// Si el remito está anulado se muestra la versión con la marca ANULADO.
// ============================================

$database = new Database();
$db = $database->getConnection();

$id = (int)($_GET['id'] ?? 0);
$remito = obtenerRemito($db, $id);

if(!$remito || $remito['estado'] == 'borrador') {
    header("Location: index.php?error=" . urlencode("Solo hay PDF de un remito emitido"));
    exit();
}

try {
    $nombre = $remito['archivo_pdf'];
    // Remitos emitidos antes de guardar los PDF: se generan y guardan la primera vez que se abren
    if(!$nombre || !is_file(rutaDocumento('remitos', $nombre))) {
        $nombre = guardarPdfsRemito($db, $id);
    }
} catch(PDOException $e) {
    error_log("GESIFAR remitos/pdf: " . $e->getMessage());
    header("Location: ver.php?id=$id&error=" . urlencode("No se pudo generar el PDF. Avise al administrador"));
    exit();
} catch(RuntimeException $e) {
    header("Location: ver.php?id=$id&error=" . urlencode($e->getMessage()));
    exit();
}

$version = $remito['estado'] == 'anulado' ? $nombre . '_ANULADO' : $nombre;
servirDocumento(rutaDocumento('remitos', $version),
                'Remito_Devolucion_' . numeroRemito($remito['punto_venta'], $remito['numero']) . '.pdf');
