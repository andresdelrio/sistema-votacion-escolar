const boton = document.querySelector('#btnVotar');
const eleccion = document.querySelector('#eleccion');
const fotoEleccion = document.querySelector('#fotoEleccion');
const formulario = boton.form;
const opciones = document.querySelectorAll('.candidatos input[type="radio"]');
let enviado = false;

function actualizar() {
    let elegida = null;
    opciones.forEach((opcion) => {
        opcion.closest('.card').classList.toggle('selected', opcion.checked);
        if (opcion.checked) {
            elegida = opcion;
        }
    });
    boton.disabled = enviado || !elegida;
    boton.textContent = enviado ? 'Registrando…' : 'Votar';
    eleccion.textContent = elegida ? `Tu elección: ${elegida.dataset.nombre}` : 'Toca una opción para elegir';

    // La foto ayuda a comprobar la elección a quien todavía no lee.
    const foto = elegida?.closest('.card').querySelector('img');
    fotoEleccion.hidden = !foto;
    if (foto) {
        fotoEleccion.src = foto.src;
    }
}

opciones.forEach((opcion) => opcion.addEventListener('change', actualizar));

// Un segundo toque no vuelve a enviar el voto.
formulario.addEventListener('submit', (evento) => {
    if (enviado) {
        evento.preventDefault();
        return;
    }
    enviado = true;
    actualizar();
});

// Si se vuelve con el botón «atrás», la página no debe quedar bloqueada.
window.addEventListener('pageshow', () => {
    enviado = false;
    actualizar();
});
