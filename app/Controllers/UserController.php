<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database as db;
use App\Utils\Logger;
use App\Repository\UserRepository;
use App\Utils\AuthHelper;
use App\Utils\Csrf;
use App\Utils\Validator;

class UserController extends Controller{

    private UserRepository $userRepository;

    const AVATARS_PATH = __DIR__ . '/../../public/uploads/avatars';
    const AVATARS_TEMP_PATH = self::AVATARS_PATH . "/temp";
    const AVATAR_SIZE = 200;

    public function __construct(){

        $this->userRepository = new UserRepository();

    }

    public function deleteAccount(): void{

        if(!AuthHelper::check()) $this->redirect('/login');
        if(!Csrf::verifyRequest())
            $this->backWithError('/editprofile', 'Сессия формы устарела. Повторите действие.');
        $id = (int)AuthHelper::user()['id'];
        $user = $this->userRepository->getUserById($id)[0] ?? [];

        if(($_POST['confirm_delete'] ?? '') !== '1'
            || !is_string($_POST['password'] ?? null)
            || strlen($_POST['password']) > 72
            || str_contains($_POST['password'], "\0")
            || !password_verify($_POST['password'], $user['password_hash'] ?? '')){
            \App\Utils\Logger::write('security', 'account_delete_denied', ['result' => 'confirmation']);
            $this->backWithError('/editprofile', 'Не удалось удалить аккаунт: неверный пароль или не установлено подтверждение.');
        }

        try{
            $this->deleteOwnAccount($id);
        }
        catch(\DomainException $e){
            $this->backWithError('/editprofile', $e->getMessage());
        }
        (new \App\Repository\RoomMemberRepository())->revokeSession(hash('sha256', session_id()));
        $_SESSION = [];
        session_destroy();
        $this->redirect('/');
    }

    public function publicProfileSettings(): void{

        if(!AuthHelper::check()) $this->redirect('/login');
        if(!Csrf::verifyRequest()) $this->backWithError('/profile', 'Сессия формы устарела. Повторите действие.');
        $enabled = ($_POST['public_profile'] ?? '') === '1';

        if($enabled && empty(\App\Utils\VideoSource::config()['public_profiles'])){
            $this->backWithError('/profile', 'Публичные профили пока отключены.');
        }

        $this->userRepository->updatePublicProfile((int)AuthHelper::user()['id'], $enabled);
        \App\Utils\Logger::write('users', 'profile_visibility', ['choice' => $enabled?'public':'private']);
        $this->redirect('/profile');
    }

    public function profile(): void{

        if(!AuthHelper::check()){
            $this->redirect("/login");
        }

        $this->view('profile', [
            "title" => "Профиль",
            "rooms" => (new \App\Repository\RoomRepository())->getOwnedRooms((int)AuthHelper::user()["id"]),
            "public_profile" => AuthHelper::user()['public_profile']
        ]);

    }

    public function editProfileForm(): void{

        if(!AuthHelper::check()){
            $this->redirect("/login");
        }

        $this->view('editprofile', ["title" => "Редактирование профиля"]);
    }

    public function uploadAvatarTemp(): void{

        header('Content-Type: application/json');

        if(!Csrf::verifyRequest()){
            http_response_code(403);
            echo json_encode(["error" => "Сессия формы устарела. Обновите страницу."]);
            exit;
        }

        if(!AuthHelper::check()){
            http_response_code(401);
            echo json_encode(["error" => "Необходимо войти в аккаунт"]);
            exit;
        }

        $upload = $_FILES['avatar'] ?? null;
        if(!is_array($upload)
            || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_string($upload['tmp_name'] ?? null)
            || $upload['tmp_name'] === ''
            || !is_uploaded_file($upload['tmp_name'])){
            http_response_code(400);
            echo json_encode(["error" => "Не удалось загрузить файл"]);
            exit;
        }

        foreach($_SESSION['temp_avatar'] ?? [] as $oldToken => $createdAt){
            if(time() - (int)$createdAt > 3600){
                $oldPath = self::AVATARS_TEMP_PATH . '/' . basename((string)$oldToken);
                if(is_file($oldPath)){
                    unlink($oldPath);
                }
                unset($_SESSION['temp_avatar'][$oldToken]);
            }
        }

        $filename = \App\Utils\AvatarProcessor::processAvatar($upload['tmp_name'], self::AVATARS_TEMP_PATH, self::AVATAR_SIZE);

        if($filename === null){
            http_response_code(400);
            echo json_encode(["error" => "Недопустимый файл"]);
            exit;
        }

        foreach($_SESSION['temp_avatar'] ?? [] as $oldToken => $createdAt){
            $oldPath = self::AVATARS_TEMP_PATH . '/' . basename((string)$oldToken);
            if(is_file($oldPath)){
                unlink($oldPath);
            }
        }
        $_SESSION['temp_avatar'] = [];

        $token = $filename;

        $_SESSION['temp_avatar'][$token] = time();

        echo json_encode([
            'token' => $token,
            'url' => $filename,
        ]);

    }

    private function canSaveLogin(string $login, array $userData): array{

        if(mb_strtolower($login, 'UTF-8') !== mb_strtolower($userData['login'], 'UTF-8')){

            $validate = Validator::validateLogin($login);

            if(isset($validate["error"]))
                return $validate;

            if($this->userRepository->loginExists($login))
                return ["error" => "Логин занят!"];

            return ["OK" => "valide"];

        }

        if($login !== $userData['login'])
            return ["OK" => "valide"];

        return ["OK" => "nochange"];

    }

    private function canSavePassword(string $password, string $passwordConfirm, array $userData): array{

        if($password !== ''){

            $validate = Validator::validatePassword($password);

            if(isset($validate["error"]))
                return $validate;

            if($password !== $passwordConfirm)
                return ["error" => "Пароли не совпадают!"];

            if(password_verify($password, $userData["password_hash"]))
                return ["error" => "Новый пароль не должен сопадать со старым!"];

            return ["OK" => "valide"];
        }

        return ["OK" => "nochange"];
    }

    private function trySaveAvatar(string $token): array{

        if($token !== ''){

            if(!preg_match('/^[a-f0-9]{32}\.(webp|png)$/D', $token)
                || ($_SESSION['temp_avatar'][$token] ?? 0) <= time() - 3600)
                    return ['error' => 'Загрузите фотографию заново.'];

            $tempPath = self::AVATARS_TEMP_PATH . "/" . $token;

            if(is_link($tempPath) || !is_file($tempPath))
                return ["error" => "Произошла неизвестная ошибка! Попробуйте загрузить фото снова"];

            $finalPath = self::AVATARS_PATH . "/" . $token;

            if(is_link($finalPath) || file_exists($finalPath) || !rename($tempPath, $finalPath))
                return ["error" => "При попытке сохранить фото произошла ошибка"];

            return ["OK" => "valide"];
        }

        return ["OK" => "nochange"];
    }

    private function removeAvatar(?string $file): void{

        if(!$file || !preg_match('/^[a-f0-9]{32}\.(webp|png)$/D', $file)) return;

        $path = self::AVATARS_PATH . '/' . $file;
        if(!is_link($path) && is_file($path) && !unlink($path))
            \App\Utils\Logger::write('users', 'avatar_cleanup_failed');
    }

    public function saveProfileEdit(): void{

        if(!AuthHelper::check()) $this->redirect('/login');
        if(!Csrf::verifyRequest())
            $this->backWithError('/editprofile', 'Сессия формы устарела. Повторите действие.');

        $userId = $_SESSION['user']['id'];
        $userInfo = $this->userRepository->getUserById($userId);

        if(!$userInfo){
            $_SESSION = [];
            session_destroy();
            $this->redirect('/login');
            exit;
        }

        $userData = $userInfo[0];

        $token = $_POST['avatar_temp_token'] ?? '';

        $login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';

        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['passwordConfirm'] ?? '';
        if(!is_string($password) || !is_string($passwordConfirm) || !is_string($token)){
            $this->backWithError('/editprofile', 'Некорректные данные формы.');
        }

        $current = $_POST['current_password'] ?? '';
        if($password !== '' && (!is_string($current) || strlen($current) > 72 || str_contains($current, "\0")
            || !password_verify($current, $userData['password_hash']))){
            $this->view('editprofile', ['error' => 'Введите верный текущий пароль.']);
            return;
        }

        $checks = [
            'login' => $this->canSaveLogin($login, $userData),
            'password' => $this->canSavePassword($password, $passwordConfirm, $userData),
        ];

        foreach($checks as $check => $result){
            if(isset($result['error'])){
                $this->view("editprofile", ["error" => $result["error"]]);
                exit;
            }
        }

        $passwordHash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
        $checks['avatar'] = $this->trySaveAvatar($token);
        if(isset($checks['avatar']['error'])){
            $this->view("editprofile", ["error" => $checks['avatar']['error']]);
            exit;
        }

        $moved = $checks['avatar']['OK'] === 'valide';
        try{

            $this->userRepository->beginTransaction();

            $locked = (new \App\Repository\VerificationRepository())->lockUser($userId);
            if(!$locked || (int)$locked['auth_version'] !== $_SESSION['user']['auth_version'])
                throw new \RuntimeException('Account authorization changed.');

            if($moved)
                $this->userRepository->updateAvatar($userId, $token);

            if($checks['login']["OK"] == "valide")
                $this->userRepository->updateUserLogin($userId, $login);

            if($checks['password']["OK"] == "valide"){
                if(!$this->userRepository->updateUserPassword($userId, $passwordHash, (int)$_SESSION['user']['auth_version'])){
                    throw new \RuntimeException('Account authorization changed.');
                }
            }

            $this->userRepository->commit();

        }catch(\Throwable $e){
            $this->userRepository->rollBack();
            \App\Utils\Logger::exception($e);

            if($moved) $this->removeAvatar($token);
            $this->view('editprofile', ['error' => 'Не удалось сохранить. Попробуйте ещё раз.']);
            exit;
        }

        if($moved){
            unset($_SESSION['temp_avatar'][$token]);
            $_SESSION['user']['avatar'] = $token;
            $this->removeAvatar($locked['avatar']);
        }
        \App\Utils\Logger::write('users', 'profile_updated');
        
        if($checks['password']['OK'] === 'valide'){
            \App\Utils\AuthHelper::renewSession();
            $_SESSION['login_notice'] = 'Пароль изменён. Войдите с новым паролем.';
            $this->redirect('/login');
        }

        $this->redirect('/profile');
    }

    private function deleteOwnAccount(int $id): void{

        db::beginTransaction();
        try{
            $users = $this->userRepository->lockAccounts($id, $id);
            $user = $users[$id] ?? null;
            if(!$user || (int)$user['auth_version'] !== ($_SESSION['user']['auth_version'] ?? null) || $user['is_deleted'] || $user['is_banned'])
                throw new \DomainException('Аккаунт недоступен.');
            if($user['role'] === 'sysadmin')
                throw new \DomainException('Системный администратор не может удалить себя через сайт.');

            $this->userRepository->softDelete($id);
            $this->userRepository->revokeAuthorizations($id);
            db::commit();
            Logger::write('users', 'account_changed', [
                'user_id' => $id,
                'target_id' => $id,
                'action' => 'self_delete',
                'result' => '',
                'old_role' => $user['role'],
                'new_role' => $user['role'],
                'old_premium_date' => $user['premium_date']
            ]);
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
    }
}
