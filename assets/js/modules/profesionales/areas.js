// ============================================
// GESIFAR - Profesionales: validación de áreas
// ============================================
// HTML no tiene "required" para un grupo de casillas (required en cada
// casilla obligaría a marcarlas todas). Esto exige al menos una marcada
// en cada .areas-grid con data-requerido. El servidor valida lo mismo.

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.areas-grid[data-requerido]').forEach(function (grupo) {
        const casillas = grupo.querySelectorAll('input[type="checkbox"]');
        if (casillas.length === 0) return;

        function validar() {
            const algunaMarcada = Array.from(casillas).some(function (c) { return c.checked; });
            casillas[0].setCustomValidity(algunaMarcada ? '' : 'Seleccione al menos un área');
        }

        casillas.forEach(function (c) { c.addEventListener('change', validar); });
        validar();
    });
});
