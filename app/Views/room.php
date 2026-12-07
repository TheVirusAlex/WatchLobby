<?php
    $room = $data['room'];
    $roomId = (int)$room['id'];
?>
<section class="page-block watch-room" id="watch-room" data-can-control-video="false" data-room-id="<?= $roomId ?>" data-drive-key="<?= htmlspecialchars(($room['video_provider'] ?? 'direct') === 'drive' ? $data['drive_key'] : '') ?>" data-csrf="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
    <div class="page-heading room-heading">
        <div class="room-heading-title">
            <a href="/rooms" class="back-text">← К комнатам</a>
            <h1><?= htmlspecialchars($room['name']) ?></h1>
            <p class="page-subtitle">Совместный просмотр · <a class="moderation-link" href="/report?target_type=room&amp;room_id=<?= $roomId ?>">Жалоба</a></p>
        </div>
        <?php if($data['owner']): ?>
            <div class="room-invite">
                <button id="copy-room-invite" class="base-btn room-invite-button" type="button">
                    <svg class="room-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7 .5l3-3a5 5 0 0 0-7-7l-2 2M14 11a5 5 0 0 0-7-.5l-3 3a5 5 0 0 0 7 7l2-2"/></svg>
                    <span id="room-invite-label">Пригласить друзей</span>
                </button>
                <input id="room-invite" class="base-input" aria-label="Ссылка для друзей" readonly hidden value="/room?id=<?= $roomId ?><?= $room['is_private'] ? '&amp;invite=' . htmlspecialchars($room['invite_token']) : '' ?>">
                <span id="room-invite-status" class="sr-only" role="status"></span>
            </div>
        <?php endif; ?>
    </div>
    <div class="watch-grid">
        <div class="video-block" id="room-player">
            <div class="room-video-frame">
                <div id="external-player" hidden></div>
                <video playsinline disablepictureinpicture disableremoteplayback tabindex="-1" preload="metadata" aria-label="Видеоплеер" id="room-video"></video>
            </div>
            <div class="room-player-controls">
                <input type="range" id="room-seek" class="room-range" min="0" max="1" step="0.1" value="0" aria-label="Позиция видео" title="Управление доступно владельцу и модераторам" disabled>
                <div class="room-control-row">
                    <button type="button" class="base-btn room-icon-button room-play-button" id="room-play" aria-label="Воспроизвести" title="Управление доступно владельцу и модераторам" disabled>
                        <svg class="room-icon room-play-icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" stroke="none" d="M8 5v14l12-7z"/></svg>
                        <svg class="room-icon room-pause-icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" stroke="none" d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>
                    </button>
                    <span id="room-time">00:00 / 00:00</span>
                    <div class="room-control-spacer"></div>
                    <label class="room-volume-label" for="room-volume">
                        <svg class="room-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9h4l5-4v14l-5-4H3zM16 9a4 4 0 0 1 0 6m3-9a8 8 0 0 1 0 12"/></svg>
                        <span class="sr-only">Громкость</span>
                    </label>
                    <input type="range" class="room-range" id="room-volume" min="0" max="1" step="0.05" value="1" aria-label="Громкость">
                    <button type="button" class="base-btn room-icon-button room-fullscreen-button" id="room-fullscreen" aria-label="На весь экран" title="На весь экран">
                        <svg class="room-icon room-expand-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4H4v4m12-4h4v4M4 16v4h4m12-4v4h-4"/></svg>
                        <svg class="room-icon room-contract-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h4V4m12 4h-4V4M8 20v-4H4m12 4v-4h4"/></svg>
                    </button>
                </div>
            </div>
            <div class="room-player-footer">
                <span id="room-video-status" role="status">Ожидание подключения</span>
                <span id="sync-status">Управление доступно владельцу и модераторам.</span>
            </div>
            <div id="external-notice" hidden>
                <p>Видео загружается непосредственно со стороннего сервиса. Его условия и политика конфиденциальности применяются; сервис может получить ваш IP-адрес и технические данные.</p>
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
                <div class="room-connection"><span class="room-connection-dot" aria-hidden="true"></span><small id="socket-status" role="status">Подключение…</small></div>
                <section id="room-chat-panel" class="room-tab-panel room-chat-panel" role="tabpanel" aria-labelledby="room-tab-chat">
                    <div class="chat-messages" id="chat-messages" role="log" aria-label="Сообщения чата" tabindex="0"></div>
                    <form class="chat-form" id="room-chat">
                        <input id="chat-input" class="base-input" aria-label="Сообщение" placeholder="Написать сообщение…" maxlength="500" required disabled>
                        <button class="base-btn chat-send" type="submit" aria-label="Отправить сообщение" title="Отправить сообщение" disabled><svg class="room-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 4 18 8-18 8 4-8-4-8zm4 8h14"/></svg></button>
                    </form>
                </section>
                <section id="room-members-panel" class="room-tab-panel room-list-panel" role="tabpanel" aria-labelledby="room-tab-members" tabindex="0" hidden>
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
<script src="/js/player-adapter.js?v=1" defer></script>
<script src="/js/room.js?v=4" defer></script>
