    <div class="create-room-divider" aria-hidden="true">
<div class="create_room_block">
    <h1 class="create_room_title">Создание комнаты</h1>
    <h2 class="create_room_subtitle">Соберите друзей и смотрите видео вместе</h2>

    <div class="create_room_details main">
        <div class="create_room_details base_info">
            <p class="create_room_details base_info_title">Основная информация</p>
            <label for="roomName">Название комнаты<span style="color:red">*</span></label>
            <input class="base-input room-name" id="roomName" type="text" placeholder="Например: Смешные видео про котиков"/>

            <label for="roomVideoUrl">Ссылка на видео<span style="color:red">*</span></label>
            <input class="base-input room-url" id="roomVideoUrl" type="text" placeholder="https://www.youtube.com/watch?v=..."/>

            <p class="room_preview">Обложка комнаты</p>
        </div>
        <div style="width:2px;height:550px;background-color:var(--block-border-color)">

        </div>
        <div class="create_room_details access_settings">
            <p class="create_rooms_details settings_title">Настройки доступа</p>
            <div class="create_rooms_details radio_access">
                <label class="base-btn access_select"><input name="accessPublic" type="radio" value="False" checked/>Приватная</label>
                <label class="base-btn access_select"><input name="accessPublic" type="radio" value="True" />Публичная</label>
            </div>
        </div>
    </div>
</div>