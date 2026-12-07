<?php
    $legal = \App\Utils\Legal::page($legalType);
?>
<div class="legal-layout">
    <aside class="page-block legal-sidebar" aria-label="Навигация по документам">
        <h2>Документы</h2>
        <nav class="legal-documents" aria-label="Юридические документы">
            <a href="/tos" <?= $legalType === 'tos' ? 'aria-current="page"' : '' ?>>
                <svg class="legal-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/></svg>
                <span>Условия использования</span>
            </a>
            <a href="/privacy" <?= $legalType === 'privacy' ? 'aria-current="page"' : '' ?>>
                <svg class="legal-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/></svg>
                <span>Политика конфиденциальности</span>
            </a>
        </nav>
        <details class="legal-toc" open>
            <summary>Содержание</summary>
            <nav aria-label="Содержание документа">
                <ol>
                    <?php foreach ($legal['sections'] as $number => $section): ?>
                        <li><a href="#section-<?= $number ?>"><?= htmlspecialchars($section['heading']) ?></a></li>
                    <?php endforeach; ?>
                </ol>
            </nav>
        </details>
    </aside>
    <article class="page-block legal-block" aria-labelledby="legal-title" id="legal-top">
        <div class="legal-heading">
            <div class="legal-heading-text">
                <h1 id="legal-title"><?= htmlspecialchars($legal['title']) ?></h1>
                <?php foreach ($legal['meta'] as $meta): ?><p class="legal-meta"><?= htmlspecialchars($meta) ?></p><?php endforeach; ?>
            </div>
            <div class="legal-actions">
                <a class="base-btn secondary-btn" href="/<?= $legalType ?>.txt" download="<?= $legalType ?>.txt"><svg class="legal-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg> Скачать TXT</a>
                <button class="base-btn secondary-btn" type="button" data-legal-print hidden><svg class="legal-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 17H4a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6zM18 12h.01"/></svg> Печать</button>
            </div>
        </div>
        <?php if (str_contains(implode(" ", $legal['meta']), '(проект)')): ?>
            <p class="tariff-banner legal-notice">Проект редакции. До ввода в действие необходимо заполнить реквизиты и подтвердить выполнение описанных требований.</p>
        <?php endif; ?>
        <?php foreach ($legal['sections'] as $number => $section): ?>
        <section class="legal-section" id="section-<?= $number ?>">
            <h2><?= htmlspecialchars($section['heading']) ?></h2>
            <?php foreach ($section['paragraphs'] as $paragraph): ?>
                <p><?= \App\Utils\Legal::linkify($paragraph) ?></p>
            <?php endforeach; ?>
        </section>
        <?php endforeach; ?>

        <a class="legal-back-top" href="#legal-top">↑ К началу документа</a>
    </article>
</div>
<script src="/js/legal.js?v=1" defer></script>
