<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('stock.editar');

require_once '../../../config/database.php';

$database = new Database();
$db = $database->getConnection();

$error = '';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if($id == 0) {
    header("Location: ../index.php");
    exit();
}

// Obtener material
$query = "SELECT * FROM material WHERE id_material = :id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $id);
$stmt->execute();
$material = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$material) {
    header("Location: ../index.php?error=Material no encontrado");
    exit();
}

// Procesar formulario
// El tipo (medicamento/insumo) no se edita: define el prefijo del código (MED/INS)
// y qué presentaciones tiene asignadas. Las presentaciones se administran en presentaciones.php
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nombre = trim($_POST['nombre']);
    $nombre_comercial = trim($_POST['nombre_comercial']);
    // GTIN opcional: 8, 12, 13 o 14 dígitos
    $gtin = preg_replace('/\D/', '', $_POST['gtin'] ?? '');
    $principio_activo = trim($_POST['principio_activo']);
    $concentracion = trim($_POST['concentracion']);

    // Forma farmacéutica: solo aplica a medicamentos
    $id_forma_farmaceutica = null;
    if($material['tipo'] == 'medicamento' && !empty($_POST['id_forma_farmaceutica'])) {
        $id_forma_farmaceutica = (int)$_POST['id_forma_farmaceutica'];
    }

    $stock_minimo = max(0, (int)$_POST['stock_minimo']);
    $punto_pedido = max(0, (int)$_POST['punto_pedido']);
    $stock_maximo = max(0, (int)$_POST['stock_maximo']);
    $clasificacion_abc = in_array($_POST['clasificacion_abc'] ?? '', ['A', 'B', 'C']) ? $_POST['clasificacion_abc'] : 'C';

    $requiere_receta = isset($_POST['requiere_receta']) ? 1 : 0;
    $psicofarmacos = isset($_POST['psicofarmacos']) ? 1 : 0;
    $controlado = isset($_POST['controlado']) ? 1 : 0;

    if(empty($nombre)) {
        $error = "El nombre genérico es obligatorio";
    } elseif($gtin !== '' && !in_array(strlen($gtin), [8, 12, 13, 14])) {
        $error = "El GTIN debe tener 8, 12, 13 o 14 dígitos (o dejarse vacío)";
    } else {
        try {
            $query = "UPDATE material SET
                nombre = :nombre,
                nombre_comercial = :nombre_comercial,
                gtin = :gtin,
                principio_activo = :principio_activo,
                concentracion = :concentracion,
                id_forma_farmaceutica = :id_forma_farmaceutica,
                stock_minimo = :stock_minimo,
                stock_maximo = :stock_maximo,
                punto_pedido = :punto_pedido,
                clasificacion_abc = :clasificacion_abc,
                requiere_receta = :requiere_receta,
                psicofarmacos = :psicofarmacos,
                controlado = :controlado
            WHERE id_material = :id";

            $stmt = $db->prepare($query);
            $stmt->bindParam(':nombre', $nombre);
            $stmt->bindParam(':nombre_comercial', $nombre_comercial);
            $stmt->bindValue(':gtin', $gtin !== '' ? $gtin : null);
            $stmt->bindParam(':principio_activo', $principio_activo);
            $stmt->bindParam(':concentracion', $concentracion);
            $stmt->bindValue(':id_forma_farmaceutica', $id_forma_farmaceutica, $id_forma_farmaceutica === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindParam(':stock_minimo', $stock_minimo);
            $stmt->bindParam(':stock_maximo', $stock_maximo);
            $stmt->bindParam(':punto_pedido', $punto_pedido);
            $stmt->bindParam(':clasificacion_abc', $clasificacion_abc);
            $stmt->bindParam(':requiere_receta', $requiere_receta);
            $stmt->bindParam(':psicofarmacos', $psicofarmacos);
            $stmt->bindParam(':controlado', $controlado);
            $stmt->bindParam(':id', $id);

            if($stmt->execute()) {
                header("Location: ../index.php?msg=Material actualizado correctamente");
                exit();
            }
        } catch(PDOException $e) {
            $error = "Error al actualizar: " . $e->getMessage();
        }
    }

    // Si hubo error, el formulario muestra lo que el usuario escribió y no lo que estaba guardado
    $material = array_merge($material, [
        'nombre' => $nombre,
        'nombre_comercial' => $nombre_comercial,
        'gtin' => $gtin,
        'principio_activo' => $principio_activo,
        'concentracion' => $concentracion,
        'id_forma_farmaceutica' => $id_forma_farmaceutica,
        'stock_minimo' => $stock_minimo,
        'punto_pedido' => $punto_pedido,
        'stock_maximo' => $stock_maximo,
        'clasificacion_abc' => $clasificacion_abc,
        'requiere_receta' => $requiere_receta,
        'psicofarmacos' => $psicofarmacos,
        'controlado' => $controlado
    ]);
}

// Datos para el formulario
$formas = $db->query("SELECT * FROM forma_farmaceutica ORDER BY descripcion")->fetchAll(PDO::FETCH_ASSOC);

// Presentaciones asignadas (solo para mostrar)
$stmt_pres = $db->prepare("SELECT p.descripcion
    FROM presentacion_material pm
    JOIN presentaciones p ON pm.id_presentacion = p.id_presentacion
    WHERE pm.id_material = :id AND pm.activo = 1
    ORDER BY p.descripcion");
$stmt_pres->execute([':id' => $id]);
$presentaciones_asignadas = $stmt_pres->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Editar Material</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock.css">
</head>
<body>
    <?php include '../../../includes/header.php'; ?>

    <div class="container">
        <div class="page-header">
            <h1>✏️ Editar Material</h1>
            <p>Modificar ficha técnica del material</p>
        </div>

        <?php if($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="form-container">
            <div class="info-box">
                <strong>Código:</strong> <?php echo htmlspecialchars($material['codigo']); ?><br>
                <strong>Tipo:</strong> <?php echo $material['tipo'] == 'medicamento' ? 'Medicamento' : 'Insumo'; ?><br>
                <strong>Stock actual:</strong> <?php echo $material['stock_actual']; ?> unidades<br>
                <strong>Presentaciones:</strong>
                <?php echo count($presentaciones_asignadas) > 0 ? htmlspecialchars(implode(', ', $presentaciones_asignadas)) : 'Sin presentaciones asignadas'; ?>
                <a href="presentaciones.php?id=<?php echo $id; ?>">(administrar)</a><br>
                <small>⚠️ El stock NO se modifica desde aquí. Use Ingreso/Egreso/Ajuste. El tipo no se puede cambiar.</small>
            </div>

            <form method="POST" action="">
                <h3 class="section-title">Información Básica</h3>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Nombre Genérico <span class="required">*</span></label>
                        <input type="text" name="nombre" required value="<?php echo htmlspecialchars($material['nombre']); ?>">
                    </div>

                    <div class="form-group">
                        <label>Nombre Comercial</label>
                        <input type="text" name="nombre_comercial" value="<?php echo htmlspecialchars($material['nombre_comercial'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>GTIN / Código de barras</label>
                        <input type="text" name="gtin" maxlength="14" inputmode="numeric" pattern="[0-9]{8}|[0-9]{12,14}"
                               title="GTIN: 8, 12, 13 o 14 dígitos (opcional)" placeholder="Ej: 7791234567890 (opcional)"
                               oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                               value="<?php echo htmlspecialchars($material['gtin'] ?? ''); ?>">
                        <small>Lo usa el remito de devolución</small>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Principio Activo</label>
                        <input type="text" name="principio_activo" value="<?php echo htmlspecialchars($material['principio_activo'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label>Concentración</label>
                        <input type="text" name="concentracion" value="<?php echo htmlspecialchars($material['concentracion'] ?? ''); ?>">
                    </div>
                </div>

                <?php if($material['tipo'] == 'medicamento'): ?>
                    <h3 class="section-title">Clasificación</h3>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Forma Farmacéutica</label>
                            <select name="id_forma_farmaceutica">
                                <option value="">Seleccione...</option>
                                <?php foreach($formas as $forma): ?>
                                    <option value="<?php echo $forma['id_forma_farmaceutica']; ?>"
                                        <?php echo $material['id_forma_farmaceutica'] == $forma['id_forma_farmaceutica'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($forma['descripcion']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <h3 class="section-title">Control de Stock</h3>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Stock Mínimo <span class="required">*</span></label>
                        <input type="number" name="stock_minimo" required min="0" value="<?php echo (int)$material['stock_minimo']; ?>">
                    </div>

                    <div class="form-group">
                        <label>Punto de Pedido <span class="required">*</span></label>
                        <input type="number" name="punto_pedido" required min="0" value="<?php echo (int)$material['punto_pedido']; ?>">
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Stock Máximo <span class="required">*</span></label>
                        <input type="number" name="stock_maximo" required min="0" value="<?php echo (int)$material['stock_maximo']; ?>">
                    </div>

                    <div class="form-group">
                        <label>Clasificación ABC</label>
                        <select name="clasificacion_abc">
                            <option value="C" <?php echo $material['clasificacion_abc'] == 'C' ? 'selected' : ''; ?>>C - Valor/Volumen Bajo</option>
                            <option value="B" <?php echo $material['clasificacion_abc'] == 'B' ? 'selected' : ''; ?>>B - Valor/Volumen Medio</option>
                            <option value="A" <?php echo $material['clasificacion_abc'] == 'A' ? 'selected' : ''; ?>>A - Valor/Volumen Alto</option>
                        </select>
                    </div>
                </div>

                <h3 class="section-title">Control Normativo</h3>

                <div class="checkbox-group">
                    <label>
                        <input type="checkbox" name="requiere_receta" <?php echo $material['requiere_receta'] ? 'checked' : ''; ?>>
                        Requiere Receta Médica
                    </label>

                    <label>
                        <input type="checkbox" name="psicofarmacos" <?php echo $material['psicofarmacos'] ? 'checked' : ''; ?>>
                        Psicofármaco
                    </label>

                    <label>
                        <input type="checkbox" name="controlado" <?php echo $material['controlado'] ? 'checked' : ''; ?>>
                        Medicamento Controlado
                    </label>
                </div>

                <div class="form-actions">
                    <a href="../index.php" class="btn btn-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../../../includes/footer.php'; ?>
</body>
</html>
