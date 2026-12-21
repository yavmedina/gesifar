<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('reposiciones.ver');

require_once '../../config/database.php';
require_once '../../includes/lib/fpdf/fpdf.php';
require_once '_comun.php';

// ============================================
// HOJA DE CARGA Y RECORRIDO de la reposición del mes (PDF para imprimir).
// Página 1 - Carga del carrito: el total pendiente de cada material, para tildar al cargarlo.
// Página 2 - Recorrido: servicio por servicio, en orden de prioridad, para tildar al entregarlo.
// Es una hoja de trabajo: se genera en el momento con lo PENDIENTE del mes (no se guarda).
// Al volver del recorrido, se registra cada servicio con "Entregar".
// ============================================

$database = new Database();
$db = $database->getConnection();

$periodo = periodoActual();
$inst = $db->query("SELECT razon_social FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

// Pendiente por servicio y total por material
$servicios = [];
$total = [];
foreach(serviciosPlan($db) as $s) {
    $pend = [];
    foreach(itemsServicio($db, $s['id_area'], $periodo) as $it) {
        $p = $it['cantidad'] - $it['entregado'];
        if($p <= 0) continue;
        $pend[] = ['codigo' => $it['codigo'], 'nombre' => $it['nombre'], 'presentacion' => $it['presentacion'] ?? '-', 'cantidad' => $p];
        $id = $it['id_material'];
        if(!isset($total[$id])) {
            $total[$id] = ['codigo' => $it['codigo'], 'nombre' => $it['nombre'], 'presentaciones' => [],
                           'cantidad' => 0, 'utilizable' => (int)$it['utilizable']];
        }
        $total[$id]['cantidad'] += $p;
        $total[$id]['presentaciones'][$it['presentacion'] ?? '-'] = true;
    }
    if($pend) {
        $servicios[] = ['area' => $s['area'], 'prioridad' => $s['prioridad'], 'items' => $pend];
    }
}
uasort($total, function($a, $b) { return strcmp($a['nombre'], $b['nombre']); });

if(count($servicios) == 0) {
    header("Location: index.php?msg=" . urlencode("No hay nada pendiente de entregar en " . nombrePeriodo($periodo)));
    exit();
}

function txt($texto) {
    return iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
}

class HojaPDF extends FPDF {
    public $titulo = '';
    public $institucion = '';
    public $periodo = '';

    function Header() {
        $this->SetFont('Helvetica', 'B', 10);
        $this->Cell(120, 5, txt($this->institucion), 0, 0);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell(60, 5, txt('Impreso: ' . date('d/m/Y H:i') . ' - ' . ($_SESSION['username'] ?? '')), 0, 1, 'R');
        $this->SetFont('Helvetica', 'B', 13);
        $this->Cell(120, 8, txt($this->titulo), 0, 0);
        $this->SetFont('Helvetica', '', 10);
        $this->Cell(60, 8, txt('Reposición ' . $this->periodo), 0, 1, 'R');
        $this->Line(15, $this->GetY(), 195, $this->GetY());
        $this->Ln(4);
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Helvetica', 'I', 7);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 4, txt('Hoja de trabajo de Farmacia. Al finalizar el recorrido, registrar cada entrega en GESIFAR. Página ') . $this->PageNo() . ' de {nb}', 0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }

    // Casilla para tildar a mano
    function Casilla($w, $h) {
        $x = $this->GetX();
        $y = $this->GetY();
        $this->Cell($w, $h, '', 1, 0);
        $this->Rect($x + ($w - 4) / 2, $y + ($h - 4) / 2, 4, 4);
    }

    function Recortado($w, $h, $texto, $align = 'L') {
        $t = txt($texto);
        while($this->GetStringWidth($t) > $w - 2 && strlen($t) > 3) {
            $t = substr($t, 0, -4) . '...';
        }
        $this->Cell($w, $h, $t, 1, 0, $align);
    }

    function Encabezados($cols) {
        $this->SetFillColor(36, 64, 98);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Helvetica', 'B', 9);
        foreach($cols as $c) {
            $this->Cell($c[1], 7, txt($c[0]), 1, 0, 'C', true);
        }
        $this->Ln();
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Helvetica', '', 9.5);
    }
}

$pdf = new HojaPDF('P', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->SetMargins(15, 12, 15);
$pdf->SetAutoPageBreak(true, 18);
$pdf->institucion = $inst['razon_social'] ?? '';
$pdf->periodo = nombrePeriodo($periodo);
$pdf->SetTitle(txt('Hoja de carga y recorrido ' . nombrePeriodo($periodo)));

// ---------- Página 1: carga del carrito ----------
$pdf->titulo = '1. CARGA DEL CARRITO';
$pdf->AddPage();
$pdf->SetFont('Helvetica', '', 9);
$pdf->MultiCell(180, 4.5, txt('Total pendiente de entregar este mes, sumando todos los servicios. Tilde cada material al cargarlo en el carrito.'), 0, 'L');
$pdf->Ln(2);
$cols = [['Cargado', 18], ['Código', 24], ['Material', 70], ['Presentación', 38], ['Cantidad', 30]];
$pdf->Encabezados($cols);
$hay_faltante = false;
foreach($total as $t) {
    $pdf->Casilla(18, 8);
    $pdf->Recortado(24, 8, $t['codigo'], 'C');
    $pdf->Recortado(70, 8, $t['nombre']);
    $pdf->Recortado(38, 8, count($t['presentaciones']) == 1 ? key($t['presentaciones']) : 'Varias');
    $pdf->SetFont('Helvetica', 'B', 11);
    // Si el stock utilizable no alcanza, se marca con * (no se puede cargar todo)
    $falta = $t['utilizable'] < $t['cantidad'];
    if($falta) $hay_faltante = true;
    $pdf->Cell(30, 8, $t['cantidad'] . ($falta ? ' *' : ''), 1, 1, 'C');
    $pdf->SetFont('Helvetica', '', 9.5);
}
if($hay_faltante) {
    $pdf->Ln(2);
    $pdf->SetFont('Helvetica', 'I', 8.5);
    $pdf->MultiCell(180, 4.5, txt('* El stock utilizable no alcanza para esa cantidad: entregue según la prioridad de cada servicio.'), 0, 'L');
}

// ---------- Página 2: recorrido por servicio ----------
$pdf->titulo = '2. RECORRIDO POR SERVICIO';
$pdf->AddPage();
$pdf->SetFont('Helvetica', '', 9);
$pdf->MultiCell(180, 4.5, txt('Servicios en orden de prioridad. Tilde cada material al dejarlo en el servicio.'), 0, 'L');
$pdf->Ln(2);
$cols = [['Entregado', 20], ['Código', 24], ['Material', 72], ['Presentación', 38], ['Cantidad', 26]];
foreach($servicios as $s) {
    // Que el bloque de un servicio no quede cortado entre dos páginas (si entra en una)
    $alto = 9 + 7 + 8 * count($s['items']) + 12;
    if($pdf->GetY() + $alto > 297 - 18 && $alto < 250) {
        $pdf->AddPage();
    }
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetFillColor(233, 238, 244);
    $pdf->Cell(180, 8, txt($s['prioridad'] . '. ' . $s['area']), 1, 1, 'L', true);
    $pdf->Encabezados($cols);
    foreach($s['items'] as $it) {
        $pdf->Casilla(20, 8);
        $pdf->Recortado(24, 8, $it['codigo'], 'C');
        $pdf->Recortado(72, 8, $it['nombre']);
        $pdf->Recortado(38, 8, $it['presentacion']);
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->Cell(26, 8, $it['cantidad'], 1, 1, 'C');
        $pdf->SetFont('Helvetica', '', 9.5);
    }
    $pdf->SetFont('Helvetica', '', 8.5);
    $pdf->Cell(180, 9, txt('Recibió: ____________________________________     Hora: ______'), 0, 1, 'L');
    $pdf->Ln(3);
}

$pdf->Output('I', 'Hoja_Reposicion_' . $periodo . '.pdf');
