(() => {
    const root = document.getElementById('watch-room');
    if(!root) return;
    const video = document.getElementById('room-video');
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
    let dragging = false;
    let socket, joined = false, moderator = false, owner = false, self = 0;
    let state = null, stateAt = 0, heartbeat, retry, fatal = false;
    let members = [], history = [], moderationSnapshot = "";
    const send = data => {
        if(socket?.readyState === WebSocket.OPEN) socket.send(JSON.stringify(data));
    };
    const setStatus = text => status.textContent = text;
    const action = (name, id) => send({type:'moderate', action:name, id});
    function button(text, name, id){
        const btn = document.createElement('button');
        btn.type = 'button'; btn.className = 'base-btn secondary-btn'; btn.textContent = text;
        btn.onclick = () => action(name, id);
        return btn;
    }
    function updatePlayerPermissions(){
        const canControl = joined && moderator;
        root.dataset.canControlVideo = String(canControl);
        play.disabled = seek.disabled = !canControl;
        play.title = seek.title = canControl ? '' : 'Управление доступно владельцу и модераторам';
        video.controls = false;
        if(!canControl) dragging = false;
    }
    function setPermissions(data){
        owner = !!data.owner; moderator = !!data.moderator;
        updatePlayerPermissions();
        if(!moderator) applyState(true);
        document.getElementById('room-moderation').hidden = !moderator;
        if(!moderator) moderationSnapshot='';
        renderMembers(); renderHistory();
    }
    function renderMembers(){
        const list = document.getElementById('room-participants');
        list.replaceChildren();
        document.getElementById('participant-count').textContent = `(${members.length})`;
        for(const member of members){
            const item = document.createElement('li'); item.className = 'participant-row';
            const name = document.createElement('span'); name.className = 'participant-name';
            name.textContent = member.login + (member.id === self ? ' (вы)' : '') + (member.role === 'owner' ? ' · владелец' : member.role === 'moderator' ? ' · модератор' : '') + (member.muted ? ' · мут' : '');
            item.append(name);
            if(moderator && member.id !== self && member.role !== 'owner' && (owner || member.role !== 'moderator')){
                const select = document.createElement('select'); select.className = 'base-input';
                const choices = [['','Действие'],['kick','Кик'],[member.muted?'unmute':'mute',member.muted?'Снять мут':'Мут 5 мин'],['tempban','Бан 10 мин'],['ban','Бан']];
                if(owner) choices.push([member.role==='moderator'?'member':'moderator',member.role==='moderator'?'Снять роль':'Модератор']);
                for(const [value,label] of choices){ const opt = document.createElement('option'); opt.value=value; opt.textContent=label; select.append(opt); }
                select.onchange = () => { if(select.value) action(select.value,member.id); select.value=''; };
                item.append(select);
            }
            list.append(item);
        }
    }
    function renderModeration(data){
        const snapshot=JSON.stringify(data);
        if(snapshot===moderationSnapshot) return;
        moderationSnapshot=snapshot;
        for(const [key, id, label, command] of [['pending','room-pending','Одобрить','approve'],['banned','room-banned','Разбанить','unban']]){
            const list = document.getElementById(id); list.replaceChildren();
            for(const member of data[key] || []){
                const item = document.createElement('li'); item.append(document.createTextNode(member.login + ' '),button(label,command,Number(member.id)));
                if(key==='pending') item.append(button('Бан','ban',Number(member.id)));
                list.append(item);
            }
        }
    }
    function renderHistory(){
        messages.replaceChildren();
        for(const message of history){
            const item = document.createElement('div'); item.className='chat-message';
            const name=document.createElement('strong'); name.textContent=message.login;
            const text=document.createElement('p'); text.textContent=message.text;
            item.append(name,text);
            if(moderator) item.append(button('Удалить','delete_message',Number(message.id)));
            messages.append(item);
        }
        messages.scrollTop=messages.scrollHeight;
    }
    function target(){
        if(!state) return 0;
        return Math.min(Number.isFinite(video.duration)?video.duration:Infinity, state.position + (state.playing?(performance.now()-stateAt)/1000:0));
    }
    function applyState(force=false){
        if(!joined || !state || video.readyState<1) return;
        if(!video.seeking && Math.abs(video.currentTime-target()) > (force?0.15:1.2)) video.currentTime=target();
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
        play.textContent=state.playing?'Пауза':'Воспроизвести';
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
    seek.addEventListener('change',()=>{dragging=false;command(Number(seek.value),!!state?.playing);});
    function format(seconds){
        seconds=Math.max(0,Math.floor(seconds||0));
        return [Math.floor(seconds/60),seconds%60].map(v=>String(v).padStart(2,'0')).join(':');
    }
    function updateTime(){
        if(Number.isFinite(video.duration))seek.max=video.duration;
        if(!dragging)seek.value=video.currentTime||0;
        time.textContent=format(video.currentTime)+' / '+format(Number.isFinite(video.duration)?video.duration:0);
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
    video.addEventListener('loadedmetadata',()=>{updateTime();applyState(true);});
    video.addEventListener('ended',()=>{if(moderator && state?.playing)command(video.duration,false);});
    video.addEventListener('error',()=>videoStatus.textContent='Видео недоступно или формат не поддерживается браузером.');
    document.getElementById('room-volume').addEventListener('input',e=>video.volume=Number(e.target.value));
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
        fullscreen.textContent = (document.fullscreenElement === player || document.webkitFullscreenElement === player) ? 'Выйти из полноэкранного режима' : 'На весь экран';
    }
    document.addEventListener('fullscreenchange',updateFullscreen);
    document.addEventListener('webkitfullscreenchange',updateFullscreen);
    enable.addEventListener('click',()=>{if(state?.playing){video.play().then(()=>{enable.hidden=true;}).catch(()=>{});applyState(true);}});
    if(invite){
        invite.value=new URL(invite.value,location.origin).href;
        document.getElementById('copy-room-invite').onclick=async()=>{ try{await navigator.clipboard.writeText(invite.value);}catch(e){invite.select();} };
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
                        joined=true;self=Number(data.self);history=data.history||[];setPermissions(data);input.disabled=false;form.querySelector('button').disabled=false;
                        if(!video.getAttribute('src') && data.video_url) video.src=data.video_url;
                        setStatus('Подключено');break;
                    case 'state':state=data;stateAt=performance.now();applyState();break;
                    case 'members':{const next=data.members||[];if(JSON.stringify(members)!==JSON.stringify(next)){members=next;renderMembers();}break;}
                    case 'permissions':setPermissions(data);break;
                    case 'moderation':renderModeration(data);break;
                    case 'chat':history.push(data.message);if(history.length>100)history.shift();renderHistory();setStatus('Подключено');break;
                    case 'delete_message':history=history.filter(item=>Number(item.id)!==Number(data.id));renderHistory();break;
                    case 'error':setStatus(data.error);break;
                    case 'fatal':fatal=true;joined=false;state=null;updatePlayerPermissions();enable.hidden=true;setStatus(data.error);video.pause();video.removeAttribute('src');video.load();break;
                }
            };
            socket.onclose=()=>{
                joined=false;state=null;clearInterval(heartbeat);input.disabled=true;form.querySelector('button').disabled=true;updatePlayerPermissions();video.pause();enable.hidden=true;
                if(!fatal){setStatus('Соединение потеряно. Переподключение…');retry=setTimeout(connect,3000);}
            };
        }catch(e){setStatus(e.message);if(!fatal)retry=setTimeout(connect,3000);}
    }
    window.addEventListener('pagehide',()=>{fatal=true;clearTimeout(retry);socket?.close();});
    window.addEventListener('pageshow',e=>{if(e.persisted){fatal=false;connect();}});
    updatePlayerPermissions();
    connect();
})();
