const btn = document.getElementById("loadAvatarBtn");
const input = document.getElementById("loadAvatarInput");
const avatarPreview = document.getElementById('avatar-preview');
const hiddenToken = document.getElementById("avatar-temp-token");

const avatarsDirPath = "/uploads/avatars/temp/";


const ALLOWED = ['image/jpeg', "image/png", "image/webp"];

const MAX_BYTES = 5 * 1024 * 1024;

btn.addEventListener("click", () => input.click());

input.addEventListener('change', async () => {
    const file = input.files[0];

    if(!file)
        return;

    if(!file.type.startsWith('image/')) {
        alert("Можно загружать только изображения");
        return;
    }

    const oldAvatarSrc = avatarPreview.src;
    avatarPreview.src = URL.createObjectURL(file);

    const formData = new FormData(document.getElementById('profile-edit-form'));

    formData.append('avatar', file);

    const res = await fetch('editprofile/upload', {
        method: 'POST',
        body: formData,
    });

    if(!res.ok){
        avatarPreview.src = oldAvatarSrc;
        const err = await res.json();
        alert(err.error || "Ошибка загрузки");
        return;
    }
    
    const data = await res.json();

    currentToken = data.token;
    hiddenToken.value = data.token;

    avatarPreview.src = avatarsDirPath + data.url;

});