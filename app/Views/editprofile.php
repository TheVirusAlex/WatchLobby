<div class="profile-block edit">



    <h1 class="profile-block-title edit">
        <a href="profile" class="back-link">
            <svg width="16" height="16" viewBox="0 0 334 334" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M10.6066 167.584L173.241 330.219" stroke-width="40" stroke="currentColor"/>
                <path d="M3.53554 167.584L167.584 3.53557" stroke-width="40" stroke="currentColor"/>
            </svg>
        </a>
        Редактировать профиль
    </h1>

    <div class="editprofile-block">

        <div class="editprofile-block-avatar">



                <?php if (\App\Utils\AuthHelper::avatar() !== ''): ?>
                    <img id="avatar-preview" class="profile-user-avatar" src="/uploads/avatars/<?= htmlspecialchars(\App\Utils\AuthHelper::avatar()) ?>" alt="Аватар профиля">

                <?php else: ?>
                    <img id="avatar-preview" class="profile-user-avatar" src="/images/icons/profile.svg" alt="Аватар профиля">
                <?php endif; ?>


                <button id="loadAvatarBtn" class="base-btn editavatar" type="button">Изменить аватарку</button>

                    <input form="profile-edit-form" id="loadAvatarInput" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" hidden>
                    <input form="profile-edit-form" type="hidden" id="avatar-temp-token" name="avatar_temp_token" value="">
                    <input form="profile-edit-form" type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">

                <p class="editavatar-hint">Рекомендуемый размер: 200x200.<br> Форматы: JPG, PNG</p>



        </div>

        <div class="editprofile-block-form">


            <form id="profile-edit-form" class="auth-form edit" method="POST" action="/editprofile" name="register_form">

                <?php
                    if(isset($data["error"])){
                        $error = htmlspecialchars($data["error"]);
                        echo "<p class='auth-form-error'>{$error}</p>";
                    }
                ?>
                <div class="auth-form-login edit">
                    <label class="auth-form-label edit" for="login-input">Логин: </label>
                    <input value="<?= htmlspecialchars(\App\Utils\AuthHelper::login()) ?>" id="login-input" class="base-input login" type="text" placeholder="Логин" name="login" autocomplete="username" required/>
                </div>

                <div class="auth-form-password edit">
                    <label class="auth-form-label edit" for="password-input">Новый пароль: </label>
                    <input id="password-input" class="base-input password" type="password" placeholder="Пароль" name="password" autocomplete="new-password"/>
                </div>

                <div class="auth-form-password edit">
                    <label class="auth-form-label edit" for="confirm-password-input">Подтвердите пароль: </label>
                    <input id="confirm-password-input" class="base-input password" type="password" placeholder="Пароль" name="passwordConfirm" autocomplete="new-password"/>
                </div>
                <button class="base-btn saveedit" type="submit">Сохранить</button>

            </form>

        </div>
    </div>
</div>

<script src="/js/loadavatar.js"></script>
