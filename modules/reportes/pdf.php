<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('reportes.exportar');

require_once '../../config/database.php';
require_once '../../includes/lib/fpdf/fpdf.php';
require_once '_comun.php';

// ============================================
// PDF del reporte de movimientos (general o de un material), con los mismos filtros de la pantalla.
// A4 horizontal. Se genera en el momento: es una consulta, no un documento a conservar.
// ============================================

$database = new Database();
$db = $database->getConnection();

$vista = ($_GET['vista'] ?? '') == 'material' ? 'material' : 'movimientos';
$sentido = in_array($_GET['sentido'] ?? '', ['ingresos', 'egresos', 'todos']) ? $_GET['sentido'] : 'todos';
$id_material = (int)($_GET['id_material'] ?? 0);
$per = leerPeriodo(anioInicio($db));

if(!empty($per['error']) || ($vista == 'material' && !$id_material)) {
    header("Location: index.php?error=1");
    exit();
}

$titulo = ['todos' => 'Ingresos y egresos', 'ingresos' => 'Ingresos', 'egresos' => 'Egresos'][$sentido];
if($vista == 'material') {
    $stmt = $db->prepare("SELECT codigo, nombre FROM material WHERE id_material = :id");
    $stmt->execute([':id' => $id_material]);
    $mat = $stmt->fetch(PDO::FETCH_ASSOC);
    $titulo = 'Movimientos de ' . $mat['codigo'] . ' - ' . $mat['nombre'];
    $sentido = 'todos';
    $movs = movimientos($db, $per['desde'], $per['hasta'], 'todos', $id_material);
    $stock_inicial = stockAl($db, $id_material, $per['desde']);
} else {
    $movs = movimientos($db, $per['desde'], $per['hasta'], $sentido);
}
$tot = totalesMovimientos($movs);
$inst = $db->query("SELECT razon_social FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

function txt($t) {
    return iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$t);
}

class ReportePDF extends FPDF {
    public $titulo = '';
    public $subtitulo = '';
    public $institucion = '';
    public $cols = [];

    function Header() {
        $this->SetFont('Helvetica', 'B', 10);
        $this->Cell(180, 5, txt($this->institucion), 0, 0);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell(87, 5, txt('Generado: ' . date('d/m/Y H:i') . ' - ' . ($_SESSION['username'] ?? '')), 0, 1, 'R');
        $this->SetFont('Helvetica', 'B', 13);
        $this->Cell(267, 7, txt($this->titulo), 0, 1);
        $this->SetFont('Helvetica', '', 10);
        $this->Cell(267, 5, txt($this->subtitulo), 0, 1);
        $this->Ln(2);
        // Encabezado de la tabla en cada página
        $this->SetFillColor(36, 64, 98);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Helvetica', 'B', 8.5);
        foreach($this->cols as $c) {
            $this->Cell($c[1], 7, txt($c[0]), 1, 0, 'C', true);
        }
        $this->Ln();
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Helvetica', '', 8);
    }

    function Footer() {
        $this->SetY(-10);
        $this->SetFont('Helvetica', 'I', 7);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 4, txt('GESIFAR - Página ') . $this->PageNo() . ' de {nb}', 0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }

    function Celda($w, $texto, $align = 'L') {
        $t = txt($texto);
        while($this->GetStringWidth($t) > $w - 2 && strlen($t) > 3) {
            $t = substr($t, 0, -4) . '...';
        }
        $this->Cell($w, 6, $t, 1, 0, $align);
    }
}

$pdf = new ReportePDF('L', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->SetMargins(15, 12, 15);
$pdf->SetAutoPageBreak(true, 14);
$pdf->institucion = $inst['razon_social'] ?? '';
$pdf->titulo = $titulo;
$pdf->subtitulo = $per['etiqueta'];
$pdf->cols = $vista == 'material'
    ? [['Fecha', 26], ['Tipo', 42], ['Lote', 26], ['Cantidad', 20], ['Stock', 18], ['Área', 34], ['Detalle', 81], ['Usuario', 20]]
    : [['Fecha', 26], ['Tipo', 40], ['Material', 60], ['Lote', 24], ['Cantidad', 18], ['Área', 32], ['Detalle', 49], ['Usuario', 18]];
$pdf->SetTitle(txt($titulo . ' - ' . $per['etiqueta']));
$pdf->AddPage();

foreach($movs as $m) {
    $entra = in_array($m['tipo_movimiento'], TIPOS_ENTRADA);
    $fila = [date('d/m/Y H:i', strtotime($m['fecha'] . ' ' . $m['hora'])), nombreTipoMovimiento($m['tipo_movimiento'])];
    if($vista == 'movimientos') $fila[] = $m['codigo'] . ' - ' . $m['nombre'];
    $fila[] = $m['lote'] ?: '-';
    $fila[] = ($entra ? '+' : '-') . (int)$m['cantidad'];
    if($vista == 'material') $fila[] = (int)$m['stock_posterior'];
    $fila[] = $m['area'] ?: '-';
    $fila[] = $m['motivo'] ?? '';
    $fila[] = $m['id_personal'] ?? '';
    foreach($pdf->cols as $k => $c) {
        $pdf->Celda($c[1], $fila[$k], in_array($c[0], ['Cantidad', 'Stock']) ? 'C' : 'L');
    }
    $pdf->Ln();
}
if(count($movs) == 0) {
    $pdf->Cell(267, 8, txt('No hay movimientos en el período'), 1, 1, 'C');
}

// ---------- Totales ----------
$pdf->Ln(3);
$pdf->SetFont('Helvetica', 'B', 9);
$resumen = [];
if($vista == 'material') $resumen[] = 'Stock al inicio: ' . $stock_inicial;
if($sentido != 'egresos') $resumen[] = 'Entradas: +' . $tot['cant_entradas'] . ' unidades (' . $tot['entradas'] . ' movimientos)';
if($sentido != 'ingresos') $resumen[] = 'Salidas: -' . $tot['cant_salidas'] . ' unidades (' . $tot['salidas'] . ' movimientos)';
if($vista == 'material') $resumen[] = 'Stock al final: ' . (count($movs) ? (int)end($movs)['stock_posterior'] : $stock_inicial);
$pdf->Cell(267, 6, txt(implode('     ·     ', $resumen)), 0, 1);

$pdf->Output('I', 'Reporte_' . ($vista == 'material' ? 'material' : $sentido) . '_' . $per['desde'] . '_' . $per['hasta'] . '.pdf');
