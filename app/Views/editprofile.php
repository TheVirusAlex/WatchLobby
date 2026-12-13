<div class="profile-block edit">


    <h1 class="profile-block-title edit">
        <a href="profile" class="back-link" aria-label="Вернуться в профиль">
            <span class="wl-icon" style="--wl-icon:url(/images/icons/back.svg);width:16px;height:16px" aria-hidden="true"></span>
        </a>
        Редактировать профиль
    </h1>

    <div class="editprofile-block">

        <div class="editprofile-block-avatar">


                <?php if(\App\Utils\AuthHelper::avatar() !== ''): ?>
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
                    <label class="auth-form-label edit" for="current-password">Текущий пароль для смены пароля: </label>
                    <input id="current-password" class="base-input password" type="password" name="current_password" autocomplete="current-password"/>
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

<?php if(!\App\Utils\AuthHelper::isSystemAdmin()): ?>
<section class="page-block account-delete-block field-stack"><h2>Удаление аккаунта</h2>
<p class="muted">Это действие прекращает доступ к вашему аккаунту и комнатам.</p>
<form action="/profile/delete" method="POST" class="field-stack" data-confirm-action>
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>">
<label>Текущий пароль <input class="base-input" type="password" name="password" autocomplete="current-password" required></label>
<label><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю удаление аккаунта и прекращение доступа к комнатам.</label>
<button class="base-btn" type="submit">Удалить аккаунт</button></form></section>
<?php endif; ?>
<script src="/js/loadavatar.js?v=2"></script>
