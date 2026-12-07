<?php

namespace App\Controllers;


use App\Core\Controller;
use App\Repository\UserRepository;


Class HomeController extends Controller{

    private UserRepository $userRepository;


    public function __construct(){
        $this->userRepository = new UserRepository();
    }

    public function index() : void{

        $this->view('index', ["Home" => ["Главная" => "Страница"]]);


    }

    public function rooms() : void{
        $search = $this->searchTerm();

        if (str_starts_with($search, '@')) {
            $this->userSearch(substr($search, 1));
            return;
        }

        $this->view('rooms', ["Home" => ["Главная" => "Страница"], "title" => "комнаты"]);
    }

    public function publicProfile() : void{
        $profileId = $_GET['id'] ?? '';
        if (!is_string($profileId) || !ctype_digit($profileId) || (int)$profileId < 1) {
            $this->showNotFound();
            return;
        }

        $user = $this->userRepository->getPublicProfileById((int)$profileId);
        if ($user === false) {
            $this->showNotFound();
            return;
        }

        $this->view('public-profile', [
            'title' => 'Профиль ' . $user['login'],
            'user' => $user,
        ]);
    }

    public function userSuggestions() : void{
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $search = $_GET['search'] ?? '';
        if (!is_string($search) || trim($search) === '') {
            echo '[]';
            return;
        }

        $users = $this->userRepository->searchPublicUsers(trim($search), 5, $this->currentUserId());
        echo json_encode($users, JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]';
    }

    private function currentUserId(): ?int{
        $userId = filter_var($_SESSION['user']['id'] ?? null, FILTER_VALIDATE_INT);
        return $userId !== false && $userId > 0 ? $userId : null;
    }

    private function searchTerm(): string{
        $search = $_GET['search'] ?? '';
        return is_string($search) ? trim($search) : '';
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
        http_response_code(404);
        $this->view('404', ['title' => 'Страница не найдена']);
    }

    public function about() : void{
        $this->view("about", ["title" => "О нас"]);
    }

    public function tos() : void{
        $this->view("tos", []);
    }

    public function privacy() : void{
        $this->view("privacy", []);
    }
    public function premium() : void{
        $this->view("premium", []);
    }
    public function payment() : void{
        $this->view("payment", []);
    }

    public function notFound() :  void{
        $this->view("404", []);
    }

    public function serverError() :  void{
        $this->view("500", ["title" => "Произошла ошибка"]);
    }



}

?>