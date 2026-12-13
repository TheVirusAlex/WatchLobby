<?php

ini_set('display_errors', '0');
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
$policy = [
    "default-src 'self'", "base-uri 'none'", "object-src 'none'", "frame-ancestors 'none'", "form-action 'self'",
    "img-src 'self' blob: data:", "media-src 'self' https: http: blob:",
    "style-src 'self' 'unsafe-inline'", "connect-src 'self' https://www.googleapis.com",
    "script-src 'self' https://www.youtube.com https://s.ytimg.com https://vk.com",
    "frame-src https://www.youtube-nocookie.com https://www.youtube.com https://vk.com https://vkvideo.ru"
];
header('Content-Security-Policy: ' . implode('; ', $policy));
ini_set('zend.exception_ignore_args', '1');

//Автозагрузчик классов
spl_autoload_register(function (string $class){

    $prefix = "App\\";
    $baseDir = __DIR__ . '/../app/';

    if(!str_starts_with($class, $prefix))
        return;

    $file = $baseDir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if(file_exists($file))
        require $file;
});

\App\Core\ErrorResponse::boot();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if(!is_string($path)) \App\Core\ErrorResponse::send(400);
$uri = rtrim($path, '/') ?: '/';

//Простой маршрутизатор

use App\Core\Router;
use App\Controllers\HomeController;
use App\Controllers\AuthController;
use App\Controllers\UserController;
use App\Controllers\AdminController;
use App\Controllers\RoomController;

session_set_cookie_params([
    'lifetime' => 0,          // до закрытия браузера
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',       // только по HTTPS
    'httponly' => true,       // JS не прочитает cookie
    'samesite' => 'Strict',   // защита от CSRF
]);

ini_set('session.use_strict_mode', '1'); // не принимать ID, которые сервер не выдавал
ini_set('session.use_only_cookies', '1'); // только cookie, не URL
if(!session_start()) throw new \RuntimeException('Session unavailable.');
header('Cache-Control: no-store');
\App\Utils\Logger::http();

// Формы приложения не используют вложенные поля.
foreach([$_GET, $_POST] as $fields){
    foreach($fields as $value){
        if(!is_string($value)) \App\Core\ErrorResponse::send(400);
    }
}

if(str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/x-www-form-urlencoded')){
    if((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) \App\Core\ErrorResponse::send(400);
    $seen = [];
    foreach(explode('&', file_get_contents('php://input')) as $pair){
        $key = strtr(urldecode(explode('=', $pair, 2)[0]), ' .', '__');
        if(isset($seen[$key])) \App\Core\ErrorResponse::send(400);
        $seen[$key] = true;
    }
}

// Для действующих сессий также требуется принятие актуальной редакции документов.
try{
    if(isset($_SESSION['user']) && !in_array($uri, [
        '/tos',
        '/privacy',
        '/legal/accept',
        '/logout',
        '/cookies',
        '/client-error'
    ], true)){
        if(!\App\Utils\AuthHelper::check()){
            if(\App\Core\ErrorResponse::isApi()) \App\Core\ErrorResponse::send(401);
            if(in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)){
                header('Location: /login');
                exit;
            }
            \App\Core\ErrorResponse::send(403, 'Аккаунт недоступен.');
        }
        if(!\App\Utils\Legal::accepted('u:' . \App\Utils\AuthHelper::user()['id'])){
            if(\App\Core\ErrorResponse::isApi() || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)){
                \App\Core\ErrorResponse::send(403, 'Подтвердите актуальные юридические документы.');
            }
            $query = $uri === '/room' ? '?' . http_build_query(['room_id' => (int)($_GET['id'] ?? 0), 'invite' => is_string($_GET['invite'] ?? null) ? $_GET['invite'] : '']) : '';
            header('Referrer-Policy: no-referrer');
            header('Location: /legal/accept' . $query);
            exit;
        }
    }
}catch(\Throwable $e){
    \App\Utils\Logger::exception($e);
    \App\Core\ErrorResponse::send(500);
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

$router->post('/profile/delete', [UserController::class, 'deleteAccount']);
$router->post('/admin/reports/delete', [AdminController::class, 'deleteReport']);
$router->get('/admin/logs', [AdminController::class, 'logs']);
$router->post('/cookies', [HomeController::class, 'cookies']);
$router->post('/client-error', [HomeController::class, 'clientError']);
$router->get('/room/status', [RoomController::class, 'status']);
$router->get('/admin', [AdminController::class, 'index']);
$router->post('/admin', [AdminController::class, 'saveUser']);

$router->get('/createroom', [RoomController::class, 'createRoom']);

$router->get('/resetpassword', [\App\Controllers\VerificationController::class, 'recoveryForm']);
$router->get('/verify-email', [\App\Controllers\VerificationController::class, 'form']);
$router->post('/verify-email/send', [\App\Controllers\VerificationController::class, 'send']);
$router->post('/verify-email/check', [\App\Controllers\VerificationController::class, 'verify']);
$router->get('/new-password', [\App\Controllers\VerificationController::class, 'newPasswordForm']);
$router->post('/new-password', [\App\Controllers\VerificationController::class, 'newPassword']);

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

$router->dispatch($_SERVER['REQUEST_METHOD'], $uri);
