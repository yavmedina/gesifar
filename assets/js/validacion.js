// ============================================
// GESIFAR - Mensajes de validación en español
// ============================================
// Los globos de validación del navegador (required, pattern, min, etc.) salen
// en el idioma del navegador: con Chrome en inglés aparece
// "Please match the requested format". Esto los reemplaza por mensajes en español.
// Para "pattern" usa el atributo title del campo, que describe el formato esperado.
// No toca los campos que ya tienen su propio mensaje (por ejemplo, las casillas de áreas).

(function () {
    function mensajeEnEspanol(campo) {
        const v = campo.validity;
        if (v.valueMissing) {
            if (campo.type === 'checkbox') return 'Marque esta casilla para continuar';
            if (campo.tagName === 'SELECT') return 'Seleccione una opción de la lista';
            return 'Complete este campo';
        }
        if (v.patternMismatch) return campo.title || 'El formato ingresado no es válido';
        if (v.tooShort) return 'Ingrese al menos ' + campo.minLength + ' caracteres';
        if (v.tooLong) return 'Ingrese como máximo ' + campo.maxLength + ' caracteres';
        if (v.rangeUnderflow) return 'El valor debe ser mayor o igual a ' + campo.min;
        if (v.rangeOverflow) return 'El valor debe ser menor o igual a ' + campo.max;
        if (v.stepMismatch) return 'Ingrese un valor válido';
        if (v.badInput) return 'Ingrese un número válido';
        if (v.typeMismatch) {
            if (campo.type === 'email') return 'Ingrese un correo electrónico válido';
            return 'El valor ingresado no es válido';
        }
        return '';
    }

    // "invalid" no burbujea: se escucha en fase de captura para cubrir todos los campos
    document.addEventListener('invalid', function (e) {
        const campo = e.target;
        // Si otro script puso su propio mensaje, se respeta
        if (campo.validity.customError && !campo.dataset.msgAuto) return;
        campo.setCustomValidity('');
        const msg = mensajeEnEspanol(campo);
        if (msg) {
            campo.dataset.msgAuto = '1';
            campo.setCustomValidity(msg);
        }
    }, true);

    // Al corregir el campo se borra el mensaje, para que el navegador vuelva a evaluarlo
    function limpiar(e) {
        const campo = e.target;
        if (campo.dataset && campo.dataset.msgAuto) {
            campo.setCustomValidity('');
            delete campo.dataset.msgAuto;
        }
    }
    document.addEventListener('input', limpiar, true);
    document.addEventListener('change', limpiar, true);
})();
