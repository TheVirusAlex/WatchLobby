<?php

namespace App\Controllers;


use App\Core\Controller;
use App\Repository\UserRepository;
use App\Utils\AuthHelper;
use App\Utils\Csrf;
use App\Utils\Validator;

class AuthController extends Controller{


    const MIN_PASSWORD_LENGTH = 8;
    private UserRepository $userRepository;

    private array $errorList = [
        "emptyLogin" => "Поле логин не должно быть пустым!",
        "emptyEmail" => "Поле email не должно быть пустым!",
        "emptyPassword" => "Поле password не должно быть пустым!",
        "incorrectLogin" => "Не верный формат логина!",
        "incorrectEmail" => "Введен email не верного формата!",
        "incorrectPassword" => "Пароль должен быть не меньше 8 символов!",
        "loginExists" => "Пользователь с таким логином уже существует!",
        "emailExists" => "Пользователь с таким email уже существует!",
        "wrongAuth" => "Не верный логин или пароль",
        "sqlError" => "Пользователь с таким логином или email уже зарегестрирован!",
        "userBanned" => "Пользователь заблокирован!",
        "userDeleted" => "Пользователь удалён!"
    ];

    public function __construct(){

        $this->userRepository = new UserRepository();
    }

    public function loginForm() : void{

        if(AuthHelper::check()){
            $this->redirect("/profile");
            exit();
        }

        $this->view('login', []);


    }

    public function registerForm() : void{

        if(AuthHelper::check()){
            $this->redirect("/profile");
            exit();
        }

        $this->view('register', []);


    }

    public function register() : void{

        if (!Csrf::verifyRequest()) {
            http_response_code(403);
            $this->view('register', ['error' => 'Сессия формы устарела. Обновите страницу.']);
            return;
        }

        if(AuthHelper::check()){
            $this->redirect("/profile");
            exit;
        }

        if (!\App\Utils\Legal::validForm()) {
            $this->view('register', ['error' => 'Подтвердите актуальные документы и возраст.']);
            return;
        }

        $validateData = Validator::validateRegistration();

        if(isset($validateData["error"])){
            $this->view("register", ["error" => $validateData["error"]]);
            exit;
        }

        $login = $validateData["login"];
        $email = $validateData["email"];
        $password_hash = $validateData["password_hash"];

        try {

            if($this->userRepository->loginExists($login)){
                $this->view("register", ["error" => $this->errorList["loginExists"]]);
                exit;
            }

            if($this->userRepository->emailExists($email)){
                $this->view("register", ["error" => $this->errorList["emailExists"]]);
                exit;
            }

            $this->userRepository->beginTransaction();
            $this->userRepository->create($login, $email, $password_hash);

            $user = $this->userRepository->getUserByLogin($login)[0];
            \App\Utils\Legal::record('u:' . $user['id']);
            $this->userRepository->commit();

            $this->revokeRoomSession();
            session_regenerate_id(true);

            $_SESSION['user'] = [
                'id' => $user['id'],
                'login' => $user['login'],
                'role' => $user['role'],
                'avatar' => $user['avatar'],
            ];

            $this->redirect('/profile');

        }catch (\Throwable $e) {
            $this->userRepository->rollBack();

            if ($e instanceof \PDOException && $e->getCode() === '23000') {
                $this->view('register', ['error' => $this->errorList["sqlError"]]);
                return;
            }

            error_log('Registration failed: ' . $e->getMessage());
            $this->view('register', ['error' => 'Не удалось связаться с базой данных. Попробуйте позже.']);
        }

    }


    public function resetPasswordForm() : void{

        if(isset($_SESSION["user"])){
            $this->redirect("/profile");
            exit;
        }

        $this->view("resetpassword");
    }

    public function login() : void{

        if (!Csrf::verifyRequest()) {
            http_response_code(403);
            $this->view('login', ['error' => 'Сессия формы устарела. Обновите страницу.']);
            return;
        }

        if(AuthHelper::check()){
            $this->redirect("/profile");
            exit;
        }

        if(!isset($_POST["login"]) || $_POST["login"] == ""){
            $this->view("login", ["error" => $this->errorList["emptyLogin"]]);
            exit;
        }


        if(!isset($_POST["password"]) || $_POST["password"] == ""){
            $this->view("login", ["error" => $this->errorList["emptyPassword"]]);
            exit;
        }


        $login = trim($_POST["login"]);
        $password = $_POST["password"];

        $user = $this->userRepository->getUserByLogin($login);

        if(!$user){
            $this->view("login", ["error" => $this->errorList["wrongAuth"]]);
            exit;
        }

        $user = $user[0];

        if(!password_verify($password, $user["password_hash"])){
            $this->view("login", ["error" => $this->errorList["wrongAuth"]]);
            exit;
        }

        if((bool)$user["is_banned"]){
            $this->view("login", ["error" => $this->errorList["userBanned"]]);
            exit;
        }

        if((bool)$user["is_deleted"]){
            $this->view("login", ["error" => $this->errorList["userDeleted"]]);
            exit;
        }


        $this->revokeRoomSession();
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id'     => $user['id'],
            'login'  => $user['login'],
            'role'   => $user['role'],
            'avatar' => $user['avatar'],

        ];

        $this->userRepository->updateLastLogin($user['id']);

        $this->redirect(\App\Utils\Legal::accepted('u:' . $user['id']) ? '/' : '/legal/accept');

    }


    public function resetPassword(): void
    {
        if (!Csrf::verifyRequest()) { http_response_code(403); exit('Недействительный запрос.'); }
        http_response_code(501);
        $this->view('resetpassword', ['error' => 'Автоматическое восстановление пока не подключено.']);
    }

    private function revokeRoomSession(): void{
        try{
            (new \App\Repository\RoomMemberRepository())->revokeSession(hash('sha256', session_id()));
        }catch(\Throwable $e){
            error_log((string)$e);
        }
    }

    public function logout() : void{

        if (!Csrf::verifyRequest()) {
            http_response_code(403);
            exit('Недействительный запрос. Обновите страницу.');
        }

        $this->revokeRoomSession();
        $_SESSION = [];
        session_destroy();

        setcookie(session_name(), '', time() - 3600, '/');

        $this->redirect("/");
    }


}
