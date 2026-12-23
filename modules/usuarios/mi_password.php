<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

// Cada usuario cambia SU PROPIA contraseña (no requiere permisos de administración).
// Pide la contraseña actual: si alguien encuentra la sesión abierta, no puede cambiarla.

require_once '../../includes/permisos.php';
require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

$error = '';
$mensaje = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $actual = $_POST['password_actual'] ?? '';
    $nueva = $_POST['nueva_password'] ?? '';
    $confirmar = $_POST['confirmar_password'] ?? '';

    try {
        $stmt = $db->prepare("SELECT password FROM usuarios WHERE id_usuario = :id");
        $stmt->execute([':id' => $_SESSION['usuario_id']]);
        $hash = $stmt->fetchColumn();

        if($actual === '' || $nueva === '' || $confirmar === '') {
            $error = "Complete los tres campos";
        } elseif(!$hash || !password_verify($actual, $hash)) {
            $error = "La contraseña actual no es correcta";
        } elseif(strlen($nueva) < 6) {
            $error = "La nueva contraseña debe tener al menos 6 caracteres";
        } elseif($nueva !== $confirmar) {
            $error = "La nueva contraseña y su confirmación no coinciden";
        } elseif(password_verify($nueva, $hash)) {
            $error = "La nueva contraseña tiene que ser distinta de la actual";
        } else {
            $stmt = $db->prepare("UPDATE usuarios SET password = :password WHERE id_usuario = :id");
            $stmt->execute([':password' => password_hash($nueva, PASSWORD_DEFAULT), ':id' => $_SESSION['usuario_id']]);
            $mensaje = "Contraseña actualizada. La próxima vez que inicie sesión use la nueva";
        }
    } catch(PDOException $e) {
        error_log("GESIFAR mi_password: " . $e->getMessage());
        $error = "No se pudo cambiar la contraseña. Intente nuevamente y, si el problema sigue, avise al administrador";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Mi contraseña</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/usuarios/usuarios_form.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <h1>🔑 Cambiar mi contraseña</h1>
            <p>Para cambiarla necesita su contraseña actual</p>
        </div>

        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="form-container">
            <div class="user-info">
                <strong>Usuario:</strong> <?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>
                <br>
                <strong>Nombre:</strong> <?php echo htmlspecialchars($_SESSION['nombre'] ?? ''); ?>
            </div>

            <form method="POST" action="" autocomplete="off">
                <div class="form-group">
                    <label>Contraseña actual <span class="required">*</span></label>
                    <input type="password" name="password_actual" required autocomplete="current-password">
                </div>

                <div class="form-group">
                    <label>Nueva contraseña <span class="required">*</span></label>
                    <input type="password" name="nueva_password" required minlength="6" autocomplete="new-password">
                    <small>Mínimo 6 caracteres</small>
                </div>

                <div class="form-group">
                    <label>Confirmar nueva contraseña <span class="required">*</span></label>
                    <input type="password" name="confirmar_password" required minlength="6" autocomplete="new-password">
                </div>

                <div class="form-actions">
                    <a href="/gesifar/dashboard.php" class="btn btn-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary">🔑 Cambiar contraseña</button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../../includes/footer.php'; ?>
</body>
</html>
