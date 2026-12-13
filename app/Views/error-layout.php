<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($data['title'], ENT_QUOTES, 'UTF-8') ?> — WatchLobby</title>
    <link rel="stylesheet" href="/css/style.css?v=15">
    <link rel="icon" href="/images/logo.svg">
    <style>body { background: #091725; color: white; } .error-page { text-align: center; }</style>
</head>
<body>
    <header class="header">
        <div class="header-logo">
            <img class="header-logo-img" src="/images/logo.svg" alt="">
            <a href="/" class="header-logo-title">WatchLobby</a>
        </div>
    </header>
    <main class="main-content">
        <div class="default-wrapper">
            <?php require __DIR__ . '/http-error.php'; ?>
        </div>
    </main>
    <footer class="footer"><a class="header-logo-title" href="/">WatchLobby</a></footer>
</body>
</html>
