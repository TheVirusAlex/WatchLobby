<section class="page-block narrow-block">
    <p class="eyebrow">Тестовый режим</p>
    <h1>Оформление Premium</h1>
    <p class="page-subtitle">Это демонстрация оплаты. Деньги не списываются, банковские данные не нужны.</p>
    <div class="content-card">
        <h2>WatchLobby Premium</h2>
        <p class="price"><?= htmlspecialchars((string)($data['price'] ?? 'Тестовая стоимость')) ?></p><button type="button" class="base-btn action-btn" data-test-payment>Симулировать оплату</button>
        <p id="payment-result" role="status"></p>
    </div><a class="back-text" href="/premium">← К тарифам</a>
</section>
