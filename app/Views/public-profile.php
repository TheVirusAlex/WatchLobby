<section class="profile-block">
    <h1 class="profile-block-title">Профиль пользователя</h1>

    <div class="profile-block-user">
        <div class="profile-user-info">
            <?php if (!empty($data['user']['avatar'])): ?>
                <img class="profile-user-avatar" src="/uploads/avatars/<?= htmlspecialchars((string)$data['user']['avatar'], ENT_QUOTES, 'UTF-8') ?>" alt="Аватар профиля">
            <?php else: ?>
                <img class="profile-user-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
            <?php endif; ?>

            <p class="profile-user-login"><?= htmlspecialchars((string)$data['user']['login'], ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    </div>
    <a class="moderation-link" href="/report?target_type=user&amp;user_id=<?= (int)$data['user']['id'] ?>">Пожаловаться на пользователя</a>
</section>
