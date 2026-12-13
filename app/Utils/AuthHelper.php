<?php

namespace App\Utils;

use App\Repository\UserRepository;

class AuthHelper{

    static private ?UserRepository $userRepository = null;

    static private bool $loaded = false;

    public static function check(): bool{

        if(!isset($_SESSION['user'])){
            return false;
        }

        self::updateSession();
        return isset($_SESSION['user']);
    }

    public static function user(): ?array{

        self::updateSession();
        return $_SESSION['user'] ?? null;
    }

    public static function avatar(): string{

        self::updateSession();
        return htmlspecialchars($_SESSION['user']['avatar'] ?? '');
    }

    public static function isAdmin(): bool{

        self::updateSession();
        return in_array($_SESSION['user']['role'] ?? null, ['admin', 'sysadmin'], true);
    }

    public static function isSystemAdmin(): bool{
        return (self::user()['role'] ?? null) === 'sysadmin';
    }

    public static function login(): string{

        self::updateSession();
        return htmlspecialchars($_SESSION['user']['login'] ?? '');
    }

    // Обновляем HTTP-сессию и связанную с ней авторизацию WebSocket.
    public static function renewSession(): void{

        (new \App\Repository\RoomMemberRepository())->revokeSession(hash('sha256', session_id()));
        if(!session_regenerate_id(true)){
            throw new \RuntimeException('Failed to rotate session.');
        }
        unset($_SESSION['recovery_form'], $_SESSION['user'], $_SESSION['_csrf_token'], $_SESSION['temp_avatar'], $_SESSION['last_activity']);
        self::$loaded = false;
    }

    public static function signIn(array $user): void{

        self::renewSession();
        $_SESSION['last_activity'] = time();
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'login' => $user['login'],
            'role' => $user['role'],
            'avatar' => $user['avatar'],
            'auth_version' => (int)$user['auth_version'],
        ];
        (new UserRepository())->updateLastLogin((int)$user['id']);
        Logger::write('auth', 'login_success', ['user_id' => $user['id']]);
    }

    //Подтягивает свежие данные из бд
    private static function updateSession(): void{

        if(!isset($_SESSION['user']))
            return;

        if(self::$loaded)
            return;

        self::$loaded = true;

        if(self::$userRepository === null)
            self::$userRepository = new UserRepository;

        $userData = self::$userRepository->sessionUser($_SESSION['user']['id']);

        $expired = ($_SESSION['last_activity'] ?? 0) <= time() - 43200;
        if($expired || !$userData || (bool)$userData['is_banned'] || (bool)$userData['is_deleted']
            || (int)($userData['auth_version'] ?? 0) !== (int)($_SESSION['user']['auth_version'] ?? 0)
            || (\App\Services\MailService::requiresVerification() && empty($userData['email_verified_at']))){
            $_SESSION = [];
            self::renewSession();
            return;
        }

        $_SESSION['last_activity'] = time();
        $_SESSION['user']['auth_version'] = (int)$userData['auth_version'];
        $_SESSION['user']['login'] = $userData["login"];
        $_SESSION['user']['avatar'] = $userData["avatar"];
        $_SESSION['user']['public_profile'] = (bool)$userData['public_profile'];
        $_SESSION['user']['role'] = $userData["role"];
    }
}
