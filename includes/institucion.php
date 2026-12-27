<?php
// Datos mínimos de la institución para operar.
// La institución es el EMISOR de los remitos de devolución: sin razón social ni CUIT
// el remito no identifica a quien lo emite. En una instalación nueva la razón social
// viene como "Completar en Configuración" (valor inicial de remitos.sql).

const INSTITUCION_SIN_COMPLETAR = 'Completar en Configuración';

/**
 * Devuelve la lista de datos que faltan (vacía si está todo).
 * Ej: ['razón social', 'CUIT']
 */
function datosInstitucionFaltantes(PDO $db): array {
    $inst = $db->query("SELECT razon_social, cuit FROM institucion WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    $faltan = [];
    $razon = trim($inst['razon_social'] ?? '');
    if($razon === '' || $razon === INSTITUCION_SIN_COMPLETAR) {
        $faltan[] = 'razón social';
    }
    if(!preg_match('/^\d{11}$/', $inst['cuit'] ?? '')) {
        $faltan[] = 'CUIT';
    }
    return $faltan;
}
