<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../../login.php");
    exit();
}

require_once '../../../includes/permisos.php';
verificarPermiso('stock.egreso');

require_once '../../../config/database.php';
require_once '../../../includes/stock.php';

$database = new Database();
$db = $database->getConnection();

$error = '';
$mensaje = '';

// Cancelar: se limpia ANTES de mostrar nada (header() no funciona después de enviar HTML)
if(isset($_GET['limpiar'])) {
    unset($_SESSION['egreso_temp'], $_SESSION['area_destino'], $_SESSION['observaciones']);
    header("Location: egreso.php");
    exit();
}

// Guardar área de destino
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'set_area') {
    $_SESSION['area_destino'] = (int)$_POST['id_area_destino'];
    $_SESSION['observaciones'] = trim($_POST['observaciones']);
    $mensaje = "Área de destino confirmada";
}

// Inicializar sesión temporal
if(!isset($_SESSION['egreso_temp'])) {
    $_SESSION['egreso_temp'] = ['medicamentos' => [], 'insumos' => []];
}

$items_temp = $_SESSION['egreso_temp'];

// Agregar item al egreso temporal
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'agregar') {
    $id_material = (int)$_POST['id_material'];
    $id_presentacion_material = (int)$_POST['id_presentacion_material'];
    $cantidad = (int)$_POST['cantidad'];
    $tipo = $_POST['tipo'];
    
    if($id_material > 0 && $id_presentacion_material > 0 && $cantidad > 0) {
        // Obtener info del material y presentación, con el stock UTILIZABLE (sin vencidos ni bloqueados)
        $query = "SELECT m.*, p.descripcion as presentacion_desc, " . sqlStockUtilizable('m') . " AS stock_utilizable
                  FROM material m
                  JOIN presentacion_material pm ON m.id_material = pm.id_material
                  JOIN presentaciones p ON pm.id_presentacion = p.id_presentacion
                  WHERE m.id_material = :mat AND pm.id_presentacion_material = :pres";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':mat', $id_material);
        $stmt->bindParam(':pres', $id_presentacion_material);
        $stmt->execute();
        $info = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($info) {
            // Lo que ya está en la lista de este egreso para el mismo material también cuenta
            $ya_agregado = 0;
            foreach(array_merge($items_temp['medicamentos'], $items_temp['insumos']) as $it) {
                if($it['id_material'] == $id_material) $ya_agregado += $it['cantidad'];
            }
            $disponible = (int)$info['stock_utilizable'] - $ya_agregado;
            
            if($cantidad > $disponible) {
                $error = "Stock insuficiente de " . $info['nombre'] . ". Utilizable: " . max(0, $disponible)
                       . ($ya_agregado > 0 ? " (ya hay $ya_agregado en la lista)" : "")
                       . ". Las unidades vencidas o bloqueadas no se entregan";
            } else {
                $item = [
                    'id_material' => $id_material,
                    'id_presentacion_material' => $id_presentacion_material,
                    'nombre' => $info['nombre'],
                    'codigo' => $info['codigo'],
                    'presentacion' => $info['presentacion_desc'],
                    'cantidad' => $cantidad,
                    'stock_disponible' => $info['stock_utilizable']
                ];
                
                $items_temp[$tipo][] = $item;
                $_SESSION['egreso_temp'] = $items_temp;
                $mensaje = "Material agregado al egreso";
            }
        } else {
            $error = "Material o presentación no encontrados";
        }
    }
}

// Eliminar item del egreso temporal
if(isset($_GET['eliminar'])) {
    $tipo = $_GET['tipo'];
    $indice = (int)$_GET['eliminar'];
    if(isset($items_temp[$tipo][$indice])) {
        unset($items_temp[$tipo][$indice]);
        $items_temp[$tipo] = array_values($items_temp[$tipo]);
        $_SESSION['egreso_temp'] = $items_temp;
        header("Location: egreso.php");
        exit();
    }
}

// Procesar egreso final
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'finalizar') {
    $id_area_destino = (int)($_SESSION['area_destino'] ?? 0);
    $observaciones = $_SESSION['observaciones'] ?? '';
    
    $todos_items = array_merge($items_temp['medicamentos'], $items_temp['insumos']);
    
    if(count($todos_items) == 0) {
        $error = "Debe agregar al menos un material";
    } elseif($id_area_destino == 0) {
        $error = "Seleccione el área de destino";
    } else {
        try {
            $db->beginTransaction();
            
            // Generar código de egreso
            $query_last = "SELECT codigo_egreso FROM egreso_stock ORDER BY id_egreso DESC LIMIT 1";
            $last = $db->query($query_last)->fetch(PDO::FETCH_ASSOC);
            
            if($last) {
                $num = (int)substr($last['codigo_egreso'], 4) + 1;
                $codigo = 'EGR-' . str_pad($num, 6, '0', STR_PAD_LEFT);
            } else {
                $codigo = 'EGR-000001';
            }
            
            // Insertar egreso
            $query = "INSERT INTO egreso_stock (codigo_egreso, fecha_egreso, id_area_destino, observaciones, total_items, usuario_registro)
                      VALUES (:codigo, CURDATE(), :area, :obs, :total, :usuario)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':codigo', $codigo);
            $stmt->bindParam(':area', $id_area_destino);
            $stmt->bindParam(':obs', $observaciones);
            $total = count($todos_items);
            $stmt->bindParam(':total', $total);
            $usuario = $_SESSION['username'];
            $stmt->bindParam(':usuario', $usuario);
            $stmt->execute();
            
            $id_egreso = $db->lastInsertId();
            
            // Insertar detalles y actualizar stock
            foreach($todos_items as $item) {
                // Detalle del egreso
                $query_det = "INSERT INTO detalle_egreso_stock (
                    id_egreso, id_material, id_presentacion_material, cantidad_unidades
                ) VALUES (
                    :egreso, :material, :pres, :cantidad
                )";
                $stmt_det = $db->prepare($query_det);
                $stmt_det->bindParam(':egreso', $id_egreso);
                $stmt_det->bindParam(':material', $item['id_material']);
                $stmt_det->bindParam(':pres', $item['id_presentacion_material']);
                $stmt_det->bindParam(':cantidad', $item['cantidad']);
                $stmt_det->execute();
                
                // Stock actual bloqueado hasta el commit, y unidades que no se pueden entregar
                $stmt_stock = $db->prepare("SELECT stock_actual, " . sqlUnidadesVencidas('m') . " AS vencidas,
                                                   " . sqlUnidadesBloqueadas('m') . " AS bloqueadas
                                            FROM material m WHERE m.id_material = :id FOR UPDATE");
                $stmt_stock->execute([':id' => $item['id_material']]);
                $fila_stock = $stmt_stock->fetch(PDO::FETCH_ASSOC);
                $stock = (int)$fila_stock['stock_actual'];
                $utilizable = max(0, $stock - (int)$fila_stock['vencidas'] - (int)$fila_stock['bloqueadas']);
                
                // Se vuelve a validar: el stock pudo cambiar desde que se agregó a la lista
                if($utilizable < $item['cantidad']) {
                    throw new RuntimeException("Stock insuficiente de " . $item['nombre'] . ": hay $utilizable utilizables y se necesitan " . $item['cantidad']);
                }
                
                // Lotes FIFO, SIN los vencidos ni los bloqueados (mismo criterio que Entregar solicitud)
                $stmt_lotes = $db->prepare("SELECT id_lote, lote, cantidad_actual FROM lotes_material
                                            WHERE id_material = :material AND cantidad_actual > 0 AND bloqueado = 0
                                              AND (fecha_vencimiento IS NULL OR fecha_vencimiento >= CURDATE())
                                            ORDER BY fecha_vencimiento ASC, id_lote ASC
                                            FOR UPDATE");
                $stmt_lotes->execute([':material' => $item['id_material']]);
                
                $porciones = [];
                $restante = (int)$item['cantidad'];
                foreach($stmt_lotes->fetchAll(PDO::FETCH_ASSOC) as $lote) {
                    if($restante <= 0) break;
                    $cant_lote = min($restante, (int)$lote['cantidad_actual']);
                    $porciones[] = ['id_lote' => $lote['id_lote'], 'lote' => $lote['lote'], 'cant' => $cant_lote];
                    $restante -= $cant_lote;
                }
                if($restante > 0) {
                    // El stock alcanza pero los lotes no lo cubren (stock cargado sin lote): sale sin lote asignado
                    $porciones[] = ['id_lote' => null, 'lote' => null, 'cant' => $restante];
                }
                
                // Un movimiento por lote, con el área: así se sabe dónde quedó cada lote (para un retiro)
                // El trigger de movimiento_stock actualiza material.stock_actual con stock_posterior
                $stmt_upd_lote = $db->prepare("UPDATE lotes_material SET cantidad_actual = cantidad_actual - :cant WHERE id_lote = :lote");
                $stmt_mov = $db->prepare("INSERT INTO movimiento_stock (
                        id_material, tipo_movimiento, cantidad, stock_anterior, stock_posterior,
                        fecha, hora, lote, id_lote, motivo, id_personal, id_area
                    ) VALUES (
                        :material, 'egreso', :cant, :ant, :post,
                        CURDATE(), CURTIME(), :lote, :id_lote, :motivo, :usuario, :area
                    )");
                foreach($porciones as $por) {
                    if($por['id_lote'] !== null) {
                        $stmt_upd_lote->execute([':cant' => $por['cant'], ':lote' => $por['id_lote']]);
                    }
                    $stmt_mov->execute([
                        ':material' => $item['id_material'],
                        ':cant' => $por['cant'],
                        ':ant' => $stock,
                        ':post' => $stock - $por['cant'],
                        ':lote' => $por['lote'],
                        ':id_lote' => $por['id_lote'],
                        ':motivo' => "Egreso $codigo a área" . ($por['lote'] ? " - Lote " . $por['lote'] : ""),
                        ':usuario' => $usuario,
                        ':area' => $id_area_destino
                    ]);
                    $stock -= $por['cant'];
                }
                
                // Actualizar stock del área
                $query_area = "INSERT INTO stock_area (id_material, id_area, cantidad) 
                              VALUES (:material, :area, :cantidad)
                              ON DUPLICATE KEY UPDATE cantidad = cantidad + :cantidad2";
                $stmt_area = $db->prepare($query_area);
                $stmt_area->bindParam(':material', $item['id_material']);
                $stmt_area->bindParam(':area', $id_area_destino);
                $stmt_area->bindParam(':cantidad', $item['cantidad']);
                $stmt_area->bindParam(':cantidad2', $item['cantidad']);
                $stmt_area->execute();
            }
            
            $db->commit();
            
            // Limpiar sesión temporal
            unset($_SESSION['egreso_temp']);
            unset($_SESSION['area_destino']);
            unset($_SESSION['observaciones']);
            
            header("Location: ../../stock/index.php?msg=" . urlencode("Egreso $codigo registrado correctamente"));
            exit();
            
        } catch(PDOException $e) {
            // Va primero: PDOException hereda de RuntimeException
            if($db->inTransaction()) $db->rollBack();
            error_log("GESIFAR egreso manual: " . $e->getMessage());
            $error = "No se pudo registrar el egreso. Intente nuevamente y, si el problema sigue, avise al administrador";
        } catch(RuntimeException $e) {
            if($db->inTransaction()) $db->rollBack();
            $error = $e->getMessage();
        }
    }
}

// Obtener áreas activas
$areas = $db->query("SELECT * FROM area WHERE activo = 1 ORDER BY descripcion")->fetchAll(PDO::FETCH_ASSOC);

// Obtener materiales con stock UTILIZABLE (los que solo tienen vencidos o bloqueados no se ofrecen)
$utilizable = sqlStockUtilizable('m');
$medicamentos = $db->query("SELECT m.* FROM material m WHERE m.tipo = 'medicamento' AND m.activo = 1 AND $utilizable > 0 ORDER BY m.nombre")->fetchAll(PDO::FETCH_ASSOC);
$insumos = $db->query("SELECT m.* FROM material m WHERE m.tipo = 'insumo' AND m.activo = 1 AND $utilizable > 0 ORDER BY m.nombre")->fetchAll(PDO::FETCH_ASSOC);

// Obtener TODAS las presentaciones de materiales (para el JS); stock_actual = utilizable
$query_pres = "SELECT pm.*, p.descripcion, m.id_material as material_id, $utilizable AS stock_actual
               FROM presentacion_material pm
               JOIN presentaciones p ON pm.id_presentacion = p.id_presentacion
               JOIN material m ON pm.id_material = m.id_material
               WHERE pm.activo = 1 AND m.activo = 1
               ORDER BY p.descripcion";
$todas_presentaciones = $db->query($query_pres)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Egreso de Stock a Área</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/stock/stock.css">
    <script>
        // Presentaciones en JSON
        const presentaciones = <?php echo json_encode($todas_presentaciones); ?>;
        
        function filtrarPresentaciones(tipo) {
            const materialSelect = document.getElementById('material_' + tipo);
            const presSelect = document.getElementById('presentacion_' + tipo);
            const cantidadInput = document.getElementById('cantidad_' + tipo);
            const stockSpan = document.getElementById('stock_' + tipo);
            
            const materialId = materialSelect.value;
            
            // Limpiar presentaciones
            presSelect.innerHTML = '<option value="">Seleccione...</option>';
            cantidadInput.value = '';
            cantidadInput.max = '';
            stockSpan.textContent = '';
            
            if(materialId) {
                // Filtrar presentaciones de ese material
                const presMaterial = presentaciones.filter(p => p.material_id == materialId);
                
                if(presMaterial.length > 0) {
                    presMaterial.forEach(pres => {
                        const option = document.createElement('option');
                        option.value = pres.id_presentacion_material;
                        option.textContent = pres.descripcion;
                        option.dataset.stock = pres.stock_actual;
                        presSelect.appendChild(option);
                    });
                    
                    // Mostrar stock del material
                    stockSpan.textContent = 'Stock utilizable: ' + presMaterial[0].stock_actual;
                } else {
                    presSelect.innerHTML = '<option value="">Sin presentaciones registradas</option>';
                }
            }
        }
        
        function actualizarMax(tipo) {
            const presSelect = document.getElementById('presentacion_' + tipo);
            const cantidadInput = document.getElementById('cantidad_' + tipo);
            
            const selectedOption = presSelect.options[presSelect.selectedIndex];
            if(selectedOption && selectedOption.dataset.stock) {
                const stock = parseInt(selectedOption.dataset.stock);
                cantidadInput.max = stock;
            }
        }
    </script>
</head>
<body>
    <?php include '../../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>📤 Egreso de Stock a Área</h1>
            <p>Registrar salida de materiales hacia áreas del hospital</p>
        </div>
        
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>
        
        <!-- Área de destino -->
        <div class="form-container">
            <h3>🏥 Área de Destino</h3>
            <form method="POST">
                <input type="hidden" name="accion" value="set_area">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Área Destino <span class="required">*</span></label>
                        <select name="id_area_destino" required>
                            <option value="">Seleccione...</option>
                            <?php foreach($areas as $area): ?>
                                <option value="<?php echo $area['id_area']; ?>" 
                                    <?php echo (isset($_SESSION['area_destino']) && $_SESSION['area_destino'] == $area['id_area']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($area['descripcion']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Observaciones</label>
                        <textarea name="observaciones" rows="2"><?php echo isset($_SESSION['observaciones']) ? htmlspecialchars($_SESSION['observaciones']) : ''; ?></textarea>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">✓ Confirmar Área</button>
            </form>
        </div>
        
        <?php if(!isset($_SESSION['area_destino'])): ?>
            <div class="info-box mt-20">
                <strong>⚠️ Debe seleccionar el área de destino antes de agregar materiales</strong>
            </div>
        <?php else: ?>
            <div class="alert alert-success mt-20">
                <strong>✓ Área seleccionada:</strong> 
                <?php 
                $area_sel = array_filter($areas, function($a) { return $a['id_area'] == $_SESSION['area_destino']; });
                echo $area_sel ? htmlspecialchars(reset($area_sel)['descripcion']) : '';
                ?>
            </div>
        <?php endif; ?>
        
        <!-- Formulario de egreso -->
        <?php if(isset($_SESSION['area_destino'])): ?>
        <div class="form-container">
            <h3>Agregar Materiales al Egreso</h3>
            
            <!-- Medicamentos -->
            <div class="mb-30">
                <h4>💊 Medicamentos</h4>
                <form method="POST">
                    <input type="hidden" name="accion" value="agregar">
                    <input type="hidden" name="tipo" value="medicamentos">
                    
                    <?php if(count($medicamentos) > 0): ?>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Medicamento <span class="required">*</span></label>
                                <select name="id_material" id="material_medicamentos" required onchange="filtrarPresentaciones('medicamentos')">
                                    <option value="">Seleccione...</option>
                                    <?php foreach($medicamentos as $med): ?>
                                        <option value="<?php echo $med['id_material']; ?>">
                                            <?php echo htmlspecialchars($med['nombre']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Presentación <span class="required">*</span></label>
                                <select name="id_presentacion_material" id="presentacion_medicamentos" required onchange="actualizarMax('medicamentos')">
                                    <option value="">Seleccione...</option>
                                </select>
                                <small class="text-muted" id="stock_medicamentos"></small>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Cantidad <span class="required">*</span></label>
                            <input type="number" name="cantidad" id="cantidad_medicamentos" required min="1">
                        </div>
                        
                        <button type="submit" class="btn btn-primary">➕ Agregar</button>
                    <?php else: ?>
                        <p class="text-muted">No hay medicamentos con stock disponible</p>
                    <?php endif; ?>
                </form>
            </div>
            
            <!-- Insumos -->
            <div class="mb-30">
                <h4>🔧 Insumos</h4>
                <form method="POST">
                    <input type="hidden" name="accion" value="agregar">
                    <input type="hidden" name="tipo" value="insumos">
                    
                    <?php if(count($insumos) > 0): ?>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Insumo <span class="required">*</span></label>
                                <select name="id_material" id="material_insumos" required onchange="filtrarPresentaciones('insumos')">
                                    <option value="">Seleccione...</option>
                                    <?php foreach($insumos as $ins): ?>
                                        <option value="<?php echo $ins['id_material']; ?>">
                                            <?php echo htmlspecialchars($ins['nombre']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Presentación <span class="required">*</span></label>
                                <select name="id_presentacion_material" id="presentacion_insumos" required onchange="actualizarMax('insumos')">
                                    <option value="">Seleccione...</option>
                                </select>
                                <small class="text-muted" id="stock_insumos"></small>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Cantidad <span class="required">*</span></label>
                            <input type="number" name="cantidad" id="cantidad_insumos" required min="1">
                        </div>
                        
                        <button type="submit" class="btn btn-primary">➕ Agregar</button>
                    <?php else: ?>
                        <p class="text-muted">No hay insumos con stock disponible</p>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        <?php endif; ?> <!-- Fin if área seleccionada -->
        
        <!-- Items agregados -->
        <?php if(count($items_temp['medicamentos']) > 0 || count($items_temp['insumos']) > 0): ?>
            <div class="form-container mt-30">
                <h3>📋 Items a Egresar</h3>
                
                <?php if(count($items_temp['medicamentos']) > 0): ?>
                    <h4>💊 Medicamentos</h4>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nombre</th>
                                <th>Presentación</th>
                                <th>Cantidad</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($items_temp['medicamentos'] as $idx => $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['codigo']); ?></td>
                                    <td><?php echo htmlspecialchars($item['nombre']); ?></td>
                                    <td><?php echo htmlspecialchars($item['presentacion']); ?></td>
                                    <td><?php echo $item['cantidad']; ?></td>
                                    <td>
                                        <a href="?eliminar=<?php echo $idx; ?>&tipo=medicamentos" class="btn btn-sm btn-danger">🗑️</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                
                <?php if(count($items_temp['insumos']) > 0): ?>
                    <h4>🔧 Insumos</h4>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nombre</th>
                                <th>Presentación</th>
                                <th>Cantidad</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($items_temp['insumos'] as $idx => $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['codigo']); ?></td>
                                    <td><?php echo htmlspecialchars($item['nombre']); ?></td>
                                    <td><?php echo htmlspecialchars($item['presentacion']); ?></td>
                                    <td><?php echo $item['cantidad']; ?></td>
                                    <td>
                                        <a href="?eliminar=<?php echo $idx; ?>&tipo=insumos" class="btn btn-sm btn-danger">🗑️</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                
                <!-- Finalizar egreso -->
                <form class="mt-30" method="POST">
                    <input type="hidden" name="accion" value="finalizar">
                    
                    <div class="form-actions">
                        <a href="egreso.php?limpiar=1" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary">✅ Registrar Egreso</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        
        <div class="mt-20">
            <a href="../../stock/index.php" class="btn btn-secondary">← Volver al Stock</a>
        </div>
    </div>
    
    <?php include '../../../includes/footer.php'; ?>
</body>
</html>