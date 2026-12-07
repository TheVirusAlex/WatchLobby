<?php
    $rooms = $data['rooms'] ?? [];
    $coverDirectory = '/uploads/room-covers/';
?>

<div class="profile-dashboard">
    <aside class="profile-block profile-sidebar" aria-labelledby="profile-title">
        <h1 class="profile-block-title" id="profile-title">Профиль</h1>

        <div class="profile-user-info">
            <?php if (\App\Utils\AuthHelper::avatar() !== ''): ?>
                <img class="profile-user-avatar" src="/uploads/avatars/<?= htmlspecialchars(\App\Utils\AuthHelper::avatar(), ENT_QUOTES, 'UTF-8') ?>" alt="Аватар профиля">
            <?php else: ?>
                <img class="profile-user-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
            <?php endif; ?>

            <p class="profile-user-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login(), ENT_QUOTES, 'UTF-8') ?></p>
        </div>

        <a class="base-btn edit-profile" href="/editprofile">Редактировать</a>

        <?php if (!empty(\App\Utils\VideoSource::config()['public_profiles']) || !empty($data['public_profile'])): ?>
            <form method="POST" action="/profile/public" class="field-stack">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
                <label><input type="checkbox" name="public_profile" value="1" <?= !empty($data['public_profile']) ? 'checked' : '' ?>> Показывать логин, аватар, ID и дату регистрации в публичном профиле и поиске.</label>
                <button class="base-btn">Сохранить публичность</button>
            </form>
        <?php endif; ?>
        <nav class="profile-links" aria-label="Управление аккаунтом">
            <a href="/rooms">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="13" rx="2"/>
                    <path d="m10 8 5 2.5-5 2.5z M8 21h8 M12 17v4"/>
                </svg>
                <span>Открытые комнаты</span>
            </a>

            <a href="/createroom">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 8v8 M8 12h8"/>
                </svg>
                <span>Создать комнату</span>
            </a>

            <a href="/premium">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m3 7 5 4 4-6 4 6 5-4-2 12H5L3 7z M6 22h12"/>
                </svg>
                <span>Тарифы и подписка</span>
            </a>

            <form class="logout-form" method="POST" action="/logout">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">

                <button class="logout-button" type="submit">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M10 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5 M9 12h12 M17 8l4 4-4 4"/>
                    </svg>
                    <span>Выйти</span>
                </button>
            </form>
        </nav>
    </aside>

    <section class="page-block profile-rooms" aria-labelledby="profile-rooms-title">
        <div class="page-heading profile-rooms-heading">
            <h2 id="profile-rooms-title">Мои комнаты <span class="profile-room-count">(<?= count($rooms) ?>)</span></h2>
            <a class="base-btn profile-create-room" href="/createroom">+ Создать комнату</a>
        </div>

        <?php if (empty($rooms)): ?>
            <div class="empty-block profile-rooms-empty">
                <svg class="profile-empty-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="16" rx="3"/>
                    <path d="m10 9 5 3-5 3z"/>
                </svg>
                <h3>У вас пока нет комнат</h3>
                <p class="muted">Создайте комнату и пригласите друзей на совместный просмотр.</p>
                <a class="base-btn action-btn" href="/createroom">Создать первую комнату</a>
            </div>
        <?php else: ?>
            <div class="profile-rooms-grid">
                <?php foreach ($rooms as $room): ?>
                    <?php
                        $roomId = (int)$room['id'];
                        $banned = !empty($room['is_banned']);
                        $frozen = !empty($room['is_frozen']);
                        $available = !$banned && !$frozen;
                        $roomStatus = $banned ? 'Заблокирована администратором' : ($frozen ? 'Заморожена: Premium истёк' : 'Активна');
                        $statusClass = $banned ? 'is-banned' : ($frozen ? 'is-frozen' : 'is-active');

                        // В базе может храниться имя файла или готовый локальный путь.
                        $cover = trim((string)($room['cover'] ?? ''));
                        $coverUrl = '';

                        if ($cover !== '') {
                            $relativeCover = ltrim($cover, '/');
                            $segments = explode('/', $relativeCover);

                            if (!in_array('..', $segments, true) && !in_array('.', $segments, true) && !str_contains($cover, '\\')) {
                                if (str_starts_with($relativeCover, 'uploads/')) {
                                    $coverUrl = '/' . implode('/', array_map('rawurlencode', $segments));
                                } elseif ($cover === basename($cover)) {
                                    $coverUrl = $coverDirectory . rawurlencode($cover);
                                }
                            }
                        }
                    ?>

                    <article class="content-card profile-room-card">
                        <div class="profile-room-cover">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 9h18v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z M3 9 2 5l17-4 1 4-17 4 M7 4l3 3 M13 2.5l3 3"/>
                                <path d="m10 12 5 3-5 3z"/>
                            </svg>

                            <?php if ($coverUrl !== ''): ?>
                                <img src="<?= htmlspecialchars($coverUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" onerror="this.hidden = true">
                            <?php endif; ?>
                        </div>

                        <div class="room-card-info profile-room-info">
                            <h3><?= htmlspecialchars((string)$room['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p class="profile-room-status <?= $statusClass ?>"><?= $roomStatus ?></p>
                        </div>

                        <div class="room-card-actions profile-room-actions">
                            <?php if ($available): ?>
                                <a class="base-btn" href="/room?id=<?= $roomId ?>">Открыть</a>
                            <?php endif; ?>

                            <form action="/room/delete" method="POST" onsubmit="return confirm('Удалить комнату?')">
                                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="room_id" value="<?= $roomId ?>">

                                <button class="base-btn secondary-btn profile-room-delete" type="submit" title="Удалить комнату" aria-label="Удалить комнату: <?= htmlspecialchars((string)$room['name'], ENT_QUOTES, 'UTF-8') ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M3 6h18 M9 6V3h6v3 M5 6l1 14a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1l1-14 M10 10v7 M14 10v7"/>
                                    </svg>
                                </button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
