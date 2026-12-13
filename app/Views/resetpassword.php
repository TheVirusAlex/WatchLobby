<?php
    $flow = $data['flow'];
    $reset = $flow['purpose'] === 'reset';
    $email = $flow['email'] ?? '';
    $ref = hash('sha256', $flow['id']);
    $csrf = htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8');
    $remaining = max(0, ($flow['requested_at'] ?? 0) + $data['cooldown'] - time());
?>
<section class="auth-form-block">
    <h1 class="auth-form-title"><?= $reset ? 'Восстановление пароля' : 'Подтверждение почты' ?></h1>
    <p class="auth-intro"><?= $reset ? 'Укажите email, связанный с аккаунтом.' : 'Подтвердите адрес электронной почты, чтобы продолжить.' ?></p>

    <?php if(!empty($data['error'])): ?>
        <p class="auth-form-error" role="alert"><?= htmlspecialchars($data['error']) ?></p>
    <?php endif; ?>
    <?php if(!empty($data['notice'])): ?>
        <p class="auth-intro" role="status"><?= htmlspecialchars($data['notice']) ?></p>
    <?php endif; ?>
    <?php if(!$data['enabled']): ?>
        <p class="auth-intro" role="status"><?= ($data['mail_state'] ?? '') === 'disabled'
            ? ($reset ? 'Email-сервис не подключён, модуль восстановления пароля не работает.' : 'Email-сервис отключён. Вернитесь к регистрации или входу.')
            : 'Отправка почты пока недоступна. Попробуйте позже.' ?></p>
    <?php endif; ?>

    <form class="auth-form" method="POST" action="/verify-email/send" id="verification-send" data-cooldown="<?= $remaining ?>">
        <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="flow_ref" value="<?= $ref ?>">
        <div class="auth-form-login">
            <label class="auth-form-label" for="verification-email">Email</label>
            <input class="base-input login" id="verification-email" <?= $reset ? 'name="email"' : 'readonly' ?> type="email" autocomplete="email" maxlength="254" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>
        <button class="base-btn login" id="verification-send-button" type="submit" <?= !$data['enabled'] ? 'disabled' : '' ?>><?= empty($flow['requested']) ? 'Получить код на почту' : 'Отправить код повторно' ?></button>
        <?php if($remaining > 0): ?>
            <p class="auth-form-sign" id="verification-cooldown">Повторная отправка доступна через <?= $remaining ?> сек. Ограничение проверяется сервером.</p>
        <?php endif; ?>
    </form>

    <?php if(!empty($flow['requested']) && $data['enabled']): ?>
        <hr class="verification-divider">
        <form class="auth-form" method="POST" action="/verify-email/check">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="flow_ref" value="<?= $ref ?>">
            <div class="auth-form-login">
                <label class="auth-form-label" for="verification-code">Код для <?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></label>
                <input class="base-input login verification-code" id="verification-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>
            </div>
            <button class="base-btn login" type="submit">Подтвердить код</button>
            <p class="auth-form-sign">Код действует <?= $data['ttl'] ?> мин. Проверьте папку «Спам», если письмо не пришло.</p>
        </form>
    <?php endif; ?>
    <div class="auth-form-caption"><a class="auth-form-sign" href="<?= $flow['purpose'] === 'register' ? '/register' : '/login' ?>">Вернуться назад</a></div>
</section>
