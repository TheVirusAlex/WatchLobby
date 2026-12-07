<div class="auth-form-block">
    <h1 class="auth-form-title">Подтверждение документов</h1>
    <p>Перед продолжением ознакомьтесь с актуальными редакциями документов.</p>
    <?php if (!empty($data['error'])): ?><p role="alert"><?= htmlspecialchars($data['error']) ?></p><?php endif; ?>
    <form class="auth-form" method="POST" action="/legal/accept">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
        <input type="hidden" name="room_id" value="<?= (int)($data['room_id'] ?? 0) ?>">
        <input type="hidden" name="invite" value="<?= htmlspecialchars($data['invite'] ?? '') ?>">
        <?php require __DIR__ . '/legal-fields.php'; ?>
        <button class="base-btn" type="submit">Подтвердить</button>
    </form>
    <?php if (\App\Utils\AuthHelper::check()): ?>
        <form method="POST" action="/logout"><input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>"><button class="base-btn">Выйти</button></form>
    <?php endif; ?>
</div>
