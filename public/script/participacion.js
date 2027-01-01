// Mientras la votación está abierta, pide de nuevo la página y cambia solo el resumen, sin perder el lugar.
(() => {
    const actual = () => document.getElementById('participacion');

    const programar = () => {
        const segundos = Number(actual().dataset.actualizar);
        if (segundos) {
            setTimeout(actualizar, segundos * 1000);
        }
    };

    const actualizar = async () => {
        if (!document.hidden) {
            try {
                const respuesta = await fetch(window.location.href, { cache: 'no-store', signal: AbortSignal.timeout(15000) });
                const pagina = new DOMParser().parseFromString(await respuesta.text(), 'text/html');
                const nuevo = pagina.getElementById('participacion');
                // Si la sesión venció llega la página de ingreso, que no trae el resumen.
                if (!respuesta.ok || !nuevo) {
                    throw new Error('Sin resumen');
                }
                const enfocado = document.activeElement?.getAttribute('href');
                actual().replaceWith(nuevo);
                if (enfocado) {
                    nuevo.querySelector(`a[href="${CSS.escape(enfocado)}"]`)?.focus({ preventScroll: true });
                }
            } catch {
                actual().querySelector('[data-aviso]')?.removeAttribute('hidden');
            }
        }
        programar();
    };

    programar();
})();
