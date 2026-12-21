<?php
// ============================================
// GESIFAR - Reposiciones mensuales: funciones comunes
//
// Plan:     reposicion_servicio (servicio + prioridad) y reposicion_item (material, cantidad por mes)
// Entregas: reposicion_entrega (servicio + mes + egreso generado)
// Lo entregado en el mes se calcula con el detalle de esos egresos.
// ============================================

require_once __DIR__ . '/../../includes/stock.php';
require_once __DIR__ . '/../../includes/pdf_egreso.php';

function periodoActual() {
    return date('Y-m');
}

function nombrePeriodo($periodo) {
    $meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
              'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    list($anio, $mes) = explode('-', $periodo);
    return $meses[(int)$mes] . ' ' . $anio;
}

// Servicios del plan, en orden de prioridad
function serviciosPlan($db) {
    return $db->query("SELECT rs.id_area, rs.prioridad, a.descripcion AS area
                       FROM reposicion_servicio rs
                       JOIN area a ON a.id_area = rs.id_area
                       ORDER BY rs.prioridad")->fetchAll(PDO::FETCH_ASSOC);
}

// Ítems del plan de un servicio, con lo entregado en el período y el stock utilizable
function itemsServicio($db, $id_area, $periodo) {
    $stmt = $db->prepare("SELECT ri.*, m.codigo, m.nombre, m.tipo, p.descripcion AS presentacion,
                                 " . sqlStockUtilizable('m') . " AS utilizable,
                                 COALESCE((SELECT SUM(de.cantidad_unidades)
                                             FROM reposicion_entrega re
                                             JOIN detalle_egreso_stock de ON de.id_egreso = re.id_egreso
                                            WHERE re.id_area = ri.id_area AND re.periodo = :periodo
                                              AND de.id_material = ri.id_material), 0) AS entregado
                          FROM reposicion_item ri
                          JOIN material m ON m.id_material = ri.id_material
                          LEFT JOIN presentacion_material pm ON pm.id_presentacion_material = ri.id_presentacion_material
                          LEFT JOIN presentaciones p ON p.id_presentacion = pm.id_presentacion
                          WHERE ri.id_area = :area
                          ORDER BY m.tipo, m.nombre");
    $stmt->execute([':periodo' => $periodo, ':area' => $id_area]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Estado del servicio en el mes: pendiente / parcial / entregado
function estadoMes($items) {
    if(count($items) == 0) return 'sin_items';
    $completos = 0;
    $alguno = false;
    foreach($items as $it) {
        if($it['entregado'] > 0) $alguno = true;
        if($it['entregado'] >= $it['cantidad']) $completos++;
    }
    if($completos == count($items)) return 'entregado';
    return $alguno ? 'parcial' : 'pendiente';
}

function etiquetaEstadoMes($estado) {
    $estados = [
        'pendiente' => ['texto' => '⏳ Pendiente',  'clase' => 'estado-rep-pendiente'],
        'parcial'   => ['texto' => '📦 Parcial',    'clase' => 'estado-rep-parcial'],
        'entregado' => ['texto' => '✅ Entregado',  'clase' => 'estado-rep-entregado'],
        'sin_items' => ['texto' => 'Sin materiales', 'clase' => 'estado-rep-vacio'],
    ];
    return $estados[$estado];
}

// Entregas del servicio en el mes, con su egreso (para ver los comprobantes)
function entregasMes($db, $id_area, $periodo) {
    $stmt = $db->prepare("SELECT re.id_entrega, re.fecha, e.id_egreso, e.codigo_egreso, e.archivo_pdf
                          FROM reposicion_entrega re
                          JOIN egreso_stock e ON e.id_egreso = re.id_egreso
                          WHERE re.id_area = :area AND re.periodo = :periodo
                          ORDER BY re.id_entrega");
    $stmt->execute([':area' => $id_area, ':periodo' => $periodo]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function usuarioActual() {
    return $_SESSION['username'] ?? (string)$_SESSION['usuario_id'];
}

// ---------------------------------------------------------------
// Egreso de una reposición: un egreso_stock con su detalle, y por cada material
// salida FIFO por lote (sin vencidos ni bloqueados), un movimiento por lote con el área,
// y el stock del área actualizado. Se llama DENTRO de una transacción.
// $cantidades = [id_material => ['cantidad' => n, 'id_presentacion_material' => x, 'nombre' => '...']]
// ---------------------------------------------------------------
function registrarEgresoReposicion($db, $id_area, $periodo, $cantidades, $observaciones) {
    $usuario = usuarioActual();

    // Código de egreso: mismo criterio que el Egreso manual
    $last = $db->query("SELECT codigo_egreso FROM egreso_stock ORDER BY id_egreso DESC LIMIT 1 FOR UPDATE")->fetch(PDO::FETCH_ASSOC);
    $codigo = 'EGR-' . str_pad($last ? (int)substr($last['codigo_egreso'], 4) + 1 : 1, 6, '0', STR_PAD_LEFT);

    $stmt = $db->prepare("INSERT INTO egreso_stock (codigo_egreso, fecha_egreso, id_area_destino, observaciones, total_items, usuario_registro)
                          VALUES (:codigo, CURDATE(), :area, :obs, :total, :usuario)");
    $stmt->execute([':codigo' => $codigo, ':area' => $id_area,
                    ':obs' => $observaciones !== '' ? $observaciones : null,   // el concepto (reposición del mes) va aparte en el comprobante
                    ':total' => count($cantidades), ':usuario' => $usuario]);
    $id_egreso = $db->lastInsertId();

    $stmt_det = $db->prepare("INSERT INTO detalle_egreso_stock (id_egreso, id_material, id_presentacion_material, cantidad_unidades)
                              VALUES (:egreso, :material, :pres, :cant)");
    $stmt_stock = $db->prepare("SELECT stock_actual, " . sqlUnidadesVencidas('m') . " AS vencidas,
                                       " . sqlUnidadesBloqueadas('m') . " AS bloqueadas
                                FROM material m WHERE m.id_material = :id FOR UPDATE");
    $stmt_lotes = $db->prepare("SELECT id_lote, lote, cantidad_actual FROM lotes_material
                                WHERE id_material = :material AND cantidad_actual > 0 AND bloqueado = 0
                                  AND (fecha_vencimiento IS NULL OR fecha_vencimiento >= CURDATE())
                                ORDER BY fecha_vencimiento ASC, id_lote ASC
                                FOR UPDATE");
    $stmt_upd_lote = $db->prepare("UPDATE lotes_material SET cantidad_actual = cantidad_actual - :cant WHERE id_lote = :lote");
    // El trigger de movimiento_stock actualiza material.stock_actual con stock_posterior
    $stmt_mov = $db->prepare("INSERT INTO movimiento_stock (
            id_material, tipo_movimiento, cantidad, stock_anterior, stock_posterior,
            fecha, hora, lote, id_lote, motivo, id_personal, id_area
        ) VALUES (
            :material, 'egreso', :cant, :ant, :post, CURDATE(), CURTIME(), :lote, :id_lote, :motivo, :usuario, :area
        )");
    $stmt_area = $db->prepare("INSERT INTO stock_area (id_material, id_area, cantidad) VALUES (:material, :area, :cant)
                               ON DUPLICATE KEY UPDATE cantidad = cantidad + :cant2");

    foreach($cantidades as $id_material => $c) {
        $cantidad = (int)$c['cantidad'];

        // Se valida contra el stock utilizable en este momento (bloqueado hasta el commit)
        $stmt_stock->execute([':id' => $id_material]);
        $fila = $stmt_stock->fetch(PDO::FETCH_ASSOC);
        $stock = (int)$fila['stock_actual'];
        $utilizable = max(0, $stock - (int)$fila['vencidas'] - (int)$fila['bloqueadas']);
        if($cantidad > $utilizable) {
            throw new RuntimeException("Stock insuficiente de " . $c['nombre'] . ": hay $utilizable utilizables y se quieren entregar $cantidad");
        }

        $stmt_det->execute([':egreso' => $id_egreso, ':material' => $id_material,
                            ':pres' => $c['id_presentacion_material'] ?: null, ':cant' => $cantidad]);

        $restante = $cantidad;
        $stmt_lotes->execute([':material' => $id_material]);
        $porciones = [];
        foreach($stmt_lotes->fetchAll(PDO::FETCH_ASSOC) as $lote) {
            if($restante <= 0) break;
            $parte = min($restante, (int)$lote['cantidad_actual']);
            $porciones[] = ['id_lote' => $lote['id_lote'], 'lote' => $lote['lote'], 'cant' => $parte];
            $restante -= $parte;
        }
        if($restante > 0) {
            // Stock cargado sin lote: sale sin lote asignado
            $porciones[] = ['id_lote' => null, 'lote' => null, 'cant' => $restante];
        }

        foreach($porciones as $por) {
            if($por['id_lote'] !== null) {
                $stmt_upd_lote->execute([':cant' => $por['cant'], ':lote' => $por['id_lote']]);
            }
            $stmt_mov->execute([
                ':material' => $id_material, ':cant' => $por['cant'],
                ':ant' => $stock, ':post' => $stock - $por['cant'],
                ':lote' => $por['lote'], ':id_lote' => $por['id_lote'],
                ':motivo' => "Reposición " . nombrePeriodo($periodo) . " - Egreso $codigo" . ($por['lote'] ? " - Lote " . $por['lote'] : ""),
                ':usuario' => $usuario, ':area' => $id_area
            ]);
            $stock -= $por['cant'];
        }

        $stmt_area->execute([':material' => $id_material, ':area' => $id_area, ':cant' => $cantidad, ':cant2' => $cantidad]);
    }

    $db->prepare("INSERT INTO reposicion_entrega (id_area, periodo, id_egreso, usuario) VALUES (:area, :periodo, :egreso, :usuario)")
       ->execute([':area' => $id_area, ':periodo' => $periodo, ':egreso' => $id_egreso, ':usuario' => $usuario]);

    // Comprobante de entrega: se genera y se guarda ahora (acompaña la mercadería y lo firma el servicio)
    guardarPdfEgreso($db, $id_egreso, "Reposición mensual " . nombrePeriodo($periodo));

    return ['codigo' => $codigo, 'id_egreso' => $id_egreso];
}
