const btn = document.getElementById("loadAvatarBtn");
const input = document.getElementById("loadAvatarInput");
const avatarPreview = document.getElementById('avatar-preview');
const hiddenToken = document.getElementById("avatar-temp-token");
const form = document.getElementById('profile-edit-form');

const avatarsDirPath = "/uploads/avatars/temp/";

const ALLOWED = ['image/jpeg', "image/png", "image/webp"];
const MAX_BYTES = 5 * 1024 * 1024;

if(btn && input && avatarPreview && hiddenToken && form){
    btn.addEventListener("click", () => input.click());

    input.addEventListener('change', async () => {
        const file = input.files[0];

        if(!file)
            return;

        if(!ALLOWED.includes(file.type) || file.size > MAX_BYTES){
            alert("Можно загружать только изображения");
            return;
        }

        const oldAvatarSrc = avatarPreview.src;
        const previewUrl = URL.createObjectURL(file);
        avatarPreview.src = previewUrl;

        try {

            const csrfToken = document.querySelector('input[name="_csrf_token"]');

            if(!csrfToken || !csrfToken.value){
                throw new Error("CSRF-токен не найден");
            }

            const formData = new FormData();
            formData.set('avatar', file);
            formData.set('_csrf_token', csrfToken.value);

            const response = await fetch('/editprofile/upload', {
                method: 'POST',
                body: formData,
            });
            const data = await response.json();

            if(!response.ok){
                throw new Error(data.error || "Ошибка загрузки");
            }

            hiddenToken.value = data.token;
            avatarPreview.src = avatarsDirPath + data.url;
            URL.revokeObjectURL(previewUrl);
        }catch (error){
            avatarPreview.src = oldAvatarSrc;
            URL.revokeObjectURL(previewUrl);
            alert(error instanceof Error ? error.message : "Ошибка загрузки");
        }
    });
}
