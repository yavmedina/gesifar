// Reportes: muestra solo la lista que corresponde al período elegido (Mes o Trimestre).
// Para "Año" alcanza con la lista de años.
document.addEventListener('DOMContentLoaded', function () {
    var periodo = document.getElementById('rep-periodo');
    if (!periodo) return;

    function actualizar() {
        document.querySelectorAll('[data-periodo]').forEach(function (grupo) {
            grupo.classList.toggle('d-none', grupo.getAttribute('data-periodo') !== periodo.value);
        });
    }

    periodo.addEventListener('change', actualizar);
    actualizar();
});
