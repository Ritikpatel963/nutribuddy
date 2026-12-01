(() => {
    const toggle = document.querySelector('[data-broadcast-toggle]');
    const extraVideos = document.getElementById('broadcast-extra-videos');

    if (!toggle || !extraVideos) {
        return;
    }

    toggle.addEventListener('click', () => {
        const expanded = toggle.getAttribute('aria-expanded') === 'true';

        extraVideos.hidden = expanded;
        toggle.setAttribute('aria-expanded', String(!expanded));
        toggle.textContent = expanded ? 'View More' : 'View Less';
    });
})();
