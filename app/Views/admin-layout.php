<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link rel="stylesheet" href="/css/admin.css?v=5">
    <link rel="icon" href="/images/logo.svg" type="image/x-icon">
</head>
<body>

    <header class="header">

        <div class="header-logo">
            <img class="header-logo-img" src="/images/logo.svg" alt="Логотип">
            <a href="/" class="header-logo-title">WatchLobby</a>
        </div>

        <div class="header-admin-title">
            <p class="header-admin-title p">Админ-панель</p>
        </div>

        <div class="header-user-nav">

            <button class="header-profile-user" type="button" aria-expanded="false" aria-controls="profile-dropdown" aria-label="Меню профиля">
                <?php if(\App\Utils\AuthHelper::avatar() !== ''): ?>
                    <img class="header-profile-avatar" src="/uploads/avatars/<?= htmlspecialchars(\App\Utils\AuthHelper::avatar()) ?>" alt="Аватар профиля">

                <?php else: ?>
                    <img class="header-profile-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
                <?php endif; ?>
                <span class="header-profile-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login()) ?></span>
                    <span class="profile-menu-arrow" aria-hidden="true">▾</span>
                </button>

            <nav class="header-profile-dropdown" id="profile-dropdown" aria-label="Меню профиля">
                <span class="header-mobile-login"><?= htmlspecialchars(\App\Utils\AuthHelper::login()) ?></span>
                <a class="header-nav-item" href="/profile">Профиль</a>
                <a class="header-nav-item" href="/editprofile">Настройки</a>
                <form class="logout-form" method="POST" action="/logout">
                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                    <button class="header-nav-item logout-button" type="submit">Выйти</button>
                </form>
            </nav>

        </div>

    </header>

    <main class="main-content">
        <div class="<?= htmlspecialchars($wrapper) ?>">
        <nav class="admin-nav" aria-label="Разделы администрирования">
            <?php
                $adminPath = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH), '/') ?: '/admin';
                $adminSections = ['/admin' => 'Пользователи', '/admin/rooms' => 'Комнаты', '/admin/reports' => 'Жалобы', '/admin/statistics' => 'Статистика'];
                if (\App\Utils\AuthHelper::isSystemAdmin()) $adminSections['/admin/logs'] = 'Журнал';
            ?>
            <?php foreach($adminSections as $path => $label): ?>
                <a href="<?= $path ?>" <?= $adminPath === $path ? 'aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if(($flashError = \App\Utils\Flash::pull($adminPath)) !== null): ?>
            <p class="flash-error" role="alert"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?= $content?>
        </div>
    </main>
    <script src="/js/interface.js?v=5" defer></script>
    <?php require __DIR__ . '/cookie-notice.php'; ?>
    <script src="/js/cookie-notice.js?v=3" defer></script>
</body>
</html>
