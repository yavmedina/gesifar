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

$stmt = $db->prepare("SELECT * FROM profesion WHERE id_profesion = :id");
$stmt->execute([':id' => $id]);
$profesion = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$profesion) {
    header("Location: index.php?error=Profesión no encontrada");
    exit();
}

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $descripcion = trim($_POST['descripcion']);

    if(empty($descripcion)) {
        $error = "Complete el campo descripción";
    } elseif(mb_strlen($descripcion) > 50) {
        $error = "La descripción no puede superar los 50 caracteres";
    } else {
        // Evitar duplicados con otra profesión
        $stmt = $db->prepare("SELECT COUNT(*) FROM profesion WHERE descripcion = :desc AND id_profesion <> :id");
        $stmt->execute([':desc' => $descripcion, ':id' => $id]);

        if($stmt->fetchColumn() > 0) {
            $error = "Ya existe otra profesión con esa descripción";
        } else {
            try {
                $stmt = $db->prepare("UPDATE profesion SET descripcion = :desc WHERE id_profesion = :id");
                $stmt->execute([':desc' => $descripcion, ':id' => $id]);
                header("Location: index.php?msg=Profesión actualizada");
                exit();
            } catch(PDOException $e) {
                error_log("GESIFAR config/profesiones/editar: " . $e->getMessage());
                $error = "No se pudo guardar. Intente nuevamente y, si el problema sigue, avise al administrador";
            }
        }
    }
    $profesion['descripcion'] = $descripcion;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Editar Profesión</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <h1>✏️ Editar Profesión</h1>
            <p>El cambio se refleja en todos los solicitantes que tienen esta profesión</p>
        </div>

        <?php if($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="form-container">
            <form method="POST">
                <div class="form-group">
                    <label>Descripción <span class="required">*</span></label>
                    <input type="text" name="descripcion" required maxlength="50"
                           value="<?php echo htmlspecialchars($profesion['descripcion']); ?>">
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
