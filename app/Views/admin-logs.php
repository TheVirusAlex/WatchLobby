<?php
    use App\Utils\LogFormatter as Log;
    $escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="admin-block">
    <div class="admin-block-title">
        <div>
            <h1 class="admin-title">Системный журнал</h1>
            <p class="admin-subtitle">Время UTC. Полные технические журналы находятся вне публичной директории сайта.</p>
        </div>
    </div>

    <div class="users-table-block admin-panel">
        <form method="GET" action="/admin/logs" class="field-stack">
            <label>Категория
                <select class="base-input" name="channel">
                    <?php foreach($data['channels'] as $channel): ?>
                        <option value="<?= $escape($channel) ?>" <?= $channel === $data['channel'] ? 'selected' : '' ?>><?= $escape(Log::CHANNELS[$channel] ?? $channel) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Дата
                <input class="base-input" type="date" name="date" value="<?= $escape($data['date']) ?>">
            </label>
            <label>IP
                <input class="base-input" name="ip" value="<?= $escape($data['ip']) ?>">
            </label>
            <label>ID пользователя
                <input class="base-input" type="number" min="1" name="user_id" value="<?= $escape($data['user'] ?: '') ?>">
            </label>
            <label>Событие
                <input class="base-input" name="event" placeholder="Например: audit" value="<?= $escape($data['event']) ?>">
            </label>
            <button class="base-btn" type="submit">Найти</button>
        </form>

        <div class="table-wrap admin-card-wrap" role="region" aria-label="Системный журнал">
            <table class="users-table admin-card-table" role="table">
                <thead class="users-table-head" role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Время</th>
                        <th scope="col" role="columnheader">Событие</th>
                        <th scope="col" role="columnheader">Пользователь / IP</th>
                        <th scope="col" role="columnheader">Детали</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php if(empty($data['rows'])): ?>
                        <tr role="row"><td role="cell" colspan="4" class="table-empty">Записи не найдены.</td></tr>
                    <?php endif; ?>
                    <?php foreach($data['rows'] as $row): ?>
                        <tr role="row">
                            <td role="cell" data-label="Время"><?= $escape(Log::time($row['time'] ?? null)) ?></td>
                            <td role="cell" data-label="Событие"><?= $escape(Log::title($row)) ?></td>
                            <td role="cell" data-label="Пользователь / IP">
                                <div>
                                    <?php $actor = (int)($row['admin_id'] ?? $row['user_id'] ?? 0); ?>
                                    <?php if($actor > 0): ?>
                                        <a class="moderation-link" href="/admin?user_id=<?= $actor ?>"><?= $escape($data['logins'][$actor] ?? 'Пользователь') ?> (ID: <?= $actor ?>)</a>
                                    <?php else: ?>—<?php endif; ?>
                                    <br><?= $escape($row['ip'] ?? '—') ?>
                                </div>
                            </td>
                            <td role="cell" data-label="Детали" class="journal-detail">
                                <div>
                                    <?php foreach(Log::details($row) as $label => $value): ?>
                                        <div><strong><?= $escape($label) ?>:</strong> <?= $escape($value) ?></div>
                                    <?php endforeach; ?>
                                    <details>
                                        <summary>Исходная запись JSON</summary>
                                        <pre><?= $escape(json_encode($row, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?></pre>
                                    </details>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <p class="admin-subtitle admin-table-hint">Всего: <?= $escape($data['total']) ?></p>
        <?php $params = ['channel'=>$data['channel'],'date'=>$data['date'],'ip'=>$data['ip'],'user_id'=>$data['user'],'event'=>$data['event']]; ?>
        <nav class="pagination" aria-label="Пагинация">
            <?php if($data['page'] > 1): ?>
                <a class="base-btn" href="?<?= $escape(http_build_query($params+['page'=>$data['page']-1])) ?>">Назад</a>
            <?php endif; ?>
            <?php if($data['page']*50 < $data['total']): ?>
                <a class="base-btn" href="?<?= $escape(http_build_query($params+['page'=>$data['page']+1])) ?>">Далее</a>
            <?php endif; ?>
        </nav>
    </div>
</section>
