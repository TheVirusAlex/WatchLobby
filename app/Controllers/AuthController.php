<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Repository\UserRepository;
use App\Services\MailService;
use App\Services\RegistrationService;
use App\Repository\VerificationRepository;
use App\Services\VerificationService;
use App\Utils\AuthHelper;
use App\Utils\Csrf;
use App\Utils\Legal;
use App\Utils\Logger;
use App\Utils\Validator;

class AuthController extends Controller{

    private UserRepository $userRepository;

    public function __construct(){
        $this->userRepository = new UserRepository();
    }

    public function loginForm(): void{

        if(AuthHelper::check()) $this->redirect('/profile');
        $notice = $_SESSION['login_notice'] ?? null;
        unset($_SESSION['login_notice']);
        $this->view('login', ['notice' => $notice]);
    }

    public function registerForm(): void{

        if(AuthHelper::check()) $this->redirect('/profile');
        $this->view('register', ['mail_state' => MailService::state()]);
    }

    public function register(): void{

        header('Cache-Control: no-store');
        if(!Csrf::verifyRequest()){
            http_response_code(403);
            $this->view('register', ['mail_state' => MailService::state(), 'error' => 'Сессия формы устарела. Обновите страницу.']);
            return;
        }
        if(AuthHelper::check()) $this->redirect('/profile');
        if(MailService::state() === 'unavailable'){
            http_response_code(503);
            $this->view('register', ['mail_state' => MailService::state(), 'error' => 'Регистрация временно недоступна. Попробуйте позже.']);
            return;
        }
        if(!Legal::validForm()){
            Logger::write('auth', 'registration_denied', ['result' => 'legal']);
            $this->view('register', ['mail_state' => MailService::state(), 'error' => 'Подтвердите актуальные документы и возраст.']);
            return;
        }
        if(!RegistrationService::allowAttempt()){
            http_response_code(429);
            $this->view('register', ['mail_state' => MailService::state(), 'error' => 'Слишком много попыток регистрации. Попробуйте позже.']);
            return;
        }
        $revision = $_POST['legal_revision'];
        $data = Validator::validateRegistration();
        if(isset($data['error'])){
            Logger::write('auth', 'registration_denied', ['result' => 'validation']);
            $this->view('register', ['mail_state' => MailService::state(), 'error' => $data['error']]);
            return;
        }

        $data['legal_revision'] = $revision;
        VerificationService::cancelCurrent();
        unset($_SESSION['password_reset_grant'], $_SESSION['verification_flash']);
        if(!(new VerificationRepository())->registrationAvailable($data['email'], $data['login'])){
            $this->view('register', ['mail_state' => MailService::state(), 'error' => RegistrationService::CONFLICT]);
            return;
        }

        if(!MailService::requiresVerification()){
            try{
                $user = RegistrationService::createWithoutMail($data);
            }catch(\DomainException $e){
                $this->view('register', ['mail_state' => MailService::state(), 'error' => RegistrationService::CONFLICT]);
                return;
            }catch(\PDOException $e){
                if((int)($e->errorInfo[1] ?? 0) !== 1062) throw $e;
                $this->view('register', ['mail_state' => MailService::state(), 'error' => RegistrationService::CONFLICT]);
                return;
            }
            AuthHelper::signIn($user);
            $this->redirect('/profile');
        }
        // До подтверждения данные регистрации хранятся только в серверной сессии.
        AuthHelper::renewSession();
        $_SESSION['email_flow'] = VerificationService::flow('register', $data);
        Logger::write('auth', 'registration_pending');
        $this->redirect('/verify-email');
    }

    public function login(): void{

        header('Cache-Control: no-store');
        if(!Csrf::verifyRequest()){
            http_response_code(403);
            $this->view('login', ['error' => 'Сессия формы устарела. Обновите страницу.']);
            return;
        }
        if(AuthHelper::check()) $this->redirect('/profile');
        $login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if($login === '' || $password === '' || strlen($login) > 200 || strlen($password) > 72 || str_contains($password, "\0")){
            $this->view('login', ['error' => 'Введите логин и пароль.']);
            return;
        }
        $ip = VerificationService::ipKey();
        $name = mb_strtolower($login, 'UTF-8');
        $address = hash('sha256', 'login:ip:' . $ip);
        $pair = hash('sha256', 'login:pair:' . $ip . ':' . $name);
        if(!VerificationRepository::allow([$address => [60, 900]]) || !VerificationRepository::allow([$pair => [12, 900]])){
            $this->errorPage(429, 'Слишком много попыток входа. Попробуйте позже.');
        }

        $user = $this->userRepository->getUserByLogin($login)[0] ?? null;

        // Даже для отсутствующего логина выполняем одну проверку bcrypt.

        $hash = $user['password_hash'] ?? '$2y$10$vwoz7Jf.WFdo2K4qSpDVMuZoefXl3Ec1x.jw.YC5FqUst6CshfT8S';

        if(!password_verify($password, $hash) || !$user){
            Logger::write('auth', 'login_failed', ['user_id' => $user['id'] ?? null]);
            $this->view('login', ['error' => 'Не верный логин или пароль']);
            return;
        }

        if((bool)$user['is_banned'] || (bool)$user['is_deleted']){
            Logger::write('auth', 'login_denied', ['user_id' => $user['id'], 'result' => $user['is_banned'] ? 'banned' : 'deleted']);
            $this->view('login', ['error' => 'Аккаунт недоступен.']);
            return;
        }

        VerificationService::cancelCurrent();

        unset($_SESSION['password_reset_grant'], $_SESSION['verification_flash']);

        if(MailService::requiresVerification() && empty($user['email_verified_at'])){
            AuthHelper::renewSession();
            $_SESSION['email_flow'] = VerificationService::flow('legacy', [
                'user_id' => (int)$user['id'], 'email' => $user['email'], 'auth_version' => (int)$user['auth_version'],
            ]);
            $this->redirect('/verify-email');
        }

        $info = password_get_info($hash);

        if($info['algoName'] === 'bcrypt' && $info['options']['cost'] < PASSWORD_BCRYPT_DEFAULT_COST){
            $this->userRepository->rehash((int)$user['id'], $hash, password_hash($password, PASSWORD_BCRYPT));
        }

        AuthHelper::signIn($user);
        $this->redirect(Legal::accepted('u:' . $user['id']) ? '/' : '/legal/accept');
    }

    public function logout(): void{

        if(!Csrf::verifyRequest()){
            $this->errorPage(403, 'Сессия формы устарела. Обновите страницу.');
        }

        VerificationService::cancelCurrent();
        Logger::write('auth', 'logout');
        AuthHelper::renewSession();
        $_SESSION = [];

        session_destroy();

        $cookie = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite']
        ]);
        
        $this->redirect('/');
    }
}
