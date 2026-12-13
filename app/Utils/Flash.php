<?php

namespace App\Utils;

final class Flash{

    public static function error(string $path, string $message): void{
        $_SESSION['flash_errors'][$path] = $message;
    }

    public static function pull(string $path): ?string{

        $message = $_SESSION['flash_errors'][$path] ?? null;
        unset($_SESSION['flash_errors'][$path]);
        return is_string($message) ? $message : null;
    }
}
