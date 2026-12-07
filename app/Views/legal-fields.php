<fieldset class="wl-legal-fields">
    <legend>Юридические документы</legend>
    <input type="hidden" name="legal_revision" value="<?= htmlspecialchars(\App\Utils\Legal::revision()) ?>">
    <label><input type="checkbox" name="legal_tos" value="1" required> Я принимаю <a href="/tos" target="_blank" rel="noopener">Условия использования</a>.</label>
    <label><input type="checkbox" name="legal_privacy" value="1" required> Я ознакомился с <a href="/privacy" target="_blank" rel="noopener">Политикой конфиденциальности</a>.</label>
    <label><input type="checkbox" name="legal_age" value="1" required> Мне исполнилось 14 лет, и я вправе заключить соглашение.</label>
</fieldset>
