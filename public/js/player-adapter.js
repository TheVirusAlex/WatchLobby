/* Общий интерфейс плееров комнаты. Внешние плееры сохраняют собственные элементы управления. */
(() => {
    const scripts = new Map();

    function loadScript(url){
        if(!scripts.has(url)){
            scripts.set(url, new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = url;
                script.onload = resolve;
                script.onerror = () => reject(new Error('Не удалось загрузить API плеера.'));
                document.head.append(script);
            }).catch(error => {
                scripts.delete(url);
                throw error;
            }));
        }
        return scripts.get(url);
    }

    class RoomMedia extends EventTarget {
        constructor(native, container, notice, loadButton, driveKey){
            super();
            this.native = native;
            this.container = container;
            this.notice = notice;
            this.loadButton = loadButton;
            this.driveKey = driveKey;
            this.provider = 'direct';
            this.source = '';
            this.ready = false;
            this.ad = false;
            this.generation = 0;
            this.api = null;
            this.loading = false;
            this.lastVolume = 1;
            for(const name of ['play', 'pause', 'seeking', 'seeked', 'ratechange', 'timeupdate', 'loadedmetadata',
                    'ended', 'error'
                ]){
                native.addEventListener(name, () => {
                    if(!this.embedded) this.emit(name);
                });
            }
        }

        emit(name){
            this.dispatchEvent(new Event(name));
        }
        get embedded(){
            return this.provider === 'youtube' || this.provider === 'vk';
        }
        get contentUrl(){
            if(this.provider !== 'youtube' || !this.ready) return this.source;
            try {
                const url = new URL(this.api.getVideoUrl());
                const id = url.searchParams.get('v') || (url.hostname === 'youtu.be' ? url.pathname.slice(1) : '');
                return /^[A-Za-z0-9_-]{11}$/.test(id) ? 'https://www.youtube.com/watch?v=' + id : null;
            }catch (_){
                return null;
            }
        }
        get buffering(){
            return this.embedded && this.ready && (this.provider === 'youtube' ? this.api.getPlayerState() === 3 :
                this.api.getState() === 'buffering');
        }
        get readyState(){
            return this.embedded ? (this.ready && !this.ad ? 1 : 0) : this.native.readyState;
        }
        get duration(){
            return this.embedded ? Number(this.api?.getDuration?.() || NaN) : this.native.duration;
        }
        get currentTime(){
            return this.embedded ? Number(this.api?.getCurrentTime?.() || 0) : this.native.currentTime;
        }
        set currentTime(value){
            if(!this.embedded) this.native.currentTime = value;
            else if(this.ready && !this.ad){
                if(this.provider === 'youtube') this.api.seekTo(value, true);
                else this.api.seek(value);
            }
        }
        get paused(){
            if(!this.embedded) return this.native.paused;
            if(!this.ready) return true;
            return this.provider === 'youtube' ? ![1, 3].includes(this.api.getPlayerState()) : !['playing',
                'buffering'
            ].includes(this.api.getState());
        }
        get ended(){
            return this.embedded ? this.ready && (this.provider === 'youtube' ? this.api.getPlayerState() === 0 : this.api.getState() === 'ended') : this.native.ended;
        }
        get seeking(){
            return !this.embedded && this.native.seeking;
        }
        get playbackRate(){
            return this.embedded ? 1 : this.native.playbackRate;
        }
        set playbackRate(value){
            if(!this.embedded) this.native.playbackRate = value;
        }
        set controls(value){
            this.native.controls = value;
        }
        set volume(value){
            this.lastVolume = value;
            if(!this.embedded) this.native.volume = value;
            else if(this.ready) this.api.setVolume(this.provider === 'youtube' ? value * 100 : value);
        }
        async play(){
            if(!this.embedded) return this.native.play();
            if(!this.ready || this.ad) return;
            if(this.provider === 'youtube') this.api.playVideo();
            else this.api.play();
        }
        pause(){
            if(!this.embedded) this.native.pause();
            else if(this.ready && !this.ad){
                if(this.provider === 'youtube') this.api.pauseVideo();
                else this.api.pause();
            }
        }

        configure(provider, source){
            if(provider === this.provider && source === this.source) return;
            this.clear();
            this.provider = provider;
            this.source = source;
            this.native.hidden = this.embedded;
            this.container.hidden = !this.embedded;
            if(provider === 'direct') this.native.src = source;
            else this.notice.hidden = false;
        }

        replaceSource(provider, source){
            if(provider === this.provider && source === this.source) return;
            if(provider === 'youtube' && this.provider === provider && this.contentUrl === source){
                this.source = source;
                return;
            }
            // Внешний плеер включается только после явного согласия в комнате.
            this.configure(provider, source);
        }

        async activate(){
            if(this.loading || !this.source || this.ready) return;
            this.loading = true;
            this.loadButton.disabled = true;
            const generation = this.generation;
            try {
                if(this.provider === 'drive'){
                    const id = new URL(this.source).pathname.split('/')[3];
                    if(!this.driveKey || !id) throw new Error('Google Drive не настроен.');
                    const url = new URL('https://www.googleapis.com/drive/v3/files/' + encodeURIComponent(id));
                    url.search = new URLSearchParams({
                        alt: 'media',
                        key: this.driveKey
                    });
                    this.native.src = url.href;
                    this.notice.hidden = true;
                    this.ready = true;
                    return;
                }
                await this.createEmbed(generation);
            }catch (error){
                if(generation === this.generation){
                    this.ready = false;
                    this.emit('error');
                    this.notice.hidden = false;
                    this.container.replaceChildren();
                }
            }finally {
                if(generation === this.generation){
                    this.loading = false;
                    this.loadButton.disabled = false;
                }
            }
        }

        async createEmbed(generation){
            const youtube = this.provider === 'youtube';
            await loadScript(youtube ? 'https://www.youtube.com/iframe_api' : 'https://vk.com/js/api/videoplayer.js');
            if(youtube){
                // Скрипт может загрузиться раньше, чем станет доступен YT.Player.
                for(let n = 0; n < 100 && !window.YT?.Player; n++) await new Promise(resolve => setTimeout(resolve,
                    100));
                if(!window.YT?.Player) throw new Error('YouTube API недоступен.');
            }else if(!window.VK?.VideoPlayer) throw new Error('VK API недоступен.');
            if(generation !== this.generation) return;
            const iframe = document.createElement('iframe');
            iframe.title = youtube ? 'YouTube' : 'VK Видео';
            iframe.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
            iframe.allowFullscreen = true;
            iframe.referrerPolicy = 'strict-origin';
            iframe.src = youtube ? 'https://www.youtube-nocookie.com/embed/' + new URL(this.source).searchParams.get(
                'v') + '?' + new URLSearchParams({
                enablejsapi: '1',
                origin: location.origin,
                playsinline: '1',
                controls: '1',
                autoplay: '0'
            }) : this.source;
            this.container.replaceChildren(iframe);
            this.notice.hidden = true;
            const current = () => generation === this.generation;
            const ready = () => {
                if(!current()) return;
                clearTimeout(this.timeout);
                this.ready = true;
                this.emit('loadedmetadata');
            };
            const fail = () => {
                if(!current()) return;
                // Возвращаем кнопку повторной попытки, отключив неисправный внешний iframe.
                const provider = this.provider,
                    source = this.source;
                this.clear();
                this.configure(provider, source);
                this.emit('error');
            };
            this.timeout = setTimeout(fail, 20000);
            if(youtube){
                this.api = new YT.Player(iframe, {
                    events: {
                        onReady: ready,
                        onError: fail,
                        onAutoplayBlocked: () => {
                            if(current()) this.emit('autoplayblocked');
                        },
                        onStateChange: event => {
                            if(current() && event.data === 0) this.emit('ended');
                        },
                    }
                });
            }else {
                this.api = VK.VideoPlayer(iframe);
                this.api.on('inited', ready);
                this.api.on('error', fail);
                this.api.on('ended', () => {
                    if(current() && !this.ad) this.emit('ended');
                });
                this.api.on('adStarted', () => {
                    if(current()){
                        this.ad = true;
                        this.emit('adstart');
                    }
                });
                this.api.on('adCompleted', () => {
                    if(current()){
                        this.ad = false;
                        this.emit('adend');
                    }
                });
            }
            this.poll = setInterval(() => {
                if(current() && this.ready && !this.ad) this.emit('timeupdate');
            }, 500);
        }

        clear(){
            this.generation++;
            clearTimeout(this.timeout);
            clearInterval(this.poll);
            try {
                this.api?.destroy?.();
            }catch (_){
                /* Плеер уже отключён. */ }
            this.api = null;
            this.ready = this.ad = this.loading = false;
            this.source = '';
            this.container.replaceChildren();
            this.container.hidden = true;
            this.notice.hidden = true;
            this.loadButton.disabled = false;
            this.native.hidden = false;
            this.native.pause();
            this.native.removeAttribute('src');
            this.native.load();
        }
    }

    window.RoomMedia = RoomMedia;
})();
