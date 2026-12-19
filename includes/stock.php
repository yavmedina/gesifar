<?php
// ============================================
// GESIFAR - Cálculos de stock compartidos
// ============================================
// Un lote vencido (fecha de vencimiento anterior a hoy) sigue físicamente en el estante
// hasta que farmacia lo retira y registra la baja por vencimiento, pero sus unidades
// NO se pueden entregar. Por eso:
//
//     stock utilizable = stock_actual - unidades de lotes vencidos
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

function sqlStockUtilizable($alias = 'm') {
    return "GREATEST($alias.stock_actual - " . sqlUnidadesVencidas($alias) . ", 0)";
}
