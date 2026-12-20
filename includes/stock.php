<?php
// ============================================
// GESIFAR - Cálculos de stock compartidos
// ============================================
// Un lote vencido (fecha de vencimiento anterior a hoy) o bloqueado por no conformidad
// sigue físicamente en farmacia hasta que sale con un remito de devolución, pero sus
// unidades NO se pueden entregar. Por eso:
//
//     stock utilizable = stock_actual - unidades vencidas - unidades bloqueadas
//
// Un lote vencido Y bloqueado se cuenta una sola vez (como vencido).
//
// Estas funciones devuelven expresiones SQL para usar dentro de un SELECT sobre material.
// $alias es el alias de la tabla material en esa consulta (texto fijo del código, nunca del usuario).

function sqlUnidadesVencidas($alias = 'm') {
    return "(SELECT COALESCE(SUM(lv.cantidad_actual), 0)
               FROM lotes_material lv
              WHERE lv.id_material = $alias.id_material
                AND lv.cantidad_actual > 0
                AND lv.fecha_vencimiento < CURDATE())";
}

function sqlUnidadesBloqueadas($alias = 'm') {
    return "(SELECT COALESCE(SUM(lb.cantidad_actual), 0)
               FROM lotes_material lb
              WHERE lb.id_material = $alias.id_material
                AND lb.cantidad_actual > 0
                AND lb.bloqueado = 1
                AND (lb.fecha_vencimiento IS NULL OR lb.fecha_vencimiento >= CURDATE()))";
}

function sqlStockUtilizable($alias = 'm') {
    return "GREATEST($alias.stock_actual - " . sqlUnidadesVencidas($alias) . " - " . sqlUnidadesBloqueadas($alias) . ", 0)";
}
