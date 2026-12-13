(() => {
    const status = document.getElementById('room-waiting');
    if(!status) return;
    async function check(){
        try {
            const response = await fetch('/room/status?id=' + encodeURIComponent(status.dataset.roomId), {
                cache: 'no-store'
            });
            if(!response.ok) throw new Error();
            const data = await response.json();
            if(data.status === 'approved'){
                location.replace('/room?id=' + encodeURIComponent(status.dataset.roomId));
                return;
            }
            if(data.status !== 'pending'){
                status.textContent = 'Вход недоступен.';
                return;
            }
        }catch (_){
            status.textContent = 'Проверка статуса временно недоступна…';
        }
        setTimeout(check, 3000);
    }
    check();
})();
