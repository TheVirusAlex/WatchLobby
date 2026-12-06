<?php $premium = !empty($data['premium']); $limit = $premium ? 10 : 1; $full = (int)($data['room_count'] ?? 0) >= $limit; ?>
<section class="create_room_block">
    <a class="back-text" href="/rooms">← К комнатам</a>
    <h1 class="create_room_title">Создание комнаты</h1>
    <p class="create_room_subtitle">Соберите друзей и смотрите видео вместе</p>
    <p class="tariff-banner"><?= $premium ? 'Premium · до 10 комнат, до 10 участников, публичные комнаты' : 'Free · 1 приватная комната' ?> <a href="/premium">Тарифы →</a></p>
    <?php if ($full): ?>
        <div class="empty-block"><h2>Достигнут лимит комнат</h2><p>Удалите неиспользуемую комнату или измените тариф.</p><a class="base-btn action-btn" href="/premium">Посмотреть тарифы</a></div>
    <?php else: ?>
    <form action="/createroom" method="POST" enctype="multipart/form-data" class="room-form">
        <div class="create_room_details main">
            <fieldset class="create_room_details base_info">
                <legend>Основная информация</legend>
                <label for="roomName">Название комнаты <span class="required">*</span></label>
                <input class="base-input room-name" name="roomName" id="roomName" type="text" placeholder="Например: Вечер кино" required>
                <label for="roomVideoUrl">Ссылка на видео <span class="required">*</span></label>
                <input class="base-input room-url" name="roomVideoUrl" id="roomVideoUrl" type="url" placeholder="https://www.youtube.com/watch?v=..." required>
                <label for="roomCover">Обложка комнаты</label>
                <div class="upload-block"><span aria-hidden="true">↑</span><input type="file" id="roomCover" name="cover" accept="image/jpeg,image/png,image/webp"><small>JPG, PNG или WebP</small></div>
            </fieldset>
            <fieldset class="create_room_details access_settings">
                <legend>Настройки доступа</legend>
                <p class="field-label">Тип комнаты</p>
                <div class="create_rooms_details radio_access">
                    <label class="base-btn access_select"><input name="accessPublic" type="radio" value="False" checked>Приватная</label>
                    <label class="base-btn access_select"><input name="accessPublic" type="radio" value="True" <?= $premium ? '' : 'disabled' ?>>Публичная</label>
                </div>
                <label for="roomLimit">Максимум участников</label>
                <select class="base-input" id="roomLimit" name="maxParticipants"><option value="2">2 участника</option><?php if ($premium): ?><option value="5">5 участников</option><option value="10">10 участников</option><?php endif; ?></select>
                <label class="check-label"><input type="checkbox" name="withoutApproval" value="1">Подключение без одобрения</label>
                <label class="check-label"><input type="checkbox" name="passwordEnabled" value="1" data-toggle="room-password">Установить пароль</label>
                <div id="room-password" class="field-stack" hidden><label for="roomPassword">Пароль комнаты</label><input class="base-input" id="roomPassword" name="password" type="password" disabled></div>
            </fieldset>
        </div>
        <button class="base-btn room-submit" type="submit">Создать комнату</button>
    </form>
    <?php endif; ?>
</section>
