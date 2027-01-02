document.addEventListener('DOMContentLoaded', () => {
    const campo = document.getElementById('buscar');
    const boton = document.getElementById('escanear');
    const video = document.getElementById('camara');
    const aviso = document.getElementById('avisoCamara');

    // La lista cambia cuando los estudiantes votan en los otros equipos.
    const estado = document.getElementById('estadoMesa');
    setInterval(async () => {
        if (document.hidden || estado.contains(document.activeElement)) {
            return;
        }
        try {
            const respuesta = await fetch(window.location.pathname + window.location.search);
            if (respuesta.redirected) {
                window.location.reload();
                return;
            }
            if (!respuesta.ok) {
                return;
            }
            const pagina = new DOMParser().parseFromString(await respuesta.text(), 'text/html');
            const nuevo = pagina.getElementById('estadoMesa');
            if (nuevo && !estado.contains(document.activeElement)) {
                estado.replaceChildren(...nuevo.childNodes);
            }
        } catch {
            // Sin conexión por un momento: se intenta de nuevo en la próxima vuelta.
        }
    }, 10000);

    // El navegador solo entrega la cámara en HTTPS o en localhost.
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        return;
    }
    boton.hidden = false;

    const avisar = (mensaje) => {
        aviso.textContent = mensaje;
        aviso.hidden = false;
    };
    let lector = null;
    let enviado = false;

    const cerrar = () => {
        if (lector) {
            lector.stop();
        }
        video.hidden = true;
        boton.textContent = 'Escanear QR';
    };

    boton.addEventListener('click', () => {
        if (!video.hidden) {
            cerrar();
            return;
        }
        aviso.hidden = true;
        video.hidden = false;
        boton.textContent = 'Cerrar cámara';
        lector ??= new QrScanner(video, (resultado) => {
            if (enviado) {
                return;
            }
            const partes = resultado.data.trim().match(/^([A-Za-z0-9]+)(?:-[A-Za-z0-9]{8})?$/);
            if (!partes) {
                avisar('Ese código no es de votación.');
                return;
            }
            enviado = true;
            cerrar();
            // Solo el documento: el código de votación es personal y la mesa no lo necesita.
            campo.value = partes[1];
            campo.form.submit();
        }, {
            preferredCamera: 'environment',
            maxScansPerSecond: 10,
            returnDetailedScanResult: true,
        });
        lector.start().catch(() => {
            cerrar();
            avisar('No se pudo abrir la cámara. Escribe el documento o el nombre.');
        });
    });
});
