<section class="page-block">
    <div class="page-heading">
        <div>
            <h1>Открытые комнаты</h1>
            <p class="page-subtitle">Найдите компанию для совместного просмотра.</p>
        </div><a class="base-btn action-btn" href="/createroom">Создать комнату</a>
    </div>
    <form class="filter-row" action="/rooms" method="GET"><input class="base-input" type="search" name="search" aria-label="Название комнаты" placeholder="Поиск по названию" value="<?= htmlspecialchars((string)($data['search'] ?? '')) ?>"><button class="base-btn" type="submit">Найти</button></form>
    <div class="room-list">
        <?php foreach (($data['rooms'] ?? []) as $room): ?>
            <article class="room-card">
                <div class="room-cover" aria-hidden="true">▶</div>
                <div class="room-card-info">
                    <h2><?= htmlspecialchars((string)($room['name'] ?? 'Комната')) ?></h2>
                    <p>Участников: <?= (int)($room['participants'] ?? 0) ?></p>
                </div>
                <div class="room-card-actions"><a class="base-btn" href="/room?id=<?= (int)($room['id'] ?? 0) ?>">Присоединиться</a><?php if (\App\Utils\AuthHelper::check() && (int)($room['id'] ?? 0) > 0): ?><a class="base-btn secondary-btn" href="/report?room_id=<?= (int)$room['id'] ?>">Пожаловаться</a><?php endif; ?></div>
            </article>
        <?php endforeach; ?>
        <?php if (empty($data['rooms'])): ?><div class="empty-block">
                <h2>Комнаты не найдены</h2>
                <p>Создайте свою комнату или попробуйте другой запрос.</p><a href="/createroom" class="base-btn action-btn">Создать комнату</a>
            </div><?php endif; ?>
    </div>
</section>
