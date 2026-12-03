<?php

namespace App\Core;

abstract class Controller{
    protected function view(string $template, array $data = [], string $layout = 'layout'):void {

        View::render($template, $data, $layout);
    }

    protected function redirect(string $url): void {
        header("Location: $url");
    exit;
}
}

?>