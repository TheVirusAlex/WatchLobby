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