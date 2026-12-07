<div class="auth-form-block">

    <h1 class="auth-form-title">Регистрация</h1>

    <?php
        if(isset($data["error"])){
            $error = htmlspecialchars($data["error"]);
            echo "<p class='auth-form-error'>{$error}</p>";
        }
    ?>


    <form class="auth-form" method="POST" action="/register" name="register_form">

        <div class="auth-form-login">
            <label class="auth-form-label" for="login-input">Логин: </label>
            <input id="login-input" class="base-input login" type="text" placeholder="Логин" name="login" autocomplete="username" required/>
        </div>

        <div class="auth-form-login">
            <label class="auth-form-label" for="email-input">Email: </label>
            <input id="email-input" class="base-input login" type="email" placeholder="Email" autocomplete="email" required name="email"/>
        </div>

        <div class="auth-form-password">
            <label class="auth-form-label" for="password-input">Пароль: </label>
            <input id="password-input" class="base-input password" type="password" placeholder="Пароль" name="password" autocomplete="new-password" required/>
        </div>
        <?php require __DIR__ . '/legal-fields.php'; ?>
        <button class="base-btn passw" type="submit">Зарегистрироваться</button>

        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    </form>

    <div class="auth-form-caption">
    <p class="auth-form-sign">Уже есть аккаунт?</p><a class="auth-form-sign" href="login">Войти!</a>
    </div>

</div>
