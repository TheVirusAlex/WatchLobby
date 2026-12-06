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