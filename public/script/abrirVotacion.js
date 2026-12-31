document.addEventListener('DOMContentLoaded', () => {
    const fechaCierre = document.getElementById('fechaCierre').dataset.fecha;
    const countDownDate = new Date(fechaCierre).getTime();
    const demoElement = document.getElementById("demo");

    function updateCountdown() {
        const now = new Date().getTime();
        const distance = countDownDate - now;
        const days = Math.floor(distance / (1000 * 60 * 60 * 24));
        const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
        const seconds = Math.floor((distance % (1000 * 60)) / 1000);

        const hora = [hours, minutes, seconds].map((n) => String(n).padStart(2, '0')).join(':');

        if (days === 0) {
            demoElement.textContent = `${hora}`;
        }else if (days === 1) {
            demoElement.textContent = `${days} Día, ${hora}`;
        }else {
            demoElement.textContent = `${days} Días, ${hora}`;
        }


        if (distance < 0) {
            clearInterval(countdownTimer);
            demoElement.textContent = 'La votación está por abrir…';
            // Unos segundos al azar, para que no entren todos los equipos a la vez.
            setTimeout(() => window.location.reload(), 1000 + Math.random() * 4000);
        }
    }

    // Update the countdown every 1 second
    const countdownTimer = setInterval(updateCountdown, 1000);
});
