<?php
    $data = $data ?? [];
    $data += ['search' => '', 'filter' => 'all', 'users' => [], 'pages' => 1, 'page' => 1];
    $demoUsers = ($_GET['demo'] ?? '') === '1' || (($_GET['demo'] ?? '') !== '0' && empty($data['users']) && $data['search'] === '' && $data['filter'] === 'all');
    $users = $demoUsers ? [
        ['id' => 101, 'login' => 'VirusAlex', 'email' => 'alex@example.test', 'role' => 'admin', 'is_deleted' => 0, 'is_banned' => 0],
        ['id' => 102, 'login' => 'Aleksandr', 'email' => 'user@example.test', 'role' => 'user', 'is_deleted' => 0, 'is_banned' => 0],
        ['id' => 103, 'login' => 'CinemaFan', 'email' => 'cinema@example.test', 'role' => 'user', 'is_deleted' => 0, 'is_banned' => 1]
    ] : $data['users'];
    if ($demoUsers) {
        if (isset($_GET['userSearchInput']) && is_string($_GET['userSearchInput'])) $data['search'] = $_GET['userSearchInput'];
        if (isset($_GET['userSearchFilter']) && is_string($_GET['userSearchFilter'])) $data['filter'] = $_GET['userSearchFilter'];
        $users = array_filter($users, function ($user) use ($data) {
            $search = (string)$data['search'];
            $matches = $search === '' || stripos($user['login'], $search) !== false || stripos($user['email'], $search) !== false || (string)$user['id'] === $search;
            return $matches && match ($data['filter']) {
                'admins' => $user['role'] === 'admin',
                'banned' => (int)$user['is_banned'] === 1,
                'deleted' => (int)$user['is_deleted'] === 1,
                default => true
            };
        });
    }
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
            <?php if (in_array($_GET['demo'] ?? '', ['0', '1'], true)): ?><input type="hidden" name="demo" value="<?= $_GET['demo'] ?>"><?php endif; ?>
            <input type="text" class="base-input users-search-input" id="usersSearchInput" placeholder="Поиск по ID, Email или Login" name="userSearchInput" aria-label="Поиск пользователей" value="<?= htmlspecialchars($data['search']) ?>"/>
            <select class="base-input users-filter-list" name="userSearchFilter" aria-label="Фильтр пользователей">
                <option class="users-filter-option" value="all" <?= $data["filter"] === 'all' ? 'selected' : '' ?>>Все пользователи</option>
                <option class="users-filter-option" value="admins" <?= $data["filter"] === 'admins' ? 'selected' : '' ?>>Администраторы</option>
                <option class="users-filter-option" value="banned" <?= $data["filter"] === 'banned' ? 'selected' : '' ?>>Заблокированные</option>
                <option class="users-filter-option" value="deleted" <?= $data["filter"] === 'deleted' ? 'selected' : '' ?>>Удаленные</option>
            </select>

            <button class="base-btn search-users">Найти</button>

        </form>

        <?php if ($demoUsers): ?>
            <p class="demo-notice">Демонстрационные пользователи. Изменения отключены; эти записи не находятся в базе данных.</p>
        <?php endif; ?>
        <?php if (empty($users)): ?>

            <div class="admin-empty">
                <p>Пользователи не найдены.</p>
                <?php if ($data["search"] !== ''): ?>
                    <p>По запросу «<?= htmlspecialchars($data["search"]) ?>» ничего нет. <a class="base-btn break-search" href="/admin<?= $demoUsers ? '?demo=1' : '?demo=0' ?>">Сбросить поиск</a></p>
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
                                <select class="base-input users-filter-list" form="user-form-<?= (int)$user['id']?>" name="role" aria-label="Роль пользователя" <?= $demoUsers ? 'disabled' : '' ?>>
                                    <option class="users-filter-option" value="user" <?= $user['role'] === 'user'  ? 'selected' : '' ?>>Пользователь</option>
                                    <option class="users-filter-option" value="admin" <?= $user['role'] === 'admin'  ? 'selected' : '' ?>>Администратор</option>
                                </select>
                            </td>
                            <td class="table-body-item td" role="cell" data-label="Статус"><?= (int)$user['is_deleted'] === 0  ? 'Активен' : 'Удалён' ?></td>
                            <td class="table-body-item td" role="cell" data-label="Блокировка">
                                <select class="base-input users-filter-list" form="user-form-<?= (int)$user['id']?>" name="is_banned" aria-label="Блокировка пользователя" <?= $demoUsers ? 'disabled' : '' ?>>
                                    <option class="users-filter-option" value="false" <?= (int)$user['is_banned'] === 0  ? 'selected' : '' ?>>Не заблокирован</option>
                                    <option class="users-filter-option" value="true" <?= (int)$user['is_banned'] === 1  ? 'selected' : '' ?>>Заблокирован</option>
                                </select>
                            </td>
                            <td class="table-body-item td" role="cell" data-label="Действие">
                                    <?php if ($demoUsers): ?>
                                        <button type="button" class="base-btn save-user" disabled>Сохранить</button>
                                    <?php else: ?>
                                    <form method="POST" action="/admin" id="user-form-<?= (int)$user['id']?>"></form>
                                    <input type="hidden" form="user-form-<?= (int)$user['id']?>" name="user_id" value="<?= (int)$user['id']?>"/>
                                    <button form="user-form-<?= (int)$user['id']?>" class="base-btn save-user">Сохранить</button>
                                    <?php endif; ?>
                               
                            </td>
                        
                        </tr>
                         <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!$demoUsers && $data["pages"] > 1): ?>

            <nav class="pagination" aria-label="Пагинация">

                <?php if ($data["page"] > 1): ?>
                    <a href="?<?= http_build_query(['usersSearchInput' => $data["search"], 'userSearchFilter' => $data["filter"], 'page' => $data["page"] - 1] + (($_GET['demo'] ?? '') === '0' ? ['demo' => '0'] : [])) ?>" class="base-btn pagination-arrow" aria-label="Назад">‹</a>
                <?php endif; ?>

                <p class="base-btn current-page" aria-current="page"><?= $data["page"] ?></p>

                <?php if ($data["page"] < $data["pages"]): ?>
                    <a href="?<?= http_build_query(['usersSearchInput' => $data["search"], 'userSearchFilter' => $data["filter"], 'page' => $data["page"] + 1] + (($_GET['demo'] ?? '') === '0' ? ['demo' => '0'] : [])) ?>" class="base-btn pagination-arrow" aria-label="Вперёд">›</a>
                <?php endif; ?>

            </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>

</div>
