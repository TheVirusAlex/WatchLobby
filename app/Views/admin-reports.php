<?php
    $items = $data['reports'] ?? [];
    $reasonLabels = ['spam' => 'Спам', 'abuse' => 'Оскорбления', 'content' => 'Неподходящий контент', 'copyright' => 'Нарушение авторских прав', 'other' => 'Другое'];
    $statusLabels = ['new' => 'Новая', 'pending' => 'На рассмотрении', 'reviewed' => 'Удовлетворена', 'rejected' => 'Отклонена'];
?>
<section class="admin-block">
    <div class="admin-block-title">
        <div><h1 class="admin-title">Жалобы</h1><p class="admin-subtitle">Рассмотрение обращений на комнаты и пользователей.</p></div>
    </div>
    <div class="users-table-block">
        <h2 class="users-table-title">Список жалоб</h2>
        <div class="table-wrap admin-card-wrap" role="region" aria-label="Жалобы">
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
                    <?php if(empty($items)): ?>
                        <tr role="row"><td role="cell" colspan="5" class="table-empty">Нет записей</td></tr>
                    <?php endif; ?>
                    <?php foreach($items as $item): ?>
                        <?php
                            $id = (int)($item['id'] ?? 0);
                            $type = $item['target_type'];
                            $targetId = (int)($item['target_id'] ?? ($type === 'user' ? ($item['user_id'] ?? 0) : ($item['room_id'] ?? 0)));
                            $roomId = (int)($item['room_id'] ?? 0);
                            $target = (['user' => 'Пользователь', 'guest' => 'Гость', 'room' => 'Комната'][$type]) . ($targetId > 0 ? ' #' . $targetId : ' (не указан ID)');
                            if (!empty($item['target_name'])) $target .= ' · ' . $item['target_name'];
                            $url = $type === 'user' ? '/admin?user_id=' . $targetId : ($type === 'room' ? '/room?inspect=1&id=' . $targetId : '');
                            $roomUrl = $roomId > 0 ? '/room?inspect=1&id=' . $roomId : '';
                            $reason = (string)($item['reason'] ?? '');
                            $reason = $reasonLabels[$reason] ?? $reason;
                            $status = (string)($item['status'] ?? 'Новая');
                            $status = $statusLabels[$status] ?? $status;
                        ?>
                        <tr role="row" data-moderation-row>
                            <td role="cell" data-label="ID"><?= $id ?></td>
                            <td role="cell" data-label="Объект жалобы">
                                <?php if($url !== ''): ?><a class="moderation-link" href="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars($target) ?></a><?php else: ?><?= htmlspecialchars($target) ?><?php endif; ?>
                            </td>
                            <td role="cell" data-label="Причина"><?= htmlspecialchars($reason) ?></td>
                            <td role="cell" data-label="Статус"><span class="admin-status" data-status="<?= htmlspecialchars($status) ?>"><?= htmlspecialchars($status) ?></span></td>
                            <td role="cell" data-label="Действие" class="table-actions">
                                <div class="admin-actions">
                                <button type="button" class="base-btn" data-report-review data-id="<?= $id ?>" data-target="<?= htmlspecialchars($target) ?>" data-url="<?= htmlspecialchars($url) ?>" data-room-url="<?= htmlspecialchars($roomUrl) ?>" data-reason="<?= htmlspecialchars($reason) ?>" data-description="<?= htmlspecialchars((string)($item['description'] ?? '') . ' · Заявитель: ' . ($item['reporter_login'] ?? 'Гость')) ?>" data-note="<?= htmlspecialchars((string)($item['moderator_note'] ?? '')) ?>">Рассмотреть</button>
                                <?php if(\App\Utils\AuthHelper::isSystemAdmin()): ?><form method="POST" action="/admin/reports/delete" data-confirm-action><input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>"><input type="hidden" name="report_id" value="<?= $id ?>"><button class="base-btn secondary-btn admin-icon-btn" type="submit" title="Удалить жалобу" aria-label="Удалить жалобу"><span class="wl-icon" style="--wl-icon: url(/images/icons/delete-room.svg)" aria-hidden="true"></span></button></form><?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="admin-subtitle admin-table-hint" data-moderation-result role="status"><?= htmlspecialchars($data['error'] ?? '') ?></p>
    </div>
    <nav class="pagination" aria-label="Пагинация">
        <?php if(($data['page'] ?? 1) > 1): ?><a class="base-btn" href="?page=<?= $data['page'] - 1 ?>">Назад</a><?php endif; ?>
        <?php if(count($items) === 30): ?><a class="base-btn" href="?page=<?= $data['page'] + 1 ?>">Далее</a><?php endif; ?>
    </nav>
</section>

<dialog class="wl-dialog admin-dialog" id="report-review-dialog" aria-labelledby="report-review-title">
    <form method="POST" action="/admin/reports" class="moderation-form" data-report-review-form>
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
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
                <?php foreach($statusLabels as $value => $label): ?><option value="<?= $value ?>"><?= $label ?></option><?php endforeach; ?>
            </select>
            <label><input type="checkbox" name="ban_target" value="1"> Заблокировать объект (при удовлетворении жалобы, с причиной)</label>
            <label for="moderator-note">Комментарий модератора (необязательно)</label>
            <textarea class="base-input" id="moderator-note" name="moderator_note" rows="3" maxlength="2000"></textarea>
        </div>
        <p class="admin-subtitle" data-dialog-mode>Решение сохраняется в базе данных.</p>
        <div class="dialog-actions">
            <button type="button" class="base-btn admin-secondary-btn" data-dialog-close>Отмена</button>
            <button type="submit" class="base-btn">Сохранить статус</button>
        </div>
    </form>
</dialog>
