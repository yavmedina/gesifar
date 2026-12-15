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

$dni = isset($_GET['dni']) ? trim($_GET['dni']) : '';

if(empty($dni)) {
    header("Location: index.php");
    exit();
}

// Obtener datos del profesional
$query = "SELECT ps.*, p.descripcion AS profesion_nombre
          FROM profesional_solicitante ps
          JOIN profesion p ON ps.id_profesion = p.id_profesion
          WHERE ps.dni_profesional_solicitante = :dni";
$stmt = $db->prepare($query);
$stmt->bindParam(':dni', $dni);
$stmt->execute();
$profesional = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$profesional) {
    header("Location: index.php?error=" . urlencode("Profesional no encontrado"));
    exit();
}

// Áreas en las que puede solicitar
$stmt_areas = $db->prepare("SELECT a.descripcion, a.activo
    FROM profesional_area pa
    JOIN area a ON pa.id_area = a.id_area
    WHERE pa.dni_profesional_solicitante = :dni
    ORDER BY a.descripcion");
$stmt_areas->execute([':dni' => $dni]);
$areas_prof = $stmt_areas->fetchAll(PDO::FETCH_ASSOC);

// Obtener últimas solicitudes (si las hay)
$query_sol = "SELECT 
    s.id_solicitud,
    s.codigo_solicitud,
    s.fecha_solicitud,
    s.servicio,
    s.id_estado,
    e.descripcion AS estado_nombre,
    (SELECT COUNT(*) FROM detalle_solicitud WHERE id_solicitud = s.id_solicitud) as items
FROM solicitud s
JOIN estado_solicitud e ON s.id_estado = e.id_estado
WHERE s.dni_profesional = :dni
ORDER BY s.fecha_solicitud DESC
LIMIT 10";

$stmt_sol = $db->prepare($query_sol);
$stmt_sol->bindParam(':dni', $dni);
$stmt_sol->execute();
$solicitudes = $stmt_sol->fetchAll(PDO::FETCH_ASSOC);

// Estadísticas
$query_stats = "SELECT 
    COUNT(*) as total_solicitudes,
    COUNT(CASE WHEN id_estado IN (5, 6) THEN 1 END) as entregadas,
    COUNT(CASE WHEN id_estado = 1 THEN 1 END) as pendientes
FROM solicitud 
WHERE dni_profesional = :dni";
$stmt_stats = $db->prepare($query_stats);
$stmt_stats->bindParam(':dni', $dni);
$stmt_stats->execute();
$stats = $stmt_stats->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GESIFAR - Detalle Profesional</title>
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
                    <h1>👨‍⚕️ Detalle del Profesional</h1>
                    <p>Información completa y historial</p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">← Volver</a>
                </div>
            </div>
        </div>
        
        <?php if(!empty($_GET['msg'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_GET['msg']); ?></div>
        <?php endif; ?>
        
        <!-- Datos del profesional -->
        <div class="detail-card detail-card-centered">
            <h2><?php echo htmlspecialchars($profesional['apellido'] . ', ' . $profesional['nombre']); ?></h2>
            
            <div class="detail-grid detail-grid-compact">
                <div class="detail-row">
                    <span class="detail-label">DNI:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($profesional['dni_profesional_solicitante']); ?></span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Profesión:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($profesional['profesion_nombre']); ?></span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Matrícula:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($profesional['matricula']) ?: 'No registrada'; ?></span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Estado:</span>
                    <span class="detail-value">
                        <?php if($profesional['activo']): ?>
                            <span class="text-success fw-bold">✓ Activo</span>
                        <?php else: ?>
                            <span class="text-danger fw-bold">✗ Inactivo</span>
                        <?php endif; ?>
                    </span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Áreas:</span>
                    <span class="detail-value">
                        <?php if(count($areas_prof) > 0): ?>
                            <?php foreach($areas_prof as $i => $ap): ?>
                                <?php echo htmlspecialchars($ap['descripcion']); ?><?php if(!$ap['activo']): ?> <span class="text-muted">(inactiva)</span><?php endif; ?><?php echo $i < count($areas_prof) - 1 ? ', ' : ''; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="text-danger">Sin área asignada</span>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
        </div>
        
        <!-- Estadísticas -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">📋</div>
                <div class="stat-content">
                    <h3><?php echo $stats['total_solicitudes']; ?></h3>
                    <p>Solicitudes Totales</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">✅</div>
                <div class="stat-content">
                    <h3><?php echo $stats['entregadas']; ?></h3>
                    <p>Entregadas</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">⏳</div>
                <div class="stat-content">
                    <h3><?php echo $stats['pendientes']; ?></h3>
                    <p>Pendientes</p>
                </div>
            </div>
        </div>
        
        <!-- Historial de solicitudes -->
        <div class="detail-card">
            <h3>📊 Últimas Solicitudes</h3>
            
            <?php if(count($solicitudes) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Nº Solicitud</th>
                            <th>Fecha</th>
                            <th>Servicio</th>
                            <th>Items</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($solicitudes as $sol): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($sol['codigo_solicitud']); ?></strong></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($sol['fecha_solicitud'])); ?></td>
                                <td><?php echo htmlspecialchars($sol['servicio']) ?: '-'; ?></td>
                                <td><?php echo $sol['items']; ?></td>
                                <td>
                                    <?php
                                    $badge = 'badge-pendiente';
                                    if(in_array($sol['id_estado'], [2, 3])) $badge = 'badge-aprobada';
                                    if($sol['id_estado'] == 4) $badge = 'badge-rechazada';
                                    if(in_array($sol['id_estado'], [5, 6])) $badge = 'badge-entregada';
                                    ?>
                                    <span class="<?php echo $badge; ?>">
                                        <?php echo htmlspecialchars($sol['estado_nombre']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="empty-message">
                    Este profesional no tiene solicitudes registradas aún
                </p>
            <?php endif; ?>
        </div>
        
        <!-- Acciones (solo con permiso de gestión) -->
        <?php if(tienePermiso('profesionales.gestionar')): ?>
            <div class="actions-bar">
                <a href="editar.php?dni=<?php echo urlencode($profesional['dni_profesional_solicitante']); ?>" class="btn btn-warning">✏️ Editar Profesional</a>
                <?php if($profesional['activo']): ?>
                    <a href="desactivar.php?dni=<?php echo urlencode($profesional['dni_profesional_solicitante']); ?>" class="btn btn-secondary">⏸️ Desactivar</a>
                <?php else: ?>
                    <form method="POST" action="activar.php" class="d-inline">
                        <input type="hidden" name="dni" value="<?php echo htmlspecialchars($profesional['dni_profesional_solicitante']); ?>">
                        <input type="hidden" name="volver" value="ver">
                        <button type="submit" class="btn btn-success">▶️ Activar</button>
                    </form>
                    <?php if($stats['total_solicitudes'] == 0): ?>
                        <a href="eliminar.php?dni=<?php echo urlencode($profesional['dni_profesional_solicitante']); ?>" class="btn btn-danger">🗑️ Eliminar definitivamente</a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../../includes/footer.php'; ?>
</body>
</html>
