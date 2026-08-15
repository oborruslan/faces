<div class="app-shell">
    <aside class="left-column" aria-label="Navigare Faces">
        <nav class="side-nav" aria-label="Secțiuni principale">
            <a href="/profile?u=<?= rawurlencode($currentUser['username']) ?>"><span aria-hidden="true">◎</span><span>Profilul meu</span></a>
            <a class="is-active" href="/" aria-current="page"><span aria-hidden="true">▣</span><span>Noutăți</span></a>
            <a href="/messages"><span aria-hidden="true">✉</span><span>Mesaje</span></a>
            <a href="/notifications"><span aria-hidden="true">♢</span><span>Notificări</span><?php if ($unreadNotifications): ?><b><?= min(99, $unreadNotifications) ?></b><?php endif; ?></a>
            <a href="/profile?u=<?= rawurlencode($currentUser['username']) ?>&amp;tab=friends"><span aria-hidden="true">♙</span><span>Prieteni</span></a>
            <a href="/explore"><span aria-hidden="true">⌕</span><span>Descoperă oameni</span></a>
            <a href="/media-library"><span aria-hidden="true">▧</span><span>Foto și video</span></a>
            <?php if (is_school_age($currentUser)): ?><a href="/classes"><span aria-hidden="true">⌁</span><span>Clasa mea</span></a><?php endif; ?>
        </nav>
        <nav class="side-nav side-nav-secondary" aria-label="Cont și ajutor">
            <a href="/settings"><span aria-hidden="true">⚙</span><span>Setări</span></a>
            <?php if ($auth->isModerator()): ?><a href="/moderation"><span aria-hidden="true">◇</span><span>Moderare</span></a><?php endif; ?>
            <a href="/safety"><span aria-hidden="true">?</span><span>Ajutor și siguranță</span></a>
        </nav>
        <div class="sidebar-status"><i aria-hidden="true"></i><span><b><?= (int) $stats['online'] ?></b> online acum</span></div>
        <div class="sidebar-links"><a href="/rules">Reguli</a><a href="/privacy">Confidențialitate</a><a href="/copyright">Drepturi</a><span>© <?= date('Y') ?> Faces</span></div>
    </aside>

    <section class="feed-column">
        <section class="stories-card card">
            <div class="card-heading"><h2><span>✦</span> Povești de aproape</h2><a href="/explore">Vezi comunitatea</a></div>
            <div class="story-list">
                <a class="story add-story" href="#composer"><span>＋</span><b>Adaugă</b></a>
                <?php foreach ($stars as $star): ?>
                    <a class="story" href="/profile?u=<?= rawurlencode($star['username']) ?>">
                        <span class="story-ring"><span class="avatar <?= avatar_class((int) $star['id']) ?>"><?= avatar_content($star) ?></span></span>
                        <b><?= e($star['first_name']) ?></b>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="composer card" id="composer">
            <div class="composer-row"><span class="avatar <?= avatar_class((int) $currentUser['id']) ?>"><?= avatar_content($currentUser) ?></span><button type="button" data-composer-open>Ce mai faci, <?= e($currentUser['first_name']) ?>?</button></div>
            <form action="/actions/post" method="post" enctype="multipart/form-data" data-composer-form>
                <?= csrf_field() ?>
                <textarea name="body" maxlength="3000" placeholder="Scrie ceva pentru oamenii tăi…" aria-label="Textul postării"></textarea>
                <?php require __DIR__ . '/components/composer_guide.php'; ?>
                <div class="image-preview" data-image-preview hidden></div>
                <div class="composer-actions">
                    <label class="file-action"><input type="file" name="media" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" data-media-input><span>▧</span> Foto / video</label>
                    <span class="composer-safe">♢ verificare automată</span>
                    <select name="privacy" aria-label="Vizibilitate"><option value="public">Toată comunitatea</option><option value="friends">Doar prietenii</option></select>
                    <button class="button button-primary" type="submit">Publică</button>
                </div>
            </form>
        </section>

        <div class="feed-filter"><h1>Din comunitatea ta</h1><span>Ales pentru tine</span></div>
        <?php if (!$posts): ?>
            <section class="empty-state card"><span>✦</span><h2>Feedul tău așteaptă prima poveste</h2><p>Publică ceva sau adaugă câțiva oameni la prieteni.</p></section>
        <?php endif; ?>
        <?php foreach ($posts as $post): require __DIR__ . '/components/post.php'; endforeach; ?>
    </section>

    <aside class="right-column">
        <section class="card people-online">
            <div class="card-heading"><h2>Poate vă cunoașteți</h2><a href="/explore">Descoperă</a></div>
            <?php foreach ($suggestions as $person): ?>
                <div class="person-row">
                    <a class="avatar <?= avatar_class((int) $person['id']) ?>" href="/profile?u=<?= rawurlencode($person['username']) ?>"><?= avatar_content($person) ?></a>
                    <div><a href="/profile?u=<?= rawurlencode($person['username']) ?>"><b><?= e(user_name($person)) ?></b></a><small><?= e($person['city']) ?></small></div>
                    <?php if (!$person['friendship_status']): ?>
                        <form action="/actions/friend" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>"><button title="Adaugă la prieteni">＋</button></form>
                    <?php else: ?><span class="relationship-dot" title="Există deja o legătură">✓</span><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
        <section class="card retro-card">
            <span class="retro-year">COMUNITATEA +373</span>
            <h2>Moldova, oriunde ai fi.</h2>
            <p>Locul în care oamenii de acasă și cei din diasporă rămân aproape.</p>
            <a href="/explore">Vezi cine e aici →</a>
        </section>
        <div class="right-links"><a href="/rules">Reguli</a><a href="/safety">Siguranță</a><a href="/privacy">Confidențialitate</a><span>© <?= date('Y') ?> Moldova Faces</span></div>
    </aside>
</div>
