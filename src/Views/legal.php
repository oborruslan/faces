<div class="narrow-page legal-page">
    <header class="simple-heading"><span class="eyebrow">MOLDOVA FACES</span><h1><?= e($heading) ?></h1><p><?= e($intro) ?></p></header>
    <section class="card legal-content">
        <?php foreach ($sections as $section): ?><article><h2><?= e($section['title']) ?></h2><p><?= e($section['body']) ?></p></article><?php endforeach; ?>
        <?php if (!empty($sources)): ?><footer class="legal-sources"><b>Surse de inspirație</b><p>Ideile au fost adaptate pentru o comunitate locală și traduse în română; textele nu sunt copiate.</p><div><?php foreach ($sources as $source): ?><a href="<?= e($source['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($source['label']) ?> ↗</a><?php endforeach; ?></div></footer><?php endif; ?>
    </section>
</div>
