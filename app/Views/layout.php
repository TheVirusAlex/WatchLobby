<?php
    $pagePath = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
    $isWatchRoom = $pagePath === '/room';
    $isLegalPage = in_array($pagePath, ['/tos', '/privacy'], true);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link rel="stylesheet" href="/css/style.css?v=11">

    <?php if($isWatchRoom): ?>
        <link rel="stylesheet" href="/css/room.css?v=3">
    <?php endif; ?>

    <link rel="icon" href="/images/logo.svg" type="image/x-icon">
</head>
<body<?= $isWatchRoom ? ' class="watch-room-page"' : ($isLegalPage ? ' class="legal-page"' : '') ?>>
    <header class="header">
        <div class="header-logo">
            <img class="header-logo-img" src="/images/logo.svg" alt="Логотип">
            <a href="/" class="header-logo-title">WatchLobby</a>
        </div>

        <button class="menu-toggle base-btn" type="button" aria-expanded="false" aria-controls="header-navigation">Меню ☰</button>
        <nav id="header-navigation" class="header-nav" aria-label="Основная навигация">
            <ul class="header-nav-items">
                <li><a class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/'); ?>" href="/">Главная</a></li>
                <li><a class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/rooms'); ?>" href="/rooms">Комнаты</a></li>
                <li><a class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/about'); ?>" href="/about">О нас</a></li>
                <li><a class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/premium'); ?>" href="/premium">Премиум</a></li>
            </ul>
        </nav>

        <form class="header-search-input" id="user-search-form" role="search" action="/rooms" method="GET">

           <label for="search_input"><img class="header-search-loupe" src="/images/icons/loupe.svg" alt="Лупа"> </label>


            <input class="base-input search-input" name="search" id="search_input" type="search" placeholder="Комната или @пользователь" aria-label="Поиск комнат или пользователей" aria-autocomplete="list" aria-controls="user-suggestions" aria-expanded="false" autocomplete="off">
            <div class="user-suggestions" id="user-suggestions" role="listbox" aria-label="Пользователи" hidden></div>
        </form>

        <div class="header-user-nav<?= \App\Utils\AuthHelper::check() ? ' logged' : '' ?>">

            <?php if (\App\Utils\AuthHelper::check()): ?>

                <button class="header-profile-user" type="button" aria-expanded="false" aria-controls="profile-dropdown" aria-label="Меню профиля">
                    <?php if (\App\Utils\AuthHelper::avatar() !== ''): ?>
                        <img class="header-profile-avatar" src="/uploads/avatars/<?= htmlspecialchars(\App\Utils\AuthHelper::avatar()) ?>" alt="Аватар профиля">

                    <?php else: ?>
                        <img class="header-profile-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
                    <?php endif; ?>
                    <span class="header-profile-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login()) ?></span>
                    <span class="profile-menu-arrow" aria-hidden="true">▾</span>
                </button>

            <nav class="header-profile-dropdown" id="profile-dropdown" aria-label="Меню профиля">
                <?php if (\App\Utils\AuthHelper::isAdmin()): ?>
                    <a class="header-nav-item" href="/admin">Админ-панель</a>
                <?php endif; ?>
                <a class="header-nav-item" href="/profile">Профиль</a>
                <a class="header-nav-item" href="/editprofile">Настройки</a>
                <form class="logout-form" method="POST" action="/logout">
                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                    <button class="header-nav-item logout-button" type="submit">Выйти</button>
                </form>
            </nav>

            <?php else: ?>

            <a class="base-btn button-login" href="/login">Войти</a>
            <a class="base-btn button-register" href="/register">Регистрация</a>

            <?php endif; ?>

        </div>
    </header>
    <main class="main-content">
        <div class="<?= htmlspecialchars($wrapper) ?>">
        <?= $content?>
        </div>
    </main>
    <footer class="footer">
        <div><a class="header-logo-title" href="/">WatchLobby</a><p>Смотрите вместе, даже на расстоянии.</p></div>
        <nav aria-label="Дополнительная навигация"><a href="/about">О нас</a><a href="/tos">Условия использования</a><a href="/privacy">Конфиденциальность</a><a href="/premium">Премиум</a></nav>
        <small>© <?= date('Y') ?> WatchLobby · <a href="https://www.magnific.com/">Designed by: Magnific</a></small>
    </footer>
    <script src="/js/interface.js?v=4" defer></script>
</body>
</html>
