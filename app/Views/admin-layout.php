<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link rel="stylesheet" href="/css/admin.css">
    <link rel="icon" href="/images/logo.svg" type="image/x-icon">
</head>
<body>

    <header class="header">

        <div class="header-logo">
            <img class="header-logo-img" src="/images/logo.svg" alt="Логотип">
            <a href="/" class="header-logo-title">WatchLobby</a>
        </div>

        <button class="header-menu-toggle" type="button" aria-controls="admin-menu" aria-expanded="false" aria-label="Открыть меню">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="header-admin-menu" id="admin-menu">
            <div class="header-admin-title">
                <p class="header-admin-title p">Админ-панель</p>
            </div>

            <div class="header-user-nav">

            <a class="header-profile-user" href="/profile">
                <?php if (\App\Utils\AuthHelper::avatar() !== ''): ?>
                    <img class="header-profile-avatar" src="/uploads/avatars/<?= \App\Utils\AuthHelper::avatar()?>" alt="Аватар профиля">

                <?php else: ?>
                    <img class="header-profile-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
                <?php endif; ?>
                <p class="header-profile-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login()) ?></p>
            </a>

            <div class="header-profile-dropdown">
                <a class="header-nav-item" href="/profile">Профиль</a>
                <form class="header-logout-form" method="POST" action="/logout">
                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                    <button class="header-nav-item header-logout-button" type="submit">Выйти</button>
                </form>
            </div>
            </div>
        </div>

    </header>

    <main class="main-content">
        <div class="<?=$wrapper?>">
        <?= $content?>
        </div>
    </main>
    <script src="/js/menu.js" defer></script>
</body>
</html>
