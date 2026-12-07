<?php
    $premium = !empty($data['premium']);
    $limit = $premium ? 10 : 1;
    $full = (int)($data['room_count'] ?? 0) >= $limit;
?>

<section class="create_room_block">
    <a class="back-text" href="/rooms">← К комнатам</a>
    <h1 class="create_room_title">Создание комнаты</h1>
    <p class="create_room_subtitle">Соберите друзей и смотрите видео вместе</p>

    <p class="tariff-banner">
        <?= $premium ? 'Premium · до 10 комнат, до 10 участников, публичные комнаты' : 'Free · 1 приватная комната' ?>
        <a href="/premium">Тарифы →</a>
    </p>

    <?php if($full): ?>
        <div class="empty-block">
            <h2>Достигнут лимит комнат</h2>
            <p>Удалите неиспользуемую комнату или измените тариф.</p>
            <a class="base-btn action-btn" href="/premium">Посмотреть тарифы</a>
        </div>
    <?php else: ?>
        <?php if(!empty($data['error'])): ?>
            <p class="room-form-error" role="alert"><?= htmlspecialchars($data['error']) ?></p>
        <?php endif; ?>

        <form action="/createroom" method="POST" enctype="multipart/form-data" class="room-form">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">

            <div class="create_room_details main">
                <fieldset class="create_room_details base_info">
                    <legend>Основная информация</legend>

                    <div class="field-stack">
                        <label for="roomName">Название комнаты <span class="required">*</span></label>
                        <input class="base-input" maxlength="100" name="roomName" id="roomName" type="text" placeholder="Например: Вечер кино" required>
                    </div>

                    <div class="field-stack">
                        <label for="roomVideoUrl">Ссылка на видео <span class="required">*</span></label>
                        <input class="base-input" name="roomVideoUrl" id="roomVideoUrl" type="url" placeholder="https://example.com/video.mp4" required>
                        <small class="muted">Доступно: MP4 / WebM<?php foreach (['youtube' => 'YouTube', 'vk' => 'VK Видео', 'drive' => 'Google Диск'] as $provider => $label): ?><?= \App\Utils\VideoSource::enabled($provider) ? ' · ' . $label : '' ?><?php endforeach; ?>.</small>
                    </div>

                    <div class="field-stack">
                        <span id="room-cover-label">Обложка комнаты <small class="muted">· Необязательно</small></span>

                        <label class="upload-block" id="room-cover-drop" for="roomCover">
                            <input class="upload-input" type="file" id="roomCover" name="cover" accept="image/jpeg,image/png,image/webp" aria-labelledby="room-cover-label" aria-describedby="room-cover-hint room-cover-error">

                            <span class="upload-placeholder" id="room-cover-placeholder" aria-hidden="true">
                                <span class="upload-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 16V3m-5 5 5-5 5 5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/>
                                    </svg>
                                </span>
                                <strong>Нажмите для загрузки</strong>
                                <small>или перетащите изображение сюда</small>
                                <small id="room-cover-hint">JPG, PNG или WebP</small>
                            </span>

                            <img class="upload-preview" id="room-cover-preview" alt="Предпросмотр обложки комнаты" hidden>
                            <span class="upload-replace" id="room-cover-replace" aria-hidden="true" hidden>Заменить обложку</span>
                        </label>

                        <div class="upload-selection" id="room-cover-selection" hidden>
                            <span id="room-cover-filename" class="muted" role="status"></span>
                            <button class="base-btn secondary-btn upload-remove" id="room-cover-remove" type="button" aria-label="Удалить выбранную обложку">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                                    <path d="m6 6 12 12M18 6 6 18"/>
                                </svg>
                                Удалить
                            </button>
                        </div>

                        <p class="room-form-error" id="room-cover-error" role="alert" hidden></p>
                    </div>
                </fieldset>

                <fieldset class="create_room_details access_settings">
                    <legend>Настройки доступа</legend>

                    <div class="field-stack">
                        <p class="field-label" id="room-type-label">Тип комнаты</p>

                        <div class="room-type-options" role="group" aria-labelledby="room-type-label">
                            <label class="room-type-option">
                                <input class="sr-only" name="accessPublic" type="radio" value="False" checked>
                                <span class="room-type-card">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="5" y="10" width="14" height="11" rx="2"/>
                                        <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>
                                    </svg>
                                    <span><strong>Приватная</strong><small>По приглашению</small></span>
                                </span>
                            </label>

                            <label class="room-type-option">
                                <input class="sr-only" name="accessPublic" type="radio" value="True" <?= $premium ? '' : 'disabled' ?>>
                                <span class="room-type-card">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9"/>
                                        <path d="M3 12h18M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18Z"/>
                                    </svg>
                                    <span><strong>Публичная</strong><small><?= $premium ? 'В списке комнат' : 'Только Premium' ?></small></span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="field-stack">
                        <label for="roomLimit">Максимум участников</label>
                        <select class="base-input" id="roomLimit" name="maxParticipants">
                            <?php for($i = 2; $i <= ($premium ? 10 : 3); $i++): ?>
                                <option value="<?= $i ?>" <?= $i === ($premium ? 10 : 3) ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="room-access-options">
                        <label class="room-access-option">
                            <span>Разрешить вход гостям<small>Без регистрации на сайте</small></span>
                            <input class="sr-only" type="checkbox" name="allowGuests" value="1" checked>
                            <span class="room-switch" aria-hidden="true"></span>
                        </label>

                        <label class="room-access-option">
                            <span>Подключение без одобрения<small>Не требуется подтверждение входа</small></span>
                            <input class="sr-only" type="checkbox" name="withoutApproval" value="1">
                            <span class="room-switch" aria-hidden="true"></span>
                        </label>

                        <label class="room-access-option">
                            <span>Установить пароль<small id="room-password-hint">Дополнительная защита комнаты</small></span>
                            <input class="sr-only" type="checkbox" name="passwordEnabled" value="1" aria-controls="room-password" aria-describedby="room-password-hint">
                            <span class="room-switch" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div id="room-password" class="field-stack" hidden>
                        <label for="roomPassword">Пароль комнаты <span class="required">*</span></label>
                        <input class="base-input" id="roomPassword" name="password" type="password" autocomplete="new-password" placeholder="Введите пароль" disabled>
                    </div>
                </fieldset>
            </div>

            <button class="base-btn room-submit" type="submit">Создать комнату</button>
        </form>
    <?php endif; ?>
</section>

<script src="/js/room-create.js?v=2" defer></script>
