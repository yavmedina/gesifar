<?php
// ============================================
// GESIFAR - Documentos PDF guardados
//
// Los PDF (remitos, solicitudes de compra) se generan UNA vez, al emitir o enviar,
// y se guardan como archivo. Así, al volver a abrirlos se ve exactamente el documento
// original, aunque después cambien los datos de la institución, de un proveedor o de un material.
// La carpeta uploads/ no es accesible por URL: los archivos se entregan solo desde PHP.
// ============================================

define('DOCUMENTOS_DIR', __DIR__ . '/../uploads/documentos/');

// Guarda el contenido en uploads/documentos/<carpeta>/<nombre>.pdf
function guardarDocumento($carpeta, $nombre, $contenido) {
    $dir = DOCUMENTOS_DIR . $carpeta . '/';
    if(!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException("No se pudo crear la carpeta de documentos. Avise al administrador");
    }
    if(file_put_contents($dir . $nombre . '.pdf', $contenido) === false) {
        throw new RuntimeException("No se pudo guardar el PDF en el servidor. Avise al administrador");
    }
}

function rutaDocumento($carpeta, $nombre) {
    // basename: el nombre viene de la base, pero igual se impide cualquier ruta (../)
    return DOCUMENTOS_DIR . $carpeta . '/' . basename($nombre) . '.pdf';
}

// Envía el PDF al navegador (se abre en la pestaña, con opción de descargar)
function servirDocumento($ruta, $nombre_descarga) {
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($ruta));
    header('Content-Disposition: inline; filename="' . $nombre_descarga . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($ruta);
    exit();
}
