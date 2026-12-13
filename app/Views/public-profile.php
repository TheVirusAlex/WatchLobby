<?php
    $user = $data['user'];
    $registeredAt = strtotime((string)($user['created_at'] ?? ''));
?>
<section class="page-block public-profile-card" aria-labelledby="public-profile-title">
    <div class="public-profile-banner" aria-hidden="true"></div>
    <div class="public-profile-content">
        <div class="public-profile-heading">
            <img class="profile-user-avatar" src="<?= !empty($user['avatar']) ? '/uploads/avatars/' . rawurlencode((string)$user['avatar']) : '/images/icons/profile.svg' ?>" alt="Аватар профиля">
            <div class="public-profile-identity">
                <h1 id="public-profile-title"><?= htmlspecialchars((string)$user['login'], ENT_QUOTES, 'UTF-8') ?></h1>
                <p>Пользователь WatchLobby</p>
            </div>
            <a class="base-btn secondary-btn" href="/report?target_type=user&amp;user_id=<?= (int)$user['id'] ?>">Пожаловаться</a>
        </div>
        <dl class="public-profile-facts">
            <div>
                <dt>На сайте с</dt>
                <dd><?= $registeredAt !== false ? date('d.m.Y', $registeredAt) : 'Не указано' ?></dd>
            </div>
            <div>
                <dt>ID пользователя</dt>
                <dd>#<?= (int)$user['id'] ?></dd>
            </div>
        </dl>
    </div>
</section>
