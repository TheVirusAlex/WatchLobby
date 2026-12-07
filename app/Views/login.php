<div class="auth-form-block">

    <h1 class="auth-form-title">Вход</h1>

    <?php
        if(isset($data["error"])){
            $error = htmlspecialchars($data["error"]);
            echo "<p class='auth-form-error'>{$error}</p>";
        }
    ?>


    <form class="auth-form" method="POST" action="/login" name="login_form">

        <div class="auth-form-login">
            <label class="auth-form-label" for="login-input">Логин: </label>
            <input id="login-input" class="base-input login" type="text" placeholder="Логин" name="login" autocomplete="username" required/>
        </div>

        <div class="auth-form-password">
            <label class="auth-form-label" for="password-input">Пароль: </label>

            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">

            <input id="password-input" class="base-input password" type="password" placeholder="Пароль" name="password" autocomplete="current-password" required/>
            <a class="forgot-password" href="/resetpassword">Забыли пароль?</a>
        </div>
        <p class="auth-form-sign">При первом входе или обновлении документов потребуется подтверждение <a href="/tos">условий</a> и <a href="/privacy">политики</a>.</p>
        <button class="base-btn login" type="submit">Войти</button>

    </form>

    <div class="auth-form-caption">
    <p class="auth-form-sign">Нет аккаунта?</p><a class="auth-form-sign" href="register">Зарегистрируйтесь!</a>
    </div>

</div>
