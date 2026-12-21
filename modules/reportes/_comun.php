<?php
// ============================================
// GESIFAR - Reportes: período y consultas comunes (pantalla y PDF usan lo mismo)
// ============================================

// Clasificación de los movimientos: qué suma (entrada) y qué resta (salida) del stock de farmacia
const TIPOS_ENTRADA = ['ingreso', 'ajuste_positivo', 'devolucion'];
const TIPOS_SALIDA  = ['egreso', 'ajuste_negativo', 'vencimiento', 'devolucion_proveedor'];

function nombreTipoMovimiento($tipo) {
    $nombres = [
        'ingreso'              => 'Ingreso',
        'egreso'               => 'Egreso',
        'ajuste_positivo'      => 'Ajuste +',
        'ajuste_negativo'      => 'Ajuste -',
        'devolucion'           => 'Devolución de área',
        'vencimiento'          => 'Devolución por vencimiento',
        'devolucion_proveedor' => 'Devolución por no conformidad',
    ];
    return $nombres[$tipo] ?? $tipo;
}

function nombreMes($mes) {
    return ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
            'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'][(int)$mes];
}

// Lee el período elegido (GET) y devuelve [desde, hasta, etiqueta, parámetros normalizados].
// El año en curso o el mes en curso terminan HOY (no hay movimientos a futuro).
function leerPeriodo($anio_inicio) {
    $hoy = date('Y-m-d');
    $tipo = in_array($_GET['periodo'] ?? '', ['mes', 'trimestre', 'anio']) ? $_GET['periodo'] : 'mes';
    $anio = (int)($_GET['anio'] ?? date('Y'));
    if($anio < $anio_inicio || $anio > (int)date('Y')) $anio = (int)date('Y');
    $mes = (int)($_GET['mes'] ?? date('n'));
    if($mes < 1 || $mes > 12) $mes = (int)date('n');
    $trim = (int)($_GET['trimestre'] ?? ceil(date('n') / 3));
    if($trim < 1 || $trim > 4) $trim = (int)ceil(date('n') / 3);

    if($tipo == 'mes') {
        $desde = sprintf('%04d-%02d-01', $anio, $mes);
        $hasta = date('Y-m-t', strtotime($desde));
        $etiqueta = nombreMes($mes) . " $anio";
    } elseif($tipo == 'trimestre') {
        $desde = sprintf('%04d-%02d-01', $anio, ($trim - 1) * 3 + 1);
        $hasta = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $anio, $trim * 3)));
        $etiqueta = "{$trim}° trimestre $anio (" . nombreMes(($trim - 1) * 3 + 1) . ' a ' . nombreMes($trim * 3) . ')';
    } else {
        $desde = "$anio-01-01";
        $hasta = "$anio-12-31";
        $etiqueta = "Año $anio";
    }
    if($desde > $hoy) {
        return ['error' => 'El período elegido todavía no empezó'];
    }
    if($hasta > $hoy) {
        $hasta = $hoy;
        $etiqueta .= ' (hasta hoy, ' . date('d/m/Y') . ')';
    }
    return ['desde' => $desde, 'hasta' => $hasta, 'etiqueta' => $etiqueta,
            'tipo' => $tipo, 'anio' => $anio, 'mes' => $mes, 'trimestre' => $trim];
}

// Año del primer movimiento registrado: desde ahí arrancan los años para elegir
function anioInicio($db) {
    $anio = (int)$db->query("SELECT YEAR(MIN(fecha)) FROM movimiento_stock")->fetchColumn();
    return $anio ?: (int)date('Y');
}

// Movimientos del período. $sentido: 'ingresos' | 'egresos' | 'todos'. $id_material: 0 = todos
function movimientos($db, $desde, $hasta, $sentido, $id_material = 0) {
    $where = ["ms.fecha BETWEEN :desde AND :hasta"];
    $params = [':desde' => $desde, ':hasta' => $hasta];
    if($sentido == 'ingresos') $where[] = "ms.tipo_movimiento IN ('" . implode("','", TIPOS_ENTRADA) . "')";
    if($sentido == 'egresos')  $where[] = "ms.tipo_movimiento IN ('" . implode("','", TIPOS_SALIDA) . "')";
    if($id_material) {
        $where[] = "ms.id_material = :mat";
        $params[':mat'] = $id_material;
    }
    $stmt = $db->prepare("SELECT ms.*, m.codigo, m.nombre, a.descripcion AS area
                          FROM movimiento_stock ms
                          JOIN material m ON m.id_material = ms.id_material
                          LEFT JOIN area a ON a.id_area = ms.id_area
                          WHERE " . implode(' AND ', $where) . "
                          ORDER BY ms.fecha, ms.hora, ms.id_movimiento");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function totalesMovimientos($movs) {
    $t = ['entradas' => 0, 'salidas' => 0, 'cant_entradas' => 0, 'cant_salidas' => 0];
    foreach($movs as $m) {
        if(in_array($m['tipo_movimiento'], TIPOS_ENTRADA)) { $t['entradas']++; $t['cant_entradas'] += $m['cantidad']; }
        else { $t['salidas']++; $t['cant_salidas'] += $m['cantidad']; }
    }
    return $t;
}

// Stock del material al empezar el período: el stock posterior del último movimiento anterior
function stockAl($db, $id_material, $fecha) {
    $stmt = $db->prepare("SELECT stock_posterior FROM movimiento_stock
                          WHERE id_material = :m AND fecha < :f
                          ORDER BY fecha DESC, hora DESC, id_movimiento DESC LIMIT 1");
    $stmt->execute([':m' => $id_material, ':f' => $fecha]);
    $v = $stmt->fetchColumn();
    if($v !== false) return (int)$v;
    // Sin movimientos anteriores: el stock con que arrancó su primer movimiento del período
    $stmt = $db->prepare("SELECT stock_anterior FROM movimiento_stock
                          WHERE id_material = :m AND fecha >= :f
                          ORDER BY fecha, hora, id_movimiento LIMIT 1");
    $stmt->execute([':m' => $id_material, ':f' => $fecha]);
    return (int)$stmt->fetchColumn();
}

// PDF que genera el sistema dentro del período, según los permisos del usuario
function documentosPeriodo($db, $desde, $hasta) {
    $docs = [];
    if(tienePermiso('stock.remitos')) {
        $stmt = $db->prepare("SELECT r.id_remito, r.punto_venta, r.numero, r.tipo, r.estado, r.fecha_emision, r.archivo_firmado, p.razon_social
                              FROM remito_devolucion r JOIN proveedor p ON p.id_proveedor = r.id_proveedor
                              WHERE r.estado <> 'borrador' AND DATE(r.fecha_emision) BETWEEN :d AND :h");
        $stmt->execute([':d' => $desde, ':h' => $hasta]);
        foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $num = sprintf('%04d-%08d', $r['punto_venta'], $r['numero']);
            $docs[] = ['fecha' => $r['fecha_emision'], 'tipo' => 'Remito de devolución',
                       'numero' => $num, 'detalle' => $r['razon_social'] . ' · ' . ($r['tipo'] == 'no_conformidad' ? 'No conformidad' : 'Vencimiento') . ' · ' . ucfirst($r['estado']),
                       'url' => '/gesifar/modules/stock/remitos/pdf.php?id=' . $r['id_remito'],
                       'url_firmado' => $r['archivo_firmado'] ? '/gesifar/modules/stock/remitos/archivo.php?id=' . $r['id_remito'] : null];
        }
    }
    if(tienePermiso('compras.ver')) {
        $stmt = $db->prepare("SELECT id_sc, numero, estado, fecha_envio, numero_oc FROM solicitud_compra
                              WHERE numero IS NOT NULL AND DATE(fecha_envio) BETWEEN :d AND :h");
        $stmt->execute([':d' => $desde, ':h' => $hasta]);
        foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $docs[] = ['fecha' => $s['fecha_envio'], 'tipo' => 'Solicitud de compra',
                       'numero' => sprintf('SC-%06d', $s['numero']),
                       'detalle' => str_replace('_', ' ', ucfirst($s['estado'])) . ($s['numero_oc'] ? ' · OC ' . $s['numero_oc'] : ''),
                       'url' => '/gesifar/modules/compras/pdf.php?id=' . $s['id_sc'], 'url_firmado' => null];
        }
    }
    if(tienePermiso('stock.ver')) {
        $stmt = $db->prepare("SELECT e.id_egreso, e.codigo_egreso, e.fecha_registro, a.descripcion AS area
                              FROM egreso_stock e JOIN area a ON a.id_area = e.id_area_destino
                              WHERE e.archivo_pdf IS NOT NULL AND e.fecha_egreso BETWEEN :d AND :h");
        $stmt->execute([':d' => $desde, ':h' => $hasta]);
        foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $docs[] = ['fecha' => $e['fecha_registro'], 'tipo' => 'Comprobante de entrega',
                       'numero' => $e['codigo_egreso'], 'detalle' => $e['area'],
                       'url' => '/gesifar/modules/stock/movimientos/comprobante.php?id=' . $e['id_egreso'], 'url_firmado' => null];
        }
    }
    usort($docs, function($a, $b) { return strcmp($b['fecha'], $a['fecha']); });
    return $docs;
}
