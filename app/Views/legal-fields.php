<fieldset class="wl-legal-fields">
    <legend>Юридические документы</legend>
    <input type="hidden" name="legal_revision" value="<?= htmlspecialchars(\App\Utils\Legal::revision()) ?>">
    <label><input type="checkbox" name="legal_tos" value="1" required><span>Я принимаю <a href="/tos" target="_blank" rel="noopener">Условия использования</a>.</span></label>
    <label><input type="checkbox" name="legal_privacy" value="1" required><span>Я ознакомился с <a href="/privacy" target="_blank" rel="noopener">Политикой конфиденциальности</a>.</span></label>
    <label><input type="checkbox" name="legal_age" value="1" required><span>Мне исполнилось 14 лет, и я вправе заключить соглашение.</span></label>
</fieldset>
