<?php

namespace App\Utils;

class UrlHelper {
    public static function isActive(string $path): string {
        $current = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $current = rtrim($current, '/') ?: '/';
        $path = rtrim($path, '/') ?: '/';
        
        return $current === $path || str_starts_with($current, $path . '/') 
            ? 'active' 
            : '';
    }
}
?>