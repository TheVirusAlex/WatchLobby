<?php
$stats = $data['stats'] ?? [];
$labels = ['users' => 'Пользователи', 'rooms' => 'Комнаты', 'reports' => 'Жалобы', 'premium' => 'Premium', 'banned' => 'Заблокированные пользователи', 'available' => 'Доступные комнаты', 'registrations_today' => 'Регистрации сегодня (UTC)', 'new_reports' => 'Новые жалобы', 'messages' => 'Сообщения'];
?>
<section class="admin-block">
    <div><h1 class="admin-title">Статистика</h1><p class="admin-subtitle">Обзор показателей сервиса</p></div>
    <div class="admin-stats">
        <?php foreach($labels as $key => $label): ?>
            <article class="users-table-block">
                <h2><?= htmlspecialchars($label) ?></h2>
                <p class="stat-number"><?= (int)($stats[$key] ?? 0) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
    <?php foreach(['users' => 'Регистрации', 'rooms' => 'Создание комнат', 'reports' => 'Жалобы'] as $key => $label): ?>
        <?php $days = $data['trends'][$key] ?? []; $max = max([1, ...array_values($days)]); ?>
        <article class="users-table-block">
            <h2 class="users-table-title"><?= $label ?> за 30 дней (UTC)</h2>
            <div class="wl-stat-chart" role="img" aria-label="<?= $label ?>, максимум <?= $max ?> за день">
                <?php foreach($days as $day => $total): ?>
                    <div title="<?= $day ?>: <?= $total ?>" style="height: <?= max(1, 100 * $total / $max) ?>%"></div>
                <?php endforeach; ?>
            </div>
            <p class="admin-subtitle">Всего: <?= array_sum($days) ?> · максимум за день: <?= $max ?></p>
            <details><summary>Значения по дням</summary>
                <div class="admin-table-scroll"><table class="users-table"><thead><tr><th>Дата</th><th>Количество</th></tr></thead><tbody>
                <?php foreach($days as $day => $total): ?><tr><td><?= $day ?></td><td><?= $total ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
            </details>
        </article>
    <?php endforeach; ?>
    <article class="users-table-block">
        <h2 class="users-table-title">Комнаты по источникам видео</h2>
        <?php $total = max(1, array_sum($data['providers'] ?? [])); ?>
        <?php foreach(['direct' => 'MP4 / WebM', 'youtube' => 'YouTube', 'vk' => 'VK Видео', 'drive' => 'Google Диск'] as $key => $label): ?>
            <?php $value = (int)($data['providers'][$key] ?? 0); ?>
            <p><?= $label ?> · <?= $value ?></p>
            <progress value="<?= $value ?>" max="<?= $total ?>" aria-label="<?= $label ?>"></progress>
        <?php endforeach; ?>
    </article>
</section>
