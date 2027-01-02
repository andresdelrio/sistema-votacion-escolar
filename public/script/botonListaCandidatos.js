// Tarjetón: la opción elegida, el botón de votar y, con varios cargos, un tarjetón a la vez y una revisión al final.
// Nada de lo elegido sale del navegador hasta confirmar. Sin este archivo, los tarjetones salen uno debajo de otro.
(() => {
    const boton = document.querySelector('#btnVotar');
    const anterior = document.querySelector('#btnAnterior');
    const eleccion = document.querySelector('#eleccion');
    const fotoEleccion = document.querySelector('#fotoEleccion');
    const formulario = boton.form;
    const tarjetones = [...document.querySelectorAll('[data-tarjeton]')];
    const revision = document.querySelector('#revision');
    const pasos = revision ? [...tarjetones, revision] : tarjetones;
    // Un toque doble en «Siguiente» no debe confirmar el voto sin dejar ver la revisión.
    const PAUSA_REVISION = 1000;
    let paso = 0;
    let corrigiendo = false;
    let enPausa = false;
    let enviado = false;

    const elegidaEn = (tarjeton) => tarjeton?.querySelector('input[type="radio"]:checked') ?? null;
    const enRevision = () => pasos[paso] === revision;

    function textoDelBoton() {
        if (enviado) {
            return 'Registrando…';
        }
        if (!revision) {
            return 'Votar';
        }
        if (enRevision()) {
            return 'Confirmar mis votos';
        }

        return corrigiendo || paso === tarjetones.length - 1 ? 'Revisar' : 'Siguiente';
    }

    function mostrarFoto(imagen, opcion) {
        const foto = opcion?.closest('.card').querySelector('img');
        imagen.hidden = !foto;
        if (foto) {
            imagen.src = foto.src;
        } else {
            imagen.removeAttribute('src');
        }
    }

    function actualizar() {
        tarjetones.forEach((tarjeton) => {
            tarjeton.querySelectorAll('.card').forEach((tarjeta) => {
                tarjeta.classList.toggle('selected', tarjeta.querySelector('input').checked);
            });
        });

        const elegida = elegidaEn(tarjetones[paso]);
        boton.disabled = enviado || (enRevision() ? enPausa : !elegida);
        boton.textContent = textoDelBoton();
        eleccion.hidden = enRevision();
        eleccion.textContent = elegida ? `Tu elección: ${elegida.dataset.nombre}` : 'Toca una opción para elegir';
        // La foto ayuda a comprobar la elección a quien todavía no lee.
        mostrarFoto(fotoEleccion, elegida);
        if (anterior) {
            anterior.hidden = paso === 0 || corrigiendo || enRevision();
        }
    }

    function llenarRevision() {
        revision.querySelectorAll('[data-revision]').forEach((fila, i) => {
            const elegida = elegidaEn(tarjetones[i]);
            const numero = elegida.closest('.card').querySelector('.numero')?.lastChild.textContent;
            fila.querySelector('[data-elegida]').textContent = (numero ? `${numero}. ` : '') + elegida.dataset.nombre;
            mostrarFoto(fila.querySelector('img'), elegida);
        });
    }

    function irA(nuevo) {
        paso = nuevo;
        pasos.forEach((seccion, i) => { seccion.hidden = i !== paso; });
        if (enRevision()) {
            corrigiendo = false;
            llenarRevision();
            enPausa = true;
            setTimeout(() => { enPausa = false; actualizar(); }, PAUSA_REVISION);
        }
        actualizar();
        // tarjetonAccesible.js deja de leer el tarjetón anterior.
        document.dispatchEvent(new Event('tarjeton:paso'));
    }

    // El foco va al título: el lector de pantalla anuncia el cargo y el teclado sigue desde ahí.
    function cambiarA(nuevo) {
        irA(nuevo);
        window.scrollTo(0, 0);
        pasos[paso].querySelector('.tarjeton-cargo').focus({ preventScroll: true });
    }

    formulario.addEventListener('change', actualizar);

    formulario.addEventListener('submit', (evento) => {
        // Un segundo toque no vuelve a enviar el voto.
        if (enviado || (revision && !enRevision()) || enPausa) {
            evento.preventDefault();
            if (!enviado && !enRevision() && elegidaEn(tarjetones[paso])) {
                cambiarA(corrigiendo ? tarjetones.length : paso + 1);
            }
            return;
        }
        enviado = true;
        actualizar();
    });

    if (revision) {
        // El navegador exigiría también las opciones de los tarjetones que aún no se ven.
        formulario.noValidate = true;
        anterior.addEventListener('click', () => cambiarA(paso - 1));
        revision.querySelectorAll('[data-revision]').forEach((fila, i) => {
            fila.querySelector('button').addEventListener('click', () => {
                corrigiendo = true;
                cambiarA(i);
            });
        });
    }

    // Si se vuelve con el botón «atrás», la página no debe quedar bloqueada.
    window.addEventListener('pageshow', () => {
        enviado = false;
        if (revision) {
            corrigiendo = false;
            irA(0);
        } else {
            actualizar();
        }
    });
})();
