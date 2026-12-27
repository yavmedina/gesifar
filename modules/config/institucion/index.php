<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('config.ver');

require_once '../../../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Datos de la institución: son el EMISOR de los remitos de devolución.
// También define la numeración propia del talonario de remitos (punto de venta y próximo número).

$inst = $db->query("SELECT * FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$error = '';
$mensaje = isset($_GET['msg']) ? $_GET['msg'] : '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $campos = ['razon_social', 'cuit', 'domicilio', 'telefono', 'email', 'condicion_iva', 'ingresos_brutos', 'gln'];
    foreach($campos as $c) {
        $inst[$c] = trim($_POST[$c] ?? '');
    }
    $inst['gln'] = preg_replace('/\D/', '', $inst['gln']);
    $inst['remito_punto_venta'] = (int)($_POST['remito_punto_venta'] ?? 0);
    $inst['remito_proximo_numero'] = (int)($_POST['remito_proximo_numero'] ?? 0);

    // El próximo número no puede ser uno ya usado en ese punto de venta
    $stmt = $db->prepare("SELECT COALESCE(MAX(numero), 0) FROM remito_devolucion WHERE punto_venta = :pv");
    $stmt->execute([':pv' => $inst['remito_punto_venta']]);
    $ultimo_usado = (int)$stmt->fetchColumn();

    if($inst['razon_social'] === '') {
        $error = "La razón social es obligatoria";
    } elseif($inst['cuit'] === '') {
        // Obligatorio: el remito de devolución tiene que identificar al emisor con su CUIT
        $error = "El CUIT es obligatorio";
    } elseif(!preg_match('/^\d{11}$/', $inst['cuit'])) {
        // Igual que en Proveedores: solo los 11 dígitos, sin guiones ni espacios
        $error = "El CUIT debe tener 11 dígitos, solo números (sin guiones)";
    } elseif($inst['email'] !== '' && !filter_var($inst['email'], FILTER_VALIDATE_EMAIL)) {
        $error = "El email no es válido";
    } elseif($inst['gln'] !== '' && strlen($inst['gln']) != 13) {
        $error = "El GLN debe tener 13 dígitos (o dejarse vacío)";
    } elseif($inst['remito_punto_venta'] < 1 || $inst['remito_punto_venta'] > 99999) {
        $error = "El punto de venta debe estar entre 1 y 99999";
    } elseif($inst['remito_proximo_numero'] < 1 || $inst['remito_proximo_numero'] > 99999999) {
        $error = "El próximo número debe estar entre 1 y 99999999";
    } elseif($inst['remito_proximo_numero'] <= $ultimo_usado) {
        $error = "El próximo número debe ser mayor a " . $ultimo_usado . ", el último remito emitido con ese punto de venta";
    } else {
        try {
            $stmt = $db->prepare("UPDATE institucion SET
                razon_social = :razon_social, cuit = :cuit, domicilio = :domicilio, telefono = :telefono,
                email = :email, condicion_iva = :condicion_iva, ingresos_brutos = :ingresos_brutos, gln = :gln,
                remito_punto_venta = :pv, remito_proximo_numero = :prox
                WHERE id = 1");
            $stmt->execute([
                ':razon_social' => $inst['razon_social'], ':cuit' => $inst['cuit'] ?: null,
                ':domicilio' => $inst['domicilio'] ?: null, ':telefono' => $inst['telefono'] ?: null,
                ':email' => $inst['email'] ?: null, ':condicion_iva' => $inst['condicion_iva'] ?: null,
                ':ingresos_brutos' => $inst['ingresos_brutos'] ?: null, ':gln' => $inst['gln'] ?: null,
                ':pv' => $inst['remito_punto_venta'], ':prox' => $inst['remito_proximo_numero']
            ]);
            header("Location: index.php?msg=" . urlencode("Datos de la institución guardados"));
            exit();
        } catch(PDOException $e) {
            error_log("GESIFAR config/institucion: " . $e->getMessage());
            $error = "No se pudieron guardar los datos. Intente nuevamente y, si el problema sigue, avise al administrador";
        }
    }
}

function v($inst, $campo) {
    return htmlspecialchars($inst[$campo] ?? '');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Datos de la Institución</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <h1>🏛️ Datos de la Institución</h1>
            <p>Aparecen como emisor en los remitos de devolución</p>
        </div>

        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="form-container">
            <form method="POST">
                <h3 class="section-title">Emisor</h3>

                <div class="form-group">
                    <label>Razón Social <span class="required">*</span></label>
                    <input type="text" name="razon_social" required maxlength="150" value="<?php echo v($inst, 'razon_social'); ?>"
                           placeholder="Ej: Hospital Municipal - Farmacia">
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>CUIT <span class="required">*</span></label>
                        <input type="text" name="cuit" required inputmode="numeric" maxlength="11" pattern="[0-9]{11}"
                               title="CUIT: 11 dígitos, solo números" placeholder="11 dígitos, sin guiones"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                               value="<?php echo v($inst, 'cuit'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Condición IVA</label>
                        <input type="text" name="condicion_iva" maxlength="50" value="<?php echo v($inst, 'condicion_iva'); ?>"
                               placeholder="Ej: Exento">
                    </div>
                </div>

                <div class="form-group">
                    <label>Domicilio</label>
                    <input type="text" name="domicilio" maxlength="255" value="<?php echo v($inst, 'domicilio'); ?>"
                           placeholder="Calle, N°, Localidad, Provincia">
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Teléfono</label>
                        <input type="text" name="telefono" maxlength="50" value="<?php echo v($inst, 'telefono'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" maxlength="100" value="<?php echo v($inst, 'email'); ?>">
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Ingresos Brutos</label>
                        <input type="text" name="ingresos_brutos" maxlength="50" value="<?php echo v($inst, 'ingresos_brutos'); ?>">
                    </div>
                    <div class="form-group">
                        <label>GLN</label>
                        <input type="text" name="gln" maxlength="13" inputmode="numeric" pattern="[0-9]{13}" title="13 dígitos"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')" value="<?php echo v($inst, 'gln'); ?>"
                               placeholder="13 dígitos (opcional)">
                    </div>
                </div>

                <h3 class="section-title">Numeración de Remitos de Devolución</h3>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Punto de Venta <span class="required">*</span></label>
                        <input type="number" name="remito_punto_venta" required min="1" max="99999"
                               value="<?php echo (int)$inst['remito_punto_venta']; ?>">
                        <small>Primera parte del número: <strong>0001</strong>-00000124</small>
                    </div>
                    <div class="form-group">
                        <label>Próximo Número <span class="required">*</span></label>
                        <input type="number" name="remito_proximo_numero" required min="1" max="99999999"
                               value="<?php echo (int)$inst['remito_proximo_numero']; ?>">
                        <small>El que lleva el próximo remito que se emita. Para continuar el talonario actual, ponga el siguiente al último usado</small>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="../index.php" class="btn btn-secondary">← Volver a Configuración</a>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
