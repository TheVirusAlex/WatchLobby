<?php

namespace App\Utils;

class AvatarProcessor{

    /* 
    Обрабатываем загруженную аватарку, проверяем на безопасность и отправляем в temp
    До подтверждения(сохранения) пользователем.
    */
    public static function processAvatar(string $file, string $tempDir, int $size = 200) :?string{

        if(filesize($file) > 5 * 1024 * 1024)
            return null;
        
        
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        $mime = $finfo->file($file);

        if(!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true))
            return null;
    
        


        $info = @getimagesize($file);

        if(!$info) 
            return null;
        

        if($info[0] > 10000 || $info[1] > 10000)
            return null;
        

        $width = $info[0];
        $height = $info[1];
        $type = $info[2];

        $src = match($type){
            IMAGETYPE_JPEG => imagecreatefromjpeg($file),
            IMAGETYPE_PNG => imagecreatefrompng($file),
            IMAGETYPE_WEBP => imagecreatefromwebp($file),
            default => null
        };

        if(!$src)
            return null;
        
        $short = min($width, $height);
        
        $srcX = (int)(($width - $short) / 2);

        $srcY = (int)(($height - $short) / 2);

        $dst = imagecreatetruecolor($size, $size);

        imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $size, $size, $short, $short);

        $gdInfo = gd_info();

        $ext = $gdInfo['WebP Support'] ? 'webp' : 'png';

        $filename = bin2hex(random_bytes(16)) . '.' . $ext;

        $tempPath = rtrim($tempDir, '/') . '/' . $filename;

        if($ext === 'webp')
            $saved = imagewebp($dst, $tempPath, 85);
        else
            $saved = imagepng($dst, $tempPath, 9);

        return $saved ? $filename : null;
            

    }
}


?>