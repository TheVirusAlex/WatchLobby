<!doctype html>
<html lang="ru">
<body style="margin:0;background:#eef1f5;color:#152333;font-family:Arial,sans-serif;padding:24px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;margin:auto;background:#fff;border-radius:12px">
        <tr><td style="padding:22px;background:#091725;color:white;font-size:24px;font-weight:bold">WatchLobby</td></tr>
        <tr><td style="padding:24px;line-height:1.6">
            <h1 style="font-size:20px"><?= htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') ?></h1>
            <p>Здравствуйте!</p>
            <p><?= htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') ?></p>
            <?php if($code !== null): ?>
                <p style="font-size:14px">Ваш код подтверждения:</p>
                <p style="font-size:32px;font-weight:bold;letter-spacing:6px;text-align:center;background:#e9f1ff;padding:14px"><?= htmlspecialchars($code) ?></p>
                <p><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <p>С уважением, команда WatchLobby.<br><a href="https://watchlobby.ru">watchlobby.ru</a></p>
        </td></tr>
    </table>
</body>
</html>
