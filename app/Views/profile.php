<?php
    $rooms = $data['rooms'] ?? [];
    $coverDirectory = '/uploads/room-covers/';
?>

<div class="profile-dashboard">
    <aside class="profile-block profile-sidebar" aria-labelledby="profile-title">
        <h1 class="profile-block-title" id="profile-title">Профиль</h1>

        <div class="profile-user-info">
            <?php if(\App\Utils\AuthHelper::avatar() !== ''): ?>
                <img class="profile-user-avatar" src="/uploads/avatars/<?= htmlspecialchars(\App\Utils\AuthHelper::avatar(), ENT_QUOTES, 'UTF-8') ?>" alt="Аватар профиля">
            <?php else: ?>
                <img class="profile-user-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
            <?php endif; ?>

            <p class="profile-user-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login(), ENT_QUOTES, 'UTF-8') ?></p>
        </div>

        <a class="base-btn edit-profile" href="/editprofile">Редактировать</a>

        <nav class="profile-links" aria-label="Управление аккаунтом">
            <a href="/rooms">
                <span class="wl-icon" style="--wl-icon:url(/images/icons/rooms.svg)" aria-hidden="true"></span>
                <span>Открытые комнаты</span>
            </a>

            <a href="/createroom">
                <span class="wl-icon" style="--wl-icon:url(/images/icons/create-room.svg)" aria-hidden="true"></span>
                <span>Создать комнату</span>
            </a>

            <a href="/premium">
                <span class="wl-icon" style="--wl-icon:url(/images/icons/premium.svg)" aria-hidden="true"></span>
                <span>Тарифы и подписка</span>
            </a>

            <?php if(!empty(\App\Utils\VideoSource::config()['public_profiles']) || !empty($data['public_profile'])): ?>
                <button type="button" class="profile-menu-button" data-open-dialog="profile-privacy-dialog">
                    <span class="wl-icon" style="--wl-icon:url(/images/icons/privacy-shield.svg)" aria-hidden="true"></span>
                    <span>Конфиденциальность</span>
                </button>
            <?php endif; ?>

            <form class="logout-form" method="POST" action="/logout">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">

                <button class="logout-button" type="submit">
                    <span class="wl-icon" style="--wl-icon:url(/images/icons/logout.svg)" aria-hidden="true"></span>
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

        <?php if(empty($rooms)): ?>
            <div class="empty-block profile-rooms-empty">
                <span class="wl-icon profile-empty-icon" style="--wl-icon:url(/images/icons/empty-rooms.svg)" aria-hidden="true"></span>
                <h3>У вас пока нет комнат</h3>
                <p class="muted">Создайте комнату и пригласите друзей на совместный просмотр.</p>
                <a class="base-btn action-btn" href="/createroom">Создать первую комнату</a>
            </div>
        <?php else: ?>
            <div class="profile-rooms-grid">
                <?php foreach($rooms as $room): ?>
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
                            <span class="wl-icon" style="--wl-icon:url(/images/icons/room-cover.svg)" aria-hidden="true"></span>

                            <?php if($coverUrl !== ''): ?>
                                <img src="<?= htmlspecialchars($coverUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" data-hide-broken>
                            <?php endif; ?>
                        </div>

                        <div class="room-card-info profile-room-info">
                            <h3><?= htmlspecialchars((string)$room['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p class="profile-room-status <?= $statusClass ?>"><?= $roomStatus ?></p>
                        </div>

                        <div class="room-card-actions profile-room-actions">
                            <?php if($available): ?>
                                <a class="base-btn" href="/room?id=<?= $roomId ?>">Открыть</a>
                            <?php endif; ?>

                            <form action="/room/delete" method="POST" data-confirm-action="Удалить комнату?">
                                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="room_id" value="<?= $roomId ?>">

                                <button class="base-btn secondary-btn profile-room-delete" type="submit" title="Удалить комнату" aria-label="Удалить комнату: <?= htmlspecialchars((string)$room['name'], ENT_QUOTES, 'UTF-8') ?>">
                                    <span class="wl-icon" style="--wl-icon:url(/images/icons/delete-room.svg)" aria-hidden="true"></span>
                                </button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if(!empty(\App\Utils\VideoSource::config()['public_profiles']) || !empty($data['public_profile'])): ?>
    <dialog class="wl-dialog" id="profile-privacy-dialog" aria-labelledby="profile-privacy-title">
        <div class="dialog-heading">
            <h2 id="profile-privacy-title">Конфиденциальность</h2>
            <button type="button" class="dialog-close" data-dialog-close aria-label="Закрыть">×</button>
        </div>
        <form method="POST" action="/profile/public" class="field-stack">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
            <label class="privacy-setting">
                <span class="privacy-setting-copy">Публичный профиль
                    <small>Показывать логин, аватар, ID и дату регистрации в публичном профиле и поиске.</small>
                </span>
                <input class="sr-only" type="checkbox" name="public_profile" value="1" <?= !empty($data['public_profile']) ? 'checked' : '' ?>>
                <span class="room-switch" aria-hidden="true"></span>
            </label>
            <p class="muted">Вы можете изменить настройку в любой момент.</p>
            <div class="dialog-actions">
                <button type="button" class="base-btn secondary-btn" data-dialog-close>Отмена</button>
                <button class="base-btn" type="submit">Сохранить</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
