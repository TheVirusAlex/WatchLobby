<section class="auth-form-block">
    <h1 class="auth-form-title">Сброс пароля</h1>
    <?php if (!empty($data['error'])): ?><p role="alert"><?= htmlspecialchars($data['error']) ?></p><?php endif; ?>
    <p class="auth-intro">Укажите email, связанный с аккаунтом.</p>
    <form class="auth-form" action="/resetpassword" method="POST">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
        <div class="auth-form-login"><label class="auth-form-label" for="reset-email">Email</label><input class="base-input login" id="reset-email" name="email" type="email" autocomplete="email" required></div><button class="base-btn login" type="submit">Отправить ссылку</button>
    </form>
    <div class="auth-form-caption"><a href="/login" class="auth-form-sign">← Вернуться ко входу</a></div>
</section>
