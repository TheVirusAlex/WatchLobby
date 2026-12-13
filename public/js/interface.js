'use strict';

const userSearchForm = document.getElementById('user-search-form');
if(userSearchForm){
    const userSearchInput = userSearchForm.querySelector('input[name="search"]');
    const userSuggestions = document.getElementById('user-suggestions');
    let suggestionTimer;
    let suggestionRequest;

    const closeSuggestions = () => {
        userSuggestions.replaceChildren();
        userSuggestions.hidden = true;
        userSearchInput.setAttribute('aria-expanded', 'false');
    };

    const renderSuggestions = (users) => {
        userSuggestions.replaceChildren();
        users.forEach((user) => {
            const option = document.createElement('a');
            option.className = 'user-suggestion';
            option.href = '/user?id=' + encodeURIComponent(user.id);
            option.setAttribute('role', 'option');

            const avatar = document.createElement('img');
            avatar.src = user.avatar ?
                '/uploads/avatars/' + encodeURIComponent(user.avatar) :
                '/images/icons/profile.svg';
            avatar.alt = '';
            avatar.loading = 'lazy';

            const login = document.createElement('span');
            login.textContent = user.login;
            option.append(avatar, login);
            userSuggestions.append(option);
        });

        userSuggestions.hidden = users.length === 0;
        userSearchInput.setAttribute('aria-expanded', String(users.length > 0));
    };

    const loadSuggestions = async (query) => {
        suggestionRequest?.abort();
        suggestionRequest = new AbortController();

        try {
            const url = '/user/suggestions?search=' + encodeURIComponent(query);
            const response = await fetch(url, {
                signal: suggestionRequest.signal
            });
            if(!response.ok) throw new Error('Suggestion request failed');
            renderSuggestions(await response.json());
        }catch (error){
            if(error.name !== 'AbortError') closeSuggestions();
        }
    };

    userSearchInput.addEventListener('input', () => {
        clearTimeout(suggestionTimer);
        suggestionRequest?.abort();

        const value = userSearchInput.value.trim();
        if(!value.startsWith('@') || value.slice(1).trim() === ''){
            closeSuggestions();
            return;
        }

        suggestionTimer = setTimeout(() => loadSuggestions(value.slice(1).trim()), 200);
    });

    userSearchInput.addEventListener('keydown', (event) => {
        if(event.key === 'ArrowDown' && !userSuggestions.hidden){
            event.preventDefault();
            userSuggestions.querySelector('a')?.focus();
        }else if(event.key === 'Escape'){
            closeSuggestions();
        }
    });

    userSuggestions.addEventListener('keydown', (event) => {
        if(event.key === 'Escape'){
            closeSuggestions();
            userSearchInput.focus();
        }else if(event.key === 'ArrowUp' && event.target === userSuggestions.querySelector('a')){
            event.preventDefault();
            userSearchInput.focus();
        }
    });

    document.addEventListener('pointerdown', (event) => {
        if(!userSearchForm.contains(event.target)) closeSuggestions();
    });
}

const menuBtn = document.querySelector('.menu-toggle');
if(menuBtn){
    const menu = document.getElementById('header-navigation');
    menuBtn.closest('.header').classList.add('js-menu');
    menuBtn.addEventListener('click', () => {
        const opened = menu.classList.toggle('open');
        menuBtn.setAttribute('aria-expanded', String(opened));
    });
    document.addEventListener('keydown', (event) => {
        if(event.key === 'Escape' && menu.classList.contains('open')){
            menu.classList.remove('open');
            menuBtn.setAttribute('aria-expanded', 'false');
            menuBtn.focus();
        }
    });
}

document.querySelectorAll('[data-toggle]').forEach((input) => {
    const block = document.getElementById(input.dataset.toggle);
    const update = () => {
        block.hidden = !input.checked;
        block.querySelectorAll('input').forEach((field) => {
            field.disabled = !input.checked;
            field.required = input.checked;
        });
    };
    input.addEventListener('change', update);
    update();
});

const paymentBtn = document.querySelector('[data-test-payment]');
if(paymentBtn){
    paymentBtn.addEventListener('click', () => {
        document.getElementById('payment-result').textContent =
            'Тест завершён. Реальная оплата и изменение подписки не выполнялись.';
    });
}

// Меню профиля: мышь, касание и клавиатура
document.querySelectorAll('.header-profile-user[aria-controls]').forEach((button) => {
    const container = button.closest('.header-user-nav');
    const dropdown = document.getElementById(button.getAttribute('aria-controls'));
    const hover = window.matchMedia('(hover: hover) and (pointer: fine)');
    const setOpen = (opened) => {
        container.classList.toggle('profile-open', opened);
        button.setAttribute('aria-expanded', String(opened));
    };
    const isOpen = () => button.getAttribute('aria-expanded') === 'true';
    container.addEventListener('pointerenter', (event) => {
        if(hover.matches && event.pointerType === 'mouse') setOpen(true);
    });
    container.addEventListener('pointerleave', (event) => {
        if(hover.matches && event.pointerType === 'mouse' && !dropdown.contains(document.activeElement))
            setOpen(false);
    });
    button.addEventListener('click', (event) => {
        if(hover.matches && event.detail > 0 && event.pointerType !== 'touch' && event.pointerType !== 'pen')
            setOpen(true);
        else setOpen(!isOpen());
    });
    container.addEventListener('focusout', (event) => {
        if(!container.contains(event.relatedTarget)) setOpen(false);
    });
    document.addEventListener('pointerdown', (event) => {
        if(!container.contains(event.target)) setOpen(false);
    });
    container.addEventListener('keydown', (event) => {
        if(event.key === 'Escape' && isOpen()){
            setOpen(false);
            button.focus();
        }
    });
});

// Модальные окна администрирования.
const openModeration = (dialog, trigger) => {
    dialog.trigger = trigger;
    dialog.querySelector('[data-dialog-mode]').textContent = 'Решение сохраняется на сервере.';
    dialog.showModal();
};
document.querySelectorAll('.wl-dialog').forEach((dialog) => {
    dialog.querySelectorAll('[data-dialog-close]').forEach((button) => {
        button.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('close', () => dialog.trigger?.focus());
});

const reportDialog = document.getElementById('report-review-dialog');
if(reportDialog){
    const form = reportDialog.querySelector('form');
    const statusSelect = form.elements.status;
    const setLink = (selector, url) => {
        const link = form.querySelector(selector);
        link.hidden = !url;
        if(url) link.href = url;
        else link.removeAttribute('href');
    };
    document.querySelectorAll('[data-report-review]').forEach((button) => {
        button.addEventListener('click', () => {
            const status = button.closest('[data-moderation-row]').querySelector('.admin-status').dataset.status;
            form.reset();
            form.elements.report_id.value = button.dataset.id;
            form.querySelector('[data-report-target]').textContent = button.dataset.target;
            form.querySelector('[data-report-reason]').textContent = button.dataset.reason || 'Не указана';
            form.querySelector('[data-report-description]').textContent = button.dataset.description ||
                'Текст жалобы не передан.';
            form.elements.moderator_note.value = button.dataset.note;
            setLink('[data-report-target-link]', button.dataset.url);
            setLink('[data-report-room-link]', button.dataset.roomUrl);
            // Не подменяем неизвестный статус на «Новую» жалобу.
            statusSelect.querySelector('[data-unknown-status]')?.remove();
            const option = Array.from(statusSelect.options).find((item) => item.textContent === status);
            if(option) statusSelect.value = option.value;
            else {
                const unknown = new Option(status || 'Выберите статус', '');
                unknown.disabled = true;
                unknown.dataset.unknownStatus = '1';
                statusSelect.add(unknown, 0);
                statusSelect.value = '';
            }
            openModeration(reportDialog, button);
        });
    });
}

// Общие диалоги: настройка приватности и управление аккаунтом.
document.querySelectorAll('[data-open-dialog]').forEach(button => {
    const dialog = document.getElementById(button.dataset.openDialog);
    if(!dialog) return;
    button.addEventListener('click', () => {
        dialog.trigger = button;
        dialog.showModal();
    });
});

document.querySelectorAll('.admin-account-panel').forEach(panel => {
    const sections = [...panel.querySelectorAll('.admin-action-item')];
    sections.forEach(section => {
        section.addEventListener('toggle', () => {
            if(section.open) sections.forEach(other => {
                if(other !== section) other.open = false;
            });
        });
    });
    panel.closest('dialog')?.addEventListener('close', () => {
        sections.forEach(section => section.open = false);
    });
});
