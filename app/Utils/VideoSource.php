<?php

namespace App\Utils;

class VideoSource{

    public static function config(): array{

        $path = __DIR__ . '/../../config/video.php';
        if(!is_file($path)) return [];

        $config = require $path;
        $config['public_profiles'] = ($config['public_profiles'] ?? false) === true;
        return $config;
    }

    public static function enabled(string $provider): bool{

        if($provider === 'direct') return true;
        if(!in_array($provider, ['youtube', 'vk', 'drive'], true)) return false;

        $config = self::config();
        return ($config[$provider] ?? false) === true && ($provider !== 'drive'
            || (is_string($config['drive_browser_key'] ?? null) && trim($config['drive_browser_key']) !== ''));
    }

    public static function parse(string $url): array{

        $parts = parse_url($url);
        if(strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
            || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass'])){
            throw new \DomainException('Укажите корректную ссылку на видео.');
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);
        $provider = match($host){
            'youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be' => 'youtube',
            'vk.com', 'www.vk.com', 'm.vk.com', 'vkvideo.ru', 'www.vkvideo.ru' => 'vk',
            'drive.google.com' => 'drive',
            default => 'direct'
        };

        if($provider === 'direct'){
            if(!preg_match('/\.(mp4|webm)$/iD', $path))
                throw new \DomainException('Поддерживаются MP4, WebM, YouTube, VK Видео и Google Диск.');

            return ['provider' => $provider, 'url' => $url];
        }

        $port = strtolower($parts['scheme']) === 'https' ? 443 : 80;
        if(isset($parts['port']) && $parts['port'] !== $port)
            throw new \DomainException('Укажите корректную ссылку на видео.');

        $canonical = match($provider){
            'youtube' => self::youtube($host, $path, $query),
            'vk' => self::vk($path, $query),
            'drive' => self::drive($path, $query)
        };

        if(!self::enabled($provider))
            throw new \DomainException('Этот источник видео пока отключён администратором.');
        return ['provider' => $provider, 'url' => $canonical];
    }

    private static function youtube(string $host, string $path, array $query): string{

        $id = '';
        if($host === 'youtu.be')
            $id = trim($path, '/');
        elseif($path === '/watch')
            $id = $query['v'] ?? '';
        elseif(preg_match('~^/(?:embed|shorts)/([^/]+)$~D', $path, $matches))
            $id = $matches[1];

        if(!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{11}$/D', $id))
            throw new \DomainException('Укажите ссылку на отдельное видео YouTube.');

        return 'https://www.youtube.com/watch?v=' . $id;
    }

    private static function vk(string $path, array $query): string{

        $owner = $id = '';
        if(preg_match('~^/video(-?[0-9]+)_([0-9]+)$~D', $path, $matches)){
            $owner = $matches[1];
            $id = $matches[2];
        }elseif($path === '/video_ext.php'){
            $owner = $query['oid'] ?? '';
            $id = $query['id'] ?? '';
        }

        if(!is_string($owner) || !is_string($id)
            || !preg_match('/^-?[0-9]{1,20}$/D', $owner) || !preg_match('/^[0-9]{1,20}$/D', $id))
            throw new \DomainException('Укажите ссылку на видеозапись VK или адрес экспортированного плеера.');

        $params = ['oid' => $owner, 'id' => $id, 'js_api' => '1', 'hd' => '2'];
        if(is_string($query['hash'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $query['hash']))
            $params['hash'] = $query['hash'];

        return 'https://vk.com/video_ext.php?' . http_build_query($params);
    }

    private static function drive(string $path, array $query): string{

        $id = '';
        if(preg_match('~^/file/d/([A-Za-z0-9_-]+)(?:/view|/preview)?/?$~D', $path, $matches))
            $id = $matches[1];
        elseif(in_array($path, ['/open', '/uc'], true))
            $id = $query['id'] ?? '';

        if(!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{10,150}$/D', $id) || isset($query['resourcekey']))
            throw new \DomainException('Нужна публичная ссылка Google Drive без дополнительного ключа доступа.');

        return 'https://drive.google.com/file/d/' . $id . '/view';
    }
}
