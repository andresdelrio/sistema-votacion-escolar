// Ayudas del tarjetón: letra grande, alto contraste y lectura en voz alta.
// No se guardan: en un equipo compartido, el siguiente votante empieza con la vista normal.
(() => {
    document.querySelectorAll('[data-ayuda]').forEach((boton) => {
        const aplicar = (activa) => {
            document.documentElement.classList.toggle(boton.dataset.ayuda, activa);
            boton.setAttribute('aria-pressed', activa);
        };
        boton.hidden = false;
        boton.addEventListener('click', () => aplicar(boton.getAttribute('aria-pressed') !== 'true'));
        if (boton.dataset.ayuda === 'alto-contraste' && window.matchMedia('(prefers-contrast: more)').matches) {
            aplicar(true);
        }
    });

    const voz = window.speechSynthesis;
    if (!voz) {
        return;
    }

    const todo = document.querySelector('#escucharTodo');
    const tarjetas = [...document.querySelectorAll('.candidatos .card')];
    const botones = [todo, ...document.querySelectorAll('[data-escuchar]')];
    let vozElegida = null;
    let turno = 0;
    let botonActivo = null;
    // Chrome puede descartar una frase a medias si nadie conserva la referencia.
    let fraseActual = null;

    // Sin una voz en español los nombres no se entienden: los botones quedan ocultos.
    function buscarVoz() {
        const espanolas = voz.getVoices().filter((v) => /^es\b/i.test(v.lang.replace('_', '-')));
        const puntos = (v) => (v.localService ? 10 : 0) + (/^es[-_](CO|MX|US|419)/i.test(v.lang) ? 1 : 0);
        vozElegida = espanolas.sort((a, b) => puntos(b) - puntos(a))[0] ?? null;
        botones.forEach((boton) => { boton.hidden = !vozElegida; });
    }

    function marcar(tarjeta) {
        tarjetas.forEach((t) => t.classList.toggle('leyendo', t === tarjeta));
    }

    function detener() {
        turno++;
        voz.cancel();
        marcar(null);
        botonActivo?.classList.remove('sonando');
        botonActivo = null;
        fraseActual = null;
        todo.textContent = 'Escuchar todo';
    }

    function texto(tarjeta) {
        return ['.numero', '.candidate-name', '.eslogan']
            .map((selector) => tarjeta.querySelector(selector)?.textContent.trim())
            .filter(Boolean)
            .join('. ');
    }

    // Una frase por opción: las voces en línea de Chrome se cortan con textos largos.
    function leer(frases, boton) {
        const repetido = boton === botonActivo;
        detener();
        if (repetido) {
            return;
        }

        const miTurno = turno;
        botonActivo = boton;
        boton.classList.add('sonando');
        if (boton === todo) {
            todo.textContent = 'Detener';
        }

        const siguiente = (i) => {
            if (miTurno !== turno) {
                return;
            }
            if (i >= frases.length) {
                detener();
                return;
            }
            const { tarjeta, dice } = frases[i];
            marcar(tarjeta);
            if (boton === todo) {
                tarjeta?.scrollIntoView({ block: 'nearest' });
            }
            fraseActual = new SpeechSynthesisUtterance(dice);
            fraseActual.voice = vozElegida;
            fraseActual.lang = vozElegida.lang;
            fraseActual.rate = 0.9;
            fraseActual.onend = () => siguiente(i + 1);
            fraseActual.onerror = () => { if (miTurno === turno) { detener(); } };
            voz.speak(fraseActual);
        };
        siguiente(0);
    }

    todo.addEventListener('click', () => leer([
        { dice: 'Estas son las opciones.' },
        ...tarjetas.map((tarjeta) => ({ tarjeta, dice: texto(tarjeta) })),
        { dice: 'Toca la opción que prefieras y después el botón Votar.' },
    ], todo));

    tarjetas.forEach((tarjeta) => {
        const boton = tarjeta.querySelector('[data-escuchar]');
        boton.addEventListener('click', () => leer([{ tarjeta, dice: texto(tarjeta) }], boton));
    });

    // La voz no debe seguir sonando en la pantalla siguiente.
    document.querySelector('#btnVotar').form.addEventListener('submit', detener);
    window.addEventListener('pagehide', detener);

    buscarVoz();
    voz.addEventListener?.('voiceschanged', buscarVoz);
})();
