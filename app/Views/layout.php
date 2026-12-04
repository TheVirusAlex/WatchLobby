<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link rel="stylesheet" href="/css/style.css?v=20261204">
    <link rel="icon" href="/images/logo.svg" type="image/x-icon">
</head>
<body data-snowfall="true">
    <header class="header">
        <div class="header-logo">
            <img class="header-logo-img" src="/images/logo.svg" alt="Логотип">
            <a href="/" class="header-logo-title">WatchLobby</a>
        </div>

        <button class="header-menu-toggle" type="button" aria-controls="primary-menu" aria-expanded="false" aria-label="Открыть меню">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="header-menu" id="primary-menu">
            <nav class="header-nav" aria-label="Основная навигация">
                <ul class="header-nav-items">
                    <li><a class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/'); ?>" href="/" <?= \App\Utils\UrlHelper::isActive('/') !== '' ? 'aria-current="page"' : '' ?>>Главная</a></li>
                    <li><a class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/rooms'); ?>" href="/rooms" <?= \App\Utils\UrlHelper::isActive('/rooms') !== '' ? 'aria-current="page"' : '' ?>>Комнаты</a></li>
                    <li><a class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/about'); ?>" href="/about" <?= \App\Utils\UrlHelper::isActive('/about') !== '' ? 'aria-current="page"' : '' ?>>О нас</a></li>
                </ul>
            </nav>

            <form class="header-search-input" action="/rooms" method="get" role="search">
                <input class="base-input search-input" name="search" id="search_input" type="search" placeholder="Поиск комнат" aria-label="Поиск комнат">
                <button class="header-search-submit" type="submit" aria-label="Найти">
                    <img class="header-search-loupe" src="/images/icons/loupe.svg" alt="">
                </button>
            </form>

        <div class="header-user-nav<?= \App\Utils\AuthHelper::check() ? ' logged' : '' ?>">

            <?php if (\App\Utils\AuthHelper::check()): ?>

                <a class="header-profile-user" href="/profile">
                    <?php if (\App\Utils\AuthHelper::avatar() !== ''): ?>
                        <img class="header-profile-avatar" src="/uploads/avatars/<?= \App\Utils\AuthHelper::avatar()?>" alt="Аватар профиля">

                    <?php else: ?>
                        <img class="header-profile-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
                    <?php endif; ?>
                    <p class="header-profile-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login()) ?></p>
                </a>

            <div class="header-profile-dropdown">
                <?php if (\App\Utils\AuthHelper::isAdmin()): ?>
                    <a class="header-nav-item" href="/admin">Админ-панель</a>
                <?php endif; ?>
                <a class="header-nav-item" href="/profile">Профиль</a>
                <form class="header-logout-form" method="POST" action="/logout">
                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                    <button class="header-nav-item header-logout-button" type="submit">Выйти</button>
                </form>
            </div>

            <?php else: ?>

            <a class="base-btn button-login" href="/login">Войти</a>
            <a class="base-btn button-register" href="/register">Регистрация</a>

            <?php endif; ?>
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
