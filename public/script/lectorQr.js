document.addEventListener('DOMContentLoaded', () => {
    const video = document.getElementById('preview');
    const aviso = document.getElementById('avisoCamara');
    const campo = document.getElementById('ingreso_para_votar_documento');
    const campoCodigo = document.getElementById('ingreso_para_votar_codigo');
    const formulario = campo.form;
    let enviado = false;

    campo.value = '';

    const mostrarAviso = (mensaje) => {
        video.hidden = true;
        aviso.textContent = mensaje;
        aviso.hidden = false;
    };

    // El navegador solo entrega la cámara en HTTPS o en localhost.
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        mostrarAviso('La cámara no está disponible aquí. Escribe tu documento y tu código.');
        return;
    }

    const lector = new QrScanner(video, (resultado) => {
        if (enviado) {
            return;
        }
        // El QR trae «DOCUMENTO» o «DOCUMENTO-CODIGO».
        const partes = resultado.data.trim().match(/^([A-Za-z0-9]+)(?:-([A-Za-z0-9]{8}))?$/);
        if (!partes) {
            aviso.textContent = 'Ese código no es de votación. Prueba con el tuyo o escribe tu documento y tu código.';
            aviso.hidden = false;
            return;
        }
        campo.value = partes[1];
        if (campoCodigo) {
            campoCodigo.value = partes[2] || '';
            if (!partes[2]) {
                campoCodigo.focus();
                return;
            }
        }
        enviado = true;
        lector.stop();
        formulario.submit();
    }, {
        preferredCamera: 'environment',
        maxScansPerSecond: 10,
        returnDetailedScanResult: true,
    });

    lector.start().catch(() => {
        mostrarAviso('No se pudo abrir la cámara. Escribe tu documento y tu código.');
    });

    // Al volver con el botón «atrás» la página puede seguir en memoria.
    window.addEventListener('pageshow', (evento) => {
        if (evento.persisted) {
            window.location.reload();
        }
    });
});
