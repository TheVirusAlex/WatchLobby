<?php
    $legal = \App\Utils\Legal::page($legalType);
?>
<div class="legal-layout">
    <aside class="page-block legal-sidebar" aria-label="Навигация по документам">
        <h2>Документы</h2>
        <nav class="legal-documents" aria-label="Юридические документы">
            <a href="/tos" <?= $legalType === 'tos' ? 'aria-current="page"' : '' ?>>
                <span class="wl-icon legal-icon" style="--wl-icon:url(/images/icons/document.svg);width:20px;height:20px" aria-hidden="true"></span>
                <span>Условия использования</span>
            </a>
            <a href="/privacy" <?= $legalType === 'privacy' ? 'aria-current="page"' : '' ?>>
                <span class="wl-icon legal-icon" style="--wl-icon:url(/images/icons/privacy-shield.svg);width:20px;height:20px" aria-hidden="true"></span>
                <span>Политика конфиденциальности</span>
            </a>
        </nav>
        <details class="legal-toc" open>
            <summary>Содержание</summary>
            <nav aria-label="Содержание документа">
                <ol>
                    <?php foreach($legal['sections'] as $number => $section): ?>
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
                <?php foreach($legal['meta'] as $meta): ?><p class="legal-meta"><?= htmlspecialchars($meta) ?></p><?php endforeach; ?>
            </div>
            <div class="legal-actions">
                <a class="base-btn secondary-btn" href="/<?= $legalType ?>.txt" download="<?= $legalType ?>.txt"><span class="wl-icon legal-icon" style="--wl-icon:url(/images/icons/download.svg);width:20px;height:20px" aria-hidden="true"></span> Скачать TXT</a>
                <button class="base-btn secondary-btn" type="button" data-legal-print hidden><span class="wl-icon legal-icon" style="--wl-icon:url(/images/icons/print.svg);width:20px;height:20px" aria-hidden="true"></span> Печать</button>
            </div>
        </div>
        <?php if(str_contains(implode(" ", $legal['meta']), '(проект)')): ?>
            <p class="tariff-banner legal-notice">Проект редакции. До ввода в действие необходимо заполнить реквизиты и подтвердить выполнение описанных требований.</p>
        <?php endif; ?>
        <?php foreach($legal['sections'] as $number => $section): ?>
        <section class="legal-section" id="section-<?= $number ?>">
            <h2><?= htmlspecialchars($section['heading']) ?></h2>
            <?php foreach($section['paragraphs'] as $paragraph): ?>
                <p><?= \App\Utils\Legal::linkify($paragraph) ?></p>
            <?php endforeach; ?>
        </section>
        <?php endforeach; ?>

        <a class="legal-back-top" href="#legal-top">↑ К началу документа</a>
    </article>
</div>
<script src="/js/legal.js?v=1" defer></script>
