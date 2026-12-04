
<div class="auth-form-block">

    <h1 class="auth-form-title">Вход</h1>

    <?php
        if(isset($data["error"])){
            $error = htmlspecialchars($data["error"]);
            echo "<p class='auth-form-error'>{$error}</p>";
        }
    ?>


    <form class="auth-form" method="POST" action="/login" name="login_form">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">

        <div class="auth-form-login">
            <label class="auth-form-label" for="login-input">Логин: </label>
            <input id="login-input" class="base-input login" type="text" placeholder="Логин" name="login"/>
        </div>

        <div class="auth-form-password">
            <label class="auth-form-label" for="password-input">Пароль: </label>
            <input id="password-input" class="base-input password" type="password" placeholder="password" name="password"/>
            <a class="forgot-password" href="#">Забыли пароль?</a>
        </div>
        <button class="base-btn login" type="submit">Войти</button>

    </form>

    <div class="auth-form-caption">
    <p class="auth-form-sign">Нет аккаунта?</p><a class="auth-form-sign" href="/register">Зарегистрируйтесь!</a>
    </div>

</div>

