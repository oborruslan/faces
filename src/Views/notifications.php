<div class="narrow-page">
    <header class="simple-heading"><span class="eyebrow">ACTIVITATE</span><h1>Notificări</h1><p>Vezi cine a interacționat cu tine.</p></header>
    <section class="notification-list card">
        <?php if (!$notifications): ?><div class="empty-state"><span>♢</span><h2>E liniște deocamdată</h2><p>Aprecierile, comentariile și cererile vor apărea aici.</p></div><?php endif; ?>
        <?php foreach ($notifications as $notification): ?>
            <article class="notification-item <?= $notification['read_at'] ? '' : 'is-unread' ?>">
                <a class="avatar <?= avatar_class((int) ($notification['actor_id'] ?? 0)) ?>" href="<?= $notification['username'] ? '/profile?u=' . rawurlencode($notification['username']) : '#' ?>"><?= $notification['actor_id'] ? avatar_content($notification) : 'MF' ?></a>
                <div><p><b><?= e($notification['actor_id'] ? user_name($notification) : 'Moldova Faces') ?></b> <?php
                    echo match ($notification['type']) {
                        'reaction' => 'a apreciat postarea ta.',
                        'comment' => 'a comentat la postarea ta.',
                        'friend_request' => 'ți-a trimis o cerere de prietenie.',
                        'friend_accept' => 'ți-a acceptat cererea de prietenie.',
                        'message' => 'ți-a trimis un mesaj.',
                        'profile_star' => 'ți-a oferit stele pentru profil.',
                        default => 'a interacționat cu profilul tău.',
                    }; ?></p><small><?= e(time_ago($notification['created_at'])) ?></small></div>
                <?php if ($notification['type'] === 'friend_request' && $notification['actor_id']): ?>
                    <form action="/actions/friend/respond" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $notification['actor_id'] ?>"><input type="hidden" name="decision" value="accept"><button class="button button-primary">Acceptă</button></form>
                <?php elseif ($notification['type'] === 'message' && $notification['actor_id']): ?><a class="button button-secondary" href="/messages?with=<?= (int) $notification['actor_id'] ?>">Deschide</a><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
</div>
