<?php

namespace App\Utils;

class AvatarProcessor{

    /* 
    Обрабатываем загруженную аватарку, проверяем на безопасность и отправляем в temp
    До подтверждения(сохранения) пользователем.
    */
    public static function processAvatar(string $file, string $tempDir, int $size = 200) :?string{

        if (!is_file($file))
            return null;

        $fileSize = filesize($file);
        if ($fileSize === false || $fileSize === 0 || $fileSize > 5 * 1024 * 1024)
            return null;

        if (!is_dir($tempDir) && !mkdir($tempDir, 0750, true) && !is_dir($tempDir))
            return null;

        if (!is_writable($tempDir))
            return null;

        foreach (glob(rtrim($tempDir, '/') . '/*') ?: [] as $staleFile) {
            $modifiedAt = is_file($staleFile) ? filemtime($staleFile) : false;
            if ($modifiedAt !== false && $modifiedAt < time() - 3600) {
                unlink($staleFile);
            }
        }
        
        
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        $mime = $finfo->file($file);

        if(!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true))
            return null;
    
        


        $info = @getimagesize($file);

        if(!$info) 
            return null;
        

        $width = $info[0];
        $height = $info[1];

        if ($width > 6000 || $height > 6000 || $width * $height > 12000000)
            return null;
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

        if (!$dst) {
            imagedestroy($src);
            return null;
        }

        if (!imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $size, $size, $short, $short)) {
            imagedestroy($src);
            imagedestroy($dst);
            return null;
        }

        $gdInfo = gd_info();

        $ext = $gdInfo['WebP Support'] ? 'webp' : 'png';

        $filename = bin2hex(random_bytes(16)) . '.' . $ext;

        $tempPath = rtrim($tempDir, '/') . '/' . $filename;

        if($ext === 'webp')
            $saved = imagewebp($dst, $tempPath, 85);
        else
            $saved = imagepng($dst, $tempPath, 9);

        imagedestroy($src);
        imagedestroy($dst);

        return $saved ? $filename : null;
            

    }
}


?>