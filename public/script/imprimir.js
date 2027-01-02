// Botones «Imprimir». Se escucha en el documento porque Participación reemplaza su contenido cada cierto tiempo.
document.addEventListener('click', (evento) => {
    if (evento.target.closest('[data-imprimir]')) {
        window.print();
    }
});
