

<?php

    //uri

    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $uri = rtrim($uri, '/') ?: '/';

    //Автозагрузчик классов
    spl_autoload_register(function (string $class){

        $prefix = "App\\";
        $baseDir = __DIR__ .'/../app/';

        if(!str_starts_with($class, $prefix))
            return;

        $file = $baseDir.str_replace('\\','/', substr($class, strlen($prefix))).'.php';

        if(file_exists($file))
            require $file;
    });

    //Простой маршрутизатор

    use App\Core\Router;
    use App\Controllers\HomeController;
    use App\Controllers\AuthController;
    use App\Controllers\UserController;
    use App\Controllers\AdminController;
    use App\Controllers\RoomController;

    session_set_cookie_params([
        'lifetime' => 0,          // до закрытия браузера
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',       // только по HTTPS
        'httponly' => true,       // JS не прочитает cookie
        'samesite' => 'Strict',   // защита от CSRF
        ]);

    ini_set('session.use_strict_mode', '1'); // не принимать ID, которые сервер не выдавал
    ini_set('session.use_only_cookies', '1'); // только cookie, не URL
    session_start();

    // Existing sessions must also accept the current revision.
    try {
        if (isset($_SESSION['user']) && !in_array($uri, ['/tos', '/privacy', '/legal/accept', '/logout'], true)) {
            if (!\App\Utils\AuthHelper::check()) {
                http_response_code(403);
                exit('Аккаунт недоступен.');
            }
            if (!\App\Utils\Legal::accepted('u:' . \App\Utils\AuthHelper::user()['id'])) {
                if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
                    http_response_code(403);
                    exit('Подтвердите актуальные юридические документы.');
                }
                $query = $uri === '/room' ? '?' . http_build_query(['room_id' => (int)($_GET['id'] ?? 0), 'invite' => is_string($_GET['invite'] ?? null) ? $_GET['invite'] : '']) : '';
                header('Referrer-Policy: no-referrer');
                header('Location: /legal/accept' . $query);
                exit;
            }
        }
    } catch (\Throwable $e) {
        error_log((string)$e);
        http_response_code(500);
        exit('Не удалось проверить доступ к аккаунту.');
    }

    $router = new Router();
    $router->get('/legal/accept', [RoomController::class, 'legalForm']);
    $router->post('/legal/accept', [RoomController::class, 'acceptLegal']);

    $router->get('/', [HomeController::class, 'index']);
    $router->get('/rooms', [HomeController::class, 'rooms']);
    $router->get('/user/suggestions', [HomeController::class, 'userSuggestions']);
    $router->get('/user', [HomeController::class, 'publicProfile']);
    $router->get('/about', [HomeController::class, 'about']);

    $router->get('/login', [AuthController::class, 'loginForm']);
    $router->get('/register', [AuthController::class, 'registerForm']);

    $router->post('/logout', [AuthController::class, 'logout']);

    $router->post('/login', [AuthController::class, 'login']);
    $router->post('/register', [AuthController::class, 'register']);

    $router->post('/profile/public', [UserController::class, 'publicProfileSettings']);
    $router->get('/profile', [UserController::class, 'profile']);
    $router->get('/editprofile', [UserController::class, 'editProfileForm']);

    $router->post('/editprofile/upload', [UserController::class, 'uploadAvatarTemp']);
    $router->post('/editprofile', [UserController::class, 'saveProfileEdit']);

    $router->get('/admin', [AdminController::class, 'index']);
    $router->post('/admin', [AdminController::class, 'saveUser']);

    $router->get('/createroom', [RoomController::class, 'createRoom']);

    $router->get('/resetpassword', [AuthController::class, 'resetPasswordForm']);
    $router->post('/resetpassword', [AuthController::class, 'resetPassword']);

    $router->get('/tos', [HomeController::class, 'tos']);
    $router->get('/privacy', [HomeController::class, 'privacy']);
    $router->get('/premium', [HomeController::class, 'premium']);
    $router->get('/payment', [HomeController::class, 'payment']);

    $router->post('/createroom', [RoomController::class, 'saveRoom']);
    $router->get('/room', [RoomController::class, 'room']);
    $router->post('/room/join', [RoomController::class, 'joinRoom']);
    $router->post('/room/ticket', [RoomController::class, 'ticket']);
    $router->post('/room/delete', [RoomController::class, 'deleteRoom']);
    $router->post('/admin/rooms', [AdminController::class, 'moderateRoom']);
    $router->get('/report', [RoomController::class, 'reportForm']);
    $router->post('/report', [RoomController::class, 'sendReport']);

    $router->get('/admin/rooms', [AdminController::class, 'rooms']);
    $router->post('/admin/reports', [AdminController::class, 'reviewReport']);
    $router->get('/admin/reports', [AdminController::class, 'reports']);
    $router->get('/admin/statistics', [AdminController::class, 'statistics']);

    $router->notFound([HomeController::class, 'notFound']);

    $router->serverError([HomeController::class, 'serverError']);

    $router->dispatch($_SERVER['REQUEST_METHOD'], $uri);


?>
