<?php
// ============================================
// GESIFAR - Portal de pedidos (solicitudes de materiales)
// URL para los solicitantes: http://<servidor>/gesifar/pedidos/
// Antes estaba en /gesifar/portal_solicitudes.php (ese archivo ahora redirige acá)
// ============================================
session_start();

// Salir del portal / volver al formulario. Va antes de cualquier salida HTML para que header() funcione
if(isset($_GET['salir']) || isset($_GET['cancelar'])) {
    unset($_SESSION['solicitud_profesional'], $_SESSION['solicitud_codigo']);
    header("Location: ./");
    exit();
}
if(isset($_GET['nueva'])) {
    // Nueva solicitud: se mantiene la sesión del profesional, solo se limpia el código de la anterior
    unset($_SESSION['solicitud_codigo']);
    header("Location: ./");
    exit();
}

require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

$error = '';
$mensaje = '';
$paso = 1; // 1=validar, 2=formulario, 3=confirmación
$profesional = null;

// Validar DNI y Matrícula
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'validar') {
    $dni = trim($_POST['dni']);
    $matricula = trim($_POST['matricula']);
    
    if(empty($dni) || empty($matricula)) {
        $error = "Complete DNI y Matrícula";
    } else {
        // Buscar profesional
        $query = "SELECT ps.dni_profesional_solicitante AS dni,
                         ps.nombre,
                         ps.apellido,
                         ps.matricula,
                         pr.descripcion AS profesion_nombre
                  FROM profesional_solicitante ps
                  JOIN profesion pr ON ps.id_profesion = pr.id_profesion
                  WHERE ps.dni_profesional_solicitante = :dni
                    AND ps.matricula = :matricula
                    AND ps.activo = 1";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':dni', $dni);
        $stmt->bindParam(':matricula', $matricula);
        $stmt->execute();
        $profesional = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($profesional) {
            // Áreas activas en las que puede solicitar
            $stmt_areas = $db->prepare("SELECT a.id_area, a.descripcion
                FROM profesional_area pa
                JOIN area a ON pa.id_area = a.id_area
                WHERE pa.dni_profesional_solicitante = :dni AND a.activo = 1
                ORDER BY a.descripcion");
            $stmt_areas->execute([':dni' => $profesional['dni']]);
            $profesional['areas'] = $stmt_areas->fetchAll(PDO::FETCH_ASSOC);
            
            if(count($profesional['areas']) == 0) {
                $error = "No tiene áreas habilitadas para solicitar. Comuníquese con Farmacia";
                $profesional = null;
            } else {
                $_SESSION['solicitud_profesional'] = $profesional;
                $paso = 2;
            }
        } else {
            $error = "DNI o Matrícula incorrectos, o profesional inactivo";
        }
    }
}

// Enviar solicitud
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'enviar') {
    $profesional = $_SESSION['solicitud_profesional'];
    $observaciones = trim($_POST['observaciones']);
    
    // Área elegida: tiene que ser una de las del profesional (no se confía en lo que llega del formulario)
    $id_area = (int)($_POST['id_area'] ?? 0);
    $servicio = null;
    foreach($profesional['areas'] ?? [] as $a) {
        if((int)$a['id_area'] === $id_area) {
            $servicio = $a['descripcion'];
        }
    }
    
    // Recolectar items (hasta 5)
    $items = [];
    for($i = 1; $i <= 5; $i++) {
        $nombre = trim($_POST["item_$i"] ?? '');
        $cantidad = (int)($_POST["cantidad_$i"] ?? 0);
        
        if(!empty($nombre) && $cantidad > 0) {
            $items[] = [
                'numero' => $i,
                'nombre' => $nombre,
                'cantidad' => $cantidad
            ];
        }
    }
    
    if($servicio === null) {
        $error = "Seleccione el área para la que hace la solicitud";
        $paso = 2;
    } elseif(count($items) == 0) {
        $error = "Debe solicitar al menos 1 item";
        $paso = 2;
    } else {
        try {
            $db->beginTransaction();
            
            // Generar código
            $query_last = "SELECT codigo_solicitud FROM solicitud ORDER BY id_solicitud DESC LIMIT 1";
            $stmt_last = $db->query($query_last);
            $last = $stmt_last->fetch(PDO::FETCH_ASSOC);
            
            if($last) {
                $num = (int)substr($last['codigo_solicitud'], 7) + 1;
                $codigo = 'SOLPED-' . str_pad($num, 6, '0', STR_PAD_LEFT);
            } else {
                $codigo = 'SOLPED-000001';
            }
            
            // Insertar solicitud
            $query = "INSERT INTO solicitud (
                codigo_solicitud, fecha_solicitud, dni_profesional, id_profesional,
                nombre_profesional, servicio, id_estado, observaciones_profesional
            ) VALUES (
                :codigo, NOW(), :dni, :id_prof, :nombre, :servicio, 1, :obs
            )";
            
            $stmt = $db->prepare($query);
            $nombre_completo = $profesional['apellido'] . ', ' . $profesional['nombre'];
            $stmt->bindParam(':codigo', $codigo);
            $stmt->bindParam(':dni', $profesional['dni']);
            $stmt->bindValue(':id_prof', null, PDO::PARAM_NULL); // profesional_solicitante no tiene id numérico: la relación es por dni_profesional
            $stmt->bindParam(':nombre', $nombre_completo);
            $stmt->bindValue(':servicio', $servicio); // se guarda el nombre del área: queda como estaba al momento de pedir
            $stmt->bindParam(':obs', $observaciones);
            $stmt->execute();
            
            $id_solicitud = $db->lastInsertId();
            
            // Insertar items
            foreach($items as $item) {
                // Buscar si existe el material
                $query_mat = "SELECT id_material FROM material WHERE nombre LIKE :nombre AND activo = 1 LIMIT 1";
                $stmt_mat = $db->prepare($query_mat);
                $nombre_buscar = "%{$item['nombre']}%";
                $stmt_mat->bindParam(':nombre', $nombre_buscar);
                $stmt_mat->execute();
                $material = $stmt_mat->fetch(PDO::FETCH_ASSOC);
                
                $id_material = $material ? $material['id_material'] : null;
                
                $query_det = "INSERT INTO detalle_solicitud (
                    id_solicitud, numero_item, nombre_solicitado, id_material, cantidad_solicitada
                ) VALUES (
                    :sol, :num, :nombre, :mat, :cant
                )";
                
                $stmt_det = $db->prepare($query_det);
                $stmt_det->bindParam(':sol', $id_solicitud);
                $stmt_det->bindParam(':num', $item['numero']);
                $stmt_det->bindParam(':nombre', $item['nombre']);
                $stmt_det->bindParam(':mat', $id_material);
                $stmt_det->bindParam(':cant', $item['cantidad']);
                $stmt_det->execute();
            }
            
            $db->commit();
            
            $_SESSION['solicitud_codigo'] = $codigo;
            $paso = 3;
        } catch(PDOException $e) {
            if($db->inTransaction()) $db->rollBack();
            error_log("GESIFAR pedidos: " . $e->getMessage());
            $error = "No se pudo enviar la solicitud. Intente nuevamente y, si el problema sigue, comuníquese con Farmacia";
            $paso = 2;
        }
    }
}

// Recuperar profesional de sesión si existe
if(isset($_SESSION['solicitud_profesional']) && $paso == 1) {
    $profesional = $_SESSION['solicitud_profesional'];
    $paso = 2;
}

// ============================================
// MIS SOLICITUDES (solo lectura): últimas 3, todas, o el detalle de una
// Siempre filtrado por el DNI del profesional en sesión: nadie ve solicitudes ajenas
// ============================================
$vista = 'formulario';
$mis_solicitudes = [];
$total_solicitudes = 0;
$detalle = null;
$detalle_items = [];

// Clase CSS según el estado (estado_solicitud: 1 Pendiente, 2-3 Aprobada, 4 Rechazada, 5-6 Entregada)
function claseEstado($id_estado) {
    if($id_estado == 1) return 'estado-sol-pendiente';
    if(in_array($id_estado, [2, 3])) return 'estado-sol-aprobada';
    if($id_estado == 4) return 'estado-sol-rechazada';
    if(in_array($id_estado, [5, 6])) return 'estado-sol-entregada';
    return 'estado-sol-otro';
}

if($paso == 2) {
    $dni_sesion = $profesional['dni'];

    $stmt_total = $db->prepare("SELECT COUNT(*) FROM solicitud WHERE dni_profesional = :dni");
    $stmt_total->execute([':dni' => $dni_sesion]);
    $total_solicitudes = (int)$stmt_total->fetchColumn();

    if(isset($_GET['detalle'])) {
        $stmt_det = $db->prepare("SELECT s.*, e.descripcion AS estado
            FROM solicitud s
            JOIN estado_solicitud e ON s.id_estado = e.id_estado
            WHERE s.id_solicitud = :id AND s.dni_profesional = :dni");
        $stmt_det->execute([':id' => (int)$_GET['detalle'], ':dni' => $dni_sesion]);
        $detalle = $stmt_det->fetch(PDO::FETCH_ASSOC);

        if($detalle) {
            $vista = 'detalle';
            $stmt_items = $db->prepare("SELECT numero_item, nombre_solicitado, cantidad_solicitada, cantidad_aprobada,
                       aprobado, motivo_rechazo, cantidad_entregada
                FROM detalle_solicitud WHERE id_solicitud = :id ORDER BY numero_item");
            $stmt_items->execute([':id' => $detalle['id_solicitud']]);
            $detalle_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $error = "Solicitud no encontrada";
        }
    } elseif(isset($_GET['todas'])) {
        $vista = 'todas';
    }

    if($vista != 'detalle') {
        // En el formulario se muestran las últimas 3; en "todas", la lista completa
        $limite = ($vista == 'todas') ? '' : ' LIMIT 3';
        $stmt_mis = $db->prepare("SELECT s.id_solicitud, s.codigo_solicitud, s.fecha_solicitud, s.servicio,
                   s.id_estado, e.descripcion AS estado,
                   (SELECT COUNT(*) FROM detalle_solicitud d WHERE d.id_solicitud = s.id_solicitud) AS items
            FROM solicitud s
            JOIN estado_solicitud e ON s.id_estado = e.id_estado
            WHERE s.dni_profesional = :dni
            ORDER BY s.fecha_solicitud DESC, s.id_solicitud DESC" . $limite);
        $stmt_mis->execute([':dni' => $dni_sesion]);
        $mis_solicitudes = $stmt_mis->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Obtener materiales disponibles para datalist
$materiales = $db->query("SELECT DISTINCT nombre FROM material WHERE activo = 1 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Solicitud de Materiales</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/solicitudes/solicitudes.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/solicitudes/portal.css">
</head>
<body>
    <div class="portal-container">
        <?php if($paso == 1): ?>
            <!-- PASO 1: Validación -->
            <div class="portal-header">
                <h1>📋 Solicitud de Materiales</h1>
                <p>Portal Público - GESIFAR</p>
            </div>
            
            <?php if($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="accion" value="validar">
                
                <div class="form-group">
                    <label>DNI <span class="required">*</span></label>
                    <input type="text" name="dni" required placeholder="Ej: 12345678" autofocus
                           inputmode="numeric" pattern="(?!0{8})[0-9]{8}" maxlength="8"
                           title="El DNI debe contener 8 dígitos (sin puntos) y no puede ser 00000000"
                           oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                </div>
                
                <div class="form-group">
                    <label>Matrícula Profesional <span class="required">*</span></label>
                    <input type="text" name="matricula" required placeholder="Ej: 123456"
                           inputmode="numeric" pattern="(?!0+$)[0-9]{5,6}" maxlength="6"
                           title="Solo números, 5 ó 6 dígitos. No puede ser todo ceros"
                           oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                </div>
                
                <button type="submit" class="btn btn-primary w-100">Validar y Continuar</button>
            </form>
            
            <div class="text-center mt-20">
                <a href="/gesifar/login.php">← Volver al Login</a>
            </div>
            
        <?php elseif($paso == 2): ?>
            <!-- PASO 2: Mis solicitudes + formulario -->
            <div class="portal-header">
                <h1>📋 <?php echo $vista == 'formulario' ? 'Solicitud de Materiales' : 'Mis Solicitudes'; ?></h1>
            </div>
            
            <div class="info-profesional flex-between">
                <div>
                    <strong>👨‍⚕️ <?php echo htmlspecialchars($profesional['apellido'] . ', ' . $profesional['nombre']); ?></strong><br>
                    <small><?php echo htmlspecialchars($profesional['profesion_nombre']); ?><?php if(count($profesional['areas'] ?? []) == 1): ?> | <?php echo htmlspecialchars($profesional['areas'][0]['descripcion']); ?><?php endif; ?></small>
                </div>
                <a href="?salir=1" class="btn btn-sm btn-secondary">Salir</a>
            </div>
            
            <?php if($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if($vista == 'detalle'): ?>
                <!-- Detalle de una solicitud (solo lectura) -->
                <div class="flex-between mb-20">
                    <h3 class="m-0"><?php echo htmlspecialchars($detalle['codigo_solicitud']); ?></h3>
                    <span class="estado-sol-badge <?php echo claseEstado($detalle['id_estado']); ?>"><?php echo htmlspecialchars($detalle['estado']); ?></span>
                </div>
                
                <div class="detalle-solicitud">
                    <p><strong>Fecha:</strong> <?php echo date('d/m/Y H:i', strtotime($detalle['fecha_solicitud'])); ?></p>
                    <p><strong>Área:</strong> <?php echo htmlspecialchars($detalle['servicio'] ?: '-'); ?></p>
                    <?php if($detalle['fecha_aprobacion']): ?>
                        <p><strong>Revisada:</strong> <?php echo date('d/m/Y H:i', strtotime($detalle['fecha_aprobacion'])); ?></p>
                    <?php endif; ?>
                    <?php if($detalle['fecha_entrega']): ?>
                        <p><strong>Entregada:</strong> <?php echo date('d/m/Y H:i', strtotime($detalle['fecha_entrega'])); ?></p>
                    <?php endif; ?>
                    <?php if($detalle['observaciones_profesional']): ?>
                        <p><strong>Sus observaciones:</strong> <?php echo nl2br(htmlspecialchars($detalle['observaciones_profesional'])); ?></p>
                    <?php endif; ?>
                    <?php if($detalle['observaciones_farmacia']): ?>
                        <p><strong>Observaciones de Farmacia:</strong> <?php echo nl2br(htmlspecialchars($detalle['observaciones_farmacia'])); ?></p>
                    <?php endif; ?>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>Material</th>
                            <th>Pedido</th>
                            <th>Entregado</th>
                            <th>Resultado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($detalle_items as $it): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($it['nombre_solicitado']); ?></td>
                                <td><?php echo (int)$it['cantidad_solicitada']; ?></td>
                                <td class="text-primary fw-bold"><?php echo (int)$it['cantidad_entregada']; ?></td>
                                <td>
                                    <?php if($it['aprobado'] === null): ?>
                                        <span class="estado-sol estado-sol-pendiente">Pendiente</span>
                                    <?php elseif($it['aprobado']): ?>
                                        <?php $aprob = (int)($it['cantidad_aprobada'] ?? $it['cantidad_solicitada']); ?>
                                        <span class="estado-sol estado-sol-aprobada">Aprobado<?php echo $aprob < (int)$it['cantidad_solicitada'] ? ": $aprob de " . (int)$it['cantidad_solicitada'] : ''; ?></span>
                                    <?php else: ?>
                                        <span class="estado-sol estado-sol-rechazada">Rechazado</span>
                                    <?php endif; ?>
                                    <?php if($it['aprobado'] !== null && $it['motivo_rechazo']): ?>
                                        <br><small><?php echo htmlspecialchars($it['motivo_rechazo']); ?></small>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <div class="form-actions">
                    <a href="?todas=1" class="btn btn-secondary">← Mis solicitudes</a>
                    <a href="./" class="btn btn-primary">Nueva solicitud</a>
                </div>
            
            <?php else: ?>
                <!-- Mis solicitudes: últimas 3 (formulario) o todas -->
                <div class="flex-between">
                    <h3 class="m-0"><?php echo $vista == 'todas' ? 'Todas mis solicitudes (' . $total_solicitudes . ')' : 'Mis últimas solicitudes'; ?></h3>
                    <?php if($vista == 'formulario' && $total_solicitudes > 3): ?>
                        <a href="?todas=1">Ver todas (<?php echo $total_solicitudes; ?>) →</a>
                    <?php endif; ?>
                </div>
                
                <?php if($total_solicitudes == 0): ?>
                    <p class="text-muted">Todavía no realizó solicitudes.</p>
                <?php else: ?>
                    <table class="mis-solicitudes">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Fecha</th>
                                <th>Área</th>
                                <th>Items</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($mis_solicitudes as $ms): ?>
                                <tr>
                                    <td><a href="?detalle=<?php echo $ms['id_solicitud']; ?>"><strong><?php echo htmlspecialchars($ms['codigo_solicitud']); ?></strong></a></td>
                                    <td class="nowrap"><?php echo date('d/m/Y', strtotime($ms['fecha_solicitud'])); ?></td>
                                    <td><?php echo htmlspecialchars($ms['servicio'] ?: '-'); ?></td>
                                    <td><?php echo (int)$ms['items']; ?></td>
                                    <td><span class="estado-sol <?php echo claseEstado($ms['id_estado']); ?>"><?php echo htmlspecialchars($ms['estado']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                
                <?php if($vista == 'todas'): ?>
                    <div class="form-actions">
                        <a href="./" class="btn btn-primary">Nueva solicitud</a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php if($vista == 'formulario'): ?>
            <h3 class="section-title">Nueva Solicitud</h3>
            
            <form method="POST">
                <input type="hidden" name="accion" value="enviar">
                
                <?php $areas_prof = $profesional['areas'] ?? []; ?>
                <?php if(count($areas_prof) == 1): ?>
                    <!-- Una sola área: va fija, no hace falta elegir -->
                    <input type="hidden" name="id_area" value="<?php echo $areas_prof[0]['id_area']; ?>">
                <?php else: ?>
                    <div class="form-group">
                        <label>Área / Servicio <span class="required">*</span></label>
                        <select name="id_area" required>
                            <option value="">Seleccione el área para la que pide...</option>
                            <?php foreach($areas_prof as $a): ?>
                                <option value="<?php echo $a['id_area']; ?>"><?php echo htmlspecialchars($a['descripcion']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                
                <h3>Materiales Solicitados (máximo 5)</h3>
                <p class="text-muted mb-20">Puede escribir el nombre o seleccionar de la lista</p>
                
                <datalist id="materiales">
                    <?php foreach($materiales as $mat): ?>
                        <option value="<?php echo htmlspecialchars($mat['nombre']); ?>">
                    <?php endforeach; ?>
                </datalist>
                
                <?php for($i = 1; $i <= 5; $i++): ?>
                    <div class="item-row">
                        <div class="form-group">
                            <label>Item <?php echo $i; ?></label>
                            <input type="text" name="item_<?php echo $i; ?>" list="materiales" placeholder="Escriba o seleccione el material">
                        </div>
                        <div class="form-group">
                            <label>Cantidad</label>
                            <input type="number" name="cantidad_<?php echo $i; ?>" min="1" placeholder="0">
                        </div>
                    </div>
                <?php endfor; ?>
                
                <div class="form-group">
                    <label>Observaciones</label>
                    <textarea name="observaciones" rows="3" placeholder="Información adicional (opcional)"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Enviar Solicitud</button>
                </div>
            </form>
            <?php endif; ?>
            
        <?php elseif($paso == 3): ?>
            <!-- PASO 3: Confirmación -->
            <div class="success-message">
                <h2>✅</h2>
                <h1>Solicitud Enviada</h1>
                <p class="codigo-solicitud">
                    <strong><?php echo htmlspecialchars($_SESSION['solicitud_codigo']); ?></strong>
                </p>
                <p>Su solicitud ha sido registrada correctamente y será procesada por farmacia.</p>
                <p>Puede seguir su estado en <strong>Mis solicitudes</strong>.</p>
                <p class="mt-30">
                    <a href="?nueva=1" class="btn btn-primary">Nueva Solicitud</a>
                    <a href="?todas=1" class="btn btn-info">Mis Solicitudes</a>
                    <!-- Salir cierra la sesión del portal: importante si la PC es compartida -->
                    <a href="?salir=1" class="btn btn-secondary">Salir</a>
                </p>
            </div>
        <?php endif; ?>
    </div>
    <script src="/gesifar/assets/js/validacion.js"></script>
</body>
</html>
