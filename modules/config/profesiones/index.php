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

$mensaje = isset($_GET['msg']) ? $_GET['msg'] : '';
$error = isset($_GET['error']) ? $_GET['error'] : '';

// Profesiones con la cantidad de solicitantes que la usan
// (una profesión en uso no se puede eliminar)
$query = "SELECT p.id_profesion, p.descripcion,
                 (SELECT COUNT(*) FROM profesional_solicitante ps WHERE ps.id_profesion = p.id_profesion) AS en_uso
          FROM profesion p
          ORDER BY p.descripcion";
$profesiones = $db->query($query)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Profesiones</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>🩺 Profesiones</h1>
                    <p>Profesiones de los solicitantes habilitados para pedir materiales</p>
                </div>
                <div>
                    <a href="agregar.php" class="btn btn-primary">➕ Nueva Profesión</a>
                </div>
            </div>
        </div>

        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>

        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Descripción</th>
                        <th>Solicitantes</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($profesiones) > 0): ?>
                        <?php foreach($profesiones as $prof): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($prof['descripcion']); ?></strong></td>
                                <td><?php echo $prof['en_uso']; ?></td>
                                <td>
                                    <div class="actions">
                                        <a href="editar.php?id=<?php echo $prof['id_profesion']; ?>" class="btn btn-sm btn-warning">✏️ Editar</a>
                                        <?php if($prof['en_uso'] == 0): ?>
                                            <form method="POST" action="eliminar.php" class="d-inline"
                                                  onsubmit="return confirm('¿Eliminar esta profesión?')">
                                                <input type="hidden" name="id" value="<?php echo $prof['id_profesion']; ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">🗑️ Eliminar</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted" title="Hay solicitantes con esta profesión">En uso</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td class="empty-message" colspan="3">No hay profesiones registradas</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="mt-20">
            <a href="../index.php" class="btn btn-secondary">← Volver a Configuración</a>
            <a href="../../profesionales/" class="btn btn-secondary">← Volver a Solicitantes</a>
        </div>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
