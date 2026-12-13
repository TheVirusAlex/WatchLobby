<?php if(isset($_SESSION['admin_user_error'])): ?><p role="alert"><?= htmlspecialchars($_SESSION['admin_user_error']) ?></p><?php unset($_SESSION['admin_user_error']); endif; ?>
<?php
    $data = $data ?? [];
    $data += ['search' => '', 'filter' => 'all', 'users' => [], 'pages' => 1, 'page' => 1];
    $users = $data['users'];
?>
<div class="admin-block">
    <div class="admin-block-back">
        <a href="/" class="base-btn back-index">
            <span class="back-index-arrow" aria-hidden="true">←</span>
            Назад на сайт
        </a>
    </div>


    <div class="admin-block-title">

        <div class="admin-block-title_icon" aria-hidden="true">
            ⚙
        </div>

        <div>
            <h1 class="admin-title">Панель администратора</h1>
            <p class="admin-subtitle">Управление пользователями и настройками сервиса</p>
        </div>

    </div>

    <div class="users-table-block">
        <h2 class="users-table-title">Редактирование пользователей</h2>

        <form class="users-table-search" method="GET" action="/admin" name="userSearchForm">
            <input type="text" class="base-input users-search-input" id="userSearchInput" placeholder="Поиск по ID, Email или Login" name="userSearchInput" aria-label="Поиск пользователей" value="<?= htmlspecialchars($data['search']) ?>"/>
            <select class="base-input users-filter-list" name="userSearchFilter" aria-label="Фильтр пользователей">
                <option class="users-filter-option" value="all" <?= $data["filter"] === 'all' ? 'selected' : '' ?>>Все пользователи</option>
                <option class="users-filter-option" value="admins" <?= $data["filter"] === 'admins' ? 'selected' : '' ?>>Администраторы</option>
                <option class="users-filter-option" value="banned" <?= $data["filter"] === 'banned' ? 'selected' : '' ?>>Заблокированные</option>
                <option class="users-filter-option" value="verified" <?= $data["filter"] === 'verified' ? 'selected' : '' ?>>Почта подтверждена</option>
                <option class="users-filter-option" value="unverified" <?= $data["filter"] === 'unverified' ? 'selected' : '' ?>>Почта не подтверждена</option>
                <option class="users-filter-option" value="deleted" <?= $data["filter"] === 'deleted' ? 'selected' : '' ?>>Удаленные</option>
            </select>

            <button class="base-btn search-users">Найти</button>

        </form>
        <?php if(empty($users)): ?>

            <div class="admin-empty">
                <p>Пользователи не найдены.</p>
                <?php if($data["search"] !== ''): ?>
                    <p>По запросу «<?= htmlspecialchars($data["search"]) ?>» ничего нет. <a class="base-btn break-search" href="/admin">Сбросить поиск</a></p>
                <?php endif; ?>
            </div>

        <?php else: ?>

        <div class="table-wrap admin-card-wrap" tabindex="0" role="region" aria-label="Таблица пользователей">

            <table class="users-table admin-card-table" role="table">
                <thead class="users-table-head" role="rowgroup">
                    <tr class="table-head-item" role="row">
                        <th role="columnheader" scope="col" class="table-head-item th">ID</th>
                        <th role="columnheader" scope="col" class="table-head-item th">Логин</th>
                        <th role="columnheader" scope="col" class="table-head-item th">Email</th>
                        <th role="columnheader" scope="col" class="table-head-item th">Роль</th>
                        <th role="columnheader" scope="col" class="table-head-item th">Статус</th>
                        <th role="columnheader" scope="col" class="table-head-item th">Блокировка</th>
                        <th role="columnheader" scope="col" class="table-head-item th">Действие</th>
                    </tr>
                </thead>
                <tbody class="users-table-body" role="rowgroup">
                     <?php foreach($users as $user): ?>


                        <tr class="table-body-item" role="row">
                            <td class="table-body-item td" role="cell" data-label="ID"><?= htmlspecialchars($user["id"]) ?></td>
                            <td class="table-body-item td avatar" role="cell" data-label="Логин">

                                <span class="admin-user-identity">
                                   <?php if(!empty($user['avatar'])): ?>
                                        <img class="user-profile-avatar"
                                            src="/uploads/avatars/<?= htmlspecialchars($user['avatar']) ?>"
                                            alt="Аватар">
                                    <?php else: ?>
                                        <img class="user-profile-avatar"
                                            src="/images/icons/profile.svg"
                                            alt="Аватар по умолчанию">
                                    <?php endif; ?>

                                <span><?= htmlspecialchars($user["login"]) ?></span>
                                </span>
                            </td>
                            <td class="table-body-item td" role="cell" data-label="Email"><div><?=  htmlspecialchars($user["email"]) ?><br><small><?= !empty($user['email_verified_at']) ? 'Подтверждён' : 'Не подтверждён' ?></small></div></td>
                            <td class="table-body-item td" data-label="Роль"><?= htmlspecialchars(['user'=>'Пользователь','admin'=>'Администратор','sysadmin'=>'Системный администратор'][$user['role']] ?? $user['role']) ?></td>
                            <td class="table-body-item td" data-label="Статус"><div><?=  $user['is_deleted'] ? 'Удалён' : 'Активен' ?><br>Premium: <?= htmlspecialchars($user['premium_date'] ?? '—') ?></div></td>
                            <td class="table-body-item td" data-label="Блокировка"><?= $user['is_banned'] ? 'Заблокирован' : 'Нет' ?></td>
                            <td class="table-body-item td" data-label="Действие" class="table-actions">
                                <?php if(!$user['is_deleted'] && $user['role'] !== 'sysadmin' && (int)$user['id'] !== (int)\App\Utils\AuthHelper::user()['id'] && ($user['role'] === 'user' || \App\Utils\AuthHelper::isSystemAdmin())): ?>
                                    <?php $actions = ['ban'=>['Блокировка', ['true'=>'Заблокировать','false'=>'Разблокировать']], 'premium'=>['Выдать Premium', ['1'=>'1 месяц','3'=>'3 месяца','6'=>'6 месяцев','12'=>'12 месяцев']], 'delete'=>['Удалить аккаунт', []]];
                                    if (\App\Utils\AuthHelper::isSystemAdmin()) { $actions['role'] = ['Роль', ['user'=>'Пользователь','admin'=>'Администратор']]; $actions['premium_remove'] = ['Снять Premium', []]; } ?>
                                    <button class="base-btn secondary-btn" type="button" data-open-dialog="account-actions-<?= (int)$user['id'] ?>">Действия ⋯</button>
                                    <dialog class="wl-dialog admin-dialog" id="account-actions-<?= (int)$user['id'] ?>" aria-labelledby="account-title-<?= (int)$user['id'] ?>">
                                        <div class="dialog-heading">
                                            <h2 id="account-title-<?= (int)$user['id'] ?>"><?= htmlspecialchars($user['login']) ?></h2>
                                            <button type="button" class="dialog-close" data-dialog-close aria-label="Закрыть">×</button>
                                        </div>
                                        <div class="admin-account-panel">
                                            <?php foreach($actions as $action => [$label, $options]): ?>
                                                <details class="admin-action-item">
                                                    <summary><?= htmlspecialchars($label) ?></summary>
                                                    <form method="POST" action="/admin" class="admin-account-action" <?= in_array($action, ['delete', 'premium_remove'], true) ? 'data-confirm-action' : '' ?>>
                                                        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
                                                        <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                                                        <input type="hidden" name="action" value="<?= $action ?>">
                                                        <?php if($options): ?>
                                                            <label for="account-<?= (int)$user['id'] ?>-<?= $action ?>"><?= htmlspecialchars($label) ?></label>
                                                            <select id="account-<?= (int)$user['id'] ?>-<?= $action ?>" class="base-input" name="value">
                                                                <?php foreach($options as $value => $caption): ?>
                                                                    <option value="<?= $value ?>"><?= $caption ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        <?php endif; ?>
                                                        <button class="base-btn<?= $action === 'delete' ? ' danger-btn' : '' ?>" type="submit"><?= htmlspecialchars($label) ?></button>
                                                    </form>
                                                </details>
                                            <?php endforeach; ?>
                                        </div>
                                    </dialog>
                                <?php endif; ?>
                            </td>
                        </tr>
                         <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if($data["pages"] > 1): ?>

            <nav class="pagination" aria-label="Пагинация">

                <?php if($data["page"] > 1): ?>
                    <a href="?<?= http_build_query(['userSearchInput' => $data["search"], 'userSearchFilter' => $data["filter"], 'page' => $data["page"] - 1]) ?>" class="base-btn pagination-arrow" aria-label="Назад">‹</a>
                <?php endif; ?>

                <p class="base-btn current-page" aria-current="page"><?= $data["page"] ?></p>

                <?php if($data["page"] < $data["pages"]): ?>
                    <a href="?<?= http_build_query(['userSearchInput' => $data["search"], 'userSearchFilter' => $data["filter"], 'page' => $data["page"] + 1]) ?>" class="base-btn pagination-arrow" aria-label="Вперёд">›</a>
                <?php endif; ?>

            </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>

</div>
