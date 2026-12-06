const initWinterSnowfall = () => {
    if (document.body.dataset.snowfall !== 'true') {
        return;
    }

    if (document.querySelector('.winter-snowfall')) {
        return;
    }

    const snowfall = document.createElement('div');
    snowfall.className = 'winter-snowfall';
    snowfall.setAttribute('aria-hidden', 'true');

    const flakeCount = window.matchMedia('(max-width: 600px)').matches ? 22 : 42;

    for (let index = 0; index < flakeCount; index += 1) {
            const flake = document.createElement('span');
            flake.className = 'winter-snowflake';
            flake.style.setProperty('--snow-left', `${(index * 37 + 9) % 100}%`);
            flake.style.setProperty('--snow-size', `${3 + (index % 4)}px`);
            flake.style.setProperty('--snow-opacity', `${0.45 + (index % 5) * 0.1}`);
            flake.style.setProperty('--snow-duration', `${10 + (index % 8)}s`);
            flake.style.setProperty('--snow-delay', `${-((index * 0.9) % 12)}s`);
            flake.style.setProperty('--snow-drift', `${(index % 2 ? 18 : -18)}px`);
            flake.style.setProperty('--snow-reduced-top', `${8 + (index % 92)}vh`);
            snowfall.appendChild(flake);
    }

    document.body.appendChild(snowfall);
};

initWinterSnowfall();

document.querySelectorAll('.header').forEach((header) => {
    const toggle = header.querySelector('.header-menu-toggle');
    if (!toggle) {
        return;
    }

    const menuId = toggle.getAttribute('aria-controls');
    const menu = menuId ? document.getElementById(menuId) : null;
    if (!menu) {
        return;
    }

    const breakpoint = menu.id === 'admin-menu' ? 820 : 900;
    const mobileViewport = window.matchMedia(`(max-width: ${breakpoint}px)`);

    const setMenuOpen = (isOpen) => {
        header.classList.toggle('menu-open', isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
        toggle.setAttribute('aria-label', isOpen ? 'Закрыть меню' : 'Открыть меню');
        if (mobileViewport.matches) {
            menu.toggleAttribute('hidden', !isOpen);
        } else {
            menu.removeAttribute('hidden');
        }
    };

    header.classList.add('menu-ready');
    setMenuOpen(false);

    toggle.addEventListener('click', () => {
        setMenuOpen(toggle.getAttribute('aria-expanded') !== 'true');
    });

    menu.addEventListener('click', (event) => {
        if (event.target.closest('a')) {
            setMenuOpen(false);
        }
    });

    document.addEventListener('click', (event) => {
        if (!header.contains(event.target)) {
            setMenuOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            setMenuOpen(false);
            toggle.focus();
        }
    });

    mobileViewport.addEventListener('change', () => setMenuOpen(false));
});