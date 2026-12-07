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
                <option class="users-filter-option" value="deleted" <?= $data["filter"] === 'deleted' ? 'selected' : '' ?>>Удаленные</option>
            </select>

            <button class="base-btn search-users">Найти</button>

        </form>
        <?php if (empty($users)): ?>

            <div class="admin-empty">
                <p>Пользователи не найдены.</p>
                <?php if ($data["search"] !== ''): ?>
                    <p>По запросу «<?= htmlspecialchars($data["search"]) ?>» ничего нет. <a class="base-btn break-search" href="/admin">Сбросить поиск</a></p>
                <?php endif; ?>
            </div>

        <?php else: ?>

        <div class="table-wrap" tabindex="0" role="region" aria-label="Таблица пользователей">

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
                     <?php foreach ($users as $user): ?>


                        <tr class="table-body-item" role="row">
                            <td class="table-body-item td" role="cell" data-label="ID"><?= htmlspecialchars($user["id"]) ?></td>
                            <td class="table-body-item td avatar" role="cell" data-label="Логин">

                                <span class="admin-user-identity">
                                   <?php if (!empty($user['avatar'])): ?>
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
                            <td class="table-body-item td" role="cell" data-label="Email"><?= htmlspecialchars($user["email"]) ?></td>
                            <td class="table-body-item td" role="cell" data-label="Роль">
                                <select class="base-input users-filter-list" form="user-form-<?= (int)$user['id']?>" name="role" aria-label="Роль пользователя" >
                                    <option class="users-filter-option" value="user" <?= $user['role'] === 'user'  ? 'selected' : '' ?>>Пользователь</option>
                                    <option class="users-filter-option" value="admin" <?= $user['role'] === 'admin'  ? 'selected' : '' ?>>Администратор</option>
                                </select>
                            </td>
                            <td class="table-body-item td" role="cell" data-label="Статус"><?= (int)$user['is_deleted'] === 0  ? 'Активен' : 'Удалён' ?></td>
                            <td class="table-body-item td" role="cell" data-label="Блокировка">
                                <select class="base-input users-filter-list" form="user-form-<?= (int)$user['id']?>" name="is_banned" aria-label="Блокировка пользователя" >
                                    <option class="users-filter-option" value="false" <?= (int)$user['is_banned'] === 0  ? 'selected' : '' ?>>Не заблокирован</option>
                                    <option class="users-filter-option" value="true" <?= (int)$user['is_banned'] === 1  ? 'selected' : '' ?>>Заблокирован</option>
                                </select>
                            </td>
                            <td class="table-body-item td" role="cell" data-label="Действие">

                                    <form method="POST" action="/admin" id="user-form-<?= (int)$user['id']?>"></form>
                                    <input type="hidden" name="_csrf_token" form="user-form-<?= (int)$user['id']?>" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
                                    <input type="hidden" form="user-form-<?= (int)$user['id']?>" name="user_id" value="<?= (int)$user['id']?>"/>
                                    <button form="user-form-<?= (int)$user['id']?>" class="base-btn save-user">Сохранить</button>


                            </td>

                        </tr>
                         <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($data["pages"] > 1): ?>

            <nav class="pagination" aria-label="Пагинация">

                <?php if ($data["page"] > 1): ?>
                    <a href="?<?= http_build_query(['userSearchInput' => $data["search"], 'userSearchFilter' => $data["filter"], 'page' => $data["page"] - 1]) ?>" class="base-btn pagination-arrow" aria-label="Назад">‹</a>
                <?php endif; ?>

                <p class="base-btn current-page" aria-current="page"><?= $data["page"] ?></p>

                <?php if ($data["page"] < $data["pages"]): ?>
                    <a href="?<?= http_build_query(['userSearchInput' => $data["search"], 'userSearchFilter' => $data["filter"], 'page' => $data["page"] + 1]) ?>" class="base-btn pagination-arrow" aria-label="Вперёд">›</a>
                <?php endif; ?>

            </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>

</div>
