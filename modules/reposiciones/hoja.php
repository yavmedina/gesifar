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
// HOJA DE CARGA Y RECORRIDO de las entregas CONFIRMADAS HOY (PDF para imprimir).
// Se arma con lo que realmente sale (lo confirmado con "Entregar"), no con el plan:
// si a un servicio se le dio de menos o de más, la hoja lo refleja.
// Página 1 - Carga del carrito: total por material y lote (el lote lo eligió el sistema por FIFO).
// Página 2 - Recorrido: servicio por servicio, en orden de prioridad, para tildar al entregar.
// Es una hoja de trabajo: se genera en el momento (no se guarda). El documento que queda
// registrado es el comprobante de cada entrega.
// ============================================

$database = new Database();
$db = $database->getConnection();

$inst = $db->query("SELECT razon_social FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

// Lo que salió hoy en cada entrega de reposición: una fila por servicio, material y lote
$filas = $db->query("SELECT re.id_area, a.descripcion AS area, rs.prioridad, e.codigo_egreso,
                            m.codigo, m.nombre, ms.lote, ms.cantidad,
                            (SELECT p.descripcion FROM detalle_egreso_stock de
                               JOIN presentacion_material pm ON pm.id_presentacion_material = de.id_presentacion_material
                               JOIN presentaciones p ON p.id_presentacion = pm.id_presentacion
                              WHERE de.id_egreso = e.id_egreso AND de.id_material = ms.id_material LIMIT 1) AS presentacion
                     FROM reposicion_entrega re
                     JOIN area a ON a.id_area = re.id_area
                     LEFT JOIN reposicion_servicio rs ON rs.id_area = re.id_area
                     JOIN egreso_stock e ON e.id_egreso = re.id_egreso
                     JOIN movimiento_stock ms ON ms.tipo_movimiento = 'egreso'
                                             AND ms.motivo LIKE CONCAT('%', e.codigo_egreso, '%')
                     JOIN material m ON m.id_material = ms.id_material
                     WHERE DATE(re.fecha) = CURDATE()
                     ORDER BY rs.prioridad IS NULL, rs.prioridad, a.descripcion, m.nombre, ms.lote")->fetchAll(PDO::FETCH_ASSOC);

if(count($filas) == 0) {
    header("Location: index.php?error=" . urlencode("Todavía no hay entregas confirmadas hoy: use 🚚 Entregar en cada servicio"));
    exit();
}

$servicios = [];   // por servicio, en orden de prioridad
$total = [];       // por material y lote
foreach($filas as $f) {
    $clave_s = $f['id_area'];
    if(!isset($servicios[$clave_s])) {
        $servicios[$clave_s] = ['area' => $f['area'], 'prioridad' => $f['prioridad'], 'items' => [], 'egresos' => []];
    }
    $servicios[$clave_s]['items'][] = $f;
    $servicios[$clave_s]['egresos'][$f['codigo_egreso']] = true;

    $clave_t = $f['codigo'] . '|' . ($f['lote'] ?? '');
    if(!isset($total[$clave_t])) {
        $total[$clave_t] = ['codigo' => $f['codigo'], 'nombre' => $f['nombre'], 'presentacion' => $f['presentacion'] ?? '-',
                            'lote' => $f['lote'] ?? 'Sin lote', 'cantidad' => 0];
    }
    $total[$clave_t]['cantidad'] += (int)$f['cantidad'];
}
uasort($total, function($a, $b) { return strcmp($a['nombre'] . $a['lote'], $b['nombre'] . $b['lote']); });

function txt($texto) {
    return iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
}

class HojaPDF extends FPDF {
    public $titulo = '';
    public $institucion = '';

    function Header() {
        $this->SetFont('Helvetica', 'B', 10);
        $this->Cell(120, 5, txt($this->institucion), 0, 0);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell(60, 5, txt('Impreso: ' . date('d/m/Y H:i') . ' - ' . ($_SESSION['username'] ?? '')), 0, 1, 'R');
        $this->SetFont('Helvetica', 'B', 13);
        $this->Cell(120, 8, txt($this->titulo), 0, 0);
        $this->SetFont('Helvetica', '', 10);
        $this->Cell(60, 8, txt('Reposición del ' . date('d/m/Y')), 0, 1, 'R');
        $this->Line(15, $this->GetY(), 195, $this->GetY());
        $this->Ln(4);
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Helvetica', 'I', 7);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 4, txt('Hoja de trabajo de Farmacia. Las cantidades ya están registradas en GESIFAR. Página ') . $this->PageNo() . ' de {nb}', 0, 0, 'C');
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
$pdf->SetTitle(txt('Hoja de carga y recorrido ' . date('d/m/Y')));

// ---------- Página 1: carga del carrito ----------
$pdf->titulo = '1. CARGA DEL CARRITO';
$pdf->AddPage();
$pdf->SetFont('Helvetica', '', 9);
$pdf->MultiCell(180, 4.5, txt('Total confirmado hoy, sumando todos los servicios, por lote. Tome cada lote indicado y tíldelo al cargarlo en el carrito.'), 0, 'L');
$pdf->Ln(2);
$cols = [['Cargado', 18], ['Código', 22], ['Material', 62], ['Presentación', 34], ['Lote', 26], ['Cantidad', 18]];
$pdf->Encabezados($cols);
foreach($total as $t) {
    $pdf->Casilla(18, 8);
    $pdf->Recortado(22, 8, $t['codigo'], 'C');
    $pdf->Recortado(62, 8, $t['nombre']);
    $pdf->Recortado(34, 8, $t['presentacion']);
    $pdf->Recortado(26, 8, $t['lote'], 'C');
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->Cell(18, 8, $t['cantidad'], 1, 1, 'C');
    $pdf->SetFont('Helvetica', '', 9.5);
}

// ---------- Página 2: recorrido por servicio ----------
$pdf->titulo = '2. RECORRIDO POR SERVICIO';
$pdf->AddPage();
$pdf->SetFont('Helvetica', '', 9);
$pdf->MultiCell(180, 4.5, txt('Servicios en orden de prioridad. Tilde cada material al dejarlo en el servicio.'), 0, 'L');
$pdf->Ln(2);
$cols = [['Entregado', 20], ['Código', 22], ['Material', 62], ['Presentación', 32], ['Lote', 26], ['Cantidad', 18]];
foreach($servicios as $s) {
    // Que el bloque de un servicio no quede cortado entre dos páginas (si entra en una)
    $alto = 9 + 7 + 8 * count($s['items']) + 12;
    if($pdf->GetY() + $alto > 297 - 18 && $alto < 250) {
        $pdf->AddPage();
    }
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetFillColor(233, 238, 244);
    $titulo = ($s['prioridad'] ? $s['prioridad'] . '. ' : '') . $s['area'] . '   (' . implode(', ', array_keys($s['egresos'])) . ')';
    $pdf->Cell(180, 8, txt($titulo), 1, 1, 'L', true);
    $pdf->Encabezados($cols);
    foreach($s['items'] as $it) {
        $pdf->Casilla(20, 8);
        $pdf->Recortado(22, 8, $it['codigo'], 'C');
        $pdf->Recortado(62, 8, $it['nombre']);
        $pdf->Recortado(32, 8, $it['presentacion'] ?? '-');
        $pdf->Recortado(26, 8, $it['lote'] ?? 'Sin lote', 'C');
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->Cell(18, 8, (int)$it['cantidad'], 1, 1, 'C');
        $pdf->SetFont('Helvetica', '', 9.5);
    }
    $pdf->SetFont('Helvetica', '', 8.5);
    $pdf->Cell(180, 9, txt('Recibió: ____________________________________     Hora: ______'), 0, 1, 'L');
    $pdf->Ln(3);
}

$pdf->Output('I', 'Hoja_Reposicion_' . date('Y-m-d') . '.pdf');
