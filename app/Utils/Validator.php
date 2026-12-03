<?php

namespace App\Utils;

//Класс проверки и обработки вводимых пользователем данных


class Validator{


    CONST MIN_PASSWORD_LENGTH = 8;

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

    public static function validateRegistration() : array{
        

        $login = trim($_POST["login"] ?? '');
        $email = trim($_POST["email"] ?? '');
        $password = $_POST["password"] ?? '';
        
        $validate = [self::validateLogin($login), self::validateEmail($email), self::validatePassword($password)];

        foreach($validate as $valideresult)
            if(isset($valideresult["error"])) return $valideresult;
  
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

         return compact('login', 'email', 'password_hash');
         
    }

    //Просто валидация, не проверяет на занятость

    public static function validateLogin(string $login = '') : array{

        if($login === '')
            $login = trim($_POST["login"] ?? $login);

        if($login === '')
            return ["error" => self::$errorList["emptyLogin"]];

        $pattern = "/^[a-zA-Zа-яА-ЯёЁЁ0-9_]{3,50}$/u";

        if(mb_strlen($login, 'UTF-8') < 3)
            return ["error" => self::$errorList["shortLogin"]];

        if(!preg_match($pattern, $login))
           return ["error" => self::$errorList["incorrectLogin"]];

        return ["OK" => true];
    }


    public static function validateEmail(string $email = '') : array{

        if($email === '')
            $email = trim($_POST["email"] ?? $email);

        if($email === '')
            return ["error" => self::$errorList["emptyEmail"]];

        if (!filter_var($email, FILTER_VALIDATE_EMAIL))
            return ["error" => self::$errorList["incorrectEmail"]] ;

        return ["OK" => true];
    }

    public static function validatePassword(string $password) : array{

        if($password === '')
            $password = $_POST["password"] ?? $password;

        if($password === '')
            return ["error" => self::$errorList["emptyPassword"]];

        if(strlen($password) < self::MIN_PASSWORD_LENGTH)
                return ["error" => self::$errorList["incorrectPassword"]];

        return ["OK" => true];
    }
}


?>