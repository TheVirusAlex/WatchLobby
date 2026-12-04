const header = document.querySelector('.header');
const toggle = header?.querySelector('.header-menu-toggle');
const menu = toggle ? document.getElementById(toggle.getAttribute('aria-controls')) : null;

if (header && toggle && menu) {
    const mobileViewport = window.matchMedia('(max-width: 900px)');

    const setMenuOpen = (isOpen) => {
        header.classList.toggle('menu-open', isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
        toggle.setAttribute('aria-label', isOpen ? 'Закрыть меню' : 'Открыть меню');
    };

    header.classList.add('menu-ready');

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

    mobileViewport.addEventListener('change', (event) => {
        if (!event.matches) {
            setMenuOpen(false);
        }
    });
}

document.querySelectorAll('.header').forEach((header) => {
    if (header.classList.contains('menu-ready')) {
        return;
    }

    const toggle = header.querySelector('.header-menu-toggle');
    const menuId = toggle?.getAttribute('aria-controls');
    const menu = menuId ? document.getElementById(menuId) : null;
    if (!toggle || !menu) {
        return;
    }

    const mobileViewport = window.matchMedia('(max-width: 820px)');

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