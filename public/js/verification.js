(() => {
    const form = document.getElementById('verification-send');
    const caption = document.getElementById('verification-cooldown');
    const button = document.getElementById('verification-send-button');
    const email = document.getElementById('verification-email');

    if(!form || !caption || !button || !email || button.disabled) return;

    const originalEmail = email.value.trim().toLowerCase();
    const end = Date.now() + Number(form.dataset.cooldown) * 1000;

    const update = () => {
        const remaining = Math.max(0, Math.ceil((end - Date.now()) / 1000));
        const sameAddress = email.value.trim().toLowerCase() === originalEmail;
        button.disabled = sameAddress && remaining > 0;
        caption.hidden = !button.disabled;
        if(button.disabled) caption.textContent = `Повторная отправка доступна через ${remaining} сек.`;
        return remaining;
    };

    email.addEventListener('input', update);
    update();
    const timer = setInterval(() => {
        if(update() === 0) clearInterval(timer);
    }, 250);
})();
