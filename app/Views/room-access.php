<section class="page-block">
    <a class="back-text" href="/rooms">← К комнатам</a>
    <h1><?= htmlspecialchars($data['title']) ?></h1>
    <?php if(!empty($data['error'])): ?>
        <p role="alert"><?= htmlspecialchars($data['error']) ?></p>
    <?php endif; ?>
    <?php if(!empty($data['join'])): ?>
        <form action="/room/join" method="POST" class="content-card field-stack">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
            <input type="hidden" name="room_id" value="<?= (int)$data['room_id'] ?>">
            <input type="hidden" name="invite" value="<?= htmlspecialchars($data['invite']) ?>">
            <?php if($data['password_required']): ?>
                <label for="password">Пароль комнаты</label>
                <input class="base-input" id="password" name="password" type="password" required maxlength="72">
            <?php endif; ?>
            <button class="base-btn" type="submit">Присоединиться</button>
        </form>
    <?php elseif(!empty($data['pending'])): ?>
        <p>Владелец или модератор должен одобрить ваш вход.</p>
        <p id="room-waiting" data-room-id="<?= (int)$data['room_id'] ?>" role="status">Ожидание подтверждения…</p><script src="/js/room-waiting.js?v=1" defer></script>
    <?php endif; ?>
</section>
