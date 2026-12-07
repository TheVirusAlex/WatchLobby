<section class="admin-block">
    <div class="admin-block-title"><h1 class="admin-title">Комнаты</h1></div>
    <div class="table-wrap">
        <table class="users-table admin-records-table admin-card-table">
            <thead><tr><th>ID</th><th>Название</th><th>Статус</th><th>Действия</th></tr></thead>
            <tbody>
            <?php if (empty($data['rooms'])): ?><tr><td colspan="4">Комнаты не найдены.</td></tr><?php endif; ?>
            <?php foreach($data['rooms'] ?? [] as $room): ?>
                <tr>
                    <td data-label="ID"><?= (int)$room['id'] ?></td>
                    <td data-label="Название"><?= htmlspecialchars($room['name']) ?> · <?= htmlspecialchars($room['owner_login']) ?></td>
                    <td data-label="Статус"><?= $room['is_banned'] ? 'Заблокирована' : ($room['is_frozen'] ? 'Заморожена' : 'Активна') ?><p><?= htmlspecialchars($room['ban_reason'] ?? '') ?></p></td>
                    <td data-label="Действия">
                        <form action="/admin/rooms" method="POST">
                            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
                            <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                            <input type="hidden" name="action" value="<?= $room['is_banned'] ? 'unban' : 'ban' ?>">
                            <?php if(!$room['is_banned']): ?><input class="base-input" name="ban_reason" placeholder="Причина блокировки" required maxlength="2000"><?php endif; ?>
                            <button class="base-btn"><?= $room['is_banned'] ? 'Разблокировать' : 'Заблокировать' ?></button>
                        </form>
                        <form action="/room/delete" method="POST" onsubmit="return confirm('Удалить комнату?')">
                            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
                            <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                            <input type="hidden" name="return" value="admin">
                            <button class="base-btn danger-btn">Удалить</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
