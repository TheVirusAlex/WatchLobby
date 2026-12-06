<?php
    $demoRoom = empty($data['room']) && !isset($_GET['id']);
    $roomId = $demoRoom ? 201 : (int)($data['room']['id'] ?? 0);
    $participants = $demoRoom ? [
        ['id' => 101, 'login' => 'VirusAlex', 'is_self' => true],
        ['id' => 102, 'login' => 'Aleksandr']
    ] : ($data['participants'] ?? []);
?>
<section class="page-block watch-room">
    <div class="page-heading">
        <div>
            <a href="/rooms" class="back-text">← К комнатам</a>
            <h1><?= htmlspecialchars((string)($data['room']['name'] ?? 'Комната просмотра')) ?></h1>
            <p class="page-subtitle">Совместный просмотр<?= $demoRoom ? ' · Демо-комната' : '' ?></p>
        </div>
        <?php if ($roomId > 0): ?>
            <a class="base-btn secondary-btn report-btn" href="/report?room_id=<?= $roomId ?><?= $demoRoom ? '&amp;demo=1' : '' ?>">Пожаловаться на комнату</a>
        <?php endif; ?>
    </div>
    <div class="watch-grid">
        <div class="video-block">
            <video controls playsinline preload="metadata" aria-label="Видеоплеер"></video>
            <p>Видео не подключено</p>
        </div>
        <section class="content-card chat-block" aria-labelledby="chat-title">
            <div class="chat-heading">
                <h2 id="chat-title">Чат комнаты</h2>
                <small class="muted">Демо · локальные сообщения</small>
            </div>
            <div class="chat-messages" id="chat-messages" role="log" aria-label="Сообщения" tabindex="0">
                <p class="muted chat-empty">Здесь появятся сообщения участников.</p>
            </div>
            <form class="chat-form" data-demo-chat>
                <label class="sr-only" for="chat-input">Сообщение</label>
                <input id="chat-input" name="message" class="base-input" placeholder="Написать сообщение…" required maxlength="500">
                <button class="base-btn chat-send" type="submit" aria-label="Отправить сообщение">➤</button>
            </form>
        </section>
        <div class="watch-details">
            <div class="content-card sync-block">
                <h2>Синхронизация</h2>
                <p>Ожидание подключения к серверу комнаты</p>
            </div>
            <section class="content-card">
                <h2>Участники</h2>
                <?php if (!empty($participants)): ?>
                    <ul class="participant-list">
                        <?php foreach ($participants as $participant): ?>
                            <?php $participantId = (int)($participant['user_id'] ?? $participant['id'] ?? 0); ?>
                            <li class="participant-row">
                                <img src="/images/icons/profile.svg" alt="">
                                <span class="participant-name"><?= htmlspecialchars((string)($participant['login'] ?? 'Участник')) ?></span>
                                <?php if ($participantId > 0 && empty($participant['is_self']) && (string)($participant['login'] ?? '') !== (string)\App\Utils\AuthHelper::login()): ?>
                                    <a class="base-btn secondary-btn participant-report" href="/report?<?= htmlspecialchars(http_build_query(['target_type' => 'user', 'user_id' => $participantId, 'room_id' => $roomId] + ($demoRoom ? ['demo' => '1'] : []))) ?>" aria-label="Пожаловаться на <?= htmlspecialchars((string)($participant['login'] ?? 'участника')) ?>">Пожаловаться</a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="muted">Список участников пока пуст.</p>
                <?php endif; ?>
            </section>
        </div>
    </div>
</section>
