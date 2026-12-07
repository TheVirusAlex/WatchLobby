<?php

namespace App\Controllers;


use App\Core\Controller;
use App\Repository\UserRepository;
use App\Utils\AuthHelper;
use App\Utils\Csrf;


class AdminController extends Controller{


    private UserRepository $userRepository;

    const ADMIN_LAYOUT = "admin-layout";

    public function __construct(){

        $this->userRepository = new UserRepository();

    }


    private function requireAdmin(): void
    {
        if (!AuthHelper::check() || !AuthHelper::isAdmin()) {
            $this->redirect('/login');
        }
    }

    public function reviewReport(): void
    {
        $this->requireAdmin();
        if (!Csrf::verifyRequest()) { http_response_code(403); exit('Недействительный запрос.'); }
        try {
            (new \App\Repository\ReportRepository())->review((int)($_POST['report_id'] ?? 0), (int)AuthHelper::user()['id'], (string)($_POST['status'] ?? ''), trim(is_string($_POST['moderator_note'] ?? null) ? $_POST['moderator_note'] : ''), ($_POST['ban_target'] ?? '') === '1');
        } catch (\DomainException $e) {
            $_SESSION['admin_report_error'] = $e->getMessage();
        }
        $this->redirect('/admin/reports');
    }

    public function index(): void{

        $this->requireAdmin();

        $search = is_string($_GET['userSearchInput'] ?? null) ? trim($_GET['userSearchInput']) : '';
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

        $this->requireAdmin();

        $this->view("admin-rooms", ["rooms" => (new \App\Repository\RoomRepository())->getAdminRooms((int)($_GET['room_id'] ?? 0))], self::ADMIN_LAYOUT);
    }

    public function moderateRoom(): void{

        if(!Csrf::verifyRequest() || !AuthHelper::check() || !AuthHelper::isAdmin()){
            http_response_code(403);
            exit('Доступ запрещён.');
        }

        $id = (int)(filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
        $action = $_POST['action'] ?? '';
        $reason = is_string($_POST['ban_reason'] ?? null) ? trim($_POST['ban_reason']) : '';
        if ($id > 0 && in_array($action, ['ban', 'unban'], true) && ($action === 'unban' || preg_match('/^.{1,2000}$/usD', $reason))) {
            \App\Core\Database::beginTransaction();
            try {
                $admin = (int)AuthHelper::user()['id'];
                (new \App\Repository\RoomRepository())->setBanned($id, $admin, $action === 'ban', $action === 'ban' ? $reason : null);
                \App\Repository\ReportRepository::audit($admin, 'room:' . $action, 'room', $id);
                \App\Core\Database::commit();
            } catch (\Throwable $e) {
                \App\Core\Database::rollBack();
                throw $e;
            }
        }

        $this->redirect('/admin/rooms');
    }

    public function reports(){

        $this->requireAdmin();

        $page = max(1, (int)($_GET['page'] ?? 1));
        $this->view('admin-reports', ['reports' => (new \App\Repository\ReportRepository())->all($page), 'page' => $page, 'error' => $_SESSION['admin_report_error'] ?? null], self::ADMIN_LAYOUT);
        unset($_SESSION['admin_report_error']);
    }

    public function statistics(){

        $this->requireAdmin();

        $repo = new \App\Repository\StatisticsRepository();
        $this->view('admin-statistics', ['stats' => $repo->overview(), 'trends' => $repo->trends(), 'providers' => $repo->providers()], self::ADMIN_LAYOUT);
    }

    public function saveUser() : void{

        if (!Csrf::verifyRequest()) {
            http_response_code(403);
            exit('Недействительный запрос. Обновите страницу.');
        }

        $this->requireAdmin();

        $userId = (int)($_POST["user_id"] ?? 0);
        $role = $_POST["role"] ?? null;
        $isBanned = $_POST["is_banned"] ?? null; //string 'true' 'false'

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


            \App\Repository\ReportRepository::audit((int)AuthHelper::user()['id'], 'user:update', 'user', $userId);
            $this->userRepository->commit();

        }catch(\Throwable $e){
            $this->userRepository->rollBack();
            throw $e;
        }


        $this->redirect('/admin');

    }


}
