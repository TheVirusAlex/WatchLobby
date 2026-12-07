(() => {
    const root = document.getElementById('watch-room');
    if(!root) return;
    const video = new RoomMedia(document.getElementById('room-video'), document.getElementById('external-player'), document.getElementById('external-notice'), document.getElementById('load-external-player'), root.dataset.driveKey);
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
    function selectTab(tab, focus=false){
        if(!tab || tab.hidden) return;
        tabs.forEach((item,i)=>{
            const selected = item === tab;
            item.setAttribute('aria-selected', String(selected));
            item.tabIndex = selected ? 0 : -1;
            panels[i].hidden = !selected;
        });
        if(tab.id === 'room-tab-chat') messages.scrollTop = messages.scrollHeight;
        if(focus) tab.focus();
    }
    tabs.forEach(tab=>{
        tab.addEventListener('click',()=>selectTab(tab));
        tab.addEventListener('keydown',event=>{
            const visible = tabs.filter(item=>!item.hidden);
            const index = visible.indexOf(tab);
            let next;
            if(event.key==='ArrowRight') next=visible[(index+1)%visible.length];
            else if(event.key==='ArrowLeft') next=visible[(index+visible.length-1)%visible.length];
            else if(event.key==='Home') next=visible[0];
            else if(event.key==='End') next=visible[visible.length-1];
            else return;
            event.preventDefault(); selectTab(next,true);
        });
    });
    function updateRange(range){
        const min=Number(range.min), max=Number(range.max);
        const percent=max>min ? Math.max(0,Math.min(100,(Number(range.value)-min)/(max-min)*100)) : 0;
        range.style.setProperty('--room-progress',percent+'%');
    }
    function avatar(person) {
        const item = document.createElement('img');
        item.className = 'room-avatar';
        item.alt = '';
        const fallback = '/images/icons/profile.svg';
        item.src = person.avatar ? '/uploads/avatars/' + encodeURIComponent(person.avatar) : fallback;
        item.addEventListener('error', () => { item.src = fallback; }, { once: true });
        return item;
    }
    function setPlayIcon(playing){
        play.dataset.playing=String(playing);
        play.setAttribute('aria-label',playing?'Пауза':'Воспроизвести');
    }
    let dragging = false;
    let socket, joined = false, moderator = false, owner = false, self = 0;
    let state = null, stateAt = 0, heartbeat, retry, fatal = false;
    let members = [], history = [], moderationSnapshot = "";
    const send = data => {
        if(socket?.readyState === WebSocket.OPEN) socket.send(JSON.stringify(data));
    };
    const setStatus = text => {
        status.textContent = text;
        root.dataset.connection = text==='Подключено' ? 'connected' : 'error';
    };
    const action = (name, id) => { if(joined && moderator) send({type:'moderate', action:name, id}); };
    function button(text, name, id){
        const btn = document.createElement('button');
        btn.type = 'button'; btn.className = 'base-btn secondary-btn'; btn.textContent = text;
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
        syncStatus.textContent = canControl ? 'Вы управляете общим просмотром' : 'Управление доступно владельцу и модераторам.';
        if(!joined) setPlayIcon(false);
        if(!canControl) dragging = false;
    }
    function setPermissions(data){
        owner = !!data.owner; moderator = !!data.moderator;
        updatePlayerPermissions();
        if(!moderator) applyState(true);
        updateModerationVisibility();
        renderMembers(); renderHistory();
    }
    function updateModerationVisibility(){
        const allowed=joined && moderator;
        if(!allowed && moderationTab.getAttribute('aria-selected')==='true') selectTab(tabs[0],document.activeElement===moderationTab || panels[2].contains(document.activeElement));
        moderationTab.hidden=!allowed;
        if(!allowed){
            moderationSnapshot='';
            document.getElementById('room-pending').replaceChildren();
            document.getElementById('room-banned').replaceChildren();
            pendingCount.hidden=true;
        }
    }
    function renderMembers(){
        const list = document.getElementById('room-participants');
        list.replaceChildren();
        document.getElementById('participant-count').textContent = `(${members.length})`;
        for(const member of members){
            const item = document.createElement('li'); item.className = 'participant-row';
            const info = document.createElement('div'); info.className='room-member-info';
            const name = document.createElement('span'); name.className = 'participant-name';
            const role = document.createElement('span'); role.className = 'room-member-role';
            name.textContent = member.login + (Number(member.id) === self ? ' (вы)' : '');
            role.textContent = (member.role === 'owner' ? 'Владелец' : member.role === 'moderator' ? 'Модератор' : 'Участник') + (member.muted ? ' · Мут' : '');
            if(member.role==='owner') role.classList.add('is-owner');
            info.append(name,role);item.append(avatar(member),info);
            if(joined && moderator && Number(member.id) !== self && member.role !== 'owner' && (owner || member.role !== 'moderator')){
                const select = document.createElement('select'); select.className = 'base-input room-member-action';
                select.setAttribute('aria-label','Действие для '+member.login);
                const choices = [['','Действие'],['kick','Кик'],[member.muted?'unmute':'mute',member.muted?'Снять мут':'Мут 5 мин'],['tempban','Бан 10 мин'],['ban','Бан']];
                if(owner) choices.push([member.role==='moderator'?'member':'moderator',member.role==='moderator'?'Снять роль':'Модератор']);
                for(const [value,label] of choices){ const opt = document.createElement('option'); opt.value=value; opt.textContent=label; select.append(opt); }
                select.onchange = () => { if(select.value) action(select.value,member.id); select.value=''; };
                item.append(select);
            }
            if (joined && Number(member.id) !== self) {
                const report = document.createElement('a');
                report.textContent = 'Жалоба';
                report.className = 'moderation-link';
                report.href = '/report?' + new URLSearchParams({target_type: 'member', room_id: root.dataset.roomId, member_id: member.id});
                item.append(report);
            }
            list.append(item);
        }
    }
    function renderModeration(data){
        if(!joined || !moderator) return;
        const snapshot=JSON.stringify(data);
        if(snapshot===moderationSnapshot) return;
        moderationSnapshot=snapshot;
        const count=(data.pending || []).length;
        pendingCount.textContent=String(count);pendingCount.hidden=!count;
        for(const [key, id, label, command] of [['pending','room-pending','Одобрить','approve'],['banned','room-banned','Разбанить','unban']]){
            const list = document.getElementById(id); list.replaceChildren();
            for(const member of data[key] || []){
                const item = document.createElement('li');item.className='room-moderation-row';
                const name = document.createElement('span');name.className='room-member-info';name.textContent=member.login;
                const actions=document.createElement('div');actions.className='room-moderation-actions';
                actions.append(button(label,command,Number(member.id)));
                if(key==='pending'){
                    const ban=button('Бан','ban',Number(member.id));ban.classList.add('room-danger');actions.append(ban);
                }
                item.append(avatar(member),name,actions);list.append(item);
            }
        }
    }
    function renderHistory(){
        const nearBottom=messages.scrollHeight-messages.scrollTop-messages.clientHeight<60;
        const previousTop=messages.scrollTop;
        messages.replaceChildren();
        for(const message of history){
            const item = document.createElement('div'); item.className='chat-message';
            const body=document.createElement('div');body.className='room-message-body';
            const name=document.createElement('strong'); name.textContent=message.login;
            const text=document.createElement('p'); text.textContent=message.text;
            body.append(name,text);item.append(avatar(message),body);
            if(joined && moderator){
                const remove=button('Удалить','delete_message',Number(message.id));
                remove.classList.add('room-delete-message');remove.title='Удалить сообщение';remove.setAttribute('aria-label','Удалить сообщение от '+message.login);
                // Статическая SVG-иконка; данные пользователя вставляются только через textContent.
                remove.innerHTML='<svg class="room-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6m4-6v6"/></svg>';
                item.append(remove);
            }
            messages.append(item);
        }
        messages.scrollTop=nearBottom ? messages.scrollHeight : previousTop;
    }
    function target(){
        if(!state) return 0;
        return Math.min(Number.isFinite(video.duration)?video.duration:Infinity, state.position + (state.playing?(performance.now()-stateAt)/1000:0));
    }
    function applyState(force=false){
        if(!joined || !state || video.readyState<1) return;
        if(!video.seeking && Math.abs(video.currentTime-target()) > (video.embedded ? 3 : (force?0.15:1.2))) video.currentTime=target();
        if(video.playbackRate !== 1) video.playbackRate = 1;
        if(state.playing){
            if(video.paused && !(video.ended && Number.isFinite(video.duration) && target() >= video.duration - 0.15)){
                video.play().then(()=>{enable.hidden=true;}).catch(()=>{
                    if(joined && state?.playing){enable.hidden=false;videoStatus.textContent='Нажмите для разрешения автовоспроизведения';}
                });
            }
        }else{
            video.pause();enable.hidden=true;
        }
        setPlayIcon(state.playing);
        if(!video.paused || !state.playing) videoStatus.textContent=state.playing?'Воспроизведение синхронизировано':'Пауза';
    }
    function command(position, playing){
        if(!joined || !moderator || !state) return;
        send({type:'video',position,playing,duration:Number.isFinite(video.duration)?video.duration:null});
    }
    play.addEventListener('click',()=>{
        if(!state || !joined || !moderator) return;
        let position=target();
        if(!state.playing && Number.isFinite(video.duration) && position>=video.duration-0.1)position=0;
        const playing=!state.playing;
        if(playing){video.play().catch(()=>{});}else{video.pause();}
        command(position,playing);
    });
    seek.addEventListener('pointerdown',()=>{if(joined && moderator) dragging=true;});
    seek.addEventListener('pointercancel',()=>dragging=false);
    seek.addEventListener('input',()=>updateRange(seek));
    seek.addEventListener('change',()=>{dragging=false;updateRange(seek);command(Number(seek.value),!!state?.playing);});
    function format(seconds){
        seconds=Math.max(0,Math.floor(seconds||0));
        return [Math.floor(seconds/60),seconds%60].map(v=>String(v).padStart(2,'0')).join(':');
    }
    function updateTime(){
        if(Number.isFinite(video.duration))seek.max=video.duration;
        if(!dragging)seek.value=video.currentTime||0;
        time.textContent=format(video.currentTime)+' / '+format(Number.isFinite(video.duration)?video.duration:0);
        updateRange(seek);
    }
    // Встроенные действия браузера не должны изменять состояние зрителя.
    video.addEventListener('play',()=>{
        if(!joined || !state || (!moderator && !state.playing)) video.pause();
    });
    video.addEventListener('pause',()=>{
        if(joined && !moderator && state?.playing && !video.ended) applyState();
    });
    function restoreViewerPosition(){
        if(!joined || moderator || !state || video.readyState<1) return;
        const position = target();
        if(Math.abs(video.currentTime-position)>0.25) video.currentTime=position;
    }
    video.addEventListener('seeking',restoreViewerPosition);
    video.addEventListener('seeked',restoreViewerPosition);
    video.addEventListener('ratechange',()=>{
        if(video.playbackRate !== 1) video.playbackRate = 1;
    });
    video.addEventListener('timeupdate',updateTime);
    video.addEventListener('loadedmetadata', () => {
        updatePlayerPermissions();
        updateTime();
        applyState(true);
    });
    video.addEventListener('ended',()=>{if(moderator && state?.playing && !video.embedded)command(video.duration,false);});
    video.addEventListener('error', () => {
        updatePlayerPermissions();
        videoStatus.textContent = 'Видео или API недоступны. Проверьте разрешение на встраивание и формат файла.';
    });
    video.addEventListener('autoplayblocked', () => { enable.hidden = false; videoStatus.textContent = 'Нажмите для разрешения воспроизведения'; });
    volume.addEventListener('input',()=>{video.volume=Number(volume.value);updateRange(volume);});
    updateRange(volume);updateRange(seek);
    // В полноэкранном режиме оставляем собственные элементы управления.
    // Нативный fullscreen самого video может показать кнопки браузера.
    const fullscreenSupported = (player.requestFullscreen && document.fullscreenEnabled !== false) ||
        (player.webkitRequestFullscreen && document.webkitFullscreenEnabled !== false);
    if(!fullscreenSupported){
        fullscreen.disabled = true;
        fullscreen.title = 'Браузер не поддерживает полноэкранный режим общего плеера';
    }
    fullscreen.addEventListener('click',async()=>{
        try{
            if(document.fullscreenElement || document.webkitFullscreenElement){
                if(document.exitFullscreen) await document.exitFullscreen();
                else if(document.webkitExitFullscreen) document.webkitExitFullscreen();
            }else if(player.requestFullscreen && document.fullscreenEnabled !== false){
                await player.requestFullscreen();
            }else if(player.webkitRequestFullscreen){
                player.webkitRequestFullscreen();
            }
        }catch(e){videoStatus.textContent='Не удалось открыть полноэкранный режим.';}
    });
    function updateFullscreen(){
        const expanded=document.fullscreenElement === player || document.webkitFullscreenElement === player;
        fullscreen.dataset.expanded=String(expanded);
        const label=expanded?'Выйти из полноэкранного режима':'На весь экран';
        fullscreen.setAttribute('aria-label',label);fullscreen.title=label;
    }
    document.addEventListener('fullscreenchange',updateFullscreen);
    document.addEventListener('webkitfullscreenchange',updateFullscreen);
    enable.addEventListener('click',()=>{if(state?.playing){video.play().then(()=>{enable.hidden=true;}).catch(()=>{});applyState(true);}});
    if(invite){
        invite.value=new URL(invite.value,location.origin).href;
        const label=document.getElementById('room-invite-label');
        const feedback=document.getElementById('room-invite-status');
        let copyTimer;
        document.getElementById('copy-room-invite').onclick=async()=>{
            clearTimeout(copyTimer);
            try{
                await navigator.clipboard.writeText(invite.value);
                invite.hidden=true;label.textContent='Ссылка скопирована';feedback.textContent='Ссылка скопирована';
            }catch(e){
                invite.hidden=false;invite.focus();invite.select();
                label.textContent='Скопировать ссылку';feedback.textContent='Скопируйте выделенную ссылку вручную';
            }
            copyTimer=setTimeout(()=>{label.textContent='Пригласить друзей';},2200);
        };
    }
    form.addEventListener('submit',e=>{e.preventDefault();if(!joined)return;const text=input.value.trim();if(text){send({type:'chat',text});input.value='';}});
    async function connect(){
        clearTimeout(retry);
        try{
            const response=await fetch('/room/ticket',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({room_id:root.dataset.roomId,_csrf_token:root.dataset.csrf}),credentials:'same-origin',cache:'no-store'});
            if(!response.ok){fatal=response.status===403;throw Error('Не удалось получить доступ к комнате.');}
            const data=await response.json();
            const scheme=location.protocol==='https:'?'wss:':'ws:';
            socket=new WebSocket(`${scheme}//${location.host}/ws/`);
            socket.onopen=()=>{send({type:'join',ticket:data.ticket});heartbeat=setInterval(()=>send({type:'ping'}),10000);};
            socket.onmessage=e=>{
                let data;try{data=JSON.parse(e.data);}catch{return;}
                switch(data.type){
                    case 'joined':
                        joined=true;self=Number(data.self);history=data.history||[];setPermissions(data);messages.scrollTop=messages.scrollHeight;input.disabled=false;form.querySelector('button').disabled=false;
                        if (data.video_url) video.configure(data.video_provider || 'direct', data.video_url);
                        updatePlayerPermissions();
                        setStatus('Подключено');break;
                    case 'state':state=data;stateAt=performance.now();applyState();break;
                    case 'members':{const next=data.members||[];if(JSON.stringify(members)!==JSON.stringify(next)){members=next;renderMembers();}break;}
                    case 'permissions':setPermissions(data);break;
                    case 'moderation':renderModeration(data);break;
                    case 'chat':history.push(data.message);if(history.length>100)history.shift();renderHistory();setStatus('Подключено');break;
                    case 'delete_message':history=history.filter(item=>Number(item.id)!==Number(data.id));renderHistory();break;
                    case 'error':setStatus(data.error);break;
                    case 'fatal':fatal=true;joined=false;state=null;updatePlayerPermissions();updateModerationVisibility();renderMembers();renderHistory();input.disabled=true;form.querySelector('button').disabled=true;enable.hidden=true;setStatus(data.error);video.clear();break;
                }
            };
            socket.onclose=()=>{
                joined=false;state=null;clearInterval(heartbeat);input.disabled=true;form.querySelector('button').disabled=true;updatePlayerPermissions();updateModerationVisibility();renderMembers();renderHistory();if (video.embedded) video.clear(); else video.pause();enable.hidden=true;
                if(!fatal){setStatus('Соединение потеряно. Переподключение…');retry=setTimeout(connect,3000);}
            };
        }catch(e){setStatus(e.message);if(!fatal)retry=setTimeout(connect,3000);}
    }
    window.addEventListener('pagehide',()=>{fatal=true;clearTimeout(retry);socket?.close();});
    window.addEventListener('pageshow',e=>{if(e.persisted){fatal=false;connect();}});
    updatePlayerPermissions();
    connect();
})();
