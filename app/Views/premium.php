<section class="page-block">
    <div class="center-heading">
        <p class="eyebrow">Тарифы WatchLobby</p>
        <h1>Больше возможностей для просмотра</h1>
        <p class="page-subtitle">Выберите подходящий формат общения.</p>
    </div>
    <div class="pricing-grid">
        <article class="content-card tariff-card">
            <h2>Free</h2>
            <p class="price">Бесплатно</p>
            <ul>
                <li>1 приватная комната</li>
                <li>Совместный просмотр</li>
                <li>Чат участников</li>
            </ul><a class="base-btn secondary-btn" href="/createroom">Начать просмотр</a>
        </article>
        <article class="content-card tariff-card premium-card">
            <p class="eyebrow">Расширенные возможности</p>
            <h2>Premium</h2>
            <p class="price"><?= htmlspecialchars((string)($data['price'] ?? 'Цена уточняется')) ?></p>
            <ul>
                <li>До 10 комнат</li>
                <li>До 10 участников</li>
                <li>Публичные комнаты</li>
                <li>Все возможности Free</li>
            </ul><a class="base-btn" href="/payment">Попробовать Premium</a>
        </article>
    </div>
</section>