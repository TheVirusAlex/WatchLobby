<section class="page-block narrow-block">
    <a href="/rooms" class="back-text">← К комнатам</a>
    <h1>Отправить жалобу</h1>
    <?php if(!empty($data['success'])): ?>
        <p role="status">Жалоба принята. Администрация рассмотрит обращение.</p>
    <?php else: ?>
        <?php if(!empty($data['error'])): ?>
            <p class="auth-form-error" role="alert"><?= htmlspecialchars($data['error']) ?></p>
        <?php endif; ?>
        <?php if(!empty($data['target'])): ?>
        <?php $target = $data['target']; $query = $data['query']; ?>
        <p class="page-subtitle">Расскажите, что произошло. Администрация рассмотрит обращение.</p>
        <div class="report-target content-card">
            <span class="muted">Объект жалобы</span>
            <strong><?= htmlspecialchars($target['target_name']) ?> #<?= (int)$target['target_id'] ?></strong>
        </div>
        <form class="field-stack" action="/report" method="POST">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
            <?php foreach(['target_type', 'room_id', 'user_id', 'member_id'] as $field): ?>
                <input type="hidden" name="<?= $field ?>" value="<?= htmlspecialchars(is_scalar($query[$field] ?? null) ? (string)$query[$field] : ($field === 'target_type' ? 'room' : '')) ?>">
            <?php endforeach; ?>
            <label for="report-reason">Причина</label>
            <select id="report-reason" class="base-input" name="reason" required>
                <option value="">Выберите причину</option>
                <option value="spam">Спам</option>
                <option value="abuse">Оскорбления</option>
                <option value="content">Неподходящий контент</option>
                <option value="copyright">Нарушение авторских прав</option>
                <option value="other">Другое</option>
            </select>
            <label for="report-text">Описание</label>
            <textarea id="report-text" class="base-input" name="description" rows="6" maxlength="2000" placeholder="Опишите нарушение" required></textarea>
            <?php if(!\App\Utils\AuthHelper::check()): ?>
                <?php require __DIR__ . '/legal-fields.php'; ?>
            <?php endif; ?>
            <button type="submit" class="base-btn">Отправить жалобу</button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
