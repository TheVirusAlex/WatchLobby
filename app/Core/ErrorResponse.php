<?php

namespace App\Core;

use App\Utils\Logger;

final class ErrorResponse{

    private const PAGES = [
        400 => ['Некорректный запрос', 'Проверьте данные и повторите попытку.'],
        401 => ['Требуется авторизация', 'Войдите в аккаунт, чтобы продолжить.'],
        403 => ['Доступ запрещён', 'У вас нет доступа к этой странице или сессия формы устарела.'],
        404 => ['Страница не найдена', 'Возможно, ссылка устарела или страница была перемещена.'],
        405 => ['Метод не поддерживается', 'Откройте страницу и повторите действие через интерфейс сайта.'],
        409 => ['Запрос устарел', 'Обновите страницу и повторите действие.'],
        429 => ['Слишком много запросов', 'Подождите немного и повторите попытку.'],
        500 => ['Внутренняя ошибка сервера', 'Не удалось выполнить запрос. Попробуйте позже.'],
        503 => ['Сервис временно недоступен', 'Попробуйте зайти на сайт позже.'],
    ];

    private const API_ROUTES = [
        '/room/ticket',
        '/room/status',
        '/editprofile/upload',
        '/user/suggestions',
        '/cookies',
        '/client-error'
    ];

    private static int $bufferLevel = 0;
    private static bool $rendering = false;

    public static function boot(): void{

        self::$bufferLevel = ob_get_level();
        ob_start();

        set_exception_handler(static function (\Throwable $e): void{
            self::log($e);
            self::send(500);
        });

        register_shutdown_function(static function (): void{
            $error = error_get_last();
            if($error && in_array($error['type'], [
                E_ERROR,
                E_PARSE,
                E_CORE_ERROR,
                E_COMPILE_ERROR,
                E_USER_ERROR
            ], true) && !headers_sent()){
                try{
                    Logger::write('errors', 'fatal', [
                        'error_type' => $error['type'],
                        'file' => basename($error['file']),
                        'line' => $error['line']
                    ]);
                }catch(\Throwable){
                    error_log('WatchLobby: fatal HTTP error');
                }
                self::send(500);
            }
        });
    }

    public static function isApi(): bool{

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        return in_array(rtrim(is_string($path) ? $path : '/', '/'), self::API_ROUTES, true);
    }

    private static function log(\Throwable $e): void{

        try{
            Logger::exception($e);
        }
        catch(\Throwable){
            error_log('WatchLobby: HTTP error handler');
        }
    }

    private static function discardOutput(): void{

        while(ob_get_level() > self::$bufferLevel){
            if(!ob_end_clean()) break;
        }
    }

    public static function send(int $status, ?string $message = null): never{

        if(!isset(self::PAGES[$status])) 
            $status = 500;

        [$title, $description] = self::PAGES[$status];

        $message = $status >= 500 ? $description : ($message ?? $description);

        self::discardOutput();

        if(headers_sent()) 
            exit;
        header_remove('Location');
        header_remove('Content-Length');
        header('Cache-Control: no-store');

        http_response_code($status);

        if(self::isApi()){

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;

        }

        header('Content-Type: text/html; charset=utf-8');

        $data = ['title' => $title, 'status' => $status, 'message' => $message, 'is_error_page' => true];

        if($status < 500 && !self::$rendering && session_status() === PHP_SESSION_ACTIVE){

            self::$rendering = true;
            ob_start();
            
            try{
                View::render('http-error', $data);
                ob_end_flush();
                exit;
            }catch(\Throwable $e){
                self::log($e);
                self::discardOutput();
                http_response_code(500);
                $data = ['title' => self::PAGES[500][0], 'status' => 500, 'message' => self::PAGES[500][1]];
            }

        }
        require __DIR__ . '/../Views/error-layout.php';
        exit;
    }
}
