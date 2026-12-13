<?php

namespace App\Utils;

/** Структурированный журнал аудита. Передавать только разрешённые метаданные. */
final class Logger{

    public const CHANNELS = [
        'access',
        'errors',
        'security',
        'auth',
        'users',
        'admin',
        'rooms',
        'websocket',
        'database',
        'legal',
        'system',
        'mail'
    ];
    private static string $requestId = '';
    private static string $route = '/[unmatched]';

    public static function route(string $route): void{
        self::$route = $route;
    }

    public static function ip(): ?string{

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    public static function guestRef(?string $hash): ?string{
        return $hash && preg_match('/^[a-f0-9]{64}$/D', $hash) ? substr(hash('sha256', 'wl-log:' . $hash), 0, 24) : null;
    }

    public static function write(string $channel, string $event, array $context = []): void{

        if(!in_array($channel, self::CHANNELS, true)) return;
        self::$requestId = self::$requestId ?: bin2hex(random_bytes(8));
        $allowed = [
            'user_id',
            'member_id',
            'room_id',
            'target_id',
            'target_type',
            'admin_id',
            'action',
            'status',
            'method',
            'route',
            'ip',
            'user_agent',
            'request_id',
            'message_id',
            'error_type',
            'file',
            'line',
            'sqlstate',
            'duration_ms',
            'provider',
            'choice',
            'months',
            'result',
            'connection_id',
            'old_role',
            'new_role',
            'old_premium_date',
            'new_premium_date',
            'report_id',
            'guest_ref'
        ];
        $record = [
            'time' => gmdate('c'),
            'event' => $event,
            'request_id' => PHP_SAPI === 'cli' ? bin2hex(random_bytes(8)) : self::$requestId,
            'ip' => self::ip(),
            'user_id' => $_SESSION['user']['id'] ?? null
        ];
        foreach($context as $key => $value){
            if(in_array($key, $allowed, true) && (is_scalar($value) || $value === null))
                $record[$key] = is_string($value) ? substr($value, 0, 512) : $value;
        }
        $guest = $_COOKIE['wl_guest'] ?? null;
        if(PHP_SAPI !== 'cli' && empty($record['user_id']) && is_string($guest) && preg_match('/^[a-f0-9]{64}$/D', $guest))
            $record['guest_ref'] = self::guestRef(hash('sha256', $guest));
        $line = json_encode($record, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        if($line === false) return;
        $dir = dirname(__DIR__, 2) . '/logs/' . $channel;
        if(!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)){
            error_log('WatchLobby fallback: ' . $line);
            return;
        }
        $path = $dir . '/' . gmdate('Y-m-d') . '.jsonl';
        if(is_link($dir) || is_link($path)){
            error_log('WatchLobby fallback: ' . $line);
            return;
        }
        $handle = @fopen($path, 'ab');
        if(!$handle){
            error_log('WatchLobby fallback: ' . $line);
            return;
        }
        @chmod($path, 0640);
        if(flock($handle, LOCK_EX)){
            // Ограничиваем суточный рост журнала; при достижении лимита сообщаем через системный журнал.
            if(fstat($handle)['size'] < 50 * 1024 * 1024){
                if(fwrite($handle, $line . "\n") !== strlen($line) + 1) error_log('WatchLobby fallback: ' . $line);
            }else error_log('WatchLobby overflow: ' . $line);
            flock($handle, LOCK_UN);
        }else error_log('WatchLobby fallback: ' . $line);
        fclose($handle);
    }

    public static function exception(\Throwable $e, string $channel = 'errors'): void{

        // Текст исключения и аргументы стека могут содержать секреты или значения SQL.
        self::write($channel, 'exception', [
            'error_type' => get_class($e),
            'file' => basename($e->getFile()),
            'line' => $e->getLine(),
            'sqlstate' => (string)$e->getCode()
        ]);
    }

    public static function http(): void{

        $start = microtime(true);
        $actor = $_SESSION['user']['id'] ?? null;
        register_shutdown_function(static function () use ($start, $actor){
            $status = http_response_code() ?: 200;
            $route = self::$route;
            $context = [
                'user_id' => $_SESSION['user']['id'] ?? $actor,
                'method' => $_SERVER['REQUEST_METHOD'] ?? '',
                'route' => $route,
                'status' => $status,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
                'duration_ms' => round((microtime(true) - $start) * 1000)
            ];
            self::write('access', 'http', $context);
            if(in_array($status, [401, 403, 429], true)) self::write('security', 'http_denied', $context);
            $error = error_get_last();
            if($error && in_array($error['type'], [
                E_ERROR,
                E_PARSE,
                E_CORE_ERROR,
                E_COMPILE_ERROR
            ], true))
                self::write('errors', 'fatal', ['error_type' => $error['type'], 'file' => basename($error['file']), 'line' => $error['line']]);
        });
        set_error_handler(static function ($severity, $message, $file, $line){
            if(error_reporting() & $severity)
                self::write('errors', 'php_warning', [
                'error_type' => $severity,
                'file' => basename($file),
                'line' => $line
            ]);
            return true;
        });
    }
}
