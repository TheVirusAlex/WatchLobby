<?php

namespace App\Controllers;


use App\Core\Controller;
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

    public function publicProfileSettings(): void
    {
        if (!AuthHelper::check() || !Csrf::verifyRequest()) { http_response_code(403); exit('Доступ запрещён.'); }
        $enabled = ($_POST['public_profile'] ?? '') === '1';
        if ($enabled && empty(\App\Utils\VideoSource::config()['public_profiles'])) { http_response_code(403); exit('Публичные профили пока отключены.'); }
        \App\Core\Database::executeQuery('UPDATE users SET public_profile = ?, public_profile_updated_at = UTC_TIMESTAMP() WHERE id = ?', [(int)$enabled, (int)AuthHelper::user()['id']]);
        $this->redirect('/profile');
    }

    public function profile() : void{

        if(!AuthHelper::check()){
            $this->redirect("/login");
            exit();
        }

        $this->view('profile', ["title" => "Профиль", "rooms" => (new \App\Repository\RoomRepository())->getOwnedRooms((int)AuthHelper::user()["id"]), "public_profile" => (bool)($this->userRepository->getUserById((int)AuthHelper::user()["id"])[0]["public_profile"] ?? false)]);


    }

    public function editProfileForm() : void{
        if(!AuthHelper::check()){
            $this->redirect("/login");
            exit();
        }

        $this->view('editprofile', ["title" => "Редактирование профиля"]);
    }


    public function uploadAvatarTemp() : void{
        header('Content-Type: application/json');

        if (!Csrf::verifyRequest()) {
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
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null) || $upload['tmp_name'] === '' || !is_uploaded_file($upload['tmp_name'])) {
            http_response_code(400);
            echo json_encode(["error" => "Не удалось загрузить файл"]);
            exit;
        }

        foreach ($_SESSION['temp_avatar'] ?? [] as $oldToken => $createdAt) {
            if (time() - (int)$createdAt > 3600) {
                $oldPath = self::AVATARS_TEMP_PATH . '/' . basename((string)$oldToken);
                if (is_file($oldPath)) {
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

        foreach ($_SESSION['temp_avatar'] ?? [] as $oldToken => $createdAt) {
            $oldPath = self::AVATARS_TEMP_PATH . '/' . basename((string)$oldToken);
            if (is_file($oldPath)) {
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

    private function canSavePassword(string $password, string $passwordConfirm, array $userData) : array{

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

    private function trySaveAvatar(string $token) : array{

        if($token !== ''){

            if(!isset($_SESSION["temp_avatar"][$token]))
                return ["OK" => "nochange"];


            $tempPath = self::AVATARS_TEMP_PATH . "/" . $token;

            if(!is_file($tempPath))
                return ["error" => "Произошла неизвестная ошибка! Попробуйте загрузить фото снова"];

            $finalPath = self::AVATARS_PATH . "/" . $token;

            if(!rename($tempPath, $finalPath))
                return ["error" => "При попытке сохранить фото произошла ошибка"];


            return ["OK" => "valide"];
        }

        return ["OK" => "nochange"];
    }

    private function avatarEndUpdate(bool $success, string $token, array $userData) : void{
        if($success){

            if($token !== ''){

                $old = $userData["avatar"];

                if($old && is_file(self::AVATARS_PATH . '/' . $old))
                    @unlink(self::AVATARS_PATH . '/' . $old);

                $_SESSION['user']['avatar'] = $token;

                unset($_SESSION["temp_avatar"][$token]);

            }
        }else{
            //Удаляем загруженный аватар в случае сбоя при обновлении профиля
            if($token !== '' && is_file(self::AVATARS_PATH . '/' . $token))
                @unlink(self::AVATARS_PATH . '/' . $token);

        }
    }

    public function saveProfileEdit() : void{

        if (!Csrf::verifyRequest()) {
            http_response_code(403);
            $this->view('editprofile', ['error' => 'Сессия формы устарела. Обновите страницу.']);
            return;
        }

        if(!AuthHelper::check()){
            $this->redirect("/login");
            exit;
        }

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

        $login = trim($_POST["login"] ?? '');

        $password = $_POST["password"] ?? '';
        $passwordConfirm = $_POST["passwordConfirm"] ?? '';

        $checks = [
            'login'    => $this->canSaveLogin($login, $userData),
            'password' => $this->canSavePassword($password, $passwordConfirm, $userData),
        ];

        foreach ($checks as $check => $result) {
            if (isset($result['error'])) {
                $this->view("editprofile", ["error" => $result["error"]]);
                exit;
            }
        }

        $checks['avatar'] = $this->trySaveAvatar($token);
        if (isset($checks['avatar']['error'])) {
            $this->view("editprofile", ["error" => $checks['avatar']['error']]);
            exit;
        }

        //Пробуем записать обновленные данные(прошедшие валидацию) в бд
        try{

            $this->userRepository->beginTransaction();

            if($checks['avatar']["OK"] == "valide")
                $this->userRepository->updateAvatar($userId, $token);

            if($checks['login']["OK"] == "valide")
                $this->userRepository->updateUserLogin($userId, $login);

            if($checks['password']["OK"] == "valide"){
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $this->userRepository->updateUserPassword($userId, $password_hash);
            }

            $this->userRepository->commit();

        }catch(\Throwable $e){
            $this->userRepository->rollBack();

            $this->avatarEndUpdate(false, $token, $userData);
            $this->view('editprofile', ['error' => 'Не удалось сохранить. Попробуйте ещё раз.']);
            exit;
        }

        $this->avatarEndUpdate(true, $token, $userData);


        $this->redirect('/profile');
    }


}
