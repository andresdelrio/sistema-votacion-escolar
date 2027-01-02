document.addEventListener('DOMContentLoaded', () => {
    const cuenta = document.getElementById('cuenta');
    const inicio = Date.parse(cuenta.dataset.inicio);
    const desfase = Date.parse(cuenta.dataset.ahora) - Date.now();
    const unidades = { dias: ['día', 'días'], horas: ['hora', 'horas'], minutos: ['minuto', 'minutos'], segundos: ['segundo', 'segundos'] };

    function mostrar(nombre, valor) {
        const parte = cuenta.querySelector(`[data-parte="${nombre}"]`);
        parte.querySelector('.espera-numero').textContent = nombre === 'dias' ? valor : String(valor).padStart(2, '0');
        parte.querySelector('.espera-unidad').textContent = unidades[nombre][valor === 1 ? 0 : 1];
        return parte;
    }

    function actualizar() {
        const falta = Math.ceil((inicio - Date.now() - desfase) / 1000);

        if (falta <= 0) {
            clearInterval(reloj);
            cuenta.hidden = true;
            document.getElementById('abriendo').textContent = 'La votación está por abrir…';
            // Unos segundos al azar, para que no entren todos los equipos a la vez.
            setTimeout(() => window.location.reload(), 1000 + Math.random() * 4000);
            return;
        }

        const dias = Math.floor(falta / 86400);
        mostrar('dias', dias).hidden = dias === 0;
        mostrar('horas', Math.floor(falta / 3600) % 24);
        mostrar('minutos', Math.floor(falta / 60) % 60);
        mostrar('segundos', falta % 60);
    }

    const reloj = setInterval(actualizar, 1000);
    actualizar();
});
