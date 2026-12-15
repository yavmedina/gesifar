<?php
session_start();

if(!isset($_SESSION['usuario_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once '../../includes/permisos.php';
verificarPermiso('profesionales.ver');

require_once '../../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Mensajes que llegan al volver de agregar, editar o dar de baja
$mensaje = isset($_GET['msg']) ? $_GET['msg'] : '';
$error = isset($_GET['error']) ? $_GET['error'] : '';

// Filtros
$busqueda = isset($_GET['busqueda']) ? trim($_GET['busqueda']) : '';
$profesion = isset($_GET['profesion']) ? (int)$_GET['profesion'] : 0;
$area = isset($_GET['area']) ? (int)$_GET['area'] : 0;
$estado = isset($_GET['estado']) ? $_GET['estado'] : 'todos';
if(!in_array($estado, ['activos', 'inactivos', 'todos'])) {
    $estado = 'todos';
}

// Paginación
$por_pagina = 20;
$pagina = isset($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
$offset = ($pagina - 1) * $por_pagina;

// Construir WHERE
$where = [];
$params = [];

if($estado == 'activos') {
    $where[] = "ps.activo = 1";
} elseif($estado == 'inactivos') {
    $where[] = "ps.activo = 0";
}

if($busqueda) {
    $where[] = "(ps.dni_profesional_solicitante LIKE :busqueda OR ps.nombre LIKE :busqueda OR ps.apellido LIKE :busqueda OR ps.matricula LIKE :busqueda)";
    $params[':busqueda'] = "%$busqueda%";
}

if($profesion > 0) {
    $where[] = "ps.id_profesion = :profesion";
    $params[':profesion'] = $profesion;
}

if($area > 0) {
    // Profesionales que tengan esa área entre las suyas
    $where[] = "EXISTS (SELECT 1 FROM profesional_area pa
                        WHERE pa.dni_profesional_solicitante = ps.dni_profesional_solicitante
                          AND pa.id_area = :area)";
    $params[':area'] = $area;
}

// Con "Todos" y sin otros filtros no hay condiciones: 1 = 1 deja el WHERE válido
$where_clause = count($where) > 0 ? implode(" AND ", $where) : "1 = 1";

// Contar total
$query_count = "SELECT COUNT(*) as total 
                FROM profesional_solicitante ps 
                WHERE $where_clause";
$stmt_count = $db->prepare($query_count);
foreach($params as $key => $value) {
    $stmt_count->bindValue($key, $value);
}
$stmt_count->execute();
$total_registros = $stmt_count->fetch(PDO::FETCH_ASSOC)['total'];
$total_paginas = ceil($total_registros / $por_pagina);

// Obtener profesionales
$query = "SELECT 
    ps.*,
    p.descripcion AS profesion_nombre,
    (SELECT GROUP_CONCAT(a.descripcion ORDER BY a.descripcion SEPARATOR ', ')
       FROM profesional_area pa
       JOIN area a ON pa.id_area = a.id_area
      WHERE pa.dni_profesional_solicitante = ps.dni_profesional_solicitante) AS areas_nombres,
    (SELECT COUNT(*) FROM solicitud s WHERE s.dni_profesional = ps.dni_profesional_solicitante) AS total_solicitudes
FROM profesional_solicitante ps
JOIN profesion p ON ps.id_profesion = p.id_profesion
WHERE $where_clause
ORDER BY ps.activo DESC, ps.apellido ASC, ps.nombre ASC
LIMIT :offset, :limit";

$stmt = $db->prepare($query);
foreach($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':limit', $por_pagina, PDO::PARAM_INT);
$stmt->execute();
$profesionales = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener profesiones para el filtro
$query_prof = "SELECT * FROM profesion ORDER BY descripcion";
$profesiones = $db->query($query_prof)->fetchAll(PDO::FETCH_ASSOC);

// Áreas para el filtro
$areas = $db->query("SELECT id_area, descripcion FROM area WHERE activo = 1 ORDER BY descripcion")->fetchAll(PDO::FETCH_ASSOC);

// Filtros actuales, para que la paginación no los pierda
$filtros_url = http_build_query([
    'busqueda' => $busqueda,
    'profesion' => $profesion,
    'area' => $area,
    'estado' => $estado
]);

// Estadísticas rápidas
$query_stats = "SELECT COUNT(*) as total FROM profesional_solicitante WHERE activo = 1";
$total_activos = $db->query($query_stats)->fetch(PDO::FETCH_ASSOC)['total'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Profesionales Solicitantes</title>
    <link rel="stylesheet" href="/gesifar/assets/css/style.css">
    <link rel="stylesheet" href="/gesifar/assets/css/components.css">
    <link rel="stylesheet" href="/gesifar/assets/css/utilities.css">
    <link rel="stylesheet" href="/gesifar/assets/css/modules/profesionales/profesionales.css">
</head>
<body>
    <?php include '../../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <div class="flex-between">
                <div>
                    <h1>👨‍⚕️ Profesionales Solicitantes</h1>
                    <p>Gestión de profesionales autorizados para solicitar materiales</p>
                </div>
                <?php if(tienePermiso('profesionales.gestionar')): ?>
                    <div>
                        <a href="agregar.php" class="btn btn-primary">➕ Agregar Profesional</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if($mensaje): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>
        
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- Estadísticas -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">👥</div>
                <div class="stat-content">
                    <h3><?php echo $total_activos; ?></h3>
                    <p>Profesionales Activos</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">📋</div>
                <div class="stat-content">
                    <h3><?php echo count($profesiones); ?></h3>
                    <p>Profesiones Registradas</p>
                    <?php if(tienePermiso('config.ver')): ?>
                        <a href="../config/profesiones/" class="btn btn-sm btn-secondary mt-10" title="Agregar, editar o eliminar profesiones (Configuración)">Administrar</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Filtros -->
        <form method="GET" action="" class="filters-bar">
            <div class="filter-group">
                <label>🔍 Buscar</label>
                <input type="text" name="busqueda" placeholder="DNI, nombre, apellido o matrícula..." value="<?php echo htmlspecialchars($busqueda); ?>">
            </div>
            
            <div class="filter-group maxw-250">
                <label>Profesión</label>
                <select name="profesion">
                    <option value="">Todas las profesiones</option>
                    <?php foreach($profesiones as $prof): ?>
                        <option value="<?php echo $prof['id_profesion']; ?>" <?php echo $profesion == $prof['id_profesion'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($prof['descripcion']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-group maxw-250">
                <label>Área</label>
                <select name="area">
                    <option value="">Todas las áreas</option>
                    <?php foreach($areas as $a): ?>
                        <option value="<?php echo $a['id_area']; ?>" <?php echo $area == $a['id_area'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($a['descripcion']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-group maxw-140">
                <label>Estado</label>
                <select name="estado">
                    <option value="todos" <?php echo $estado == 'todos' ? 'selected' : ''; ?>>Todos</option>
                    <option value="activos" <?php echo $estado == 'activos' ? 'selected' : ''; ?>>Activos</option>
                    <option value="inactivos" <?php echo $estado == 'inactivos' ? 'selected' : ''; ?>>Inactivos</option>
                </select>
            </div>
            
            <div class="filter-group maxw-100">
                <label>&nbsp;</label>
                <button type="submit" class="btn btn-primary w-100">Filtrar</button>
            </div>
            
            <div class="filter-group maxw-100">
                <label>&nbsp;</label>
                <a href="index.php" class="btn btn-secondary w-100 text-center">Limpiar</a>
            </div>
        </form>
        
        <!-- Tabla de profesionales -->
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>DNI</th>
                        <th>Apellido y Nombre</th>
                        <th>Profesión</th>
                        <th>Matrícula</th>
                        <th>Áreas</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($profesionales) > 0): ?>
                        <?php foreach($profesionales as $prof): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($prof['dni_profesional_solicitante']); ?></strong></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($prof['apellido'] . ', ' . $prof['nombre']); ?></strong>
                                </td>
                                <td><?php echo htmlspecialchars($prof['profesion_nombre']); ?></td>
                                <td><?php echo htmlspecialchars($prof['matricula']) ?: '-'; ?></td>
                                <td>
                                    <?php if($prof['areas_nombres']): ?>
                                        <?php echo htmlspecialchars($prof['areas_nombres']); ?>
                                    <?php else: ?>
                                        <span class="text-danger">Sin área asignada</span>
                                    <?php endif; ?>
                                </td>
                                <td class="nowrap">
                                    <?php if($prof['activo']): ?>
                                        <span class="estado-activo">✓ Activo</span>
                                    <?php else: ?>
                                        <span class="estado-inactivo">✗ Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="ver.php?dni=<?php echo urlencode($prof['dni_profesional_solicitante']); ?>" class="btn btn-sm btn-info" title="Ver detalle">👁️</a>
                                        <?php if(tienePermiso('profesionales.gestionar')): ?>
                                        <a href="editar.php?dni=<?php echo urlencode($prof['dni_profesional_solicitante']); ?>" class="btn btn-sm btn-warning" title="Editar">✏️</a>
                                        <?php endif; ?>
                                        <?php if(tienePermiso('profesionales.gestionar')): ?>
                                            <?php if($prof['activo']): ?>
                                                <a href="desactivar.php?dni=<?php echo urlencode($prof['dni_profesional_solicitante']); ?>" class="btn btn-sm btn-secondary" title="Desactivar">⏸️</a>
                                            <?php else: ?>
                                                <form method="POST" action="activar.php" class="d-inline">
                                                    <input type="hidden" name="dni" value="<?php echo htmlspecialchars($prof['dni_profesional_solicitante']); ?>">
                                                    <button type="submit" class="btn btn-sm btn-success" title="Activar">▶️</button>
                                                </form>
                                                <?php if($prof['total_solicitudes'] == 0): ?>
                                                    <a href="eliminar.php?dni=<?php echo urlencode($prof['dni_profesional_solicitante']); ?>" class="btn btn-sm btn-danger" title="Eliminar definitivamente">🗑️</a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td class="empty-message" colspan="7">
                                No se encontraron profesionales con los filtros aplicados
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Paginación -->
        <?php if($total_paginas > 1): ?>
            <div class="pagination">
                <?php if($pagina > 1): ?>
                    <a href="?pagina=<?php echo $pagina-1; ?>&<?php echo htmlspecialchars($filtros_url); ?>">« Anterior</a>
                <?php endif; ?>
                
                <?php for($i = 1; $i <= $total_paginas; $i++): ?>
                    <?php if($i == $pagina): ?>
                        <span class="active"><?php echo $i; ?></span>
                    <?php else: ?>
                        <a href="?pagina=<?php echo $i; ?>&<?php echo htmlspecialchars($filtros_url); ?>"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if($pagina < $total_paginas): ?>
                    <a href="?pagina=<?php echo $pagina+1; ?>&<?php echo htmlspecialchars($filtros_url); ?>">Siguiente »</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
</body>
</html>
