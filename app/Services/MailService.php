<?php

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;

final class MailService{

    private static ?array $config = null;
    private static string $state = 'disabled';

    // Долгоживущий WS-процесс должен замечать включение подтверждения.
    public static function refresh(): void{

        clearstatcache();
        self::$config = null;
        self::$state = 'disabled';
    }

    public static function config(): array{

        if(self::$config === null){
            $defaults = [
                // Включать только после проверки SMTP, обработчика очереди и миграции.
                'enabled' => false,
                'host' => '127.0.0.1',
                'port' => 25,
                'encryption' => '', // '' только для локального интерфейса; 'tls' или 'ssl' для удалённого SMTP.
                'username' => '',
                'password' => '',
                'from_email' => 'noreply@watchlobby.ru',
                'from_name' => 'WatchLobby',
                'timeout' => 5,
                'secret' => '', // Генерация секрета: php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
                'code_ttl' => 600,
                'code_attempts' => 5,
                'resend_interval' => 60,
                'send_email_hour' => 5,
                'send_ip_hour' => 20,
                'send_global_hour' => 20,
                'send_global_day' => 100,
                'verify_email_hour' => 15,
                'verify_ip_hour' => 60,
                'reset_ttl' => 900,
                'flow_ttl' => 1800,
            ];
            $file = dirname(__DIR__, 2) . '/config/mail.php';
            self::$config = $defaults;
            try{
                // Подтверждение отключается только при отсутствии файла или явном логическом false.
                // Недоступный каталог или повреждённый файл не должны разрешать регистрацию без проверки.
                $directory = dirname($file);
                if(!is_dir($directory) || !is_readable($directory) || !is_executable($directory)){
                    throw new \RuntimeException('Mail configuration directory is inaccessible.');
                }
                if(file_exists($file) || is_link($file)){
                    if(!is_file($file) || !is_readable($file))
                        throw new \RuntimeException('Mail configuration is inaccessible.');
                    $settings = require $file;
                    if(!is_array($settings) || !is_bool($settings['enabled'] ?? null)){
                        throw new \RuntimeException('Invalid mail configuration.');
                    }
                    if($settings['enabled'] === false) return self::$config;
                    $config = array_replace($defaults, array_intersect_key($settings, $defaults));
                    self::validateConfig($config, $defaults);
                    self::$config = $config;
                    self::$state = 'enabled';
                }
            }catch(\Throwable $e){
                self::$state = 'unavailable';
                \App\Utils\Logger::exception($e, 'mail');
            }
        }

        return self::$config;
    }

    private static function validateConfig(array $config, array $defaults): void{

        foreach($defaults as $key => $default){
            if(gettype($config[$key]) !== gettype($default) || (is_int($default) && ($config[$key] < 1 || $config[$key] > 86400))){
                throw new \RuntimeException('Invalid mail configuration type or range.');
            }
        }
        if(!$config['enabled']) return;
        if($config['port'] > 65535 || !preg_match('/^[a-f0-9]{64}$/iD', $config['secret'])
            || !filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)
            || !preg_match('/^[a-z0-9.:-]+$/iD', $config['host'])
            || !in_array($config['encryption'], ['', 'tls', 'ssl'], true)
            || ($config['encryption'] === '' && !in_array($config['host'], ['127.0.0.1', '::1'], true))){
            throw new \RuntimeException('Invalid SMTP configuration.');
        }
    }

    public static function enabled(): bool{
        return self::state() === 'enabled';
    }

    public static function state(): string{

        self::config();
        return self::$state;
    }

    public static function requiresVerification(): bool{
        return self::state() !== 'disabled';
    }

    public static function limit(string $name): int{
        return max(1, min(86400, (int)self::config()[$name]));
    }

    public static function key(string $purpose): string{

        $secret = self::config()['secret'];
        if(!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/iD', $secret)){
            throw new \RuntimeException('Mail secret is not configured.');
        }

        return hash_hmac('sha256', 'watchlobby-mail-v1:' . $purpose, hex2bin($secret), true);
    }

    // Отдельный ключ защищает временные коды в очереди. В MySQL коды в открытом виде не хранятся.
    public static function seal(string $code, string $context): string{

        $iv = random_bytes(12);
        $encrypted = openssl_encrypt($code, 'aes-256-gcm', self::key('outbox'), OPENSSL_RAW_DATA, $iv, $tag, $context, 16);
        if($encrypted === false){
            throw new \RuntimeException('Mail encryption failed.');
        }

        return base64_encode($iv . $tag . $encrypted);
    }

    public static function open(string $payload, string $context): string{

        $bytes = base64_decode($payload, true);
        if($bytes === false || strlen($bytes) !== 34){
            throw new \RuntimeException('Invalid mail payload.');
        }

        $code = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', self::key('outbox'), OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), $context);
        if(!is_string($code) || !preg_match('/^[0-9]{6}$/D', $code)){
            throw new \RuntimeException('Mail payload authentication failed.');
        }

        return $code;
    }

    public function sendCode(string $email, string $purpose, string $code): void{

        if(!self::enabled()
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !preg_match('/^[0-9]{6}$/D', $code)
            || !in_array($purpose, [
            'register',
            'legacy',
            'reset'
        ], true)){
            throw new \RuntimeException('Invalid mail request.');
        }

        $subject = match ($purpose){
            'register' => 'Подтверждение регистрации — WatchLobby',
            'reset' => 'Восстановление пароля — WatchLobby',
            default => 'Подтверждение почты — WatchLobby',
        };
        $this->send($email, $subject, $purpose === 'reset' ? 'Мы получили запрос на восстановление пароля вашего аккаунта WatchLobby.' : 'Подтвердите электронную почту вашего аккаунта WatchLobby.', $code);
    }

    private function send(string $email, string $subject, string $intro, ?string $code): void{

        $config = self::config();
        if(!self::enabled() || !filter_var($email, FILTER_VALIDATE_EMAIL) || !filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)){
            throw new \RuntimeException('Mail configuration is invalid.');
        }

        $host = $config['host'];
        $encryption = $config['encryption'];
        if(!is_string($host)
            || !preg_match('/^[a-z0-9.:-]+$/iD', $host)
            || !in_array($encryption, [
            '',
            'tls',
            'ssl'
        ], true)
            || ($encryption === '' && !in_array($host, ['127.0.0.1', '::1'], true))){
            throw new \RuntimeException('SMTP transport must use TLS or loopback.');
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = (int)$config['port'];
        $mail->SMTPAuth = $config['username'] !== '';
        $mail->Username = $config['username'];
        $mail->Password = $config['password'];
        $mail->SMTPSecure = $encryption;
        $mail->SMTPAutoTLS = $encryption !== '';
        $mail->Timeout = max(1, min(15, (int)$config['timeout']));
        $mail->SMTPDebug = 0;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($config['from_email'], $config['from_name']);
        $mail->addAddress($email);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $minutes = (int)ceil(self::limit('code_ttl') / 60);
        $notice = $code !== null ? "Код действителен не более {$minutes} мин. с момента запроса. Никому не сообщайте его. Если вы не запрашивали код, проигнорируйте письмо." : '';
        $mail->AltBody = "Здравствуйте!\n\n{$intro}" . ($code !== null ? "\n\nВаш код: {$code}\n\n{$notice}" : '') . "\n\nКоманда WatchLobby\nhttps://watchlobby.ru";
        ob_start();
        require dirname(__DIR__) . '/Views/emails/notification.php';
        $mail->Body = ob_get_clean();
        $mail->send();
    }
}
