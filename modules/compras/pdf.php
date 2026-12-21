<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('compras.ver');

require_once '../../config/database.php';
require_once '_pdf.php';

// ============================================
// Muestra el PDF GUARDADO al enviar la solicitud: es siempre el documento original.
// Si la solicitud está anulada se muestra la versión con la marca ANULADA.
// ============================================

$database = new Database();
$db = $database->getConnection();

$id = (int)($_GET['id'] ?? 0);
$sc = obtenerSC($db, $id);
if(!$sc || !$sc['numero']) {
    header("Location: index.php?error=" . urlencode("Solo hay PDF de una solicitud enviada"));
    exit();
}

try {
    $nombre = $sc['archivo_pdf'];
    // Solicitudes enviadas antes de guardar los PDF: se generan y guardan la primera vez que se abren
    if(!$nombre || !is_file(rutaDocumento('compras', $nombre))) {
        $nombre = guardarPdfsSC($db, $id);
    }
} catch(PDOException $e) {
    error_log("GESIFAR compras/pdf: " . $e->getMessage());
    header("Location: ver.php?id=$id&error=" . urlencode("No se pudo generar el PDF. Avise al administrador"));
    exit();
} catch(RuntimeException $e) {
    header("Location: ver.php?id=$id&error=" . urlencode($e->getMessage()));
    exit();
}

$version = $sc['estado'] == 'anulada' ? $nombre . '_ANULADA' : $nombre;
servirDocumento(rutaDocumento('compras', $version), 'Solicitud_Compra_' . numeroSC($sc['numero']) . '.pdf');
