<?php

namespace App\Controllers;


use App\Core\Controller;
use App\Repository\UserRepository;
use App\Utils\AuthHelper;


Class RoomController extends Controller{

    private UserRepository $userRepository;

    public function __construct(){
        $this->userRepository = new UserRepository();
    }

    public function createRoom() : void{

        //Пока заглушка. Позже реализовать модальное окно 
        if(!AuthHelper::check()){
            echo "<script>alert('Создание комнаты доступно зарегистрированным пользователям!')</script>";
            $this->redirect("/");
            exit();
        }

        $this->view('create-room', []);


    }

    public function room() : void{
        $this->view("room", []);
    }
 
    public function reportForm() : void{
        $this->view("report", []);
    }
}

?>