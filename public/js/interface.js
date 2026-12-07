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
            avatar.src = user.avatar
                ? '/uploads/avatars/' + encodeURIComponent(user.avatar)
                : '/images/icons/profile.svg';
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

        try{
            const url = '/user/suggestions?search=' + encodeURIComponent(query);
            const response = await fetch(url, {signal: suggestionRequest.signal});
            if(!response.ok) throw new Error('Suggestion request failed');
            renderSuggestions(await response.json());
        }catch(error){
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
        document.getElementById('payment-result').textContent = 'Тест завершён. Реальная оплата и изменение подписки не выполнялись.';
    });
}

const chatForm = document.querySelector('[data-demo-chat]');
if(chatForm){
    chatForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const input = document.getElementById('chat-input');
        const message = input.value.trim();
        if(!message) return;
        const messages = document.getElementById('chat-messages');
        messages.querySelector('.chat-empty')?.remove();
        const item = document.createElement('p');
        item.className = 'chat-message';
        item.textContent = 'Вы: ' + message;
        messages.append(item);
        messages.scrollTop = messages.scrollHeight;
        input.value = '';
        input.focus();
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
        if(hover.matches && event.pointerType === 'mouse' && !dropdown.contains(document.activeElement)) setOpen(false);
    });
    button.addEventListener('click', (event) => {
        if(hover.matches && event.detail > 0 && event.pointerType !== 'touch' && event.pointerType !== 'pen') setOpen(true);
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

// Модальные окна администрирования. До подключения backend формы не отправляют POST.
const moderationResult = document.querySelector('[data-moderation-result]');
const openModeration = (dialog, trigger) => {
    dialog.trigger = trigger;
    dialog.querySelector('[data-dialog-mode]').textContent = trigger.closest('[data-moderation-row]').dataset.demo === '1'
        ? 'Демо-режим: изменения только на этой странице.'
        : 'Предпросмотр формы: серверная обработка ещё не подключена.';
    dialog.showModal();
};
const finishModeration = (dialog, message) => {
    dialog.close();
    if(moderationResult) moderationResult.textContent = message;
};
const setStatus = (status, value) => {
    status.dataset.status = value;
    status.textContent = value;
};
document.querySelectorAll('.admin-dialog').forEach((dialog) => {
    dialog.querySelectorAll('[data-dialog-close]').forEach((button) => {
        button.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('close', () => dialog.trigger?.focus());
});

const roomDialog = document.getElementById('room-moderation-dialog');
if(roomDialog){
    const form = roomDialog.querySelector('form');
    const reason = form.elements.ban_reason;
    const confirm = form.querySelector('[data-room-confirm]');
    document.querySelectorAll('[data-room-moderation]').forEach((button) => {
        button.addEventListener('click', () => {
            const banned = button.dataset.banned === '1';
            form.reset();
            form.elements.room_id.value = button.dataset.id;
            form.elements.action.value = banned ? 'unban' : 'ban';
            roomDialog.querySelector('h2').textContent = banned ? 'Разблокировка комнаты' : 'Блокировка комнаты';
            form.querySelector('[data-room-subject]').textContent = '#' + button.dataset.id + ' · ' + button.dataset.name;
            form.querySelector('[data-ban-field]').hidden = banned;
            form.querySelector('[data-unban-field]').hidden = !banned;
            form.querySelector('[data-current-reason]').textContent = button.dataset.reason || 'Причина не указана';
            reason.disabled = banned;
            reason.required = !banned;
            reason.setCustomValidity('');
            confirm.textContent = banned ? 'Разблокировать' : 'Заблокировать';
            confirm.classList.toggle('danger-btn', !banned);
            openModeration(roomDialog, button);
        });
    });
    reason.addEventListener('input', () => reason.setCustomValidity(''));
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const button = roomDialog.trigger;
        const row = button.closest('[data-moderation-row]');
        const ban = form.elements.action.value === 'ban';
        if(ban && !reason.value.trim()){
            reason.setCustomValidity('Укажите причину блокировки.');
            reason.reportValidity();
            return;
        }
        if(row.dataset.demo !== '1'){
            finishModeration(roomDialog, 'Форма проверена. Изменения не отправлены на сервер.');
            return;
        }
        const status = row.querySelector('.admin-status');
        if(ban) button.dataset.previousStatus = status.dataset.status;
        setStatus(status, ban ? 'Заблокирована' : button.dataset.previousStatus);
        button.dataset.banned = ban ? '1' : '0';
        button.dataset.reason = ban ? reason.value.trim() : '';
        button.textContent = ban ? 'Разблокировать' : 'Заблокировать';
        button.classList.toggle('danger-btn', !ban);
        button.classList.toggle('admin-secondary-btn', ban);
        finishModeration(roomDialog, 'Демо: комната #' + button.dataset.id + (ban ? ' заблокирована.' : ' разблокирована.'));
    });
}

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
            form.querySelector('[data-report-description]').textContent = button.dataset.description || 'Текст жалобы не передан.';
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
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const button = reportDialog.trigger;
        const row = button.closest('[data-moderation-row]');
        if(row.dataset.demo !== '1'){
            finishModeration(reportDialog, 'Форма проверена. Изменения не отправлены на сервер.');
            return;
        }
        setStatus(row.querySelector('.admin-status'), statusSelect.selectedOptions[0].textContent);
        button.dataset.note = form.elements.moderator_note.value.trim();
        finishModeration(reportDialog, 'Демо: статус жалобы #' + button.dataset.id + ' обновлён.');
    });
}

const demoReportForm = document.querySelector('[data-demo-report]');
if(demoReportForm){
    demoReportForm.querySelector('button[type=submit]').disabled = false;
    demoReportForm.addEventListener('submit', (event) => {
        event.preventDefault();
        demoReportForm.querySelector('[data-demo-report-result]').textContent = 'Демо: форма проверена, жалоба не отправлена на сервер.';
    });
}
