<section class="auth-form-block">
    <h1 class="auth-form-title">Новый пароль</h1>
    <p class="auth-intro">Введите новый пароль и подтвердите его.</p>
    <?php if(!empty($data['error'])): ?>
        <p class="auth-form-error" role="alert"><?= htmlspecialchars($data['error']) ?></p>
    <?php endif; ?>
    <form class="auth-form" method="POST" action="/new-password">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
        <div class="auth-form-password">
            <label class="auth-form-label" for="new-password-input">Новый пароль</label>
            <input class="base-input password" id="new-password-input" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
        </div>
        <div class="auth-form-password">
            <label class="auth-form-label" for="confirm-password-input">Повторите пароль</label>
            <input class="base-input password" id="confirm-password-input" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
        </div>
        <button class="base-btn login" type="submit">Сохранить пароль</button>
    </form>
    <div class="auth-form-caption"><a class="auth-form-sign" href="/login">Вернуться ко входу</a></div>
</section>
