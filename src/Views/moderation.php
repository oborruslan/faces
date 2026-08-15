<div class="page-wrap moderation-page">
    <header class="simple-heading"><span class="eyebrow">SIGURANȚA COMUNITĂȚII</span><h1>Centrul de moderare</h1><p>Conținutul incert nu devine public înaintea unei decizii.</p></header>
    <div class="moderation-summary"><div class="card"><span>◷</span><b><?= count($queue) ?></b><small>în așteptare</small></div><div class="card"><span>♢</span><b>Strict</b><small>mod de siguranță</small></div><div class="card"><span>✓</span><b>Audit</b><small>decizii atribuite</small></div></div>
    <section class="card moderation-list">
        <div class="card-heading"><h2>Coada de verificare</h2><small>Cel mai vechi conținut apare primul</small></div>
        <?php if (!$queue): ?><div class="empty-state"><span>✓</span><h2>Coada este goală</h2><p>Nu există materiale care așteaptă verificarea.</p></div><?php endif; ?>
        <?php foreach ($queue as $item): ?>
            <article class="moderation-item">
                <div class="moderation-preview">
                    <?php if (!empty($item['media_id'])): ?>
                        <?php $mediaUrl = match ($item['entity_type']) { 'post' => '/media?id=', 'user_media' => '/library-media?id=', 'profile_media' => '/profile-media?id=', default => '/class-media?id=' }; $mediaUrl .= (int) $item['media_id']; ?>
                        <?php if ($item['media_type'] === 'video'): ?><video src="<?= e($mediaUrl) ?>" controls preload="metadata"></video><?php else: ?><img src="<?= e($mediaUrl) ?>" alt="Material în verificare"><?php endif; ?>
                    <?php else: ?><span>TXT</span><?php endif; ?>
                </div>
                <div class="moderation-content"><small><?= e($item['entity_type']) ?> · <?= e($item['provider']) ?> · <?= e(time_ago($item['created_at'])) ?></small><h3><?= e(user_name($item)) ?> <em>@<?= e($item['username']) ?></em></h3><p><?= e($item['body'] ?: 'Material fără descriere') ?></p><strong><?= e($item['notes'] ?: 'Necesită decizie umană') ?></strong></div>
                <div class="moderation-actions"><form action="/actions/moderate" method="post"><?= csrf_field() ?><input type="hidden" name="queue_id" value="<?= (int) $item['id'] ?>"><button class="button button-primary" name="decision" value="approve">✓ Aprobă</button><button class="button button-danger" name="decision" value="reject">× Respinge</button></form></div>
            </article>
        <?php endforeach; ?>
    </section>
</div>
