<?php
// ============================================
// GESIFAR - Comprobante de entrega (PDF) de un egreso a un área
// Es la hoja que acompaña la mercadería: se imprime, la firma quien recibe en el servicio
// y queda en farmacia. Se genera UNA vez, al registrar la entrega, y se guarda.
// Sirve para cualquier egreso: lista los lotes que salieron, tomados de los movimientos
// cuyo motivo contiene el código del egreso (EGR-xxxxxx).
// ============================================

require_once __DIR__ . '/lib/fpdf/fpdf.php';
require_once __DIR__ . '/documentos.php';

// FPDF trabaja en Windows-1252: se convierten los textos UTF-8 (acentos, ñ, °)
function textoPdfEgreso($texto) {
    return iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
}

class ComprobanteEgresoPDF extends FPDF {
    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Helvetica', 'I', 7);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 4, textoPdfEgreso('Comprobante interno de entrega de Farmacia. Generado por GESIFAR - Página ') . $this->PageNo() . ' de {nb}', 0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }
}

// Devuelve el PDF como texto. $concepto: "Reposición mensual Diciembre 2026", "Egreso manual", etc.
function generarPdfEgreso($db, $id_egreso, $concepto) {
    $t = 'textoPdfEgreso';
    $stmt = $db->prepare("SELECT e.*, a.descripcion AS area FROM egreso_stock e JOIN area a ON a.id_area = e.id_area_destino WHERE e.id_egreso = :id");
    $stmt->execute([':id' => $id_egreso]);
    $egreso = $stmt->fetch(PDO::FETCH_ASSOC);
    $inst = $db->query("SELECT * FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

    // Una fila por lote que salió (o sin lote, si el stock no tenía lote asignado)
    $stmt = $db->prepare("SELECT m.codigo, m.nombre, ms.lote, l.fecha_vencimiento, ms.cantidad,
                                 (SELECT p.descripcion FROM detalle_egreso_stock de
                                    JOIN presentacion_material pm ON pm.id_presentacion_material = de.id_presentacion_material
                                    JOIN presentaciones p ON p.id_presentacion = pm.id_presentacion
                                   WHERE de.id_egreso = :egreso AND de.id_material = ms.id_material LIMIT 1) AS presentacion
                          FROM movimiento_stock ms
                          JOIN material m ON m.id_material = ms.id_material
                          LEFT JOIN lotes_material l ON l.id_lote = ms.id_lote
                          WHERE ms.tipo_movimiento = 'egreso' AND ms.motivo LIKE :codigo
                          ORDER BY m.nombre, ms.id_movimiento");
    $stmt->execute([':egreso' => $id_egreso, ':codigo' => '%' . $egreso['codigo_egreso'] . '%']);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $pdf = new ComprobanteEgresoPDF('P', 'mm', 'A4');
    $pdf->AliasNbPages();
    $pdf->SetMargins(15, 15, 15);
    $pdf->SetAutoPageBreak(true, 18);
    $pdf->SetTitle($t('Comprobante de entrega ' . $egreso['codigo_egreso']));
    $pdf->AddPage();

    // ---------- Encabezado ----------
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->Cell(110, 6, $t($inst['razon_social'] ?? ''), 0, 0);
    $pdf->SetFont('Helvetica', 'B', 13);
    $pdf->Cell(70, 6, $t('COMPROBANTE DE ENTREGA'), 0, 1, 'R');
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->Cell(110, 5, $t('Farmacia Hospitalaria'), 0, 0);
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->Cell(70, 5, $t('N° ' . $egreso['codigo_egreso']), 0, 1, 'R');
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->Cell(110, 5, '', 0, 0);
    $pdf->Cell(70, 5, $t('Fecha: ' . date('d/m/Y H:i', strtotime($egreso['fecha_registro']))), 0, 1, 'R');
    $pdf->Ln(2);
    $pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
    $pdf->Ln(4);

    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->Cell(25, 6, $t('Servicio:'), 0, 0);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(155, 6, $t($egreso['area']), 0, 1);
    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->Cell(25, 6, $t('Concepto:'), 0, 0);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(155, 6, $t($concepto), 0, 1);
    $pdf->Ln(3);

    // ---------- Ítems ----------
    $cols = [['#', 9, 'C'], ['Código', 22, 'C'], ['Material', 62, 'L'], ['Presentación', 35, 'L'], ['Lote', 24, 'C'], ['Vencim.', 16, 'C'], ['Cant.', 12, 'C']];
    $pdf->SetFillColor(36, 64, 98);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Helvetica', 'B', 8.5);
    foreach($cols as $c) {
        $pdf->Cell($c[1], 7, $t($c[0]), 1, 0, 'C', true);
    }
    $pdf->Ln();
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('Helvetica', '', 8.5);
    $total = 0;
    foreach($filas as $i => $f) {
        $total += (int)$f['cantidad'];
        $valores = [$i + 1, $f['codigo'], $f['nombre'], $f['presentacion'] ?? '-', $f['lote'] ?? 'Sin lote',
                    $f['fecha_vencimiento'] ? date('m/Y', strtotime($f['fecha_vencimiento'])) : '-', (int)$f['cantidad']];
        foreach($cols as $k => $c) {
            // Textos largos: se recortan para que la fila quede en una línea
            $txt = $t($valores[$k]);
            while($pdf->GetStringWidth($txt) > $c[1] - 2 && strlen($txt) > 3) {
                $txt = substr($txt, 0, -4) . '...';
            }
            $pdf->Cell($c[1], 6.5, $txt, 1, 0, $c[2]);
        }
        $pdf->Ln();
    }
    $pdf->SetFont('Helvetica', 'B', 8.5);
    $pdf->SetFillColor(233, 238, 244);
    $pdf->Cell(168, 7, $t('TOTAL UNIDADES ENTREGADAS'), 1, 0, 'R', true);
    $pdf->Cell(12, 7, $total, 1, 1, 'C', true);

    if(!empty($egreso['observaciones'])) {
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(0, 5, $t('Observaciones:'), 0, 1);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->MultiCell(180, 4.5, $t($egreso['observaciones']), 0, 'L');
    }

    // ---------- Firmas ----------
    if($pdf->GetY() + 45 > 297 - 18) $pdf->AddPage();
    $pdf->Ln(8);
    $yf = $pdf->GetY();
    $firmas = [
        ['ENTREGÓ (FARMACIA)', 'Usuario: ' . ($egreso['usuario_registro'] ?? ''), 'Firma y aclaración'],
        ['RECIBIÓ CONFORME (SERVICIO)', 'Firma y aclaración', 'Fecha y hora: ___/___/______  ___:___ hs'],
    ];
    foreach($firmas as $k => $f) {
        $x = 15 + $k * 90;
        $pdf->Rect($x, $yf, 90, 34);
        $pdf->SetXY($x, $yf + 2);
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->Cell(90, 4, $t($f[0]), 0, 0, 'C');
        $pdf->Line($x + 10, $yf + 22, $x + 80, $yf + 22);
        $pdf->SetXY($x, $yf + 23);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->Cell(90, 4, $t($f[1]), 0, 2, 'C');
        $pdf->Cell(90, 4, $t($f[2]), 0, 0, 'C');
    }

    return $pdf->Output('S');
}

// Genera y guarda el comprobante, y registra el nombre en el egreso
function guardarPdfEgreso($db, $id_egreso, $concepto) {
    $codigo = $db->query("SELECT codigo_egreso FROM egreso_stock WHERE id_egreso = " . (int)$id_egreso)->fetchColumn();
    $nombre = 'egreso_' . (int)$id_egreso . '_' . $codigo;
    guardarDocumento('egresos', $nombre, generarPdfEgreso($db, $id_egreso, $concepto));
    $db->prepare("UPDATE egreso_stock SET archivo_pdf = :arch WHERE id_egreso = :id")
       ->execute([':arch' => $nombre, ':id' => $id_egreso]);
    return $nombre;
}
