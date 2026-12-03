<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="icon" href="images/logo.svg" type="image/x-icon">
</head>
<body>
    <header class="header">
        <div class="header-logo">
            <img class="header-logo-img" src="images/logo.svg" alt="Логотип">
            <a href="/" class="header-logo-title">WatchLobby</a>
        </div>

        <nav class="header-nav" aria-label="Основная навигация">
            <ul class="header-nav-items">
                <a class="header-nav-item" href="/"><li class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/'); ?>">Главная</li></a>
                <a class="header-nav-item" href="rooms"><li class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/rooms'); ?>">Комнаты</li></a>
                <a class="header-nav-item" href="about"><li class="header-nav-item <?= \App\Utils\UrlHelper::isActive('/about'); ?>">О нас</li></a>
            </ul>
        </nav>

        <div class="header-search-input">

           <label for="search_input"><img class="header-search-loupe" src="images/icons/loupe.svg" alt="Лупа"> </label>


            <input class="base-input search-input" name="search" id="search_input" type="text" action="#", method="GET" placeholder="Поиск...">
        </div>

        <div class="header-user-nav<?= \App\Utils\AuthHelper::check() ? ' logged' : '' ?>">

            <?php if (\App\Utils\AuthHelper::check()): ?>

                <a class="header-profile-user" href="/profile">
                    <?php if (\App\Utils\AuthHelper::avatar() !== ''): ?>
                        <img class="header-profile-avatar" src="uploads/avatars/<?= \App\Utils\AuthHelper::avatar()?>" alt="Аватар профиля">

                    <?php else: ?>
                        <img class="header-profile-avatar" src="images/icons/profile.svg" alt="Аватар профиля" for="header-profile-login">
                    <?php endif; ?>
                    <p class="header-profile-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login()) ?></p>
                </a>

            <div class="header-profile-dropdown">
                <?php if (\App\Utils\AuthHelper::isAdmin()): ?>
                    <a class="header-nav-item" href="/admin">Админ-панель</a>
                <?php endif; ?>
                <a class="header-nav-item" href="/profile">Профиль</a>
                <a class="header-nav-item" href="/logout">Выйти</a>
            </div>

            <?php else: ?>

            <a class="base-btn button-login" href="/login">Войти</a>
            <a class="base-btn button-register" href="/register">Регистрация</a>

            <?php endif; ?>
            
        </div>
    </header>
    <main class="main-content">
        <div class="<?=$wrapper?>">
        <?= $content?>
        </div>
    </main>
</body>
</html>
