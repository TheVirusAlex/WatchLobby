(() => {
    const access = document.querySelectorAll('[name="accessPublic"]');
    const passwordOption = document.querySelector('[name="passwordEnabled"]');
    const passwordField = document.querySelector('[name="password"]');
    if(!passwordOption || !passwordField) return;
    function updateRoomPassword(){
        const publicRoom = document.querySelector('[name="accessPublic"]:checked')?.value === 'True';
        if(publicRoom) passwordOption.checked = false;
        passwordOption.disabled = publicRoom;
        passwordField.disabled = !passwordOption.checked || publicRoom;
        passwordField.required = !passwordField.disabled;
        document.getElementById('room-password').hidden = passwordField.disabled;
    }
    access.forEach(input => input.addEventListener('change', updateRoomPassword));
    passwordOption.addEventListener('change', updateRoomPassword);
    updateRoomPassword();

})();
