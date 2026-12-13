<?php
    $room = $data['room'];
    $roomId = (int)$room['id'];
?>
<section class="page-block watch-room" id="watch-room" data-can-control-video="false" data-inspection="<?= !empty($data['inspection']) ? '1' : '0' ?>" data-room-id="<?= $roomId ?>" data-drive-key="<?= htmlspecialchars(($room['video_provider'] ?? 'direct') === 'drive' ? $data['drive_key'] : '') ?>" data-csrf="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
    <div class="page-heading room-heading">
        <div class="room-heading-title">
            <a href="/rooms" class="back-text">← К комнатам</a>
            <h1><?= htmlspecialchars($room['name']) ?></h1>
            <p class="page-subtitle">Совместный просмотр · <a class="moderation-link" href="/report?target_type=room&amp;room_id=<?= $roomId ?>">Жалоба</a></p>
        </div>
        <?php if($data['owner']): ?>
            <div class="room-invite">
                <button id="copy-room-invite" class="base-btn room-invite-button" type="button">
                    <span class="wl-icon room-icon" style="--wl-icon:url(/images/icons/invite.svg)" aria-hidden="true"></span>
                    <span id="room-invite-label">Пригласить друзей</span>
                </button>
                <input id="room-invite" class="base-input" aria-label="Ссылка для друзей" readonly hidden value="/room?id=<?= $roomId ?><?= $room['is_private'] ? '&amp;invite=' . htmlspecialchars($room['invite_token']) : '' ?>">
                <span id="room-invite-status" class="sr-only" role="status"></span>
            </div>
        <?php endif; ?>
    </div>
    <?php if(!empty($data['inspection'])): ?><p role="status">Административная проверка: только просмотр.</p><?php endif; ?>
    <div class="watch-grid">
        <div class="video-block" id="room-player">
            <div class="room-video-frame">
                <div id="external-player" hidden></div>
                <div id="room-fullscreen-toast" class="room-fullscreen-toast" hidden><strong></strong><span></span></div>
                <video playsinline disablepictureinpicture disableremoteplayback tabindex="-1" preload="metadata" aria-label="Видеоплеер" id="room-video"></video>
            </div>
            <div class="room-player-controls">
                <input type="range" id="room-seek" class="room-range" min="0" max="1" step="0.1" value="0" aria-label="Позиция видео" title="Управление доступно владельцу и модераторам" disabled>
                <div class="room-control-row">
                    <button type="button" class="base-btn room-icon-button room-play-button" id="room-play" aria-label="Воспроизвести" title="Управление доступно владельцу и модераторам" disabled>
                        <span class="wl-icon room-icon room-play-icon" style="--wl-icon:url(/images/icons/play.svg)" aria-hidden="true"></span>
                        <span class="wl-icon room-icon room-pause-icon" style="--wl-icon:url(/images/icons/pause.svg)" aria-hidden="true"></span>
                    </button>
                    <span id="room-time">00:00 / 00:00</span>
                    <div class="room-control-spacer"></div>
                    <label class="room-volume-label" for="room-volume">
                        <span class="wl-icon room-icon" style="--wl-icon:url(/images/icons/volume.svg)" aria-hidden="true"></span>
                        <span class="sr-only">Громкость</span>
                    </label>
                    <input type="range" class="room-range" id="room-volume" min="0" max="1" step="0.05" value="1" aria-label="Громкость">
                    <button type="button" class="base-btn room-icon-button room-fullscreen-button" id="room-fullscreen" aria-label="На весь экран" title="На весь экран">
                        <span class="wl-icon room-icon room-expand-icon" style="--wl-icon:url(/images/icons/fullscreen.svg)" aria-hidden="true"></span>
                        <span class="wl-icon room-icon room-contract-icon" style="--wl-icon:url(/images/icons/exit-fullscreen.svg)" aria-hidden="true"></span>
                    </button>
                </div>
            </div>
            <div class="room-source-toolbar">
                <p class="room-provider">Источник: <strong id="room-source-label"></strong></p>
                <button type="button" class="base-btn secondary-btn" id="room-source-toggle" aria-expanded="false" aria-controls="room-source-form" hidden>Сменить видео</button>
                <button type="button" class="base-btn secondary-btn" id="room-external-fullscreen" hidden aria-label="На весь экран"><span class="wl-icon" style="--wl-icon:url(/images/icons/fullscreen.svg)" aria-hidden="true"></span></button>
                <button type="button" class="base-btn secondary-btn" id="forget-external-player" hidden>Отключить плеер</button>
            </div>
            <p id="room-ad-notice" class="room-provider-note" hidden>Сторонняя платформа может показывать рекламу. WatchLobby не управляет её показом и длительностью.</p>
            <form id="room-source-form" class="field-stack" hidden>
                <label for="room-new-source">Ссылка на другое видео этой платформы</label>
                <input class="base-input" type="url" id="room-new-source" name="source" required maxlength="2048">
                <small id="room-vk-source-hint" hidden>Для VK Видео меняйте источник через эту форму: встроенный API не гарантирует обнаружение выбранного ролика.</small>
                <button class="base-btn" type="submit">Сменить видео для всех</button>
            </form>
            <div class="room-player-footer">
                <span id="room-video-status" role="status">Ожидание подключения</span>
                <span id="sync-status">Управление доступно владельцу и модераторам.</span>
            </div>
            <div id="external-notice" hidden>
                <p>Видео загружается непосредственно со стороннего сервиса. Его условия и политика конфиденциальности применяются; сервис может получить ваш IP-адрес и технические данные. Выбор для этой комнаты и платформы сохранится в этом браузере на 180 дней.</p>
                <button type="button" class="base-btn" id="load-external-player">Подключить внешний плеер</button>
            </div>
            <button type="button" class="base-btn" id="enable-playback" hidden>Разрешить воспроизведение</button>
        </div>
        <aside class="room-sidebar" aria-label="Панель комнаты">
            <div class="room-panel">
                <div class="room-tabs" role="tablist" aria-label="Разделы комнаты">
                    <button id="room-tab-chat" type="button" class="room-tab" role="tab" aria-selected="true" aria-controls="room-chat-panel">Чат</button>
                    <button id="room-tab-members" type="button" class="room-tab" role="tab" aria-selected="false" aria-controls="room-members-panel" tabindex="-1">Участники <span id="participant-count">(0)</span></button>
                    <button id="room-tab-moderation" type="button" class="room-tab" role="tab" aria-selected="false" aria-controls="room-moderation" tabindex="-1" hidden>Модерация <span id="room-pending-count" class="room-tab-count" hidden>0</span></button>
                </div>
                <div class="room-connection"><span class="room-connection-dot" aria-hidden="true"></span><small id="socket-status" role="status">Подключение…</small><button type="button" class="room-toast-toggle" id="room-toast-toggle" aria-pressed="true" title="Сообщения в полноэкранном режиме">Чат в полный экран</button></div>
                <section id="room-chat-panel" class="room-tab-panel room-chat-panel" role="tabpanel" aria-labelledby="room-tab-chat">
                    <div class="chat-messages" id="chat-messages" role="log" aria-label="Сообщения чата" tabindex="0"></div>
                    <form class="chat-form" id="room-chat">
                        <input id="chat-input" class="base-input" aria-label="Сообщение" placeholder="Написать сообщение…" maxlength="500" required disabled>
                        <button class="base-btn chat-send" type="submit" aria-label="Отправить сообщение" title="Отправить сообщение" disabled><span class="wl-icon room-icon" style="--wl-icon:url(/images/icons/send-message.svg)" aria-hidden="true"></span></button>
                    </form>
                </section>
                <section id="room-members-panel" class="room-tab-panel room-list-panel" role="tabpanel" aria-labelledby="room-tab-members" tabindex="0" hidden>
                    <p id="room-inspector-count" role="status"></p>
                    <ul class="participant-list" id="room-participants"></ul>
                </section>
                <section class="room-tab-panel room-list-panel" id="room-moderation" role="tabpanel" aria-labelledby="room-tab-moderation" tabindex="0" hidden>
                    <div class="room-moderation-group"><h3>Ожидают входа</h3><ul id="room-pending"></ul></div>
                    <div class="room-moderation-group"><h3>Заблокированы</h3><ul id="room-banned"></ul></div>
                </section>
            </div>
        </aside>
    </div>
</section>
<script src="/js/player-adapter.js?v=3" defer></script>
<script src="/js/room.js?v=8" defer></script>
