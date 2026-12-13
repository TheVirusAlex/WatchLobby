<?php

namespace App\Core;

class Router{

    //Таблица маршрутов

    public array $routes = [];

    public function get(string $path, callable|array $handler): void{
        $this->routes['GET'][$path] = $handler;
    }

    public function post(string $path, callable|array $handler): void{
        $this->routes['POST'][$path] = $handler;
    }

    private function invoke(callable|array $handler, array $params = []): void{

        if(is_array($handler)){
            [$class, $action] = $handler;
            (new $class())->$action($params);
        }else{
            $handler($params);
        }

    }

    private function pattern(string $route): string{
        return '#^' . preg_replace('#\{(\w+)}#', '(\d+)', $route) . '$#';
    }

    public function dispatch(string $method, string $uri): void{

        if($method === 'HEAD') $method = 'GET';

        $path = parse_url($uri, PHP_URL_PATH);

        if(!is_string($path)) 
            ErrorResponse::send(400);

        $uri = rtrim($path, '/') ?: '/';

        foreach($this->routes[$method] ?? [] as $route => $handler){

            if(preg_match($this->pattern($route), $uri, $matches)){
                array_shift($matches);

                \App\Utils\Logger::route($route);
                
                $this->invoke($handler, $matches);

                return;
            }
        }

        $allowed = [];
        foreach($this->routes as $verb => $routes){

            foreach($routes as $route => $handler){

                if(preg_match($this->pattern($route), $uri)){

                    $allowed[] = $verb;

                    if($verb === 'GET') 
                        $allowed[] = 'HEAD';

                    break;
                }
            }
        }
        if($allowed){
            header('Allow: ' . implode(', ', $allowed));
            ErrorResponse::send(405);
        }
        ErrorResponse::send(404);
    }
}
