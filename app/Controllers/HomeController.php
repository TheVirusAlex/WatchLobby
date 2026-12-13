<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Repository\UserRepository;

class HomeController extends Controller{

    private UserRepository $userRepository;

    public function __construct(){
        $this->userRepository = new UserRepository();
    }

    public function index(): void{

        $this->view('index', ["Home" => ["Главная" => "Страница"]]);

    }

    public function rooms(): void{

        $search = $this->searchTerm();

        if(str_starts_with($search, '@')){
            $this->userSearch(substr($search, 1));
            return;
        }

        $this->view('rooms', [
            "Home" => ["Главная" => "Страница"],
            "title" => "комнаты",
            "search" => $search,
            "rooms" => (new \App\Repository\RoomRepository())->getPublicRooms($search)
        ]);
    }

    public function publicProfile(): void{

        $profileId = $_GET['id'] ?? '';
        if(!is_string($profileId) || !ctype_digit($profileId) || (int)$profileId < 1){
            $this->showNotFound();
            return;
        }

        $user = $this->userRepository->getPublicProfileById((int)$profileId);
        if($user === false){
            $this->showNotFound();
            return;
        }

        $this->view('public-profile', [
            'title' => 'Профиль ' . $user['login'],
            'user' => $user,
        ]);
    }

    public function userSuggestions(): void{

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $search = $_GET['search'] ?? '';
        if(!is_string($search) || trim($search) === ''){
            echo '[]';
            return;
        }

        $users = $this->userRepository->searchPublicUsers(mb_substr(trim($search), 0, 100), 5, $this->currentUserId());
        echo json_encode($users, JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]';
    }

    private function currentUserId(): ?int{

        $userId = filter_var($_SESSION['user']['id'] ?? null, FILTER_VALIDATE_INT);
        return $userId !== false && $userId > 0 ? $userId : null;
    }

    private function searchTerm(): string{

        $search = $_GET['search'] ?? '';
        return is_string($search) ? mb_substr(trim($search), 0, 101) : '';
    }

    private function userSearch(string $search): void{

        $query = trim($search);
        $users = $query === '' ? [] : $this->userRepository->searchPublicUsers($query, 30, $this->currentUserId());

        $this->view('user-search', [
            'title' => 'Поиск пользователей',
            'query' => $query,
            'users' => $users,
        ]);
    }

    private function showNotFound(): void{
        $this->errorPage(404);
    }

    public function about(): void{
        $this->view("about", ["title" => "О нас"]);
    }

    public function tos(): void{
        $this->view("tos", []);
    }

    public function privacy(): void{
        $this->view("privacy", []);
    }

    public function premium(): void{
        $this->view("premium", []);
    }

    public function payment(): void{
        $this->view("payment", []);
    }

    public function notFound(): void{
        $this->errorPage(404);
    }

    public function serverError(): void{
        $this->errorPage(500);
    }

    public function cookies(): void{

        if(!\App\Utils\Csrf::verifyRequest()){
            $this->errorPage(403);
        }
        $choice = $_POST['choice'] ?? '';
        if(!in_array($choice, ['necessary', 'all'], true)){
            $this->errorPage(400);
        }
        setcookie('wl_cookie_choice', $choice, [
            'expires' => time() + 180 * 86400,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        \App\Utils\Logger::write('legal', 'cookie_choice', ['choice' => $choice]);
        http_response_code(204);
    }

    public function clientError(): void{

        if(!\App\Utils\Csrf::verifyRequest()){
            $this->errorPage(403);
        }
        if(time() - (int)($_SESSION['client_error_last'] ?? 0) < 15){
            $this->errorPage(429);
        }
        $kind = $_POST['kind'] ?? '';
        if(!in_array($kind, ['javascript', 'promise', 'player'], true)){
            $this->errorPage(400);
        }
        $_SESSION['client_error_last'] = time();
        $provider = $_POST['provider'] ?? '';
        \App\Utils\Logger::write('errors', 'client_error', ['error_type' => $kind, 'provider' => in_array($provider, ['direct', 'youtube', 'vk', 'drive'], true)?$provider:null]);
        http_response_code(204);
    }
}
