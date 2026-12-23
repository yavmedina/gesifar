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

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error = '';

if($id == 0) {
    header("Location: index.php");
    exit();
}

$query = "SELECT * FROM proveedor WHERE id_proveedor = :id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $id);
$stmt->execute();
$prov = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$prov) {
    header("Location: index.php");
    exit();
}

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $razon_social = trim($_POST['razon_social']);
    $cuit = trim($_POST['cuit']);
    $direccion = trim($_POST['direccion']);
    $telefono = trim($_POST['telefono']);
    $email = trim($_POST['email']);
    $contacto = trim($_POST['contacto']);
    
    $gln = preg_replace('/\D/', '', $_POST['gln'] ?? '');
    
    if(empty($razon_social) || $cuit === '') {
        $error = "Complete los campos obligatorios";
    } elseif(!preg_match('/^\d{11}$/', $cuit)) {
        // Solo números, sin guiones ni espacios: los 11 dígitos del CUIT
        $error = "El CUIT debe tener 11 dígitos, solo números (sin guiones)";
    } elseif($gln !== '' && strlen($gln) != 13) {
        $error = "El GLN debe tener 13 dígitos (o dejarse vacío)";
    } else {
        try {
            $query = "UPDATE proveedor SET 
                      razon_social = :razon_social, 
                      cuit = :cuit, 
                      gln = :gln, 
                      direccion = :direccion, 
                      telefono = :telefono, 
                      email = :email, 
                      contacto = :contacto 
                      WHERE id_proveedor = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':razon_social', $razon_social);
            $stmt->bindParam(':cuit', $cuit);
            $stmt->bindValue(':gln', $gln !== '' ? $gln : null);
            $stmt->bindParam(':direccion', $direccion);
            $stmt->bindParam(':telefono', $telefono);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':contacto', $contacto);
            $stmt->bindParam(':id', $id);
            
            if($stmt->execute()) {
                header("Location: index.php?msg=Proveedor actualizado");
                exit();
            }
        } catch(PDOException $e) {
            if($e->getCode() == 23000) {
                // cuit es UNIQUE en la tabla proveedor
                $error = "Ya existe otro proveedor con el CUIT " . $cuit;
            } else {
                error_log("GESIFAR proveedores/editar: " . $e->getMessage());
                $error = "No se pudo guardar el proveedor. Intente nuevamente";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Editar Proveedor</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>✏️ Editar Proveedor</h1>
            <p>Modificar datos del proveedor</p>
        </div>
        
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="form-container">
            <form method="POST">
                <div class="form-group">
                    <label>Razón Social <span class="required">*</span></label>
                    <input type="text" name="razon_social" required value="<?php echo htmlspecialchars($prov['razon_social']); ?>">
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>CUIT <span class="required">*</span></label>
                        <input type="text" name="cuit" required inputmode="numeric" maxlength="11" pattern="[0-9]{11}"
                               title="CUIT: 11 dígitos, solo números" placeholder="11 dígitos, sin guiones"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                               value="<?php echo htmlspecialchars($_POST['cuit'] ?? $prov['cuit']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>GLN</label>
                        <input type="text" name="gln" maxlength="13" inputmode="numeric" pattern="[0-9]{13}"
                               title="GLN: 13 dígitos (opcional)" placeholder="13 dígitos (opcional)"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                               value="<?php echo htmlspecialchars($_POST['gln'] ?? ($prov['gln'] ?? '')); ?>">
                        <small>Código de ubicación para trazabilidad. Lo usa el remito de devolución</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Teléfono</label>
                        <input type="text" name="telefono" value="<?php echo htmlspecialchars($prov['telefono']); ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Dirección</label>
                    <input type="text" name="direccion" value="<?php echo htmlspecialchars($prov['direccion']); ?>">
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($prov['email']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Persona de Contacto</label>
                        <input type="text" name="contacto" value="<?php echo htmlspecialchars($prov['contacto']); ?>">
                    </div>
                </div>
                
                <div class="form-actions">
                    <a href="index.php" class="btn btn-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
    
    <?php include '../../../includes/footer.php'; ?>
</body>
</html>