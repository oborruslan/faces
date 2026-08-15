<article class="post-card card <?= $post['status'] !== 'approved' ? 'is-pending' : '' ?>" id="post-<?= (int) $post['id'] ?>">
    <header class="post-header">
        <a class="avatar <?= avatar_class((int) $post['user_id']) ?>" href="/profile?u=<?= rawurlencode($post['username']) ?>"><?= avatar_content($post) ?></a>
        <div><a href="/profile?u=<?= rawurlencode($post['username']) ?>"><b><?= e(user_name($post)) ?></b></a><small><?= e($post['city']) ?> · <?= e(time_ago($post['created_at'])) ?> · <?= $post['privacy'] === 'friends' ? 'Prieteni' : 'Public' ?></small></div>
        <button class="more-button" type="button" data-popover-toggle aria-label="Opțiuni postare">•••</button>
        <div class="post-popover" data-popover>
            <?php if ((int) $post['user_id'] !== (int) $currentUser['id']): ?>
                <button type="button" data-report-open data-post-id="<?= (int) $post['id'] ?>">Raportează postarea</button>
            <?php else: ?><span>Postarea ta</span><?php endif; ?>
        </div>
    </header>
    <?php if ($post['status'] !== 'approved'): ?>
        <div class="pending-banner"><span>◷</span><div><b><?= $post['status'] === 'rejected' ? 'Postare oprită' : 'Fotografia se verifică' ?></b><small><?= e($post['moderation_reason'] ?: 'Poți continua să navighezi. Va apărea automat după aprobare.') ?></small></div></div>
    <?php endif; ?>
    <?php if ($post['body'] !== ''): ?><div class="post-body"><?= nl2br(e($post['body'])) ?></div><?php endif; ?>
    <?php if (!empty($post['media_id'])): ?>
        <div class="post-media <?= $post['media_status'] !== 'approved' ? 'media-pending' : '' ?>">
            <?php if ($post['media_status'] === 'approved' || (int) $post['user_id'] === (int) $currentUser['id']): ?>
                <?php if (str_starts_with((string) $post['media_mime'], 'video/')): ?>
                    <video src="/media?id=<?= (int) $post['media_id'] ?>" controls preload="metadata"></video>
                <?php else: ?>
                    <img src="/media?id=<?= (int) $post['media_id'] ?>" alt="Fotografie publicată de <?= e(user_name($post)) ?>" loading="lazy" decoding="async">
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($post['media_status'] !== 'approved'): ?><div class="media-overlay"><span>♢</span> În verificare</div><?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="post-meta"><span><b data-reaction-count><?= (int) $post['reactions_count'] ?></b> aprecieri</span><span><?= (int) $post['comments_count'] ?> comentarii</span></div>
    <?php if ($post['status'] === 'approved'): ?>
        <div class="post-actions">
            <form action="/actions/react" method="post" data-reaction-form>
                <?= csrf_field() ?><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="kind" value="like">
                <button class="<?= $post['my_reaction'] ? 'is-reacted' : '' ?>" type="submit"><span><?= $post['my_reaction'] === 'heart' ? '♥' : ($post['my_reaction'] === 'bravo' ? '★' : '♡') ?></span> Apreciază</button>
            </form>
            <button type="button" data-comment-focus><span>◯</span> Comentează</button>
            <button type="button" data-copy-link data-url="/profile?u=<?= rawurlencode($post['username']) ?>#post-<?= (int) $post['id'] ?>"><span>↗</span> Distribuie</button>
        </div>
        <?php if ($post['comments']): ?>
            <div class="comments-list">
                <?php foreach ($post['comments'] as $comment): ?>
                    <div class="comment"><span class="avatar avatar-xs <?= avatar_class((int) $comment['user_id']) ?>"><?= avatar_content($comment) ?></span><p><a href="/profile?u=<?= rawurlencode($comment['username']) ?>"><b><?= e(user_name($comment)) ?></b></a> <?= e($comment['body']) ?><small><?= e(time_ago($comment['created_at'])) ?></small></p></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form class="comment-form" action="/actions/comment" method="post">
            <?= csrf_field() ?><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
            <span class="avatar avatar-xs <?= avatar_class((int) $currentUser['id']) ?>"><?= avatar_content($currentUser) ?></span>
            <input name="body" maxlength="1000" placeholder="Scrie un comentariu…" aria-label="Comentariu"><button type="submit" aria-label="Trimite comentariul">➤</button>
        </form>
    <?php endif; ?>
    <dialog class="report-dialog" data-report-dialog>
        <form action="/actions/report" method="post">
            <?= csrf_field() ?><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
            <div class="dialog-heading"><h2>Raportează postarea</h2><button type="button" data-dialog-close aria-label="Închide">×</button></div>
            <p>Spune-ne de ce această postare nu respectă regulile.</p>
            <label>Motiv<select name="reason"><option value="sexual">Conținut sexual</option><option value="drugs">Droguri</option><option value="violence">Violență</option><option value="harassment">Hărțuire</option><option value="spam">Spam</option><option value="other">Alt motiv</option></select></label>
            <label>Detalii opționale<textarea name="details" maxlength="500"></textarea></label>
            <button class="button button-danger" type="submit">Trimite raportarea</button>
        </form>
    </dialog>
</article>
