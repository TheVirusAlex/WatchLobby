<?php

namespace App\Utils;

use App\Repository\UserRepository;

class AuthHelper {


    static private ?UserRepository $userRepository = null;

    //
    static private bool $loaded = false;


    public static function check(): bool {
        return isset($_SESSION['user']);
    }
    
    public static function user(): ?array {
        self::updateSession();
        return $_SESSION['user'] ?? null;
    }

    public static function avatar(): string {
        self::updateSession();
        return htmlspecialchars($_SESSION['user']['avatar'] ?? '');
    }
    
    public static function isAdmin(): bool {
        self::updateSession();
        return ($_SESSION['user']['role'] ?? null) === 'admin';
    }
    
    public static function login(): string {
        self::updateSession();
        return htmlspecialchars($_SESSION['user']['login'] ?? '');
    }

    //Подтягивает свежие данные из бд
    private static function updateSession() : void{

        if(!self::check())
            return;

        if(self::$loaded)               
            return;

        self::$loaded = true;

        if(self::$userRepository === null)
            self::$userRepository = new UserRepository;

        $userData = self::$userRepository->getUserById($_SESSION['user']['id']);

        if($userData){
            $_SESSION['user']['login'] = $userData[0]["login"];
            $_SESSION['user']['avatar'] = $userData[0]["avatar"];
            $_SESSION['user']['role'] = $userData[0]["role"];
        }
    }
}
?>