<?php
// ============================================
// GESIFAR - Solicitudes de Compra (SC): funciones comunes
//
// Estados:
//   borrador          -> farmacia arma los ítems (se edita o se elimina)
//   enviada           -> tiene número y PDF; se manda por mail a Compras
//   con_oc            -> Compras informó la Orden de Compra (N°, proveedor final, fecha)
//   recibida_parcial  -> llegó parte (se calcula sola con los Ingresos asociados)
//   recibida_total    -> llegó todo lo pedido
//   cerrada           -> recibida en parte y se dio por terminada (el resto no llega)
//   anulada           -> se canceló antes de recibir nada
// ============================================

function numeroSC($numero) {
    return $numero ? sprintf('SC-%06d', $numero) : 'Borrador';
}

function estadoSC($estado) {
    $estados = [
        'borrador'         => ['texto' => '📝 Borrador',         'clase' => 'estado-sc-borrador'],
        'enviada'          => ['texto' => '📤 Enviada',          'clase' => 'estado-sc-enviada'],
        'con_oc'           => ['texto' => '🧾 Con OC',           'clase' => 'estado-sc-con-oc'],
        'recibida_parcial' => ['texto' => '📦 Recibida parcial', 'clase' => 'estado-sc-parcial'],
        'recibida_total'   => ['texto' => '✅ Recibida total',   'clase' => 'estado-sc-total'],
        'cerrada'          => ['texto' => '🔒 Cerrada',          'clase' => 'estado-sc-cerrada'],
        'anulada'          => ['texto' => '✗ Anulada',           'clase' => 'estado-sc-anulada'],
    ];
    return $estados[$estado] ?? ['texto' => $estado, 'clase' => ''];
}

function obtenerSC($db, $id) {
    $stmt = $db->prepare("SELECT sc.*, p.razon_social AS proveedor_oc
                          FROM solicitud_compra sc
                          LEFT JOIN proveedor p ON p.id_proveedor = sc.id_proveedor_oc
                          WHERE sc.id_sc = :id");
    $stmt->execute([':id' => $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Ítems de la SC con lo recibido hasta ahora en los Ingresos asociados
function itemsSC($db, $id) {
    $stmt = $db->prepare("SELECT d.*, m.codigo, m.nombre, m.tipo, p.razon_social AS proveedor_sugerido,
                                 COALESCE((SELECT SUM(di.cantidad_unidades)
                                             FROM detalle_ingreso_stock di
                                             JOIN ingreso_stock i ON i.id_ingreso = di.id_ingreso
                                            WHERE i.id_solicitud_compra = d.id_sc AND di.id_material = d.id_material), 0) AS recibido
                          FROM solicitud_compra_detalle d
                          JOIN material m ON m.id_material = d.id_material
                          LEFT JOIN proveedor p ON p.id_proveedor = d.id_proveedor_sugerido
                          WHERE d.id_sc = :id
                          ORDER BY m.tipo, m.nombre");
    $stmt->execute([':id' => $id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Recalcula el estado según lo recibido. Lo llama el Ingreso después de guardar.
function actualizarEstadoRecibido($db, $id) {
    $items = itemsSC($db, $id);
    if(count($items) == 0) return;
    $completos = 0;
    $alguno = false;
    foreach($items as $it) {
        if($it['recibido'] > 0) $alguno = true;
        if($it['recibido'] >= $it['cantidad']) $completos++;
    }
    $estado = ($completos == count($items)) ? 'recibida_total' : ($alguno ? 'recibida_parcial' : 'con_oc');
    $stmt = $db->prepare("UPDATE solicitud_compra SET estado = :estado
                          WHERE id_sc = :id AND estado IN ('con_oc', 'recibida_parcial')");
    $stmt->execute([':estado' => $estado, ':id' => $id]);
}

function usuarioActual() {
    return $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];
}
