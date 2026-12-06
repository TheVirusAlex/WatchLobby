<?php
    $demo = ($_GET['demo'] ?? '') === '1' || (($_GET['demo'] ?? '') !== '0' && empty($data['stats']));
    $stats = $demo ? ['users' => 124, 'rooms' => 18, 'reports' => 3] : ($data['stats'] ?? []);
?>
<section class="admin-block">
    <div><h1 class="admin-title">Статистика</h1><p class="admin-subtitle">Обзор показателей сервиса</p></div>
    <?php if ($demo): ?>
        <p class="demo-notice">Демонстрационные показатели. Не являются статистикой сервиса.</p>
    <?php endif; ?>
    <div class="admin-stats">
        <?php foreach (['users' => 'Пользователи', 'rooms' => 'Комнаты', 'reports' => 'Жалобы'] as $key => $label): ?>
            <article class="users-table-block">
                <h2><?= $label ?></h2>
                <p class="stat-number"><?= isset($stats[$key]) ? (int)$stats[$key] : '—' ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>
