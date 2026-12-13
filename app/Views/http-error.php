<section class="page-block error-page">
    <p class="error-code" aria-hidden="true"><?= (int)$data['status'] ?></p>
    <h1><?= htmlspecialchars($data['title'], ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="page-subtitle"><?= htmlspecialchars($data['message'], ENT_QUOTES, 'UTF-8') ?></p>
    <?php if($data['status'] === 401): ?>
        <a class="base-btn action-btn" href="/login">Войти</a>
    <?php else: ?>
        <a class="base-btn action-btn" href="/">На главную</a>
    <?php endif; ?>
</section>
