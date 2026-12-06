<div class="profile-block">
    <h1 class="profile-block-title">Профиль</h1>

    <div class="profile-block-user">

        <div class="profile-user-info">

            <?php if (\App\Utils\AuthHelper::avatar() !== ''): ?>
                <img class="profile-user-avatar" src="/uploads/avatars/<?= htmlspecialchars(\App\Utils\AuthHelper::avatar()) ?>" alt="Аватар профиля">

            <?php else: ?>
                <img class="profile-user-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
            <?php endif; ?>
            
            <p class="profile-user-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login()) ?></p>

        </div>

        <a class="base-btn edit-profile" href="/editprofile">Редактировать</a>

    </div>
    <nav class="profile-links" aria-label="Управление аккаунтом">
        <a href="/editprofile">Настройки аккаунта <span>→</span></a>
        <a href="/rooms">Открытые комнаты <span>→</span></a>
        <a href="/createroom">Создать комнату <span>→</span></a>
        <a href="/premium">Тарифы и подписка <span>→</span></a>
        <a href="/logout">Выйти <span>→</span></a>
    </nav>
</div>
