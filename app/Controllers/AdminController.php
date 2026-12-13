<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database as db;
use App\Repository\ReportRepository;
use App\Repository\RoomRepository;
use App\Repository\RoomMemberRepository;
use App\Utils\Logger;
use App\Repository\UserRepository;
use App\Utils\AuthHelper;
use App\Utils\Csrf;

class AdminController extends Controller{

    private UserRepository $userRepository;

    const ADMIN_LAYOUT = "admin-layout";

    public function __construct(){

        $this->userRepository = new UserRepository();

    }

    private function requireAdmin(): void{

        if(!AuthHelper::check() || !AuthHelper::isAdmin()){
            $this->errorPage(403);
        }
    }

    public function reviewReport(): void{

        $this->requireAdmin();
        if(!Csrf::verifyRequest()){
            $this->errorPage(403, 'Сессия формы устарела. Обновите страницу.');
        }
        try{
            $this->reviewReportAction((int)($_POST['report_id'] ?? 0), (int)AuthHelper::user()['id'], (string)($_POST['status'] ?? ''), trim(is_string($_POST['moderator_note'] ?? null) ? $_POST['moderator_note'] : ''), ($_POST['ban_target'] ?? '') === '1');
        }catch(\DomainException $e){
            $_SESSION['admin_report_error'] = $e->getMessage();
        }
        $this->redirect('/admin/reports');
    }

    public function index(): void{

        $this->requireAdmin();

        $search = is_string($_GET['userSearchInput'] ?? null) ? trim($_GET['userSearchInput']) : '';
        if(mb_strlen($search, 'UTF-8') > 254) $this->errorPage(400);
        $filter = $_GET['userSearchFilter'] ?? 'all';

        $page = max(1, min(100000, (int)($_GET['page'] ?? 1)));

        if(!in_array($filter, ['all', 'admins', 'banned', 'deleted', 'verified', 'unverified'], true)){
            $filter = 'all';
        }

        $limit = 10;
        $offset = ($page - 1) * $limit;

        if(isset($_GET['user_id'])){
            $users = $this->userRepository->getAdminUser((int)$_GET['user_id']);
        }else $users = $this->userRepository->getUsersFiltered($search, $filter, $limit, $offset);
        $total = isset($_GET['user_id']) ? count($users) : $this->userRepository->countUsersFiltered($search, $filter);

        $pages = (int)ceil($total / $limit);

        $this->view('admin-index', [
            'users' => $users,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'search' => $search,
            'filter' => $filter,
        ], self::ADMIN_LAYOUT);

    }

    public function rooms(){

        $this->requireAdmin();

        $this->view("admin-rooms", ["rooms" => (new RoomRepository())->getAdminRooms((int)($_GET['room_id'] ?? 0))], self::ADMIN_LAYOUT);
    }

    public function moderateRoom(): void{

        if(!Csrf::verifyRequest() || !AuthHelper::check() || !AuthHelper::isAdmin()){
            $this->errorPage(403);
        }

        $id = (int)(filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
        $action = $_POST['action'] ?? '';
        $reason = is_string($_POST['ban_reason'] ?? null) ? trim($_POST['ban_reason']) : '';
        if($id > 0 && in_array($action, ['ban', 'unban'], true) && ($action === 'unban' || preg_match('/^.{1,2000}$/usD', $reason))){
            db::beginTransaction();
            try{
                $admin = (int)AuthHelper::user()['id'];
                $this->lockAdmin($admin);
                (new RoomRepository())->setBanned($id, $admin, $action === 'ban', $action === 'ban' ? $reason : null);
                ReportRepository::audit($admin, 'room:' . $action, 'room', $id);
                db::commit();
            }catch(\DomainException $e){
                db::rollBack();
                $this->errorPage(403);
            }catch(\Throwable $e){
                db::rollBack();
                throw $e;
            }
        }else{
            $this->backWithError('/admin/rooms', 'Укажите корректное действие и причину блокировки.');
        }

        $this->redirect('/admin/rooms');
    }

    public function reports(){

        $this->requireAdmin();

        $page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
        $this->view('admin-reports', [
            'reports' => (new ReportRepository())->all($page),
            'page' => $page,
            'error' => $_SESSION['admin_report_error'] ?? null
        ], self::ADMIN_LAYOUT);
        unset($_SESSION['admin_report_error']);
    }

    public function statistics(){

        $this->requireAdmin();

        $repo = new \App\Repository\StatisticsRepository();
        $this->view('admin-statistics', [
            'stats' => $repo->overview(),
            'trends' => $repo->trends(),
            'providers' => $repo->providers()
        ], self::ADMIN_LAYOUT);
    }

    public function saveUser(): void{

        $this->requireAdmin();
        if(!Csrf::verifyRequest()){
            $this->errorPage(403, 'Сессия формы устарела. Обновите страницу.');
        }
        try{
            $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
            if($action === 'self_delete') throw new \DomainException('Недопустимое действие.');
            $this->changeAccount((int)AuthHelper::user()['id'], (int)($_POST['user_id'] ?? 0), $action, is_string($_POST['value'] ?? null) ? $_POST['value'] : '');
        }catch(\DomainException $e){
            Logger::write('security', 'admin_action_denied', ['target_id' => (int)($_POST['user_id'] ?? 0)]);
            $_SESSION['admin_user_error'] = $e->getMessage();
        }
        $this->redirect('/admin');
    }

    public function deleteReport(): void{

        if(!AuthHelper::isSystemAdmin() || !Csrf::verifyRequest()){
            $this->errorPage(403);
        }
        $id = (int)($_POST['report_id'] ?? 0);
        db::beginTransaction();
        try{
            $this->lockAdmin((int)AuthHelper::user()['id'], true);
            if((new ReportRepository())->softDelete($id)){
                ReportRepository::audit((int)AuthHelper::user()['id'], 'report:delete', 'report', $id);
            }
            db::commit();
        }catch(\DomainException $e){
            db::rollBack();
            $this->errorPage(403);
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
        $this->redirect('/admin/reports');
    }

    public function logs(): void{

        if(!AuthHelper::isSystemAdmin()){
            $this->errorPage(403);
        }
        header('Cache-Control: no-store');
        $this->view('admin-logs', $this->readLogs($_GET), self::ADMIN_LAYOUT);
    }

    private function lockAdmin(int $id, bool $systemOnly = false): void{

        $user = $this->userRepository->lockAdmin($id);
        $roles = $systemOnly ? ['sysadmin'] : ['admin', 'sysadmin'];
        if(!$user || !in_array($user['role'], $roles, true) || (int)$user['auth_version'] !== ($_SESSION['user']['auth_version'] ?? null))
            throw new \DomainException('Недостаточно прав.');
    }

    private function changeAccount(int $actor, int $target, string $action, string $value = ''): void{

        db::beginTransaction();
        try{
            // Блокируем аккаунты в порядке ID, чтобы сохранить проверку полномочий при параллельных изменениях.
            $users = $this->userRepository->lockAccounts($actor, $target);
            $admin = $users[$actor] ?? null;
            $user = $users[$target] ?? null;
            if(!$admin
                || !$user
                || (int)$admin['auth_version'] !== ($_SESSION['user']['auth_version'] ?? null)
                || $admin['is_deleted']
                || $admin['is_banned']
                || $user['is_deleted'])
                throw new \DomainException('Аккаунт недоступен.');
            if(!in_array($admin['role'], ['admin', 'sysadmin'], true)
                || $user['role'] === 'sysadmin'
                || $actor === $target
                || ($admin['role'] === 'admin' && $user['role'] !== 'user'))
                throw new \DomainException('Недостаточно прав.');
            switch($action){
                case 'delete':
                    $this->userRepository->softDelete($target);
                    break;
                case 'ban':
                    if(!in_array($value, ['true', 'false'], true))
                        throw new \DomainException('Некорректный статус.');
                    $this->userRepository->updateUserBanned($target, $value === 'true');
                    break;
                case 'role':
                    if($admin['role'] !== 'sysadmin' || !in_array($value, ['user', 'admin'], true))
                        throw new \DomainException('Недостаточно прав.');
                    $this->userRepository->updateUserRole($target, $value);
                    break;
                case 'premium':
                    if(!in_array($value, ['1', '3', '6', '12'], true))
                        throw new \DomainException('Некорректный срок.');
                    $this->userRepository->grantPremium($target, (int)$value);
                    break;
                case 'premium_remove':
                    if($admin['role'] !== 'sysadmin') throw new \DomainException('Недостаточно прав.');
                    $this->userRepository->removePremium($target);
                    break;
                default: throw new \DomainException('Неизвестное действие.');
            }
            if(in_array($action, ['role', 'ban', 'delete'], true)){
                $this->userRepository->revokeAuthorizations($target);
            }
            ReportRepository::audit($actor, 'user:' . $action . ($value !== '' ? ':' . $value : ''), 'user', $target);
            db::commit();
            Logger::write('admin', 'account_changed', [
                'user_id' => $actor,
                'target_id' => $target,
                'action' => $action,
                'result' => $value,
                'old_role' => $user['role'],
                'new_role' => $action === 'role' ? $value : $user['role'],
                'old_premium_date' => $user['premium_date']
            ]);
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
    }

    private function readLogs(array $query): array{

        $channels = ['admin', 'auth', 'security', 'errors', 'system', 'mail'];
        $channel = is_string($query['channel'] ?? null) && in_array($query['channel'], $channels, true) ? $query['channel'] : 'admin';
        $date = is_string($query['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $query['date']) ? $query['date'] : gmdate('Y-m-d');
        $ip = is_string($query['ip'] ?? null) && filter_var($query['ip'], FILTER_VALIDATE_IP) ? $query['ip'] : '';
        $user = max(0, (int)($query['user_id'] ?? 0));
        $event = is_string($query['event'] ?? null) ? substr($query['event'], 0, 80) : '';
        $page = max(1, min(10000, (int)($query['page'] ?? 1)));
        $rows = [];
        $total = 0;
        $path = dirname(__DIR__, 2) . '/logs/' . $channel . '/' . $date . '.jsonl';
        $handle = is_file($path) && !is_link($path) ? @fopen($path, 'rb') : false;
        if($handle){
            // Храним в памяти только одну страницу журнала за выбранный день UTC.
            while(($line = fgets($handle, 16384)) !== false){
                $record = json_decode($line, true);
                if(!is_array($record)
                    || ($ip && ($record['ip'] ?? '') !== $ip)
                    || ($user && (int)($record['user_id'] ?? $record['admin_id'] ?? 0) !== $user)
                    || ($event && !str_contains((string)($record['event'] ?? ''), $event)))
                    continue;
                if($total >= ($page - 1) * 50 && count($rows) < 50) $rows[] = $record;
                $total++;
            }
            fclose($handle);
        }
        $ids = [];
        foreach($rows as $record){
            $id = (int)($record['admin_id'] ?? $record['user_id'] ?? 0);
            if($id > 0) $ids[$id] = $id;
        }
        $logins = [];
        if($ids){
            try{
                $logins = $this->userRepository->getLogins($ids);
            }catch(\Throwable $e){
                Logger::exception($e, 'database');
            }
        }
        Logger::write('admin', 'journal_read', ['action' => $channel]);
        return compact('channels', 'channel', 'date', 'ip', 'user', 'event', 'page', 'rows', 'total', 'logins');
    }

    private function reviewReportAction(int $id, int $admin, string $status, string $note, bool $banTarget = false): void{

        if(!in_array($status, ReportRepository::STATUSES, true) || !preg_match('/^.{0,2000}$/usD', $note)){
            throw new \DomainException('Недопустимый статус или комментарий.');
        }
        db::beginTransaction();
        try{
            $this->lockAdmin($admin);
            $repository = new ReportRepository();
            if(!($report = $repository->lockReport($id))){
                throw new \DomainException('Жалоба не найдена.');
            }
            if($banTarget){
                if($status !== 'reviewed' || $note === ''){
                    throw new \DomainException('Для блокировки подтвердите нарушение и укажите причину.');
                }
                $target = (int)$report['target_id'];
                if($report['target_type'] === 'room'){
                    $roomRepository = new RoomRepository();
                    $room = $roomRepository->getRoom($target);
                    if(!$room || $room['is_deleted']) throw new \DomainException('Комната удалена.');
                    $roomRepository->setBanned($target, $admin, true, $note);
                }elseif($report['target_type'] === 'user'){
                    if($target === $admin) throw new \DomainException('Нельзя заблокировать свой аккаунт.');
                    if(!$this->userRepository->banReportedUser($target)){
                        throw new \DomainException('Пользователь недоступен для блокировки через жалобу.');
                    }
                }else{
                    $member = (new RoomMemberRepository())->get($target);
                    if(!$member
                        || $member['user_id'] !== null
                        || (int)$member['room_id'] !== (int)$report['room_id'])
                        throw new \DomainException('Гость недоступен.');
                    (new RoomMemberRepository())->moderate((int)$report['room_id'], $target, 'ban');
                }
                ReportRepository::audit($admin, 'report:ban', $report['target_type'], $target);
            }
            $repository->updateReview($id, $admin, $status, $note);
            ReportRepository::audit($admin, 'report:' . $status, 'report', $id);
            db::commit();
        }catch(\Throwable $e){
            db::rollBack();
            throw $e;
        }
    }
}
