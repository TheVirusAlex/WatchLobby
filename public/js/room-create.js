(() => {
    const form = document.querySelector('.room-form');

    if(!form) return;

    const access = form.querySelectorAll('[name="accessPublic"]');
    const passwordOption = form.querySelector('[name="passwordEnabled"]');
    const passwordField = form.querySelector('[name="password"]');
    const passwordBlock = document.getElementById('room-password');
    const passwordHint = document.getElementById('room-password-hint');

    function updateRoomPassword(){
        const selectedAccess = form.querySelector('[name="accessPublic"]:checked');
        const publicRoom = selectedAccess && selectedAccess.value === 'True';

        if(publicRoom) passwordOption.checked = false;

        passwordOption.disabled = !!publicRoom;
        passwordField.disabled = !passwordOption.checked || !!publicRoom;
        passwordField.required = !passwordField.disabled;
        passwordBlock.hidden = passwordField.disabled;
        passwordHint.textContent = publicRoom ?
            'Доступно только для приватных комнат' :
            'Дополнительная защита комнаты';
    }

    access.forEach(input => input.addEventListener('change', updateRoomPassword));
    passwordOption.addEventListener('change', updateRoomPassword);
    updateRoomPassword();

    // Выбор и предпросмотр обложки

    const cover = document.getElementById('roomCover');
    const dropZone = document.getElementById('room-cover-drop');
    const placeholder = document.getElementById('room-cover-placeholder');
    const preview = document.getElementById('room-cover-preview');
    const replace = document.getElementById('room-cover-replace');
    const selection = document.getElementById('room-cover-selection');
    const filename = document.getElementById('room-cover-filename');
    const remove = document.getElementById('room-cover-remove');
    const error = document.getElementById('room-cover-error');

    const imageTypes = ['image/jpeg', 'image/png', 'image/webp'];
    let previewUrl = '';
    let dragDepth = 0;

    function validCover(file){
        if(!file) return false;

        // Некоторые ОС не сообщают MIME-тип выбранного файла.
        return imageTypes.includes(file.type) || (!file.type && /\.(jpe?g|png|webp)$/i.test(file.name));
    }

    function showError(message = ''){
        error.textContent = message;
        error.hidden = !message;
    }

    function clearPreview(){
        preview.onload = null;
        preview.onerror = null;
        preview.removeAttribute('src');

        if(previewUrl){
            URL.revokeObjectURL(previewUrl);
            previewUrl = '';
        }

        preview.hidden = true;
        replace.hidden = true;
        placeholder.hidden = false;
        selection.hidden = true;
        filename.textContent = '';
    }

    function updateCover(){
        clearPreview();
        showError();

        const file = cover.files[0];

        if(!file) return;

        if(!validCover(file)){
            cover.value = '';
            showError('Выберите изображение в формате JPG, PNG или WebP.');
            return;
        }

        filename.textContent = file.name;
        selection.hidden = false;

        try {
            previewUrl = URL.createObjectURL(file);

            preview.onload = () => {
                placeholder.hidden = true;
                preview.hidden = false;
                replace.hidden = false;
            };

            preview.onerror = () => {
                showError('Не удалось показать предпросмотр. Можно заменить выбранный файл.');
            };

            preview.src = previewUrl;
        }catch (error){
            showError('Предпросмотр недоступен в этом браузере. Файл выбран.');
        }
    }

    cover.addEventListener('change', updateCover);

    remove.addEventListener('click', () => {
        cover.value = '';
        updateCover();
        cover.focus();
    });

    // Перетаскивание файла в нативное поле формы

    function hasFiles(event){
        return event.dataTransfer && Array.from(event.dataTransfer.types || []).includes('Files');
    }

    dropZone.addEventListener('dragenter', event => {
        if(!hasFiles(event)) return;

        event.preventDefault();
        dragDepth++;
        dropZone.classList.add('is-dragover');
    });

    dropZone.addEventListener('dragover', event => {
        if(!hasFiles(event)) return;

        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
        dropZone.classList.add('is-dragover');
    });

    dropZone.addEventListener('dragleave', () => {
        dragDepth = Math.max(0, dragDepth - 1);

        if(!dragDepth) dropZone.classList.remove('is-dragover');
    });

    dropZone.addEventListener('drop', event => {
        event.preventDefault();
        dragDepth = 0;
        dropZone.classList.remove('is-dragover');

        const files = event.dataTransfer && event.dataTransfer.files;

        if(!files || !files.length) return;

        if(files.length !== 1){
            showError('Перетащите только одно изображение.');
            return;
        }

        if(!validCover(files[0])){
            showError('Выберите изображение в формате JPG, PNG или WebP.');
            return;
        }

        try {
            cover.files = files;

            if(cover.files.length !== 1) throw new Error('FileList unavailable');

            updateCover();
        }catch (error){
            showError('Перетаскивание недоступно в этом браузере. Нажмите на область загрузки и выберите файл.');
        }
    });

    form.addEventListener('reset', () => {
        // Событие reset вызывается до сброса полей браузером.
        setTimeout(() => {
            updateRoomPassword();
            updateCover();
        }, 0);
    });

    window.addEventListener('pageshow', () => {
        updateRoomPassword();
        updateCover();
    });

    updateCover();
})();
