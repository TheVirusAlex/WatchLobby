<?php
    $demo = ($_GET['demo'] ?? '') === '1' || (($_GET['demo'] ?? '') !== '0' && empty($data['rooms']));
    $items = $demo ? [
        ['id' => 201, 'name' => 'Вечер кино', 'status' => 'Активна'],
        ['id' => 202, 'name' => 'Аниме с друзьями', 'status' => 'Ожидает'],
        ['id' => 203, 'name' => 'Документальные фильмы', 'status' => 'Заблокирована', 'ban_reason' => 'Нарушение правил сервиса']
    ] : ($data['rooms'] ?? []);
?>
<section class="admin-block">
    <div class="admin-block-title">
        <div><h1 class="admin-title">Комнаты</h1><p class="admin-subtitle">Просмотр и модерация комнат сервиса.</p></div>
    </div>
    <div class="users-table-block">
        <h2 class="users-table-title">Список комнат</h2>
        <?php if ($demo): ?>
            <p class="demo-notice">Демонстрационные записи. Изменения действуют только до перезагрузки страницы.</p>
        <?php endif; ?>
        <div class="table-wrap" role="region" aria-label="Комнаты">
            <table class="users-table admin-records-table admin-card-table" role="table">
                <thead class="users-table-head" role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col" class="table-head-item">ID</th>
                        <th role="columnheader" scope="col" class="table-head-item">Название</th>
                        <th role="columnheader" scope="col" class="table-head-item">Статус</th>
                        <th role="columnheader" scope="col" class="table-head-item">Действие</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php if (empty($items)): ?>
                        <tr role="row"><td role="cell" colspan="4" class="table-empty">Нет записей</td></tr>
                    <?php endif; ?>
                    <?php foreach ($items as $item): ?>
                        <?php
                            $id = (int)($item['id'] ?? 0);
                            $name = (string)($item['name'] ?? 'Комната');
                            $status = (string)($item['status'] ?? '');
                            $banned = !empty($item['is_banned']) || $status === 'Заблокирована';
                            if ($banned) $status = 'Заблокирована';
                            $url = $demo ? '/room' : '/room?id=' . $id;
                        ?>
                        <tr role="row" data-moderation-row data-demo="<?= $demo ? '1' : '0' ?>">
                            <td role="cell" data-label="ID"><?= $id ?></td>
                            <td role="cell" data-label="Название"><a class="moderation-link" href="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars($name) ?></a></td>
                            <td role="cell" data-label="Статус"><span class="admin-status" data-status="<?= htmlspecialchars($status) ?>"><?= htmlspecialchars($status) ?></span></td>
                            <td role="cell" data-label="Действие" class="table-actions">
                                <div class="admin-actions">
                                    <a href="<?= htmlspecialchars($url) ?>" class="base-btn admin-secondary-btn">Открыть</a>
                                    <button type="button" class="base-btn <?= $banned ? 'admin-secondary-btn' : 'danger-btn' ?>" data-room-moderation data-id="<?= $id ?>" data-name="<?= htmlspecialchars($name) ?>" data-banned="<?= $banned ? '1' : '0' ?>" data-reason="<?= htmlspecialchars((string)($item['ban_reason'] ?? '')) ?>" data-previous-status="<?= htmlspecialchars((string)($item['previous_status'] ?? 'Ожидает')) ?>"><?= $banned ? 'Разблокировать' : 'Заблокировать' ?></button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="admin-subtitle admin-table-hint" data-moderation-result role="status">Серверная обработка блокировок пока не подключена.</p>
    </div>
</section>

<dialog class="admin-dialog" id="room-moderation-dialog" aria-labelledby="room-moderation-title">
    <form method="dialog" class="moderation-form" data-room-moderation-form>
        <div class="dialog-heading">
            <h2 id="room-moderation-title">Блокировка комнаты</h2>
            <button type="button" class="dialog-close" data-dialog-close aria-label="Закрыть окно">×</button>
        </div>
        <p class="admin-subtitle" data-room-subject></p>
        <input type="hidden" name="room_id">
        <input type="hidden" name="action">
        <div class="moderation-field" data-ban-field>
            <label for="ban-reason">Причина блокировки</label>
            <textarea class="base-input" id="ban-reason" name="ban_reason" rows="4" maxlength="2000" placeholder="Укажите нарушение правил сервиса" required></textarea>
        </div>
        <div class="moderation-field" data-unban-field hidden>
            <p class="admin-subtitle">Текущая причина блокировки:</p>
            <p class="moderation-text" data-current-reason></p>
        </div>
        <p class="admin-subtitle" data-dialog-mode></p>
        <div class="dialog-actions">
            <button type="button" class="base-btn admin-secondary-btn" data-dialog-close>Отмена</button>
            <button type="submit" class="base-btn danger-btn" data-room-confirm>Заблокировать</button>
        </div>
    </form>
</dialog>
