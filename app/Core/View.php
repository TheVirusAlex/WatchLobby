<?php

namespace App\Core;

class View {

CONST DEFAULT_TITLE = "WatchLobby";
CONST DEFAULT_WRAPPER = "default-wrapper";
CONST LAYOUT_PATH = '/../Views/';

    public static function render(string $template, array $data = [], $layout = "layout"): void{

        extract($data);

        $viewfile = __DIR__ . '/../Views/' . $template . '.php';

        if(file_exists($viewfile)){
            ob_start();
            require $viewfile;

            $content = ob_get_clean(); 

            $title = $data["title"] ?? self::DEFAULT_TITLE;
            $wrapper = $data["wrapperclass"] ?? self::DEFAULT_WRAPPER;
            $currentURI = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

            require __DIR__. self::LAYOUT_PATH . $layout . ".php";
        }else{
            http_response_code(500);
            exit("Не удалось найти путь к файлу {$template}");
        }
    }
}

?>