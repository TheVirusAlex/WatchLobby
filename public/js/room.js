(() => {
    const root = document.getElementById('watch-room');
    if(!root) return;
    const video = new RoomMedia(
        document.getElementById('room-video'),
        document.getElementById('external-player'),
        document.getElementById('external-notice'),
        document.getElementById('load-external-player'),
        root.dataset.driveKey
    );
    const player = document.getElementById('room-player');
    const fullscreen = document.getElementById('room-fullscreen');
    const status = document.getElementById('socket-status');
    const videoStatus = document.getElementById('room-video-status');
    const enable = document.getElementById('enable-playback');
    const form = document.getElementById('room-chat');
    const input = document.getElementById('chat-input');
    const messages = document.getElementById('chat-messages');
    const invite = document.getElementById('room-invite');
    const play = document.getElementById('room-play');
    const seek = document.getElementById('room-seek');
    const time = document.getElementById('room-time');
    const volume = document.getElementById('room-volume');
    const syncStatus = document.getElementById('sync-status');
    const tabs = Array.from(root.querySelectorAll('[role="tab"]'));
    const moderationTab = document.getElementById('room-tab-moderation');
    const pendingCount = document.getElementById('room-pending-count');
    const panels = tabs.map(tab => document.getElementById(tab.getAttribute('aria-controls')));

    function selectTab(tab, focus = false){
        if(!tab || tab.hidden) return;
        tabs.forEach((item, i) => {
            const selected = item === tab;
            item.setAttribute('aria-selected', String(selected));
            item.tabIndex = selected ? 0 : -1;
            panels[i].hidden = !selected;
        });
        if(tab.id === 'room-tab-chat') messages.scrollTop = messages.scrollHeight;
        if(focus) tab.focus();
    }
    tabs.forEach(tab => {
        tab.addEventListener('click', () => selectTab(tab));
        tab.addEventListener('keydown', event => {
            const visible = tabs.filter(item => !item.hidden);
            const index = visible.indexOf(tab);
            let next;
            if(event.key === 'ArrowRight') next = visible[(index + 1) % visible.length];
            else if(event.key === 'ArrowLeft') next = visible[(index + visible.length - 1) % visible.length];
            else if(event.key === 'Home') next = visible[0];
            else if(event.key === 'End') next = visible[visible.length - 1];
            else return;
            event.preventDefault();
            selectTab(next, true);
        });
    });

    function updateRange(range){
        const min = Number(range.min),
            max = Number(range.max);
        const percent = max > min ? Math.max(0, Math.min(100, (Number(range.value) - min) / (max - min) * 100)) : 0;
        range.style.setProperty('--room-progress', percent + '%');
    }

    function avatar(person){
        const item = document.createElement('img');
        item.className = 'room-avatar';
        item.alt = '';
        const fallback = '/images/icons/profile.svg';
        item.src = person.avatar ? '/uploads/avatars/' + encodeURIComponent(person.avatar) : fallback;
        item.addEventListener('error', () => {
            item.src = fallback;
        }, {
            once: true
        });
        return item;
    }

    function setPlayIcon(playing){
        play.dataset.playing = String(playing);
        play.setAttribute('aria-label', playing ? 'Пауза' : 'Воспроизвести');
    }
    let dragging = false;
    let socket, joined = false,
        moderator = false,
        owner = false,
        self = 0;
    let state = null,
        stateAt = 0,
        heartbeat, retry, fatal = false;
    let revision = 0,
        externalSample = null,
        stableSamples = 0,
        lastLocalAction = 0,
        pendingSource = '',
        externalReady = false;
    let observedSource = '',
        sourceSamples = 0;
    const loadExternal = document.getElementById('load-external-player');
    const forgetExternal = document.getElementById('forget-external-player');
    const localConsent = new Map();
    const consentLifetime = 180 * 86400 * 1000;

    function consentKey(){
        if(!joined || !Number.isSafeInteger(self) || self <= 0 || !['youtube', 'vk', 'drive'].includes(video.provider))
            return null;
        return `wl:player-consent:v1:${root.dataset.roomId}:${self}:${video.provider}`;
    }

    function hasConsent(){
        const key = consentKey();
        if(!key) return false;
        try {
            const expires = Number(localStorage.getItem(key));
            if(expires > Date.now()) return true;
            if(expires) localStorage.removeItem(key);
        }catch (_){
            /* Хранилище браузера может быть отключено. */ }
        return (localConsent.get(key) || 0) > Date.now();
    }

    function rememberConsent(){
        const key = consentKey();
        if(!key) return;
        const expires = Date.now() + consentLifetime;
        localConsent.set(key, expires);
        try {
            localStorage.setItem(key, String(expires));
        }catch (_){
            /* Резервное хранение только на текущей странице. */ }
    }

    function activateRemembered(){
        const accepted = hasConsent();
        forgetExternal.hidden = !accepted;
        externalFullscreen.hidden = !accepted || !video.embedded;
        if(!accepted || !video.source) return;
        if(video.embedded && !video.ready) mediaWait(true);
        video.activate();
    }

    function revokeConsent(){
        const key = consentKey();
        if(!key) return;
        localConsent.delete(key);
        try {
            localStorage.removeItem(key);
        }catch (_){
            /* Постоянное хранилище недоступно. */ }
        const provider = video.provider,
            source = video.source;
        video.clear();
        video.configure(provider, source);
        resetExternal();
        enable.hidden = true;
        mediaWait(false);
        updatePlayerPermissions();
        videoStatus.textContent = 'Внешний плеер отключён';
    }

    function mediaWait(waiting){
        if(joined && root.dataset.inspection !== '1') send({
            type: waiting ? 'media_wait' : 'media_ready',
            revision
        });
    }
    const controls = player.querySelector('.room-player-controls');
    const sourceLabel = document.getElementById('room-source-label');
    const sourceForm = document.getElementById('room-source-form');

    function resetExternal(){
        externalSample = null;
        stableSamples = 0;
        externalReady = false;
        pendingSource = '';
        observedSource = '';
        sourceSamples = 0;
        lastLocalAction = performance.now();
    }
    const sourceToggle = document.getElementById('room-source-toggle');
    const externalFullscreen = document.getElementById('room-external-fullscreen');
    const toast = document.getElementById('room-fullscreen-toast');
    let toastTimer;
    const toastToggle = document.getElementById('room-toast-toggle');
    let toastEnabled = true;
    toastToggle.addEventListener('click', () => {
        toastEnabled = !toastEnabled;
        toastToggle.setAttribute('aria-pressed', String(toastEnabled));
        if(!toastEnabled) hideChatToast();
    });
    let sourceFormProvider = '';

    function closeSourceForm(){
        sourceForm.hidden = true;
        sourceToggle.setAttribute('aria-expanded', 'false');
    }
    sourceToggle.addEventListener('click', () => {
        if(!joined || !moderator || !video.embedded) return;
        if(!sourceForm.hidden){
            closeSourceForm();
            return;
        }
        sourceForm.hidden = false;
        sourceToggle.setAttribute('aria-expanded', 'true');
        sourceForm.elements.source.focus();
    });

    function updateSource(){
        controls.hidden = video.embedded;
        player.classList.toggle('has-external-embed', video.embedded);
        if(video.embedded) player.querySelector('.room-source-toolbar').append(toast);
        else player.querySelector('.room-video-frame').append(toast);
        sourceLabel.textContent = ({
            direct: 'Прямая ссылка',
            youtube: 'YouTube',
            vk: 'VK Видео',
            drive: 'Google Диск'
        })[video.provider] || '';
        document.getElementById('room-ad-notice').hidden = !video.embedded;
        document.getElementById('room-vk-source-hint').hidden = video.provider !== 'vk';
        forgetExternal.hidden = !hasConsent();
        externalFullscreen.hidden = !video.embedded || !hasConsent();
        sourceToggle.hidden = !(video.embedded && moderator && joined);
        if(sourceToggle.hidden || sourceFormProvider !== video.provider) closeSourceForm();
        sourceFormProvider = video.provider;
    }

    function inRoomFullscreen(){
        return document.fullscreenElement === player || document.webkitFullscreenElement === player;
    }

    function hideChatToast(){
        clearTimeout(toastTimer);
        toast.hidden = true;
    }

    function showChatToast(message){
        if(!toastEnabled || !inRoomFullscreen()) return;
        clearTimeout(toastTimer);
        toast.querySelector('strong').textContent = message.login || 'Участник';
        toast.querySelector('span').textContent = message.text || '';
        toast.hidden = false;
        toastTimer = setTimeout(hideChatToast, 4000);
    }
    sourceForm.addEventListener('submit', event => {
        event.preventDefault();
        if(!joined || !moderator) return;
        send({
            type: 'source',
            url: sourceForm.elements.source.value.trim(),
            revision
        });
    });
    let members = [],
        history = [],
        moderationSnapshot = "",
        inspectors = 0;
    const send = data => {
        if(socket?.readyState === WebSocket.OPEN) socket.send(JSON.stringify(data));
    };
    const setStatus = text => {
        status.textContent = text;
        root.dataset.connection = text === 'Подключено' ? 'connected' : 'error';
    };
    const action = (name, id) => {
        if(joined && moderator) send({
            type: 'moderate',
            action: name,
            id
        });
    };

    function button(text, name, id){
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'base-btn secondary-btn';
        btn.textContent = text;
        btn.onclick = () => action(name, id);
        return btn;
    }

    function updatePlayerPermissions(){
        const canControl = joined && moderator;
        root.dataset.canControlVideo = String(canControl);
        const mediaReady = video.provider === 'direct' || video.readyState >= 1;
        play.disabled = seek.disabled = !canControl || !mediaReady;
        play.title = seek.title = canControl ? '' : 'Управление доступно владельцу и модераторам';
        video.controls = false;
        updateSource();
        syncStatus.textContent = canControl ? 'Вы управляете общим просмотром' :
            'Управление доступно владельцу и модераторам.';
        if(!joined) setPlayIcon(false);
        if(!canControl) dragging = false;
    }

    function setPermissions(data){
        owner = !!data.owner;
        moderator = !!data.moderator;
        updatePlayerPermissions();
        if(!moderator) applyState(true);
        updateModerationVisibility();
        renderMembers();
        renderHistory();
    }

    function updateModerationVisibility(){
        const allowed = joined && moderator;
        if(!allowed && moderationTab.getAttribute('aria-selected') === 'true') selectTab(tabs[0], document.activeElement === moderationTab || panels[2].contains(document.activeElement));
        moderationTab.hidden = !allowed;
        if(!allowed){
            moderationSnapshot = '';
            document.getElementById('room-pending').replaceChildren();
            document.getElementById('room-banned').replaceChildren();
            pendingCount.hidden = true;
        }
    }

    function renderMembers(){
        const list = document.getElementById('room-participants');
        list.replaceChildren();
        document.getElementById('participant-count').textContent = `(${members.length})`;
        document.getElementById('room-inspector-count').textContent = inspectors ?
            `Административная проверка: ${inspectors}` : '';
        for(const member of members){
            const item = document.createElement('li');
            item.className = 'participant-row';
            const info = document.createElement('div');
            info.className = 'room-member-info';
            const name = document.createElement('span');
            name.className = 'participant-name';
            const role = document.createElement('span');
            role.className = 'room-member-role';
            name.textContent = member.login + (Number(member.id) === self ? ' (вы)' : '');
            role.textContent = (member.role === 'owner' ? 'Владелец' : member.role === 'moderator' ? 'Модератор' :
                'Участник') + (member.muted ? ' · Мут' : '');
            if(member.role === 'owner') role.classList.add('is-owner');
            info.append(name, role);
            item.append(avatar(member), info);
            if(joined && moderator && Number(member.id) !== self && member.role !== 'owner' && (owner || member.role !==
                    'moderator')){
                const select = document.createElement('select');
                select.className = 'base-input room-member-action';
                select.setAttribute('aria-label', 'Действие для ' + member.login);
                const choices = [
                    ['', 'Действие'],
                    ['kick', 'Кик'],
                    [member.muted ? 'unmute' : 'mute', member.muted ? 'Снять мут' : 'Мут 5 мин'],
                    ['tempban', 'Бан 10 мин'],
                    ['ban', 'Бан']
                ];
                if(owner) choices.push([member.role === 'moderator' ? 'member' : 'moderator', member.role ===
                    'moderator' ? 'Снять роль' : 'Модератор'
                ]);
                for(const [value, label] of choices){
                    const opt = document.createElement('option');
                    opt.value = value;
                    opt.textContent = label;
                    select.append(opt);
                }
                select.onchange = () => {
                    if(select.value) action(select.value, member.id);
                    select.value = '';
                };
                item.append(select);
            }
            if(joined && Number(member.id) !== self){
                const report = document.createElement('a');
                report.textContent = 'Жалоба';
                report.className = 'moderation-link';
                report.href = '/report?' + new URLSearchParams({
                    target_type: 'member',
                    room_id: root.dataset.roomId,
                    member_id: member.id
                });
                item.append(report);
            }
            list.append(item);
        }
    }

    function renderModeration(data){
        if(!joined || !moderator) return;
        const snapshot = JSON.stringify(data);
        if(snapshot === moderationSnapshot) return;
        moderationSnapshot = snapshot;
        const count = (data.pending || []).length;
        pendingCount.textContent = String(count);
        pendingCount.hidden = !count;
        for(const [key, id, label, command] of [
                ['pending', 'room-pending', 'Одобрить', 'approve'],
                ['banned', 'room-banned', 'Разбанить', 'unban']
            ]){
            const list = document.getElementById(id);
            list.replaceChildren();
            for(const member of data[key] || []){
                const item = document.createElement('li');
                item.className = 'room-moderation-row';
                const name = document.createElement('span');
                name.className = 'room-member-info';
                name.textContent = member.login;
                const actions = document.createElement('div');
                actions.className = 'room-moderation-actions';
                actions.append(button(label, command, Number(member.id)));
                if(key === 'pending'){
                    const ban = button('Бан', 'ban', Number(member.id));
                    ban.classList.add('room-danger');
                    actions.append(ban);
                }
                item.append(avatar(member), name, actions);
                list.append(item);
            }
        }
    }

    function chatItem(message){
        const item = document.createElement('div');
        item.className = 'chat-message';
        const body = document.createElement('div');
        body.className = 'room-message-body';
        const name = document.createElement('strong');
        name.textContent = message.login;
        const text = document.createElement('p');
        text.textContent = message.text;
        body.append(name, text);
        item.append(avatar(message), body);
        if(joined && moderator){
            const remove = button('Удалить', 'delete_message', Number(message.id));
            remove.classList.add('room-delete-message');
            remove.title = 'Удалить сообщение';
            remove.setAttribute('aria-label', 'Удалить сообщение от ' + message.login);
            const icon = document.createElement('span');
            icon.className = 'wl-icon room-icon';
            icon.style.setProperty('--wl-icon', 'url(/images/icons/delete-message.svg)');
            icon.setAttribute('aria-hidden', 'true');
            remove.replaceChildren(icon);
            item.append(remove);
        }
        return item;
    }

    function renderHistory(message){
        const nearBottom = messages.scrollHeight - messages.scrollTop - messages.clientHeight < 60;
        const previousTop = messages.scrollTop;
        if(message){
            messages.append(chatItem(message));
            if(messages.childElementCount > 100) messages.firstElementChild.remove();
        }else {
            messages.replaceChildren(...history.map(chatItem));
        }
        messages.scrollTop = nearBottom ? messages.scrollHeight : previousTop;
    }

    function target(){
        if(!state) return 0;
        return Math.min(Number.isFinite(video.duration) ? video.duration : Infinity, state.position + (state.playing ? (
            performance.now() - stateAt) / 1000 : 0));
    }

    function applyState(force = false){
        if(!joined || !state || video.readyState < 1) return;
        if(video.embedded){
            // Нативные элементы управления отслеживаем отдельно. Не перематываем до устойчивого воспроизведения.
            if(video.ad || video.buffering || !externalReady || pendingSource) return;
            if(performance.now() - lastLocalAction < 1800) return;
            const position = target();
            if(Math.abs(video.currentTime - position) > 3){
                lastLocalAction = performance.now();
                video.currentTime = position;
                externalSample = null;
            }
            if(state.playing && video.paused && !video.ended){
                lastLocalAction = performance.now();
                video.play().catch(() => {});
                externalSample = null;
            }
            if(!state.playing && !video.paused){
                lastLocalAction = performance.now();
                video.pause();
                externalSample = null;
            }
            if(!state.waiting) videoStatus.textContent = state.playing ? 'Воспроизведение синхронизировано' : 'Пауза';
            return;
        }
        if(!video.seeking && Math.abs(video.currentTime - target()) > (video.embedded ? 3 : (force ? 0.15 : 1.2))) video.currentTime = target();
        if(video.playbackRate !== 1) video.playbackRate = 1;
        if(state.playing){
            if(video.paused && !(video.ended && Number.isFinite(video.duration) && target() >= video.duration - 0.15)){
                video.play().then(() => {
                    enable.hidden = true;
                }).catch(() => {
                    if(joined && state?.playing){
                        enable.hidden = false;
                        videoStatus.textContent = 'Нажмите для разрешения автовоспроизведения';
                    }
                });
            }
        }else {
            video.pause();
            enable.hidden = true;
        }
        setPlayIcon(state.playing);
        if(!video.paused || !state.playing) videoStatus.textContent = state.playing ? 'Воспроизведение синхронизировано' :
            'Пауза';
    }

    function command(position, playing){
        if(!joined || !moderator || !state) return;
        send({
            type: 'video',
            revision,
            position,
            playing,
            duration: Number.isFinite(video.duration) ? video.duration : null
        });
    }
    play.addEventListener('click', () => {
        if(!state || !joined || !moderator) return;
        let position = target();
        if(!state.playing && Number.isFinite(video.duration) && position >= video.duration - 0.1) position = 0;
        const playing = !state.playing;
        if(playing){
            video.play().catch(() => {});
        }else {
            video.pause();
        }
        command(position, playing);
    });
    seek.addEventListener('pointerdown', () => {
        if(joined && moderator) dragging = true;
    });
    seek.addEventListener('pointercancel', () => dragging = false);
    seek.addEventListener('input', () => updateRange(seek));
    seek.addEventListener('change', () => {
        dragging = false;
        updateRange(seek);
        command(Number(seek.value), !!state?.playing);
    });

    function format(seconds){
        seconds = Math.max(0, Math.floor(seconds || 0));
        return [Math.floor(seconds / 60), seconds % 60].map(v => String(v).padStart(2, '0')).join(':');
    }

    function updateTime(){
        if(Number.isFinite(video.duration)) seek.max = video.duration;
        if(!dragging) seek.value = video.currentTime || 0;
        time.textContent = format(video.currentTime) + ' / ' + format(Number.isFinite(video.duration) ? video.duration :
            0);
        updateRange(seek);
    }
    // Встроенные действия браузера не должны изменять состояние зрителя.
    video.addEventListener('play', () => {
        if(!video.embedded && (!joined || !state || (!moderator && !state.playing))) video.pause();
    });
    video.addEventListener('pause', () => {
        if(!video.embedded && joined && !moderator && state?.playing && !video.ended) applyState();
    });

    function restoreViewerPosition(){
        if(video.embedded || !joined || moderator || !state || video.readyState < 1) return;
        const position = target();
        if(Math.abs(video.currentTime - position) > 0.25) video.currentTime = position;
    }
    video.addEventListener('seeking', restoreViewerPosition);
    video.addEventListener('seeked', restoreViewerPosition);
    video.addEventListener('ratechange', () => {
        if(video.playbackRate !== 1) video.playbackRate = 1;
    });
    video.addEventListener('timeupdate', () => {
        updateTime();
        if(!video.embedded || !joined || !state || video.ad || video.buffering || video.readyState < 1) return;
        const now = performance.now();
        const actual = video.contentUrl;
        if(!actual) return;
        if(actual !== video.source){
            if(observedSource !== actual){
                observedSource = actual;
                sourceSamples = 1;
                return;
            }
            if(++sourceSamples < 3) return;
            if(moderator){
                if(pendingSource !== actual){
                    pendingSource = actual;
                    send({
                        type: 'source',
                        url: actual,
                        revision
                    });
                }
            }else {
                // Возвращаемся к актуальному видео, не передавая зрителю управление.
                const provider = video.provider,
                    source = video.source;
                video.clear();
                video.configure(provider, source);
                resetExternal();
                activateRemembered();
            }
            return;
        }
        observedSource = '';
        sourceSamples = 0;
        if(pendingSource) return;
        const sample = {
            at: now,
            position: video.currentTime,
            playing: !video.paused && !video.ended
        };
        const previous = externalSample;
        externalSample = sample;
        if(!previous) return;
        const delta = sample.position - previous.position;
        const elapsed = (now - previous.at) / 1000;
        if(sample.playing && previous.playing && delta > 0 && Math.abs(delta - elapsed) < 1.1) stableSamples++;
        else if(!sample.playing || Math.abs(delta - elapsed) > 1.1) stableSamples = 0;
        // YouTube не предоставляет надёжный признак рекламы. Это приближённая проверка, а не детектор рекламы.
        if(!externalReady && stableSamples >= 3){
            externalReady = true;
            mediaWait(false);
            if(moderator && !state.playing && !state.waiting) command(state.position, true);
            else applyState();
            return;
        }
        if(!externalReady){
            if((state.playing || state.waiting) && video.paused && !video.ended && now - lastLocalAction > 2500){
                lastLocalAction = now;
                video.play().catch(() => {});
            }
            return;
        }
        if(moderator && !state.waiting && now - lastLocalAction > 1800 && (sample.playing !== previous.playing ||
                (elapsed < 2 && Math.abs(delta - (previous.playing ? elapsed : 0)) > 2.5))){
            lastLocalAction = now;
            command(sample.position, sample.playing);
        }else if(!moderator || now - lastLocalAction > 1800) applyState();
    });
    video.addEventListener('adstart', () => {
        resetExternal();
        mediaWait(true);
        videoStatus.textContent = 'Реклама сторонней платформы';
    });
    video.addEventListener('adend', () => {
        resetExternal();
        videoStatus.textContent = 'Восстановление синхронизации…';
    });
    video.addEventListener('loadedmetadata', () => {
        updatePlayerPermissions();
        updateTime();
        applyState(true);
    });
    video.addEventListener('ended', () => {
        if(moderator && state?.playing && (!video.embedded || (externalReady && !video.ad && video.contentUrl ===
                video.source))) command(video.duration, false);
    });
    video.addEventListener('error', () => {
        updatePlayerPermissions();
        mediaWait(false);
        window.WLClientError?.('player', video.provider);
        videoStatus.textContent = 'Видео или API недоступны. Проверьте разрешение на встраивание и формат файла.';
    });
    video.addEventListener('autoplayblocked', () => {
        enable.hidden = false;
        videoStatus.textContent = 'Нажмите для разрешения воспроизведения';
    });
    volume.addEventListener('input', () => {
        video.volume = Number(volume.value);
        updateRange(volume);
    });
    updateRange(volume);
    updateRange(seek);
    // В полноэкранном режиме оставляем собственные элементы управления.
    // Нативный fullscreen самого video может показать кнопки браузера.
    const fullscreenSupported = (player.requestFullscreen && document.fullscreenEnabled !== false) ||
        (player.webkitRequestFullscreen && document.webkitFullscreenEnabled !== false);
    if(!fullscreenSupported){
        fullscreen.disabled = true;
        fullscreen.title = 'Браузер не поддерживает полноэкранный режим общего плеера';
    }
    const toggleFullscreen = async () => {
        try {
            if(document.fullscreenElement || document.webkitFullscreenElement){
                if(document.exitFullscreen) await document.exitFullscreen();
                else if(document.webkitExitFullscreen) document.webkitExitFullscreen();
            }else if(player.requestFullscreen && document.fullscreenEnabled !== false){
                await player.requestFullscreen();
            }else if(player.webkitRequestFullscreen){
                player.webkitRequestFullscreen();
            }
        }catch (e){
            videoStatus.textContent = 'Не удалось открыть полноэкранный режим.';
        }
    };
    fullscreen.addEventListener('click', toggleFullscreen);
    externalFullscreen.addEventListener('click', toggleFullscreen);
    externalFullscreen.disabled = !fullscreenSupported;

    function updateFullscreen(){
        const expanded = document.fullscreenElement === player || document.webkitFullscreenElement === player;
        fullscreen.dataset.expanded = String(expanded);
        externalFullscreen.setAttribute('aria-label', expanded ? 'Выйти из полноэкранного режима' : 'На весь экран');
        if(!expanded) hideChatToast();
        const label = expanded ? 'Выйти из полноэкранного режима' : 'На весь экран';
        fullscreen.setAttribute('aria-label', label);
        fullscreen.title = label;
    }
    document.addEventListener('fullscreenchange', updateFullscreen);
    document.addEventListener('webkitfullscreenchange', updateFullscreen);
    enable.addEventListener('click', () => {
        if(state?.playing){
            video.play().then(() => {
                enable.hidden = true;
            }).catch(() => {});
            applyState(true);
        }
    });
    if(invite){
        invite.value = new URL(invite.value, location.origin).href;
        const label = document.getElementById('room-invite-label');
        const feedback = document.getElementById('room-invite-status');
        let copyTimer;
        document.getElementById('copy-room-invite').onclick = async () => {
            clearTimeout(copyTimer);
            try {
                await navigator.clipboard.writeText(invite.value);
                invite.hidden = true;
                label.textContent = 'Ссылка скопирована';
                feedback.textContent = 'Ссылка скопирована';
            }catch (e){
                invite.hidden = false;
                invite.focus();
                invite.select();
                label.textContent = 'Скопировать ссылку';
                feedback.textContent = 'Скопируйте выделенную ссылку вручную';
            }
            copyTimer = setTimeout(() => {
                label.textContent = 'Пригласить друзей';
            }, 2200);
        };
    }
    form.addEventListener('submit', e => {
        e.preventDefault();
        if(!joined) return;
        const text = input.value.trim();
        if(text){
            send({
                type: 'chat',
                text
            });
            input.value = '';
        }
    });
    let generation = 0;

    async function connect(){
        const current = ++generation;
        clearTimeout(retry);
        try {
            const response = await fetch('/room/ticket', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: new URLSearchParams({
                    room_id: root.dataset.roomId,
                    inspect: root.dataset.inspection,
                    _csrf_token: root.dataset.csrf
                }),
                credentials: 'same-origin',
                cache: 'no-store'
            });
            if(current !== generation) return;
            if(!response.ok){
                fatal = [401, 403, 404].includes(response.status);
                const failure = await response.json().catch(() => ({}));
                throw Error(failure.error || 'Не удалось получить доступ к комнате.');
            }
            const data = await response.json();
            if(current !== generation) return;
            const scheme = location.protocol === 'https:' ? 'wss:' : 'ws:';
            socket = new WebSocket(`${scheme}//${location.host}/ws/`);
            socket.onopen = () => {
                if(current !== generation) return;
                send({
                    type: 'join',
                    ticket: data.ticket
                });
                heartbeat = setInterval(() => send({
                    type: 'ping'
                }), 10000);
            };
            socket.onmessage = e => {
                if(current !== generation) return;
                let data;
                try {
                    data = JSON.parse(e.data);
                }catch {
                    return;
                }
                switch(data.type){
                    case 'joined':
                        joined = true;
                        self = Number(data.self);
                        history = data.history || [];
                        setPermissions(data);
                        messages.scrollTop = messages.scrollHeight;
                        input.disabled = !!data.inspection;
                        form.querySelector('button').disabled = !!data.inspection;
                        revision = Number(data.revision || 0);
                        resetExternal();
                        if(data.video_url) video.configure(data.video_provider || 'direct', data.video_url);
                        activateRemembered();
                        updatePlayerPermissions();
                        setStatus('Подключено');
                        break;
                    case 'state':
                        if(Number(data.revision || 0) !== revision || (data.video_url && data.video_url !== video.source)){
                            revision = Number(data.revision || 0);
                            closeSourceForm();
                            resetExternal();
                            video.replaceSource(data.video_provider || 'direct', data.video_url);
                            activateRemembered();
                            updatePlayerPermissions();
                        }
                        state = data;
                        stateAt = performance.now();
                        if(state.waiting) videoStatus.textContent =
                            'Ожидание готовности участников (до 60 секунд)';
                        applyState();
                        break;
                    case 'members': {
                        const next = data.members || [],
                            count = Number(data.inspectors || 0);
                        if(JSON.stringify(members) !== JSON.stringify(next) || inspectors !== count){
                            members = next;
                            inspectors = count;
                            renderMembers();
                        }
                        break;
                    }
                    case 'permissions':
                        setPermissions(data);
                        break;
                    case 'moderation':
                        renderModeration(data);
                        break;
                    case 'chat':
                        showChatToast(data.message);
                        history.push(data.message);
                        if(history.length > 100) history.shift();
                        renderHistory(data.message);
                        setStatus('Подключено');
                        break;
                    case 'delete_message':
                        history = history.filter(item => Number(item.id) !== Number(data.id));
                        renderHistory();
                        break;
                    case 'error':
                        pendingSource = '';
                        setStatus(data.error);
                        break;
                    case 'fatal':
                        fatal = true;
                        joined = false;
                        state = null;
                        updatePlayerPermissions();
                        updateModerationVisibility();
                        renderMembers();
                        renderHistory();
                        input.disabled = true;
                        form.querySelector('button').disabled = true;
                        enable.hidden = true;
                        setStatus(data.error);
                        video.clear();
                        break;
                }
            };
            socket.onclose = () => {
                if(current !== generation) return;
                joined = false;
                state = null;
                clearInterval(heartbeat);
                input.disabled = true;
                form.querySelector('button').disabled = true;
                updatePlayerPermissions();
                updateModerationVisibility();
                renderMembers();
                renderHistory();
                if(video.provider !== 'direct') video.clear();
                else video.pause();
                enable.hidden = true;
                if(!fatal){
                    setStatus('Соединение потеряно. Переподключение…');
                    retry = setTimeout(connect, 3000);
                }
            };
        }catch (e){
            if(current !== generation) return;
            setStatus(e.message);
            if(!fatal) retry = setTimeout(connect, 3000);
        }
    }
    window.addEventListener('pagehide', () => {
        generation++;
        fatal = true;
        joined = false;
        clearInterval(heartbeat);
        clearTimeout(retry);
        socket?.close();
        video.clear();
    });
    window.addEventListener('pageshow', e => {
        if(e.persisted){
            fatal = false;
            connect();
        }
    });
    loadExternal.addEventListener('click', () => {
        if(!consentKey()) return;
        rememberConsent();
        activateRemembered();
    });
    forgetExternal.addEventListener('click', () => {
        if(window.confirm('Отключить внешний плеер в этом браузере?')) revokeConsent();
    });
    updatePlayerPermissions();
    connect();
})();
