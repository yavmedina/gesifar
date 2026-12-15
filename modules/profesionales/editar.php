<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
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

// Obtener DNI del profesional
$dni = isset($_GET['dni']) ? trim($_GET['dni']) : '';

if(empty($dni)) {
    header("Location: index.php");
    exit();
}

// Obtener datos del profesional
$query = "SELECT * FROM profesional_solicitante WHERE dni_profesional_solicitante = :dni";
$stmt = $db->prepare($query);
$stmt->bindParam(':dni', $dni);
$stmt->execute();
$profesional = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$profesional) {
    header("Location: index.php?error=" . urlencode("Profesional no encontrado"));
    exit();
}

// Áreas que tiene asignadas hoy
$stmt_asig = $db->prepare("SELECT id_area FROM profesional_area WHERE dni_profesional_solicitante = :dni");
$stmt_asig->execute([':dni' => $dni]);
$areas_asignadas = array_map('intval', $stmt_asig->fetchAll(PDO::FETCH_COLUMN));

// Áreas para las casillas: las activas, más las que ya tenga asignadas aunque se hayan dado de baja
// (así no se pierden en silencio al guardar)
$stmt_areas = $db->prepare("SELECT id_area, descripcion, activo FROM area
    WHERE activo = 1
       OR id_area IN (SELECT id_area FROM profesional_area WHERE dni_profesional_solicitante = :dni)
    ORDER BY descripcion");
$stmt_areas->execute([':dni' => $dni]);
$areas = $stmt_areas->fetchAll(PDO::FETCH_ASSOC);
$ids_areas_validas = array_map('intval', array_column($areas, 'id_area'));

// Procesar formulario
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nombre = preg_replace('/\s+/', ' ', trim($_POST['nombre']));
    $apellido = preg_replace('/\s+/', ' ', trim($_POST['apellido']));
    // Nombres y apellidos: letras (con acentos y ñ), espacios, apóstrofo, punto y guion
    $patron_nombre = "/^\p{L}[\p{L} .'-]*$/u";
    $matricula = trim($_POST['matricula']);
    $id_profesion = (int)$_POST['id_profesion'];
    $activo = (isset($_POST['activo']) && $_POST['activo'] === '1') ? 1 : 0;
    
    // Áreas elegidas: se pasan a entero y se descartan las que no figuran en la lista
    $areas_sel = array_unique(array_map('intval', $_POST['areas'] ?? []));
    $areas_sel = array_values(array_intersect($areas_sel, $ids_areas_validas));
    
    if(empty($nombre) || empty($apellido) || empty($matricula) || $id_profesion == 0) {
        $error = "Por favor complete todos los campos obligatorios";
    } elseif(mb_strlen($nombre) > 50 || mb_strlen($apellido) > 50) {
        $error = "El nombre y el apellido no pueden superar los 50 caracteres";
    } elseif(!preg_match($patron_nombre, $nombre) || !preg_match($patron_nombre, $apellido)) {
        $error = "El nombre y el apellido solo pueden contener letras, espacios, apóstrofo, punto o guion";
    } elseif(!preg_match('/^[0-9]{5,6}$/', $matricula)) {
        $error = "La matrícula debe contener solo números, de 5 ó 6 dígitos";
    } elseif(ltrim($matricula, '0') === '') {
        $error = "La matrícula no puede ser todo ceros";
    } elseif(count($areas_sel) == 0) {
        $error = "Seleccione al menos un área en la que el profesional pueda solicitar";
    } else {
        try {
            $db->beginTransaction();
            
            $query = "UPDATE profesional_solicitante SET
                nombre = :nombre,
                apellido = :apellido,
                matricula = :matricula,
                id_profesion = :id_profesion,
                activo = :activo
            WHERE dni_profesional_solicitante = :dni";
            
            $stmt = $db->prepare($query);
            $stmt->bindParam(':nombre', $nombre);
            $stmt->bindParam(':apellido', $apellido);
            $stmt->bindParam(':matricula', $matricula);
            $stmt->bindParam(':id_profesion', $id_profesion);
            $stmt->bindParam(':activo', $activo, PDO::PARAM_INT);
            $stmt->bindParam(':dni', $dni);
            $stmt->execute();
            
            // Áreas: se borran las actuales y se graban las marcadas
            $stmt_del = $db->prepare("DELETE FROM profesional_area WHERE dni_profesional_solicitante = :dni");
            $stmt_del->execute([':dni' => $dni]);
            
            $stmt_area = $db->prepare("INSERT INTO profesional_area (dni_profesional_solicitante, id_area) VALUES (:dni, :id_area)");
            foreach($areas_sel as $id_area) {
                $stmt_area->execute([':dni' => $dni, ':id_area' => $id_area]);
            }
            
            $db->commit();
            header("Location: index.php?msg=" . urlencode("Profesional actualizado correctamente"));
            exit();
        } catch(PDOException $e) {
            if($db->inTransaction()) {
                $db->rollBack();
            }
            // El detalle técnico va al log del servidor, no a la pantalla
            error_log("GESIFAR profesionales/editar: " . $e->getMessage());
            $error = "No se pudieron guardar los cambios. Intente nuevamente y, si el problema sigue, avise al administrador";
        }
    }
    
    // Si hubo error, el formulario muestra lo que el usuario escribió y no lo que estaba guardado
    if($error) {
        $profesional['nombre'] = $nombre;
        $profesional['apellido'] = $apellido;
        $profesional['matricula'] = $matricula;
        $profesional['id_profesion'] = $id_profesion;
        $profesional['activo'] = $activo;
        $areas_asignadas = $areas_sel;
    }
}

// Obtener profesiones
$query_prof = "SELECT * FROM profesion ORDER BY descripcion";
$profesiones = $db->query($query_prof)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Editar Profesional</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/profesionales/profesionales_form.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>✏️ Editar Profesional</h1>
            <p>Modificar datos del profesional solicitante</p>
        </div>
        
        <?php if($error): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <div class="form-container">
            <form method="POST" action="">
                <div class="info-box">
                    <!--echo htmlspecialchars  -->
                    <strong>DNI:</strong> <?php echo htmlspecialchars($profesional['dni_profesional_solicitante']); ?>
                    <br><small>El DNI no se puede modificar</small>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nombre <span class="required">*</span></label>
                        <input type="text" name="nombre" required maxlength="50"
                               pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ' .\-]+" title="Solo letras, espacios, apóstrofo, punto o guion"
                               value="<?php echo htmlspecialchars($profesional['nombre']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Apellido <span class="required">*</span></label>
                        <input type="text" name="apellido" required maxlength="50"
                               pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ' .\-]+" title="Solo letras, espacios, apóstrofo, punto o guion"
                               value="<?php echo htmlspecialchars($profesional['apellido']); ?>">
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Matrícula Profesional <span class="required">*</span></label>
                        <input type="text" name="matricula" required value="<?php echo htmlspecialchars($profesional['matricula']); ?>"
                               inputmode="numeric" pattern="(?!0+$)[0-9]{5,6}" maxlength="6"
                               title="Solo números, 5 ó 6 dígitos. No puede ser todo ceros"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                        <small>Solo números, 5 ó 6 dígitos. Se usa para ingresar al portal de solicitudes</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Profesión <span class="required">*</span></label>
                        <select name="id_profesion" required>
                            <option value="">Seleccione...</option>
                            <?php foreach($profesiones as $prof): ?>
                                <option value="<?php echo $prof['id_profesion']; ?>" 
                                    <?php echo $profesional['id_profesion'] == $prof['id_profesion'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($prof['descripcion']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Áreas en las que puede solicitar <span class="required">*</span></label>
                    <div class="areas-grid" data-requerido="1">
                        <?php foreach($areas as $area): ?>
                            <label>
                                <input type="checkbox" name="areas[]" value="<?php echo $area['id_area']; ?>"
                                    <?php echo in_array((int)$area['id_area'], $areas_asignadas, true) ? 'checked' : ''; ?>>
                                <?php echo htmlspecialchars($area['descripcion']); ?>
                                <?php if(!$area['activo']): ?><span class="text-muted">(inactiva)</span><?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <small>Marque una o más. Las áreas se administran en Configuración → Áreas Hospitalarias</small>
                </div>
                
                <div class="form-group maxw-250">
                    <label>Estado <span class="required">*</span></label>
                    <select name="activo" required>
                        <option value="1" <?php echo $profesional['activo'] ? 'selected' : ''; ?>>Activo</option>
                        <option value="0" <?php echo !$profesional['activo'] ? 'selected' : ''; ?>>Inactivo</option>
                    </select>
                    <small>Inactivo: no puede ingresar al portal de solicitudes</small>
                </div>
                
                <div class="form-actions">
                    <a href="index.php" class="btn btn-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
    <script src="/gesifar/assets/js/modules/profesionales/areas.js"></script>
</body>
</html>
