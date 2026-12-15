<?php
session_start();

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('profesionales.gestionar');

require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

$mensaje = '';
$error = '';

// Valores del formulario: si hay un error se vuelven a mostrar y no hay que tipear todo de nuevo
$dni = $nombre = $apellido = $matricula = '';
$id_profesion = 0;
$areas_sel = [];

// Nombres y apellidos: letras (con acentos y ñ), espacios, apóstrofo, punto y guion
$patron_nombre = "/^\p{L}[\p{L} .'-]*$/u";

// Áreas activas: se usan para armar las casillas y para validar lo que llega por POST
$areas = $db->query("SELECT id_area, descripcion FROM area WHERE activo = 1 ORDER BY descripcion")->fetchAll(PDO::FETCH_ASSOC);
$ids_areas_validas = array_column($areas, 'id_area');

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Obtener datos del formulario
    $dni = trim($_POST['dni']);
    $nombre = preg_replace('/\s+/', ' ', trim($_POST['nombre']));
    $apellido = preg_replace('/\s+/', ' ', trim($_POST['apellido']));
    $matricula = trim($_POST['matricula']);
    $id_profesion = (int)$_POST['id_profesion'];

    // Áreas elegidas: se pasan a entero y se descartan las que no son áreas activas
    $areas_sel = array_unique(array_map('intval', $_POST['areas'] ?? []));
    $areas_sel = array_values(array_intersect($areas_sel, $ids_areas_validas));

    // Validar campos obligatorios
    if (empty($dni) || empty($nombre) || empty($apellido) || empty($matricula) || $id_profesion == 0) {
        $error = "Por favor complete todos los campos obligatorios";
    } elseif (mb_strlen($nombre) > 50 || mb_strlen($apellido) > 50) {
        $error = "El nombre y el apellido no pueden superar los 50 caracteres";
    } elseif (!preg_match($patron_nombre, $nombre) || !preg_match($patron_nombre, $apellido)) {
        $error = "El nombre y el apellido solo pueden contener letras, espacios, apóstrofo, punto o guion";
    } elseif (!preg_match('/^[0-9]{8}$/', $dni)) {
        $error = "El DNI debe contener 8 dígitos (sin puntos)";
    } elseif (ltrim($dni, '0') === '') {
        $error = "El DNI no puede ser 00000000";
    } elseif (!preg_match('/^[0-9]{5,6}$/', $matricula)) {
        $error = "La matrícula debe contener solo números, de 5 ó 6 dígitos";
    } elseif (ltrim($matricula, '0') === '') {
        $error = "La matrícula no puede ser todo ceros";
    } elseif (count($areas_sel) == 0) {
        $error = "Seleccione al menos un área en la que el profesional pueda solicitar";
    } else {
        // ¿Ya existe ese DNI? Se avisa antes de intentar grabar, distinguiendo si está dado de baja
        $stmt_existe = $db->prepare("SELECT activo FROM profesional_solicitante WHERE dni_profesional_solicitante = :dni");
        $stmt_existe->execute([':dni' => $dni]);
        $existente = $stmt_existe->fetch(PDO::FETCH_ASSOC);

        if ($existente) {
            $error = $existente['activo']
                ? "Ya existe un solicitante registrado con el DNI $dni"
                : "El DNI $dni ya está registrado, pero dado de baja. Para habilitarlo de nuevo, búsquelo con el filtro Estado: Inactivos y use Editar";
        }
    }

    if (empty($error)) {
        try {
            // Profesional y áreas se guardan juntos: o se graba todo, o nada
            $db->beginTransaction();

            // Insertar profesional
            $query = "INSERT INTO profesional_solicitante (
                dni_profesional_solicitante, nombre, apellido, matricula, id_profesion
            ) VALUES (
                :dni, :nombre, :apellido, :matricula, :id_profesion
            )";

            $stmt = $db->prepare($query);
            $stmt->bindParam(':dni', $dni);
            $stmt->bindParam(':nombre', $nombre);
            $stmt->bindParam(':apellido', $apellido);
            $stmt->bindParam(':matricula', $matricula);
            $stmt->bindParam(':id_profesion', $id_profesion);
            $stmt->execute();

            // Insertar sus áreas (una fila por área)
            $stmt_area = $db->prepare("INSERT INTO profesional_area (dni_profesional_solicitante, id_area) VALUES (:dni, :id_area)");
            foreach ($areas_sel as $id_area) {
                $stmt_area->execute([':dni' => $dni, ':id_area' => $id_area]);
            }

            $db->commit();
            header("Location: index.php?msg=" . urlencode("Profesional agregado correctamente"));
            exit();
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // El detalle técnico va al log del servidor, no a la pantalla
            error_log("GESIFAR profesionales/agregar: " . $e->getMessage());
            $error = "No se pudo guardar el profesional. Intente nuevamente y, si el problema sigue, avise al administrador";
        }
    }
}

// Obtener profesiones para el select
$query_prof = "SELECT * FROM profesion ORDER BY descripcion";
$profesiones = $db->query($query_prof)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Agregar Profesional</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/profesionales/profesionales_form.css">
</head>

<body>
    <?php include '../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <h1>➕ Agregar Profesional Solicitante</h1>
            <p>Registrar nuevo profesional autorizado</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <form method="POST" action="">
                <div class="form-grid">
                    <div class="form-group">
                        <label>DNI <span class="required">*</span></label>
                        <input type="text" name="dni" required placeholder="Ej: 12345678" inputmode="numeric"
                            value="<?php echo htmlspecialchars($dni); ?>"
                            pattern="(?!0{8})[0-9]{8}" maxlength="8" title="El DNI debe contener 8 dígitos (sin puntos) y no puede ser 00000000"
                            oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                        <small>Solo números, sin puntos ni guiones</small>
                    </div>

                    <div class="form-group">
                        <label>Matrícula Profesional <span class="required">*</span></label>
                        <input type="text" name="matricula" required placeholder="Ej: 123456" inputmode="numeric"
                            value="<?php echo htmlspecialchars($matricula); ?>"
                            pattern="(?!0+$)[0-9]{5,6}" maxlength="6" title="Solo números, 5 ó 6 dígitos. No puede ser todo ceros"
                            oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                        <small>Solo números, 5 ó 6 dígitos. Se usa para ingresar al portal de solicitudes</small>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Nombre <span class="required">*</span></label>
                        <input type="text" name="nombre" required placeholder="Ej: Juan" maxlength="50"
                            pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ' .\-]+" title="Solo letras, espacios, apóstrofo, punto o guion"
                            value="<?php echo htmlspecialchars($nombre); ?>">
                    </div>

                    <div class="form-group">
                        <label>Apellido <span class="required">*</span></label>
                        <input type="text" name="apellido" required placeholder="Ej: Pérez" maxlength="50"
                            pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ' .\-]+" title="Solo letras, espacios, apóstrofo, punto o guion"
                            value="<?php echo htmlspecialchars($apellido); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Profesión <span class="required">*</span></label>
                    <select name="id_profesion" required>
                        <option value="">Seleccione una profesión...</option>
                        <?php foreach ($profesiones as $prof): ?>
                            <option value="<?php echo $prof['id_profesion']; ?>" <?php echo $id_profesion == $prof['id_profesion'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($prof['descripcion']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Áreas en las que puede solicitar <span class="required">*</span></label>
                    <?php if (count($areas) > 0): ?>
                        <div class="areas-grid" data-requerido="1">
                            <?php foreach ($areas as $area): ?>
                                <label>
                                    <input type="checkbox" name="areas[]" value="<?php echo $area['id_area']; ?>"
                                        <?php echo in_array((int)$area['id_area'], $areas_sel, true) ? 'checked' : ''; ?>>
                                    <?php echo htmlspecialchars($area['descripcion']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small>Marque una o más. Las áreas se administran en Configuración → Áreas Hospitalarias</small>
                    <?php else: ?>
                        <div class="warning-box">No hay áreas activas. Cargue al menos una en Configuración → Áreas Hospitalarias.</div>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn btn-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary">Guardar Profesional</button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../../includes/footer.php'; ?>
    <script src="/gesifar/assets/js/modules/profesionales/areas.js"></script>
</body>

</html>