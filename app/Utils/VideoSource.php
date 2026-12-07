<?php

namespace App\Utils;

class VideoSource
{
    public static function config(): array
    {
        $path = __DIR__ . '/../../config/video.php';
        return is_file($path) ? require $path : [];
    }

    public static function enabled(string $provider): bool
    {
        $config = self::config();
        return $provider === 'direct' || (!empty($config[$provider]) && ($provider !== 'drive' || !empty($config['drive_browser_key'])));
    }

    public static function parse(string $url): array
    {
        $parts = parse_url($url);
        if (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
            || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new \DomainException('Укажите корректную ссылку на видео.');
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);
        $provider = 'direct';
        $canonical = $url;

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'], true)) {
            $id = $host === 'youtu.be' ? trim($path, '/') : ($path === '/watch' ? ($query['v'] ?? '') : (preg_match('~^/(?:embed|shorts)/([^/]+)$~D', $path, $m) ? $m[1] : ''));
            if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) throw new \DomainException('Укажите ссылку на отдельное видео YouTube.');
            $provider = 'youtube';
            $canonical = 'https://www.youtube.com/watch?v=' . $id;
        } elseif (in_array($host, ['vk.com', 'www.vk.com', 'm.vk.com', 'vkvideo.ru', 'www.vkvideo.ru'], true)) {
            $oid = $query['oid'] ?? '';
            $id = $query['id'] ?? '';
            if (preg_match('~^/video(-?[0-9]+)_([0-9]+)$~D', $path, $m)) { $oid = $m[1]; $id = $m[2]; }
            elseif ($path !== '/video_ext.php') { $oid = ''; $id = ''; }
            if (!is_string($oid) || !is_string($id) || !preg_match('/^-?[0-9]{1,20}$/D', $oid) || !preg_match('/^[0-9]{1,20}$/D', $id)) throw new \DomainException('Укажите ссылку на видеозапись VK или адрес экспортированного плеера.');
            $params = ['oid' => $oid, 'id' => $id, 'js_api' => '1', 'hd' => '2'];
            if (is_string($query['hash'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $query['hash'])) $params['hash'] = $query['hash'];
            $provider = 'vk';
            $canonical = 'https://vk.com/video_ext.php?' . http_build_query($params);
        } elseif ($host === 'drive.google.com') {
            $id = preg_match('~^/file/d/([A-Za-z0-9_-]+)(?:/view|/preview)?/?$~D', $path, $m) ? $m[1] : (in_array($path, ['/open', '/uc'], true) ? ($query['id'] ?? '') : '');
            if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{10,150}$/D', $id) || isset($query['resourcekey'])) throw new \DomainException('Нужна публичная ссылка Google Drive без дополнительного ключа доступа.');
            $provider = 'drive';
            $canonical = 'https://drive.google.com/file/d/' . $id . '/view';
        } elseif (!preg_match('/\.(mp4|webm)$/iD', $path)) {
            throw new \DomainException('Поддерживаются MP4, WebM, YouTube, VK Видео и Google Диск.');
        }
        if (!self::enabled($provider)) throw new \DomainException('Этот источник видео пока отключён администратором.');
        return ['provider' => $provider, 'url' => $canonical];
    }
}
