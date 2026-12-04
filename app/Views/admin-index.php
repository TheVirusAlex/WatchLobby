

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
        <p class="users-table-title">Редактирование пользователей</p>

        <form class="users-table-search" method="GET" action="/admin" name="userSearchForm">
            <input type="text" class="base-input users-search-input" id="usersSearchInput" placeholder="Поиск по ID, Email или Login" name="userSearchInput" value="<?= htmlspecialchars($data['search']) ?>"/>
            <select class="base-input users-filter-list" name="userSearchFilter">
                <option class="users-filter-option" value="all" <?= $data["filter"] === 'all' ? 'selected' : '' ?>>Все пользователи</option>
                <option class="users-filter-option" value="admins" <?= $data["filter"] === 'admins' ? 'selected' : '' ?>>Администраторы</option>
                <option class="users-filter-option" value="banned" <?= $data["filter"] === 'banned' ? 'selected' : '' ?>>Заблокированные</option>
                <option class="users-filter-option" value="deleted" <?= $data["filter"] === 'deleted' ? 'selected' : '' ?>>Удаленные</option>
            </select>

            <button class="base-btn search-users">Найти</button>

        </form>

        <?php if (empty($data["users"])): ?>

            <div class="admin-empty">
                <p>Пользователи не найдены.</p>
                <?php if ($data["search"] !== ''): ?>
                    <p>По запросу «<?= htmlspecialchars($data["search"]) ?>» ничего нет. <a class="base-btn break-search" href="/admin">Сбросить поиск</a></p>
                <?php endif; ?>
            </div>

        <?php else: ?>

        <?php foreach ($data["users"] as $user): ?>
            <form method="POST" action="/admin" id="user-form-<?= (int)$user['id'] ?>">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
            </form>
        <?php endforeach; ?>

        <div class="table-wrap">

            <table class="users-table">
                <thead class="users-table-head">
                    <tr class="table-head-item">
                        <th class="table-head-item th">ID</th>
                        <th class="table-head-item th">Логин</th>
                        <th class="table-head-item th">Email</th>
                        <th class="table-head-item th">Роль</th>
                        <th class="table-head-item th">Статус</th>
                        <th class="table-head-item th">Блокировка</th>
                        <th class="table-head-item th">Действие</th>
                    </tr>
                </thead>
                <tbody class="users-table-body">
                     <?php foreach ($data["users"] as $user): ?>

                        <tr class="table-body-item">
                            <td class="table-body-item td"><?= htmlspecialchars($user["id"]) ?></td>
                            <td class="table-body-item td avatar">

                                   <?php if (!empty($user['avatar'])): ?>
                                        <img class="user-profile-avatar"
                                            src="/uploads/avatars/<?= htmlspecialchars($user['avatar']) ?>"
                                            alt="Аватар">
                                    <?php else: ?>
                                        <img class="user-profile-avatar"
                                            src="/images/icons/profile.svg"
                                            alt="Аватар по умолчанию">
                                    <?php endif; ?>

                                <?= htmlspecialchars($user["login"]) ?>
                            </td>
                            <td class="table-body-item td"><?= htmlspecialchars($user["email"]) ?></td>
                            <td class="table-body-item td">
                                <select class="base-input users-filter-list" form="user-form-<?= (int)$user['id']?>" name="role">
                                    <option class="users-filter-option" value="user" <?= $user['role'] === 'user'  ? 'selected' : '' ?>>Пользователь</option>
                                    <option class="users-filter-option" value="admin" <?= $user['role'] === 'admin'  ? 'selected' : '' ?>>Администратор</option>
                                </select>
                            </td>
                            <td class="table-body-item td"><?= (int)$user['is_deleted'] === 0 ? 'Активен' : 'Удалён' ?></td>
                            <td class="table-body-item td">
                                <select class="base-input users-filter-list" form="user-form-<?= (int)$user['id']?>" name="is_banned">
                                    <option class="users-filter-option" value="false" <?= (int)$user['is_banned'] === 0 ? 'selected' : '' ?>>Не заблокирован</option>
                                    <option class="users-filter-option" value="true" <?= (int)$user['is_banned'] === 1 ? 'selected' : '' ?>>Заблокирован</option>
                                </select>
                            </td>
                            <td class="table-body-item td">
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
                    <a href="?<?= http_build_query(['userSearchInput' => $data["search"], 'userSearchFilter' => $data["filter"], 'page' => $data["page"] - 1]) ?>" class="base-btn pagination-arrow" aria-label="Назад"><</a>
                <?php endif; ?>

                <p class="base-btn current-page" aria-current="page"><?= $data["page"] ?></p>

                <?php if ($data["page"] < $data["pages"]): ?>
                    <a href="?<?= http_build_query(['userSearchInput' => $data["search"], 'userSearchFilter' => $data["filter"], 'page' => $data["page"] + 1]) ?>" class="base-btn pagination-arrow" aria-label="Вперёд">></a>
                <?php endif; ?>

            </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>

</div>
   