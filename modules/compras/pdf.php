<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('compras.ver');

require_once '../../config/database.php';
require_once '../../includes/lib/fpdf/fpdf.php';
require_once '_comun.php';

// PDF de la Solicitud de Compra para mandar por mail a Compras (A4).
// Es un documento INTERNO: la Orden de Compra la emite Compras en su sistema.

$database = new Database();
$db = $database->getConnection();

$id = (int)($_GET['id'] ?? 0);
$sc = obtenerSC($db, $id);
if(!$sc || !$sc['numero']) {
    header("Location: index.php?error=" . urlencode("Solo se genera el PDF de una solicitud enviada"));
    exit();
}

$inst = $db->query("SELECT * FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$items = itemsSC($db, $id);
$numero = numeroSC($sc['numero']);

// FPDF trabaja en Windows-1252: se convierten los textos UTF-8 (acentos, ñ, °)
function t($texto) {
    return iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
}

class SolicitudPDF extends FPDF {
    public $anulada = false;

    function Header() {
        if($this->anulada) {
            $this->SetFont('Helvetica', 'B', 60);
            $this->SetTextColor(235, 200, 200);
            $this->Text(45, 160, 'ANULADA');
            $this->SetTextColor(0, 0, 0);
        }
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Helvetica', 'I', 7);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 4, t('Documento interno de pedido. No es una Orden de Compra. Generado por GESIFAR - Página ') . $this->PageNo() . ' de {nb}', 0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }
}

$pdf = new SolicitudPDF('P', 'mm', 'A4');
$pdf->anulada = ($sc['estado'] == 'anulada');
$pdf->AliasNbPages();
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 18);
$pdf->SetTitle(t("Solicitud de Compra $numero"));
$pdf->AddPage();

// ---------- Encabezado ----------
$pdf->SetFont('Helvetica', 'B', 11);
$pdf->Cell(110, 6, t($inst['razon_social'] ?? ''), 0, 0);
$pdf->SetFont('Helvetica', 'B', 13);
$pdf->Cell(70, 6, t('SOLICITUD DE COMPRA'), 0, 1, 'R');
$pdf->SetFont('Helvetica', '', 9);
$pdf->Cell(110, 5, t('Farmacia Hospitalaria' . (!empty($inst['domicilio']) ? ' - ' . $inst['domicilio'] : '')), 0, 0);
$pdf->SetFont('Helvetica', 'B', 11);
$pdf->Cell(70, 5, t("N° $numero"), 0, 1, 'R');
$pdf->SetFont('Helvetica', '', 9);
$pdf->Cell(110, 5, t(!empty($inst['telefono']) ? 'Tel.: ' . $inst['telefono'] : ''), 0, 0);
$pdf->Cell(70, 5, t('Fecha: ' . date('d/m/Y', strtotime($sc['fecha_envio']))), 0, 1, 'R');
$pdf->Ln(2);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
$pdf->Ln(4);

$pdf->SetFont('Helvetica', '', 9.5);
$pdf->MultiCell(180, 5, t('Para: Sector Compras. Solicitamos la compra de los siguientes materiales. El proveedor indicado es una sugerencia de Farmacia; '
    . 'Compras puede elegir otro. Una vez emitida la Orden de Compra, informar a Farmacia su número, proveedor y fecha.'), 0, 'L');
$pdf->Ln(3);

// ---------- Ítems ----------
$cols = [['#', 10, 'C'], ['Código', 25, 'C'], ['Material', 75, 'L'], ['Cantidad', 20, 'C'], ['Proveedor sugerido', 50, 'L']];
$pdf->SetFillColor(36, 64, 98);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Helvetica', 'B', 9);
foreach($cols as $c) {
    $pdf->Cell($c[1], 7, t($c[0]), 1, 0, 'C', true);
}
$pdf->Ln();
$pdf->SetTextColor(0, 0, 0);
$pdf->SetFont('Helvetica', '', 9);
foreach($items as $i => $it) {
    $fila = [$i + 1, $it['codigo'], $it['nombre'], (int)$it['cantidad'], $it['proveedor_sugerido'] ?? '-'];
    foreach($cols as $k => $c) {
        // Textos largos: se recortan para que la fila quede en una línea
        $txt = t($fila[$k]);
        while($pdf->GetStringWidth($txt) > $c[1] - 2 && strlen($txt) > 3) {
            $txt = substr($txt, 0, -4) . '...';
        }
        $pdf->Cell($c[1], 6.5, $txt, 1, 0, $c[2]);
    }
    $pdf->Ln();
}

// ---------- Observaciones ----------
if(!empty($sc['observaciones'])) {
    $pdf->Ln(4);
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->Cell(0, 5, t('Observaciones:'), 0, 1);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->MultiCell(180, 4.5, t($sc['observaciones']), 0, 'L');
}

// ---------- Firma ----------
$pdf->Ln(22);
$pdf->Line(25, $pdf->GetY(), 95, $pdf->GetY());
$pdf->Ln(1);
$pdf->SetFont('Helvetica', '', 8.5);
$pdf->Cell(80, 4, t('Solicitó: Farmacéutico / Responsable'), 0, 1, 'C');
$pdf->Cell(80, 4, t('Usuario: ' . ($sc['usuario_envio'] ?? '')), 0, 1, 'C');

$pdf->Output('I', 'Solicitud_Compra_' . $numero . '.pdf');
