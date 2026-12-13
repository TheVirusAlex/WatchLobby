<section class="admin-block">
    <div class="admin-block-title"><h1 class="admin-title">Комнаты</h1></div>
    <div class="table-wrap admin-card-wrap">
        <table class="users-table admin-records-table admin-card-table">
            <thead class="users-table-head">
                <tr>
                    <th scope="col">ID</th>
                    <th scope="col">Название</th>
                    <th scope="col">Статус</th>
                    <th scope="col">Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php if(empty($data['rooms'])): ?><tr><td class="table-empty" colspan="4">Комнаты не найдены.</td></tr><?php endif; ?>
            <?php foreach($data['rooms'] ?? [] as $room): ?>
                <tr>
                    <td data-label="ID"><?= (int)$room['id'] ?></td>
                    <td data-label="Название"><?= htmlspecialchars($room['name']) ?> · <?= htmlspecialchars($room['owner_login']) ?></td>
                    <td data-label="Статус">
                        <div>
                            <?= $room['is_banned'] ? 'Заблокирована' : ($room['is_frozen'] ? 'Заморожена' : 'Активна') ?>
                            <?php if(trim((string)($room['ban_reason'] ?? '')) !== ''): ?>
                                <p class="admin-subtitle"><?= htmlspecialchars($room['ban_reason']) ?></p>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Действия" class="table-actions">
                        <div class="admin-actions">
                        <?php if(empty($room['is_deleted'])): ?><a class="base-btn" href="/room?id=<?= (int)$room['id'] ?>&amp;inspect=1">Перейти в комнату</a><?php endif; ?>
                        <button class="base-btn secondary-btn" type="button" data-open-dialog="room-actions-<?= (int)$room['id'] ?>">Управление</button>
                        </div>
                        <dialog class="wl-dialog admin-dialog" id="room-actions-<?= (int)$room['id'] ?>" aria-labelledby="room-actions-title-<?= (int)$room['id'] ?>">
                            <div class="dialog-heading">
                                <h2 id="room-actions-title-<?= (int)$room['id'] ?>"><?= htmlspecialchars($room['name']) ?></h2>
                                <button class="dialog-close" type="button" data-dialog-close aria-label="Закрыть">×</button>
                            </div>
                            <div class="admin-account-panel">
                        <form action="/admin/rooms" method="POST" class="admin-account-action">
                            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
                            <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                            <input type="hidden" name="action" value="<?= $room['is_banned'] ? 'unban' : 'ban' ?>">
                            <?php if(!$room['is_banned']): ?><input class="base-input" name="ban_reason" placeholder="Причина блокировки" required maxlength="2000"><?php endif; ?>
                            <button class="base-btn"><?= $room['is_banned'] ? 'Разблокировать' : 'Заблокировать' ?></button>
                        </form>
                        <form action="/room/delete" method="POST" class="admin-account-action" data-confirm-action="Удалить комнату?">
                            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
                            <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                            <input type="hidden" name="return" value="admin">
                            <button class="base-btn danger-btn">Удалить</button>
                        </form>
                            </div>
                        </dialog>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
