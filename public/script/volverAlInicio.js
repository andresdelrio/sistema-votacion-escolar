// Vuelve al inicio a los 5 segundos, para el siguiente votante.
window.addEventListener('load', () => {
    const inicio = document.querySelector('[data-volver]').href;
    setTimeout(() => window.location.replace(inicio), 5000);
});
