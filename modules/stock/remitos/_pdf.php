<?php
// ============================================
// GESIFAR - Generación del PDF del remito de devolución (A4)
// Se llama al EMITIR: se guardan dos versiones con los datos de ese momento,
// la normal y la marcada ANULADO (que se muestra solo si después se anula).
// ============================================

require_once __DIR__ . '/../../../includes/lib/fpdf/fpdf.php';
require_once __DIR__ . '/../../../includes/documentos.php';
require_once __DIR__ . '/_comun.php';

// FPDF trabaja en Windows-1252: se convierten los textos UTF-8 (acentos, ñ, °)
function t($texto) {
    return iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
}
function dato($valor, $vacio = '____________________') {
    return ($valor === null || trim((string)$valor) === '') ? $vacio : $valor;
}

class RemitoPDF extends FPDF {
    public $anulado = false;

    function Header() {
        if($this->anulado) {
            // Marca de agua "ANULADO" en diagonal
            $this->SetFont('Helvetica', 'B', 70);
            $this->SetTextColor(235, 200, 200);
            $this->Rotar(35, 105, 150);
            $this->Text(37, 162, 'ANULADO');
            $this->Rotar(0);
            $this->SetTextColor(0, 0, 0);
        }
    }

    function Footer() {
        $this->SetY(-14);
        $this->SetFont('Helvetica', 'I', 7);
        $this->SetTextColor(90, 90, 90);
        $this->MultiCell(0, 3.2, t('Conservar este comprobante archivado junto con el acuse de recibo y/o certificado de destrucción '
            . 'durante un mínimo de dos (2) años a disposición de la autoridad sanitaria.'), 0, 'L');
        $this->Cell(0, 3.5, t('Generado por GESIFAR - Página ') . $this->PageNo() . ' de {nb}', 0, 0, 'R');
        $this->SetTextColor(0, 0, 0);
    }

    // Rotación (para la marca de agua)
    protected $angulo = 0;
    function Rotar($angulo, $x = -1, $y = -1) {
        if($x == -1) $x = $this->x;
        if($y == -1) $y = $this->y;
        if($this->angulo != 0) $this->_out('Q');
        $this->angulo = $angulo;
        if($angulo != 0) {
            $a = $angulo * M_PI / 180;
            $c = cos($a); $s = sin($a);
            $cx = $x * $this->k; $cy = ($this->h - $y) * $this->k;
            $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy));
        }
    }

    // Cantidad de líneas que ocupa un texto en una celda de ancho $w (para filas de alto variable)
    function NbLines($w, $txt) {
        $cw = $this->CurrentFont['cw'];
        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", '', (string)$txt);
        $nb = strlen($s);
        $sep = -1; $i = 0; $j = 0; $l = 0; $nl = 1;
        while($i < $nb) {
            $c = $s[$i];
            if($c == "\n") { $i++; $sep = -1; $j = $i; $l = 0; $nl++; continue; }
            if($c == ' ') $sep = $i;
            $l += $cw[$c] ?? 500;
            if($l > $wmax) {
                if($sep == -1) { if($i == $j) $i++; } else { $i = $sep + 1; }
                $sep = -1; $j = $i; $l = 0; $nl++;
            } else {
                $i++;
            }
        }
        return $nl;
    }

    function SeccionTitulo($x, $y, $w, $texto) {
        $this->SetXY($x, $y);
        $this->SetFillColor(233, 238, 244);
        $this->SetFont('Helvetica', 'B', 8.5);
        $this->Cell($w, 6, t($texto), 1, 0, 'L', true);
    }

    function Linea($etiqueta, $valor, $w, $alto = 4.6) {
        $x = $this->GetX();
        $this->SetFont('Helvetica', 'B', 8);
        $ancho_etiqueta = $this->GetStringWidth(t($etiqueta)) + 1.5;
        $this->Cell($ancho_etiqueta, $alto, t($etiqueta), 0, 0);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell($w - $ancho_etiqueta, $alto, t($valor), 0, 2);
        $this->SetX($x);
    }
}

// Devuelve el PDF como texto (no lo envía al navegador)
function generarPdfRemito($db, $id, $anulado) {
    $remito = obtenerRemito($db, $id);
    $inst = $db->query("SELECT * FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    $items = itemsRemito($db, $id);
    $numero = numeroRemito($remito['punto_venta'], $remito['numero']);

    $pdf = new RemitoPDF('P', 'mm', 'A4');
    $pdf->anulado = $anulado;
    $pdf->AliasNbPages();
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(true, 18);
    $pdf->SetTitle(t("Remito de Devolución $numero"));
    $pdf->SetAuthor(t($inst['razon_social'] ?? 'GESIFAR'));
    $pdf->AddPage();

    $ancho = 190;

    // ---------- 1) Encabezado: emisor | documento | datos del remito ----------
    $y0 = $pdf->GetY();
    $alto_enc = 30;
    $pdf->Rect(10, $y0, $ancho, $alto_enc);
    $pdf->Line(105, $y0, 105, $y0 + $alto_enc);
    $pdf->Line(125, $y0, 125, $y0 + $alto_enc);

    $pdf->SetXY(12, $y0 + 2);
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->Cell(91, 5, t('FARMACIA / ESTABLECIMIENTO EMISOR'), 0, 2);
    $pdf->Linea('Razón Social: ', $inst['razon_social'] ?? '', 91);
    $pdf->Linea('Domicilio: ', dato($inst['domicilio'] ?? null, '-'), 91);
    $pdf->Linea('Tel.: ', dato($inst['telefono'] ?? null, '-') . '  |  Email: ' . dato($inst['email'] ?? null, '-'), 91);
    $pdf->Linea('Condición IVA: ', dato($inst['condicion_iva'] ?? null, '-'), 91);

    // Centro: no es una factura
    $pdf->SetXY(105, $y0 + 6);
    $pdf->SetFont('Helvetica', 'B', 6.5);
    $pdf->MultiCell(20, 3.4, t("DOCUMENTO\nNO VÁLIDO\nCOMO\nFACTURA"), 0, 'C');

    $pdf->SetXY(127, $y0 + 2);
    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->Cell(71, 5, t('REMITO DE DEVOLUCIÓN'), 0, 2);
    $pdf->SetFont('Helvetica', 'B', 9.5);
    $pdf->Cell(71, 5, t("N°: $numero"), 0, 2);
    $pdf->Linea('Fecha de Emisión: ', date('d/m/Y', strtotime($remito['fecha_emision'])), 71);
    $pdf->Linea('CUIT: ', dato($inst['cuit'] ?? null, '-') . '   Ing. Brutos: ' . dato($inst['ingresos_brutos'] ?? null, '-'), 71);
    $pdf->Linea('GLN Origen: ', dato($inst['gln'] ?? null, '-'), 71);

    // ---------- 2) Destinatario | Trazabilidad y traslado ----------
    $y1 = $y0 + $alto_enc + 3;
    $pdf->SeccionTitulo(10, $y1, 95, 'DESTINATARIO (DROGUERÍA / LABORATORIO / OPERADOR)');
    $pdf->SeccionTitulo(105, $y1, 95, 'DATOS DE TRAZABILIDAD Y TRASLADO');
    $alto_bloque = 24;
    $pdf->Rect(10, $y1 + 6, 95, $alto_bloque);
    $pdf->Rect(105, $y1 + 6, 95, $alto_bloque);

    $pdf->SetXY(12, $y1 + 7.5);
    $pdf->Linea('Razón Social: ', $remito['proveedor'], 91);
    $pdf->Linea('CUIT: ', dato($remito['proveedor_cuit'], '-'), 91);
    $pdf->Linea('Domicilio: ', dato($remito['proveedor_direccion'], '-'), 91);
    $pdf->Linea('GLN Destino: ', dato($remito['proveedor_gln'], '-'), 91);

    $pdf->SetXY(107, $y1 + 7.5);
    $pdf->Linea('Motivo: ', tipoRemito($remito['tipo'])['motivo'], 91);
    $pdf->Linea('Condición: ', $remito['tipo'] == 'no_conformidad' ? 'Para canje / reposición / nota de crédito' : 'Sin valor comercial (para canje / destrucción)', 91);
    $pdf->Linea('N° Evento SNT (ANMAT): ', '____________________ (si aplica)', 91);
    $pdf->Linea('Transportista: ', dato($remito['transportista'], '_________________________________'), 91);

    // ---------- 3) Ítems ----------
    $cols = [
        ['Ítem', 10, 'C'], ['Descripción (Monodroga / Nombre Comercial / Presentación)', 64, 'L'],
        ['GTIN / Código', 25, 'C'], ['Lote', 22, 'C'], ['Vencim.', 15, 'C'], ['Cant.', 13, 'C'], ['Ref. Factura / Remito Orig.', 41, 'C'],
    ];
    $pdf->SetXY(10, $y1 + 6 + $alto_bloque + 3);

    $encabezado_tabla = function() use ($pdf, $cols) {
        $pdf->SetFillColor(36, 64, 98);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        $y = $pdf->GetY(); $x = 10;
        foreach($cols as $c) {
            $pdf->SetXY($x, $y);
            $pdf->Rect($x, $y, $c[1], 9, 'DF');
            $lineas = $pdf->NbLines($c[1], t($c[0]));
            $pdf->SetXY($x, $y + (9 - 3.6 * $lineas) / 2);
            $pdf->MultiCell($c[1], 3.6, t($c[0]), 0, 'C');
            $x += $c[1];
        }
        $pdf->SetXY(10, $y + 9);
        $pdf->SetTextColor(0, 0, 0);
    };
    $encabezado_tabla();

    $pdf->SetFont('Helvetica', '', 7.5);
    $filas = max(10, count($items));     // como el talonario: al menos 10 renglones
    $total = 0;
    for($i = 0; $i < $filas; $i++) {
        $it = $items[$i] ?? null;
        $valores = $it ? [
            $i + 1, $it['descripcion'] ?? '', dato($it['gtin'], '-'), $it['lote'] ?? '',
            $it['fecha_vencimiento'] ? date('m/Y', strtotime($it['fecha_vencimiento'])) : '-',
            (int)$it['cantidad'], dato($it['referencia_origen'], '-'),
        ] : [$i + 1, '', '', '', '', '', ''];
        if($it) $total += (int)$it['cantidad'];

        // Alto de la fila según la celda con más líneas (la descripción puede ocupar 2 o 3)
        $max_lineas = 1;
        foreach($cols as $k => $c) {
            $max_lineas = max($max_lineas, $pdf->NbLines($c[1], t($valores[$k])));
        }
        $alto = max(6.5, 3.8 * $max_lineas + 1.5);

        if($pdf->GetY() + $alto > 297 - 18 - 75 && $i >= count($items)) break;   // renglones vacíos: solo si entran
        if($pdf->GetY() + $alto > 297 - 18) { $pdf->AddPage(); $encabezado_tabla(); $pdf->SetFont('Helvetica', '', 7.5); }

        $y = $pdf->GetY(); $x = 10;
        foreach($cols as $k => $c) {
            $pdf->Rect($x, $y, $c[1], $alto);
            $lineas = $pdf->NbLines($c[1], t($valores[$k]));
            $pdf->SetXY($x, $y + ($alto - 3.8 * $lineas) / 2);
            $pdf->MultiCell($c[1], 3.8, t($valores[$k]), 0, $c[2]);
            $x += $c[1];
        }
        $pdf->SetXY(10, $y + $alto);
    }

    // Total
    $pdf->SetFont('Helvetica', 'B', 8);
    $pdf->SetFillColor(233, 238, 244);
    $pdf->Cell(136, 7, t('TOTAL UNIDADES DEVUELTAS'), 1, 0, 'R', true);
    $pdf->Cell(13, 7, $total, 1, 0, 'C', true);
    $pdf->Cell(41, 7, '', 1, 1, 'C', true);

    // ---------- 4) Observaciones y embalaje ----------
    if($pdf->GetY() + 70 > 297 - 18) $pdf->AddPage();
    $pdf->Ln(3);
    $yo = $pdf->GetY();
    $pdf->SetFont('Helvetica', 'B', 8);
    $pdf->SetX(12);
    $pdf->Cell(0, 5, t('OBSERVACIONES Y CONTROL DE EMBALAJE:'), 0, 2);
    $pdf->Linea('Cantidad de bultos / cajas cerradas: ', dato($remito['bultos'], '______') . '        N° de precinto(s): ' . dato($remito['precintos'], '____________________'), 186);
    if(!empty($remito['detalle'])) {
        // No conformidad: motivo de bloqueo de cada lote
        $pdf->SetX(12);
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->Cell(186, 4.6, t('Motivo de la no conformidad:'), 0, 2);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->MultiCell(186, 4, t($remito['detalle']), 0, 'L');
        $pdf->SetX(12);
    }
    if(!empty($remito['observaciones'])) {
        $pdf->SetX(12);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->MultiCell(186, 4, t($remito['observaciones']), 0, 'L');
        $pdf->SetX(12);
    }
    $pdf->SetFont('Helvetica', '', 7.5);
    $pdf->MultiCell(186, 3.8, t('Mercadería segregada en área de cuarentena, embalada e identificada según Buenas Prácticas de Distribución.'), 0, 'L');
    $pdf->Rect(10, $yo, $ancho, $pdf->GetY() - $yo + 2);

    // ---------- 5) Firmas ----------
    $pdf->Ln(5);
    $yf = $pdf->GetY();
    $firmas = [
        ['ENTREGUÉ CONFORME (EMISOR)', 'Firma y Sello Director Técnico / Farmacéutico', 'Aclaración y Matrícula: ________________'],
        ['RETIRO / TRANSPORTE', 'Firma Chofer / Transportista', 'Aclaración y DNI: ____________________'],
        ['RECIBÍ CONFORME (DESTINATARIO)', 'Firma y Sello Recepción', 'Fecha y Hora: ___/___/______  ___:___ hs'],
    ];
    $wf = $ancho / 3;
    foreach($firmas as $k => $f) {
        $x = 10 + $k * $wf;
        $pdf->Rect($x, $yf, $wf, 34);
        $pdf->SetXY($x, $yf + 2);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        $pdf->Cell($wf, 4, t($f[0]), 0, 0, 'C');
        $pdf->Line($x + 6, $yf + 22, $x + $wf - 6, $yf + 22);
        $pdf->SetXY($x, $yf + 23);
        $pdf->SetFont('Helvetica', '', 7);
        $pdf->Cell($wf, 3.8, t($f[1]), 0, 2, 'C');
        $pdf->Cell($wf, 3.8, t($f[2]), 0, 0, 'C');
    }


    return $pdf->Output('S');
}

// Genera y guarda las dos versiones, y registra el nombre en el remito
function guardarPdfsRemito($db, $id) {
    $remito = obtenerRemito($db, $id);
    $nombre = 'remito_' . (int)$id . '_' . numeroRemito($remito['punto_venta'], $remito['numero']);
    guardarDocumento('remitos', $nombre, generarPdfRemito($db, $id, false));
    guardarDocumento('remitos', $nombre . '_ANULADO', generarPdfRemito($db, $id, true));
    $db->prepare("UPDATE remito_devolucion SET archivo_pdf = :arch WHERE id_remito = :id")
       ->execute([':arch' => $nombre, ':id' => $id]);
    return $nombre;
}
