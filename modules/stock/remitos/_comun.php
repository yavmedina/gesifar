<?php
// ============================================
// GESIFAR - Remitos de devolución: funciones comunes
// (archivo de funciones, no es una página)
// ============================================
// Ciclo de vida de un remito:
//   borrador   -> se arma: destinatario, tipo y lotes que se devuelven
//                 (Vencimiento: lotes vencidos | No conformidad: lotes bloqueados)
//   emitido    -> recibe número, se imprime el PDF y los lotes quedan reservados
//   confirmado -> se subió el remito firmado: recién acá se descuenta el stock
//   anulado    -> un emitido que no salió; el número queda usado (no se reutiliza)

// Carpeta de los remitos firmados (fuera del alcance de una URL directa: ver uploads/.htaccess)
define('REMITOS_DIR', __DIR__ . '/../../../uploads/remitos/');
define('REMITO_MAX_BYTES', 5 * 1024 * 1024);
define('REMITO_TIPOS', ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png']);

function numeroRemito($punto_venta, $numero) {
    return $numero ? sprintf('%04d-%08d', $punto_venta, $numero) : 'Sin número (borrador)';
}

function estadoRemito($estado) {
    $estados = [
        'borrador'   => ['texto' => '📝 Borrador',   'clase' => 'estado-remito-borrador'],
        'emitido'    => ['texto' => '📄 Emitido',    'clase' => 'estado-remito-emitido'],
        'confirmado' => ['texto' => '✅ Confirmado', 'clase' => 'estado-remito-confirmado'],
        'anulado'    => ['texto' => '✗ Anulado',     'clase' => 'estado-remito-anulado'],
    ];
    return $estados[$estado] ?? ['texto' => $estado, 'clase' => ''];
}

function tipoRemito($tipo) {
    $tipos = [
        'vencimiento'    => ['texto' => '💀 Vencimiento',    'motivo' => 'DEVOLUCIÓN DE PRODUCTOS VENCIDOS'],
        'no_conformidad' => ['texto' => '🚫 No conformidad', 'motivo' => 'DEVOLUCIÓN POR NO CONFORMIDAD'],
    ];
    return $tipos[$tipo] ?? ['texto' => $tipo, 'motivo' => ''];
}

function obtenerRemito($db, $id) {
    $stmt = $db->prepare("SELECT r.*, p.razon_social AS proveedor, p.cuit AS proveedor_cuit,
                                 p.direccion AS proveedor_direccion, p.gln AS proveedor_gln
                          FROM remito_devolucion r
                          JOIN proveedor p ON p.id_proveedor = r.id_proveedor
                          WHERE r.id_remito = :id");
    $stmt->execute([':id' => $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Ítems del remito. En borrador se toman los datos actuales del material y el lote;
// desde que se emite, los datos guardados en el detalle (lo que se imprimió).
function itemsRemito($db, $id_remito) {
    $stmt = $db->prepare("SELECT d.*, m.nombre AS material_nombre, l.cantidad_actual AS lote_cantidad_actual,
                                 l.lote AS lote_actual, l.fecha_vencimiento AS vencimiento_actual
                          FROM remito_devolucion_detalle d
                          JOIN material m ON m.id_material = d.id_material
                          JOIN lotes_material l ON l.id_lote = d.id_lote
                          WHERE d.id_remito = :id
                          ORDER BY d.id_detalle");
    $stmt->execute([':id' => $id_remito]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Unidades de un lote ya comprometidas en OTROS remitos que todavía no descontaron stock
// (borradores y emitidos). Los confirmados ya bajaron cantidad_actual del lote.
function sqlReservadoEnOtrosRemitos($alias_lote, $id_remito_actual) {
    $id = (int)$id_remito_actual;
    return "(SELECT COALESCE(SUM(rd.cantidad), 0)
               FROM remito_devolucion_detalle rd
               JOIN remito_devolucion rr ON rr.id_remito = rd.id_remito
              WHERE rd.id_lote = $alias_lote.id_lote
                AND rr.estado IN ('borrador', 'emitido')
                AND rr.id_remito <> $id)";
}

// Condición SQL de los lotes que corresponden a cada tipo de remito.
// Un lote bloqueado va siempre por No conformidad, aunque además esté vencido.
function sqlCondicionTipo($alias_lote, $tipo) {
    return $tipo == 'no_conformidad'
        ? "$alias_lote.bloqueado = 1"
        : "$alias_lote.bloqueado = 0 AND $alias_lote.fecha_vencimiento < CURDATE()";
}

// Lotes del tipo del remito con unidades disponibles para devolver (descontando lo reservado en otros remitos)
function lotesDisponiblesRemito($db, $id_remito_actual, $tipo) {
    $reservado = sqlReservadoEnOtrosRemitos('l', $id_remito_actual);
    $sql = "SELECT * FROM (
                SELECT l.id_lote, l.lote, l.fecha_vencimiento, l.cantidad_actual, l.bloqueo_detalle,
                       m.id_material, m.codigo, m.nombre,
                       l.cantidad_actual - $reservado AS disponible
                FROM lotes_material l
                JOIN material m ON m.id_material = l.id_material
                WHERE l.cantidad_actual > 0
                  AND " . sqlCondicionTipo('l', $tipo) . "
                  AND l.id_lote NOT IN (SELECT id_lote FROM remito_devolucion_detalle WHERE id_remito = " . (int)$id_remito_actual . ")
            ) x
            WHERE disponible > 0
            ORDER BY nombre, fecha_vencimiento";
    return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function usuarioActual() {
    return $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];
}
