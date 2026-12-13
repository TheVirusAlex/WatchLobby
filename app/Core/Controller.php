<?php

namespace App\Core;

abstract class Controller{

    protected function view(string $template, array $data = [], string $layout = 'layout'): void{

        View::render($template, $data, $layout);
    }

    protected function redirect(string $url): never{

        header("Location: $url", true, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 303 : 302);
        exit;
    }

    protected function errorPage(int $status, ?string $message = null): never{
        ErrorResponse::send($status, $message);
    }

    protected function backWithError(string $path, string $message): never{

        \App\Utils\Flash::error($path, $message);
        $this->redirect($path);
    }
}
