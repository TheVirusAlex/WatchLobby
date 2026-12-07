<?php

namespace App\Core;



class Router{

    //Таблица маршрутов

    public array $routes = [];
    private $notFoundHandler = null;
    private $serverErrorHandler = null;


    public function get(string $path, callable|array $handler): void{
        $this->routes['GET'][$path] = $handler;
    }

    public function post(string $path, callable|array $handler): void{
        $this->routes['POST'][$path] = $handler;
    }

    public function notFound(callable|array $handler): void{
        $this->notFoundHandler = $handler;
    }

    public function serverError(callable|array $handler): void{
        $this->serverErrorHandler = $handler;
    }

    private function invoke(callable|array $handler, array $params = []): void{

        if(is_array($handler)){
            [$class, $action] = $handler;
            (new $class())->$action($params);
        }else{
            $handler($params);
        }

    }


    public function dispatch(string $method, string $uri): void{

        try{

            if($method === 'HEAD')
                $method = 'GET';

            $uri = parse_url($uri, PHP_URL_PATH);
            $uri = rtrim($uri, '/') ?: '/';

            foreach($this->routes[$method] ?? [] as $route => $handler){

                $pattern = '#^' . preg_replace('#\{(\w+)}#', '(\d+)', $route) . '$#';

                if(preg_match($pattern, $uri, $matches)){
                    array_shift($matches);

                    $this->invoke($handler, $matches);

                    return;
                }
            }

            http_response_code(404);

            if($this->notFoundHandler !== null){
                $this->invoke($this->notFoundHandler);
            }else{
                echo "Страница не найдена!";
            }

        }catch (\Throwable $e){

            error_log((string)$e);

            http_response_code(500);

            if($this->serverErrorHandler !== null){

                try{
                    $this->invoke($this->serverErrorHandler);
                }catch (\Throwable $e){
                    error_log((string)$e);
                    echo "Внутренняя ошибка сервера!";
                }

            }else{
                echo "Внутренняя ошибка сервера!";
            }

        }
    }

}