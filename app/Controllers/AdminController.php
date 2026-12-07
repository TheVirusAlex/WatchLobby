<?php

namespace App\Controllers;


use App\Core\Controller;
use App\Repository\UserRepository;
use App\Utils\AuthHelper;
use App\Utils\Csrf;


Class AdminController extends Controller{


    private UserRepository $userRepository;

    CONST ADMIN_LAYOUT = "admin-layout";

    public function __construct(){
     
        $this->userRepository = new UserRepository();

    }


    public function index(): void{

        if(!AuthHelper::check()){
            $this->redirect("/");
            exit;
        }


        if(!AuthHelper::isAdmin()){
            $this->redirect("/profile");
            exit;
        }

        $search = trim($_GET['userSearchInput'] ?? '');
        $filter = $_GET['userSearchFilter'] ?? 'all';

        $page = max(1, (int)($_GET['page'] ?? 1));
        

        if (!in_array($filter, ['all', 'admins', 'banned', 'deleted'], true)){
            $filter = 'all';
        }
        
        $limit  = 10;
        $offset = ($page - 1) * $limit;
        
        $users = $this->userRepository->getUsersFiltered($search, $filter, $limit, $offset);
        $total = $this->userRepository->countUsersFiltered($search, $filter);

        $pages = (int)ceil($total / $limit);
        
        $this->view('admin-index', [
            'users'  => $users,
            'page'   => $page,
            'pages'  => $pages,
            'total'  => $total,
            'search' => $search,
            'filter' => $filter,
        ], self::ADMIN_LAYOUT);

    }

    public function rooms(){

        if(!isset($_SESSION["user"])){
            $this->redirect("/");
            exit;
        }


        if(!\App\Utils\AuthHelper::isAdmin()){
            $this->redirect("/profile");
            exit;
        }

        if($this->userRepository->isBanned(\App\Utils\AuthHelper::user()["id"])){
            $this->redirect("/profile"); //Страницы для забаненных пока нет, временно кидаем на профиль
            exit;
        }

        $this->view("admin-rooms", ["rooms" => (new \App\Repository\RoomRepository())->getAdminRooms()], self::ADMIN_LAYOUT);
    }

    public function moderateRoom(): void{

        if(!Csrf::verifyRequest() || !AuthHelper::check() || !AuthHelper::isAdmin()){
            http_response_code(403);
            exit('Доступ запрещён.');
        }

        $id = (int)(filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
        $action = $_POST['action'] ?? '';
        $reason = is_string($_POST['ban_reason'] ?? null) ? trim($_POST['ban_reason']) : '';
        if($id > 0 && in_array($action, ['ban', 'unban'], true) && ($action === 'unban' || preg_match('/^.{1,2000}$/usD', $reason)))
            (new \App\Repository\RoomRepository())->setBanned($id, (int)AuthHelper::user()['id'], $action === 'ban', $action === 'ban' ? $reason : null);

        $this->redirect('/admin/rooms');
    }

    public function reports(){

        if(!isset($_SESSION["user"])){
            $this->redirect("/");
            exit;
        }


        if(!\App\Utils\AuthHelper::isAdmin()){
            $this->redirect("/profile");
            exit;
        }

        if($this->userRepository->isBanned(\App\Utils\AuthHelper::user()["id"])){
            $this->redirect("/profile"); //Страницы для забаненных пока нет, временно кидаем на профиль
            exit;
        }

        $this->view("admin-reports",[], self::ADMIN_LAYOUT);
    }

    public function statistics(){

        if(!isset($_SESSION["user"])){
            $this->redirect("/");
            exit;
        }


        if(!\App\Utils\AuthHelper::isAdmin()){
            $this->redirect("/profile");
            exit;
        }

        if($this->userRepository->isBanned(\App\Utils\AuthHelper::user()["id"])){
            $this->redirect("/profile"); //Страницы для забаненных пока нет, временно кидаем на профиль
            exit;
        }

        $this->view("admin-statistics",[], self::ADMIN_LAYOUT);
    }

    public function saveUser() : void{

        if (!Csrf::verifyRequest()) {
            http_response_code(403);
            exit('Недействительный запрос. Обновите страницу.');
        }

        if(!AuthHelper::check()){
            $this->redirect("/");
            exit;
        }


        if(!AuthHelper::isAdmin()){
            $this->redirect("/profile");
            exit;
        }

        $userId = (int)$_POST["user_id"];
        $role = $_POST["role"];
        $isBanned = $_POST["is_banned"]; //string 'true' 'false'

        if($userId === (int)$_SESSION["user"]["id"]){
            $this->redirect('/admin');
            exit;
        }

        if($role !== 'admin' && $role !== 'user'){
            $this->redirect('/admin');
            exit;
        }


        if($isBanned !== 'true' && $isBanned !== 'false'){
            $this->redirect('/admin');
            exit;
        }

        if(!$this->userRepository->userExists($userId)){
            $this->redirect('/admin');
            exit;
        }


        try{

            $this->userRepository->beginTransaction();


            $this->userRepository->updateUserRole($userId, $role);
            $this->userRepository->updateUserBanned($userId, $isBanned === 'true');


            $this->userRepository->commit();

        }catch(\Throwable $e){
            $this->userRepository->rollBack();
            $this->redirect('/admin');
            exit;
        }



        $this->redirect('/admin');

    }







}

?>