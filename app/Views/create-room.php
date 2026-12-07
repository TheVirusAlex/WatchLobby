<?php $premium = !empty($data['premium']); $limit = $premium ? 10 : 1; $full = (int)($data['room_count'] ?? 0) >= $limit; ?>
<section class="create_room_block">
    <a class="back-text" href="/rooms">← К комнатам</a>
    <h1 class="create_room_title">Создание комнаты</h1>
    <p class="create_room_subtitle">Соберите друзей и смотрите видео вместе</p>
    <p class="tariff-banner"><?= $premium ? 'Premium · до 10 комнат, до 10 участников, публичные комнаты' : 'Free · 1 приватная комната' ?> <a href="/premium">Тарифы →</a></p>
    <?php if ($full): ?>
        <div class="empty-block"><h2>Достигнут лимит комнат</h2><p>Удалите неиспользуемую комнату или измените тариф.</p><a class="base-btn action-btn" href="/premium">Посмотреть тарифы</a></div>
    <?php else: ?>
    <?php if(!empty($data['error'])): ?><p role="alert"><?= htmlspecialchars($data['error']) ?></p><?php endif; ?>
    <form action="/createroom" method="POST" enctype="multipart/form-data" class="room-form">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
        <div class="create_room_details main">
            <fieldset class="create_room_details base_info">
                <legend>Основная информация</legend>
                <label for="roomName">Название комнаты <span class="required">*</span></label>
                <input class="base-input room-name" maxlength="100" name="roomName" id="roomName" type="text" placeholder="Например: Вечер кино" required>
                <label for="roomVideoUrl">Ссылка на видео <span class="required">*</span></label>
                <input class="base-input room-url" name="roomVideoUrl" id="roomVideoUrl" type="url" placeholder="https://example.com/video.mp4" required>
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
                <select class="base-input" id="roomLimit" name="maxParticipants">
                    <?php for($i = 2; $i <= ($premium ? 10 : 3); $i++): ?>
                        <option value="<?= $i ?>" <?= $i === ($premium ? 10 : 3) ? 'selected' : '' ?>><?= $i ?></option>
                    <?php endfor; ?>
                </select>
                <label class="check-label"><input type="checkbox" name="allowGuests" value="1" checked>Разрешить вход гостям</label>
                <label class="check-label"><input type="checkbox" name="withoutApproval" value="1">Подключение без одобрения</label>
                <label class="check-label"><input type="checkbox" name="passwordEnabled" value="1">Установить пароль</label>
                <div id="room-password" class="field-stack" hidden><label for="roomPassword">Пароль комнаты</label><input class="base-input" id="roomPassword" name="password" type="password" disabled></div>
            </fieldset>
        </div>
        <button class="base-btn room-submit" type="submit">Создать комнату</button>
    </form>
    <?php endif; ?>
</section>
<script src="/js/room-create.js" defer></script>
