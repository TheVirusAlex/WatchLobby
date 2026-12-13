<?php

namespace App\Utils;

//Класс проверки и обработки вводимых пользователем данных

class Validator{

    const MIN_PASSWORD_LENGTH = 8;

    private static array $errorList = [
        "emptyLogin" => "Поле логин не должно быть пустым!",
        "emptyEmail" => "Поле email не должно быть пустым!",
        "emptyPassword" => "Поле password не должно быть пустым!",
        "incorrectLogin" => "Логин имеет недопустимый формат! Допускается русский/латинский алфавит, цифры!",
        "shortLogin" => "Логин не может быть меньше 3 символов!",
        "incorrectEmail" => "Введен email не верного формата!",
        "incorrectPassword" => "Пароль должен быть не меньше 8 символов!",
        "loginExists" => "Пользователь с таким логином уже существует!",
        "emailExists" => "Пользователь с таким email уже существует!",
        "wrongAuth" => "Не верный логин или пароль",
        "sqlError" => "Пользователь с таким логином или email уже зарегестрирован!",
        "userBanned" => "Пользователь заблокирован!",
        "userDeleted" => "Пользователь удалён!"
    ];

    public static function validateRegistration(): array{

        $login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';
        $email = \App\Services\VerificationService::email($_POST['email'] ?? null) ?? '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if($login === '' || $password === '' || !is_string($_POST['email'] ?? null) || trim($_POST['email']) === ''){
            return ['error' => 'Заполните все поля регистрации.'];
        }

        if($email === '') return ['error' => self::$errorList['incorrectEmail']];
        $validate = [self::validateLogin($login), self::validateEmail($email), self::validatePassword($password)];

        foreach($validate as $valideresult)
            if(isset($valideresult["error"])) return $valideresult;

        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        return compact('login', 'email', 'password_hash');

    }

    //Просто валидация, не проверяет на занятость

    public static function validateLogin(string $login = ''): array{

        if($login === '')
            $login = is_string($_POST["login"] ?? null) ? trim($_POST["login"]) : '';

        if($login === '')
            return ["error" => self::$errorList["emptyLogin"]];

        $pattern = "/^[a-zA-Zа-яА-ЯёЁ0-9_]{3,50}$/uD";

        if(preg_match('/^.{1,2}$/usD', $login))
            return ["error" => self::$errorList["shortLogin"]];

        if(!preg_match($pattern, $login))
            return ["error" => self::$errorList["incorrectLogin"]];

        return ["OK" => true];
    }

    public static function validateEmail(string $email = ''): array{

        if($email === '')
            $email = is_string($_POST["email"] ?? null) ? trim($_POST["email"]) : '';

        if($email === '')
            return ["error" => self::$errorList["emptyEmail"]];

        if(strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))
            return ["error" => self::$errorList["incorrectEmail"]];

        return ["OK" => true];
    }

    public static function validatePassword(string $password): array{

        if($password === '')
            $password = is_string($_POST["password"] ?? null) ? $_POST["password"] : '';

        if($password === '')
            return ["error" => self::$errorList["emptyPassword"]];

        if(strlen($password) < self::MIN_PASSWORD_LENGTH || strlen($password) > 72 || str_contains($password, "\0"))
            return ['error' => 'Пароль должен содержать от 8 до 72 байт и не содержать нулевой символ.'];

        return ["OK" => true];
    }
}
