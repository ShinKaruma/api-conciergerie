(() => {
    const link = document.getElementById('android-download');
    const countdown = document.getElementById('download-countdown');
    const seconds = document.getElementById('download-seconds');
    const status = document.getElementById('download-status');
    const startsAt = performance.now() + 5000;

    function updateCountdown() {
        seconds.textContent = Math.max(1, Math.ceil((startsAt - performance.now()) / 1000));
    }

    link.addEventListener('click', () => {
        window.clearTimeout(automatic);
        window.clearInterval(ticks);
        countdown.hidden = true;
        link.textContent = 'Relancer le téléchargement';
        status.textContent = 'Téléchargement demandé. Si le navigateur le bloque, utilisez le bouton pour réessayer.';
    });

    countdown.hidden = false;
    const ticks = window.setInterval(updateCountdown, 250);
    const automatic = window.setTimeout(() => link.click(), 5000);
})();
