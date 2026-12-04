<?php

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    $staticPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $staticFile = __DIR__ . $staticPath;

    if ($staticPath !== '/' && is_file($staticFile)) {
        return false;
    }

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

    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower($_SERVER['HTTPS']) !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,          // до закрытия браузера
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,       // JS не прочитает cookie
        'samesite' => 'Strict',   // защита от CSRF
        ]);

    ini_set('session.use_strict_mode', '1'); // не принимать ID, которые сервер не выдавал
    ini_set('session.use_only_cookies', '1'); // только cookie, не URL
    session_start();

    $router = new Router();

    $router->get('/', [HomeController::class, 'index']);
    $router->get('/rooms', [HomeController::class, 'rooms']);
    $router->get('/about', [HomeController::class, 'about']);

    $router->get('/login', [AuthController::class, 'loginForm']);
    $router->get('/register', [AuthController::class, 'registerForm']);

    $router->post('/logout', [AuthController::class, 'logout']);

    $router->post('/login', [AuthController::class, 'login']);
    $router->post('/register', [AuthController::class, 'register']);

    $router->get('/profile', [UserController::class, 'profile']);
    $router->get('/editprofile', [UserController::class, 'editProfileForm']);

    $router->post('/editprofile/upload', [UserController::class, 'uploadAvatarTemp']);
    $router->post('/editprofile', [UserController::class, 'saveProfileEdit']);

    $router->get('/admin', [AdminController::class, 'index']);
    $router->post('/admin', [AdminController::class, 'saveUser']);

    $router->get('/createroom', [RoomController::class, 'createRoom']);

    $router->dispatch($_SERVER['REQUEST_METHOD'], $uri);



?>
