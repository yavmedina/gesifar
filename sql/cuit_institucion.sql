-- GESIFAR: CUIT de la institución solo con números (11 dígitos, sin guiones ni espacios)
-- Ejecutar ANTES de sincronizar Configuración > Institución.
SET NAMES utf8mb4;

UPDATE institucion
SET cuit = REPLACE(REPLACE(cuit, '-', ''), ' ', '')
WHERE cuit LIKE '%-%' OR cuit LIKE '% %';

-- Control: si devuelve una fila, el CUIT guardado no tiene 11 dígitos; corregirlo desde Configuración
SELECT id, razon_social, cuit FROM institucion WHERE cuit IS NOT NULL AND cuit NOT REGEXP '^[0-9]{11}$';
