<?php

namespace App\Controllers;


use App\Core\Controller;


Class HomeController extends Controller{



    public function __construct(){

     
    }

    public function index() : void{

        $this->view('index', ["Home" => ["Главная" => "Страница"]]);


    }

    public function rooms() : void{
        $this->view('rooms', ["Home" => ["Главная" => "Страница"], "title" => "комнаты"]);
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



}

?>