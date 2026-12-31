// Con «atrás» el navegador puede mostrar una copia guardada con datos de otra persona. Se pide de nuevo.
window.addEventListener('pageshow', (evento) => {
    if (evento.persisted) {
        window.location.reload();
    }
});
