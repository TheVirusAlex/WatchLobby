<?php
    $room = $data['room'];
    $roomId = (int)$room['id'];
?>
<section class="page-block watch-room" id="watch-room" data-can-control-video="false" data-room-id="<?= $roomId ?>" data-csrf="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
    <div class="page-heading">
        <div>
            <a href="/rooms" class="back-text">← К комнатам</a>
            <h1><?= htmlspecialchars($room['name']) ?></h1>
            <p class="page-subtitle">Совместный просмотр</p>
        </div>
        <?php if($data['owner']): ?>
            <div class="field-stack">
                <label for="room-invite">Ссылка для друзей</label>
                <input id="room-invite" class="base-input" readonly value="/room?id=<?= $roomId ?><?= $room['is_private'] ? '&amp;invite=' . htmlspecialchars($room['invite_token']) : '' ?>">
                <button id="copy-room-invite" class="base-btn" type="button">Скопировать ссылку</button>
            </div>
        <?php endif; ?>
    </div>
    <div class="watch-grid">
        <div class="video-block" id="room-player">
            <video playsinline disablepictureinpicture disableremoteplayback tabindex="-1" preload="metadata" aria-label="Видеоплеер" id="room-video"></video>
            <div class="room-player-controls">
                <button type="button" class="base-btn" id="room-play" title="Управление доступно владельцу и модераторам" disabled>Воспроизвести</button>
                <input type="range" id="room-seek" min="0" max="1" step="0.1" value="0" aria-label="Позиция видео" title="Управление доступно владельцу и модераторам" disabled>
                <span id="room-time">00:00 / 00:00</span>
                <label>Громкость <input type="range" id="room-volume" min="0" max="1" step="0.05" value="1"></label>
                <button type="button" class="base-btn" id="room-fullscreen">На весь экран</button>
            </div>
            <p id="room-video-status" role="status">Ожидание подключения</p>
            <button type="button" class="base-btn" id="enable-playback" hidden>Разрешить воспроизведение</button>
        </div>
        <section class="content-card chat-block" aria-labelledby="chat-title">
            <div class="chat-heading"><h2 id="chat-title">Чат комнаты</h2><small id="socket-status" role="status">Подключение…</small></div>
            <div class="chat-messages" id="chat-messages" role="log" tabindex="0"></div>
            <form class="chat-form" id="room-chat">
                <input id="chat-input" class="base-input" placeholder="Написать сообщение…" maxlength="500" required disabled>
                <button class="base-btn chat-send" type="submit" disabled>➤</button>
            </form>
        </section>
        <div class="watch-details">
            <div class="content-card sync-block"><h2>Синхронизация</h2><p id="sync-status">Управление доступно владельцу и модераторам.</p></div>
            <section class="content-card"><h2>Участники <span id="participant-count"></span></h2><ul class="participant-list" id="room-participants"></ul></section>
            <section class="content-card" id="room-moderation" hidden>
                <h2>Модерация</h2><h3>Ожидают входа</h3><ul id="room-pending"></ul><h3>Заблокированы</h3><ul id="room-banned"></ul>
            </section>
        </div>
    </div>
</section>
<script src="/js/room.js?v=2" defer></script>
