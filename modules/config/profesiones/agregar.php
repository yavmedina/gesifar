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

$error = '';
$descripcion = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $descripcion = trim($_POST['descripcion']);

    if(empty($descripcion)) {
        $error = "Complete el campo descripción";
    } elseif(mb_strlen($descripcion) > 50) {
        $error = "La descripción no puede superar los 50 caracteres";
    } else {
        // Evitar duplicados (la comparación no distingue mayúsculas ni acentos por el cotejamiento unicode_ci)
        $stmt = $db->prepare("SELECT COUNT(*) FROM profesion WHERE descripcion = :desc");
        $stmt->execute([':desc' => $descripcion]);

        if($stmt->fetchColumn() > 0) {
            $error = "Ya existe una profesión con esa descripción";
        } else {
            try {
                $stmt = $db->prepare("INSERT INTO profesion (descripcion) VALUES (:desc)");
                $stmt->execute([':desc' => $descripcion]);
                header("Location: index.php?msg=Profesión agregada correctamente");
                exit();
            } catch(PDOException $e) {
                error_log("GESIFAR config/profesiones/agregar: " . $e->getMessage());
                $error = "No se pudo guardar. Intente nuevamente y, si el problema sigue, avise al administrador";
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
    <title>GESIFAR - Nueva Profesión</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <h1>➕ Nueva Profesión</h1>
            <p>Registrar una profesión para los solicitantes</p>
        </div>

        <?php if($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="form-container">
            <form method="POST">
                <div class="form-group">
                    <label>Descripción <span class="required">*</span></label>
                    <input type="text" name="descripcion" required maxlength="50" placeholder="Ej: Kinesiólogo/a, Obstetra"
                           value="<?php echo htmlspecialchars($descripcion); ?>">
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn btn-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
