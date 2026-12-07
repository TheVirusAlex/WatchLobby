<section class="page-block">
    <div class="page-heading">
        <div>
            <h1>Пользователи</h1>
            <p class="page-subtitle">Результаты поиска по логину «<?= htmlspecialchars((string)($data['query'] ?? ''), ENT_QUOTES, 'UTF-8') ?>».</p>
        </div>
    </div>

    <form class="filter-row" action="/rooms" method="GET">
        <input class="base-input" type="search" name="search" aria-label="Поиск пользователя" placeholder="@логин" value="@<?= htmlspecialchars((string)($data['query'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        <button class="base-btn" type="submit">Найти</button>
    </form>

    <div class="room-list">
        <?php foreach (($data['users'] ?? []) as $user): ?>
            <article class="room-card">
                <?php if (!empty($user['avatar'])): ?>
                    <img class="user-search-avatar" src="/uploads/avatars/<?= htmlspecialchars((string)$user['avatar'], ENT_QUOTES, 'UTF-8') ?>" alt="Аватар <?= htmlspecialchars((string)$user['login'], ENT_QUOTES, 'UTF-8') ?>">
                <?php else: ?>
                    <img class="user-search-avatar" src="/images/icons/profile.svg" alt="">
                <?php endif; ?>
                <div class="room-card-info">
                    <h2><?= htmlspecialchars((string)$user['login'], ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <div class="room-card-actions">
                    <a class="base-btn" href="/user?id=<?= (int)$user['id'] ?>">Открыть профиль</a>
                </div>
            </article>
        <?php endforeach; ?>

        <?php if (empty($data['users'])): ?>
            <div class="empty-block">
                <h2>Пользователи не найдены</h2>
                <p>Проверьте логин или попробуйте другой запрос.</p>
            </div>
        <?php endif; ?>
    </div>
</section>
