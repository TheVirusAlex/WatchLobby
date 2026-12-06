<?php
    $demo = ($_GET['demo'] ?? '') === '1' || (($_GET['demo'] ?? '') !== '0' && empty($data['reports']));
    $items = $demo ? [
        ['id' => 301, 'reason' => 'Спам в чате', 'description' => 'Участник постоянно отправляет рекламные ссылки и мешает общению.', 'status' => 'Новая', 'target_type' => 'user', 'user_id' => 102, 'target_name' => 'Aleksandr', 'room_id' => 201],
        ['id' => 302, 'reason' => 'Оскорбление участника', 'description' => 'Пользователь оскорбляет других участников комнаты.', 'status' => 'На рассмотрении', 'target_type' => 'user', 'user_id' => 103, 'target_name' => 'CinemaFan', 'room_id' => 202],
        ['id' => 303, 'reason' => 'Неподходящий контент', 'description' => 'В комнате демонстрируется контент, нарушающий правила сервиса.', 'status' => 'Рассмотрена', 'target_type' => 'room', 'room_id' => 203, 'target_name' => 'Документальные фильмы', 'moderator_note' => 'Комната заблокирована.']
    ] : ($data['reports'] ?? []);
    $reasonLabels = ['spam' => 'Спам', 'abuse' => 'Оскорбления', 'content' => 'Неподходящий контент', 'other' => 'Другое'];
    $statusLabels = ['new' => 'Новая', 'pending' => 'На рассмотрении', 'reviewed' => 'Рассмотрена', 'rejected' => 'Отклонена'];
?>
<section class="admin-block">
    <div class="admin-block-title">
        <div><h1 class="admin-title">Жалобы</h1><p class="admin-subtitle">Рассмотрение обращений на комнаты и пользователей.</p></div>
    </div>
    <div class="users-table-block">
        <h2 class="users-table-title">Список жалоб</h2>
        <?php if ($demo): ?>
            <p class="demo-notice">Демонстрационные записи. Изменения действуют только до перезагрузки страницы.</p>
        <?php endif; ?>
        <div class="table-wrap" role="region" aria-label="Жалобы">
            <table class="users-table admin-records-table admin-card-table" role="table">
                <thead class="users-table-head" role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col" class="table-head-item">ID</th>
                        <th role="columnheader" scope="col" class="table-head-item">Объект жалобы</th>
                        <th role="columnheader" scope="col" class="table-head-item">Причина</th>
                        <th role="columnheader" scope="col" class="table-head-item">Статус</th>
                        <th role="columnheader" scope="col" class="table-head-item">Действие</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php if (empty($items)): ?>
                        <tr role="row"><td role="cell" colspan="5" class="table-empty">Нет записей</td></tr>
                    <?php endif; ?>
                    <?php foreach ($items as $item): ?>
                        <?php
                            $id = (int)($item['id'] ?? 0);
                            $type = ($item['target_type'] ?? (!empty($item['user_id']) ? 'user' : 'room')) === 'user' ? 'user' : 'room';
                            $targetId = (int)($item['target_id'] ?? ($type === 'user' ? ($item['user_id'] ?? 0) : ($item['room_id'] ?? 0)));
                            $roomId = (int)($item['room_id'] ?? 0);
                            $target = ($type === 'user' ? 'Пользователь' : 'Комната') . ($targetId > 0 ? ' #' . $targetId : ' (не указан ID)');
                            if (!empty($item['target_name'])) $target .= ' · ' . $item['target_name'];
                            $url = $targetId <= 0 ? '' : ($type === 'user' ? '/admin?' . http_build_query(['userSearchInput' => $targetId, 'demo' => $demo ? '1' : '0']) : ($demo ? '/room' : '/room?id=' . $targetId));
                            $roomUrl = $type === 'user' && $roomId > 0 ? ($demo ? '/room' : '/room?id=' . $roomId) : '';
                            $reason = (string)($item['reason'] ?? '');
                            $reason = $reasonLabels[$reason] ?? $reason;
                            $status = (string)($item['status'] ?? 'Новая');
                            $status = $statusLabels[$status] ?? $status;
                        ?>
                        <tr role="row" data-moderation-row data-demo="<?= $demo ? '1' : '0' ?>">
                            <td role="cell" data-label="ID"><?= $id ?></td>
                            <td role="cell" data-label="Объект жалобы">
                                <?php if ($url !== ''): ?><a class="moderation-link" href="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars($target) ?></a><?php else: ?><?= htmlspecialchars($target) ?><?php endif; ?>
                            </td>
                            <td role="cell" data-label="Причина"><?= htmlspecialchars($reason) ?></td>
                            <td role="cell" data-label="Статус"><span class="admin-status" data-status="<?= htmlspecialchars($status) ?>"><?= htmlspecialchars($status) ?></span></td>
                            <td role="cell" data-label="Действие" class="table-actions">
                                <button type="button" class="base-btn" data-report-review data-id="<?= $id ?>" data-target="<?= htmlspecialchars($target) ?>" data-url="<?= htmlspecialchars($url) ?>" data-room-url="<?= htmlspecialchars($roomUrl) ?>" data-reason="<?= htmlspecialchars($reason) ?>" data-description="<?= htmlspecialchars((string)($item['description'] ?? '')) ?>" data-note="<?= htmlspecialchars((string)($item['moderator_note'] ?? '')) ?>">Рассмотреть</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="admin-subtitle admin-table-hint" data-moderation-result role="status">Серверная обработка жалоб пока не подключена.</p>
    </div>
</section>

<dialog class="admin-dialog" id="report-review-dialog" aria-labelledby="report-review-title">
    <form method="dialog" class="moderation-form" data-report-review-form>
        <div class="dialog-heading">
            <h2 id="report-review-title">Рассмотрение жалобы</h2>
            <button type="button" class="dialog-close" data-dialog-close aria-label="Закрыть окно">×</button>
        </div>
        <input type="hidden" name="report_id">
        <div class="moderation-field">
            <p class="admin-subtitle">Объект жалобы</p>
            <p class="moderation-text" data-report-target></p>
            <div class="admin-actions">
                <a class="moderation-link" data-report-target-link hidden>Открыть объект ↗</a>
                <a class="moderation-link" data-report-room-link hidden>Комната обращения ↗</a>
            </div>
        </div>
        <div class="moderation-field">
            <p class="admin-subtitle">Причина</p><p class="moderation-text" data-report-reason></p>
            <p class="admin-subtitle">Текст жалобы</p><p class="moderation-text report-description" data-report-description></p>
        </div>
        <div class="moderation-field">
            <label for="review-status">Статус жалобы</label>
            <select class="base-input" id="review-status" name="status" required>
                <?php foreach ($statusLabels as $value => $label): ?><option value="<?= $value ?>"><?= $label ?></option><?php endforeach; ?>
            </select>
            <label for="moderator-note">Комментарий модератора (необязательно)</label>
            <textarea class="base-input" id="moderator-note" name="moderator_note" rows="3" maxlength="2000"></textarea>
        </div>
        <p class="admin-subtitle" data-dialog-mode></p>
        <div class="dialog-actions">
            <button type="button" class="base-btn admin-secondary-btn" data-dialog-close>Отмена</button>
            <button type="submit" class="base-btn">Сохранить статус</button>
        </div>
    </form>
</dialog>
