<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Services\MailService;
use App\Services\VerificationService;
use App\Utils\AuthHelper;
use App\Utils\Csrf;
use App\Utils\Logger;
use App\Utils\Validator;

final class VerificationController extends Controller{

    private function guest(): void{

        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        if(AuthHelper::check()) $this->redirect('/profile');
    }

    public function recoveryForm(): void{

        $this->guest();
        $flow = VerificationService::current();

        if(!$flow || $flow['purpose'] !== 'reset'){

            $reset = $_SESSION['recovery_form'] ?? null;
            if(!$reset || $reset['expires'] <= time())
                $reset = $_SESSION['recovery_form'] = VerificationService::flow('reset');
            $this->showForm($reset);
            return;
        }

        $this->showForm($flow);
    }

    public function form(): void{

        $this->guest();
        $flow = VerificationService::current();
        if(!$flow) $this->redirect('/login');
        $this->showForm($flow);
    }

    private function showForm(array $flow): void{

        $message = $_SESSION['verification_flash'] ?? [];
        unset($_SESSION['verification_flash']);
        $this->view('resetpassword', $message + [
            'flow' => $flow,
            'enabled' => MailService::enabled(),
            'mail_state' => MailService::state(),
            'ttl' => (int)ceil(MailService::limit('code_ttl') / 60),
            'cooldown' => MailService::limit('resend_interval'),
        ]);
    }

    private function submittedFlow(): array{

        $this->guest();
        if(!Csrf::verifyRequest()){
            $this->errorPage(403, 'Сессия формы устарела. Обновите страницу.');
        }
        $flow = VerificationService::current();
        $reset = $_SESSION['recovery_form'] ?? null;

        if($reset && $reset['expires'] > time() && is_string($_POST['flow_ref'] ?? null)
            && hash_equals(hash('sha256', $reset['id']), $_POST['flow_ref'])){
            if(!MailService::enabled()) $this->errorPage(403, 'Отправка почты пока недоступна. Попробуйте позже.');
            VerificationService::cancelCurrent();
            unset($_SESSION['recovery_form'], $_SESSION['password_reset_grant']);
            $flow = $_SESSION['email_flow'] = $reset;
        }

        if(!$flow || !is_string($_POST['flow_ref'] ?? null) || !hash_equals(hash('sha256', $flow['id']), $_POST['flow_ref'])){
            $this->errorPage(409, 'Форма устарела. Откройте актуальную страницу подтверждения.');
        }

        return $flow;
    }

    private function flash(string $type, string $message): void{

        $_SESSION['verification_flash'] = [$type => $message];
        $this->redirect('/verify-email');
    }

    public function send(): void{

        $flow = $this->submittedFlow();

        if(!MailService::enabled()) 
            $this->errorPage(403, 'Отправка почты пока недоступна. Попробуйте позже.');

        $email = VerificationService::email($flow['purpose'] === 'reset' ? ($_POST['email'] ?? null) : $flow['email']);

        if($email === null) 
            $this->flash('error', 'Укажите корректный адрес электронной почты.');

        if($flow['purpose'] === 'reset' && isset($flow['email']) && strcasecmp($flow['email'], $email) !== 0){

            VerificationService::cancelCurrent();
            $flow = VerificationService::flow('reset');
            unset($_SESSION['password_reset_grant']);
        }

        if($flow['purpose'] === 'reset') $flow['email'] = $email;

        $_SESSION['email_flow'] = $flow;

        $started = hrtime(true);

        try{

            $queued = (new VerificationService())->request($flow, $email);

            if($queued) 
                $flow['requested_at'] = time();

            $flow['requested'] = true;
            $_SESSION['email_flow'] = $flow;

        }catch(\Throwable $e){

            Logger::exception($e);
            $this->flash('error', 'Не удалось обработать запрос. Попробуйте позже.');

        }
        if($flow['purpose'] === 'reset'){
      
            $remaining = 180000 - (int)((hrtime(true) - $started) / 1000);

            if($remaining > 0) usleep($remaining);

            $this->flash('notice', 'На указанный вами адрес будет направлен код подтверждения');
        }

        $this->flash($queued ? 'notice' : 'error', $queued ? 'Запрос на отправку кода принят. Проверьте почту.' : 'Не удалось запросить новый код. Подождите перед повторной отправкой.');
    }

    public function verify(): void{

        $flow = $this->submittedFlow();
        if(!MailService::enabled()) $this->errorPage(403, 'Отправка почты пока недоступна. Попробуйте позже.');
        $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
        try{
            $user = (new VerificationService())->verify($flow, $code);
        }catch(\DomainException $e){
            VerificationService::cancelCurrent();
            $this->view('register', ['mail_state' => MailService::state(), 'error' => 'Не удалось завершить регистрацию. Заполните форму заново или войдите в существующий аккаунт.']);
            return;
        }catch(\PDOException $e){
            if($flow['purpose'] === 'register' && (int)($e->errorInfo[1] ?? 0) === 1062){
                VerificationService::cancelCurrent();
                $this->view('register', ['mail_state' => MailService::state(), 'error' => 'Не удалось завершить регистрацию. Попробуйте войти или выберите другие данные.']);
                return;
            }

            Logger::exception($e);
            $this->flash('error', 'Не удалось проверить код. Попробуйте позже.');

        }catch(\Throwable $e){
            Logger::exception($e);
            $this->flash('error', 'Не удалось проверить код. Попробуйте позже.');

        }
        if(!$user) 
            $this->flash('error', 'Код недействителен, просрочен или превышено число попыток.');

        unset($_SESSION['email_flow'], $_SESSION['verification_flash'], $_SESSION['password_reset_grant']);

        if($flow['purpose'] === 'reset'){

            AuthHelper::renewSession();

            $_SESSION['password_reset_grant'] = [
                'user_id' => (int)$user['id'],
                'email' => $user['email'],
                'auth_version' => (int)$user['auth_version'],
                'expires' => time() + MailService::limit('reset_ttl'),
                'key_ref' => hash_hmac('sha256', 'reset-grant-v422', MailService::key('code')),
            ];

            $this->redirect('/new-password');

        }

        AuthHelper::signIn($user);
        $this->redirect('/profile');
    }

    private function grant(): array{

        $this->guest();
        $grant = $_SESSION['password_reset_grant'] ?? null;

        if(!is_array($grant) || !VerificationService::validGrant($grant)){
            unset($_SESSION['password_reset_grant']);
            $this->redirect('/resetpassword');
        }

        return $grant;
    }

    public function newPasswordForm(): void{

        $this->grant();
        $this->view('new-password');
    }

    public function newPassword(): void{

        $grant = $this->grant();
        if(!Csrf::verifyRequest()){
            $this->errorPage(403, 'Сессия формы устарела.');
        }

        $password = $_POST['password'] ?? null;
        $confirm = $_POST['password_confirmation'] ?? null;

        if(!is_string($password) || !is_string($confirm) || $password !== $confirm || isset(Validator::validatePassword($password)['error'])){

            $this->view('new-password', ['error' => 'Пароли должны совпадать и содержать от 8 до 72 байт.']);
            return;

        }

        try{
            if(!(new VerificationService())->reset($grant, password_hash($password, PASSWORD_DEFAULT))){
                unset($_SESSION['password_reset_grant']);
                $this->redirect('/resetpassword');
            }

        }catch(\Throwable $e){
            Logger::exception($e);
            $this->view('new-password', ['error' => 'Не удалось сохранить пароль. Попробуйте позже.']);
            return;
        }

        unset($_SESSION['password_reset_grant'], $_SESSION['email_flow']);

        AuthHelper::renewSession();

        $_SESSION['login_notice'] = 'Пароль изменён. Войдите с новым паролем.';
        
        $this->redirect('/login');
    }
}
