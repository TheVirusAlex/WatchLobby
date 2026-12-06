<?php
$data = $data ?? [];
$demoReport = ($_GET['demo'] ?? '') === '1';
$roomId = (int)($data['room_id'] ?? $_GET['room_id'] ?? 0);
$userId = (int)($data['user_id'] ?? $_GET['user_id'] ?? 0);
$type = ($data['target_type'] ?? $_GET['target_type'] ?? ($userId > 0 ? 'user' : 'room')) === 'user' ? 'user' : 'room';
$targetId = $type === 'user' ? $userId : $roomId;
$targetName = (string)($data['target_name'] ?? '');
?>
<section class="page-block narrow-block">
    <a href="<?= $demoReport ? '/room' : ($roomId > 0 ? '/room?id=' . $roomId : '/rooms') ?>" class="back-text">← <?= $roomId > 0 ? 'В комнату' : 'К комнатам' ?></a>
    <h1>Отправить жалобу</h1>
    <p class="page-subtitle">Расскажите, что произошло. Модератор рассмотрит обращение после подключения серверной обработки.</p>
    <?php if ($targetId > 0): ?>
        <div class="report-target content-card">
            <span class="muted">Объект жалобы</span>
            <strong><?= $type === 'user' ? 'Пользователь' : 'Комната' ?> #<?= $targetId ?><?= $targetName !== '' ? ' · ' . htmlspecialchars($targetName) : '' ?></strong>
            <?php if ($type === 'user' && $roomId > 0): ?><small class="muted">Комната #<?= $roomId ?></small><?php endif; ?>
        </div>
        <?php if ($demoReport): ?><p class="page-subtitle">Демо-режим: жалоба не отправляется на сервер.</p><?php endif; ?>
        <form class="field-stack" <?= $demoReport ? 'data-demo-report method="GET" action="/room"' : 'action="/report" method="POST"' ?>>
            <input type="hidden" name="target_type" value="<?= $type ?>">
            <input type="hidden" name="room_id" value="<?= max(0, $roomId) ?>">
            <?php if ($type === 'user'): ?><input type="hidden" name="user_id" value="<?= $userId ?>"><?php endif; ?>
            <label for="report-reason">Причина</label>
            <select id="report-reason" class="base-input" name="reason" required>
                <option value="">Выберите причину</option>
                <option value="spam">Спам</option>
                <option value="abuse">Оскорбления</option>
                <option value="content">Неподходящий контент</option>
                <option value="other">Другое</option>
            </select>
            <label for="report-text">Описание</label>
            <textarea id="report-text" class="base-input" name="description" rows="6" maxlength="2000" placeholder="Опишите нарушение" required></textarea>
            <button type="submit" class="base-btn" <?= $demoReport ? 'disabled' : '' ?>>Отправить жалобу</button>
            <?php if ($demoReport): ?><p role="status" data-demo-report-result></p><?php endif; ?>
        </form>
    <?php else: ?>
        <div class="content-card">
            <h2>Не выбран объект жалобы</h2>
            <p>Откройте комнату или выберите участника, на которого хотите пожаловаться.</p><a class="base-btn" href="/rooms">К списку комнат</a>
        </div>
    <?php endif; ?>
</section>