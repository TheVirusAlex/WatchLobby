<button class="cookie-settings-link" id="cookie-settings" type="button">Настройки cookies</button>
<aside id="cookie-notice" class="cookie-notice" aria-label="Использование cookies" data-csrf="<?= htmlspecialchars(\App\Utils\Csrf::token()) ?>" <?= in_array($_COOKIE['wl_cookie_choice'] ?? '', ['necessary','all'],true) ? 'hidden' : '' ?>>
    <h2>Использование cookies</h2>
    <p>Cookies обеспечивают авторизацию, безопасность и работу комнат. Подробнее — <a href="/privacy">политика конфиденциальности</a>.</p>
    <div class="cookie-actions"><button class="base-btn" type="button" data-cookie-choice="necessary">Только необходимые</button><button class="base-btn" type="button" data-cookie-choice="all">Принять все</button></div>
    <p id="cookie-result" role="status"></p>
</aside>
