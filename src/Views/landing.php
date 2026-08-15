<section class="landing-hero">
    <div class="hero-pattern" aria-hidden="true"></div>
    <div class="landing-wrap">
        <div class="hero-copy">
            <span class="eyebrow"><i></i> Comunitatea digitală a Moldovei</span>
            <h1>Oamenii noștri.<br><em>Din nou împreună.</em></h1>
            <p>Regăsește prieteni, descoperă oameni din orașul tău și împărtășește momentele care ne apropie.</p>
            <div class="hero-actions">
                <a class="button button-accent button-lg" href="/register">Creează-ți profilul <span>→</span></a>
                <a class="text-link" href="/login">Am deja cont</a>
            </div>
            <div class="trust-row">
                <span>✓ Doar Moldova și diaspora +373</span>
                <span>✓ Conținut moderat</span>
                <span>✓ Fără reclame la început</span>
            </div>
        </div>
        <div class="hero-card-shell">
            <div class="nostalgia-note"><span>✦</span> Inspirat de comunitatea care ne-a unit în anii 2000</div>
            <div class="hero-social-card">
                <div class="mini-topbar"><b>MoldovaFaces</b><span><?= number_format($stats['online']) ?> online acum</span></div>
                <div class="stars-title"><span>✦</span> Faces Stars <small>oameni activi azi</small></div>
                <div class="landing-stars">
                    <?php foreach (array_slice($stars, 0, 5) as $index => $star): ?>
                        <div class="landing-star <?= $index === 0 ? 'is-featured' : '' ?>">
                            <span class="avatar <?= avatar_class((int) $star['id']) ?>"><?= avatar_content($star) ?></span>
                            <b><?= e($star['first_name']) ?></b>
                            <small><?= e($star['city']) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="mini-post">
                    <span class="avatar <?= avatar_class(2) ?>">MC</span>
                    <div><b>Maria Ceban</b><small>acum 12 minute · Bălți</small><p>Bună dimineața, Moldova! ☀️ Cine mai ține minte vechiul Faces?</p></div>
                </div>
                <div class="mini-actions"><span>♥ 128 aprecieri</span><span>24 comentarii</span></div>
            </div>
            <div class="floating-people"><span class="avatar avatar-tone-4">DS</span><b>+<?= max(6, $stats['members']) ?></b><small>oameni deja aici</small></div>
        </div>
    </div>
</section>

<section class="landing-members">
    <div class="section-heading">
        <div><span class="eyebrow">DESCOPERĂ COMUNITATEA</span><h2>Oameni din toată Moldova</h2></div>
        <a href="/register">Vezi cine este aici <span>→</span></a>
    </div>
    <div class="member-ribbon">
        <?php foreach ($stars as $star): ?>
            <article>
                <span class="avatar avatar-xl <?= avatar_class((int) $star['id']) ?>"><?= avatar_content($star) ?></span>
                <i class="online-dot" title="Activ recent"></i>
                <h3><?= e(user_name($star)) ?></h3><p><?= e($star['city']) ?></p>
                <small>★ <?= (int) $star['stars'] ?> stele primite</small>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="landing-values">
    <div><span class="value-icon">⌖</span><h3>Găsește oameni aproape</h3><p>Descoperă comunități și prieteni din localitatea ta.</p></div>
    <div><span class="value-icon">✦</span><h3>Un feed care te respectă</h3><p>Prietenii și lucrurile relevante vin înaintea zgomotului.</p></div>
    <div><span class="value-icon">♢</span><h3>Siguranță de la început</h3><p>Fotografiile sunt verificate înainte să ajungă la ceilalți.</p></div>
</section>

<section class="country-gate-banner">
    <div><span>MD</span><p><b>O comunitate autentic moldovenească</b><small>Înregistrarea este permisă dintr-un IP moldovenesc sau cu un număr verificat +373.</small></p></div>
    <a class="button button-light" href="/register"><?= $isMoldovanIp ? 'IP moldovenesc confirmat' : 'Verifică eligibilitatea' ?> →</a>
</section>
