(() => {
    const notice = document.getElementById('cookie-notice');
    const csrf = notice?.dataset.csrf;
    document.getElementById('cookie-settings')?.addEventListener('click', () => {
        notice.hidden = !notice.hidden;
    });
    notice?.querySelectorAll('[data-cookie-choice]').forEach(button => button.addEventListener('click', async () => {
        try {
            const response = await fetch('/cookies', {
                method: 'POST',
                body: new URLSearchParams({
                    _csrf_token: csrf,
                    choice: button.dataset.cookieChoice
                })
            });
            if(!response.ok) throw new Error();
            notice.hidden = true;
        }catch (_){
            document.getElementById('cookie-result').textContent = 'Не удалось сохранить настройки.';
        }
    }));
    document.addEventListener('submit', event => {
        if(event.target.matches('[data-confirm-action]') && !window.confirm(event.target.dataset.confirmAction ||
                'Подтвердить действие?')) event.preventDefault();
    });
    document.querySelectorAll('img[data-hide-broken]').forEach(image => {
        image.addEventListener('error', () => {
            image.hidden = true;
        });
        if(image.complete && !image.naturalWidth) image.hidden = true;
    });
    let last = 0;
    window.WLClientError = (kind, provider = '') => {
        if(!csrf || Date.now() - last < 15000) return;
        last = Date.now();
        fetch('/client-error', {
            method: 'POST',
            body: new URLSearchParams({
                _csrf_token: csrf,
                kind,
                provider
            }),
            keepalive: true
        }).catch(() => {});
    };
    window.addEventListener('error', () => window.WLClientError('javascript'));
    window.addEventListener('unhandledrejection', () => window.WLClientError('promise'));
})();
