<div class="page-wrap messages-page">
    <header class="simple-heading"><span class="eyebrow">CONVERSAȚII</span><h1>Mesaje</h1><p>Vorbește direct cu oamenii comunității.</p></header>
    <section class="messages-shell card">
        <aside class="conversation-list">
            <div class="conversation-heading"><h2>Conversații</h2><a href="/explore" title="Găsește un om">＋</a></div>
            <?php if (!$conversations): ?><div class="conversation-empty"><span>✉</span><p>Nicio conversație încă.</p><a href="/explore">Descoperă oameni</a></div><?php endif; ?>
            <?php foreach ($conversations as $conversation): ?>
                <a class="conversation <?= (int) ($other['id'] ?? 0) === (int) $conversation['id'] ? 'is-active' : '' ?>" href="/messages?with=<?= (int) $conversation['id'] ?>">
                    <span class="avatar <?= avatar_class((int) $conversation['id']) ?>"><?= avatar_content($conversation) ?></span>
                    <span><b><?= e(user_name($conversation)) ?></b><small><?= e(mb_strimwidth($conversation['last_message'] ?? '', 0, 45, '…')) ?></small></span>
                    <time><?= $conversation['last_message_at'] ? e(time_ago($conversation['last_message_at'])) : '' ?></time>
                </a>
            <?php endforeach; ?>
        </aside>
        <section class="message-thread">
            <?php if ($other): ?>
                <header><a class="avatar <?= avatar_class((int) $other['id']) ?>" href="/profile?u=<?= rawurlencode($other['username']) ?>"><?= avatar_content($other) ?></a><div><a href="/profile?u=<?= rawurlencode($other['username']) ?>"><b><?= e(user_name($other)) ?></b></a><small><?= e($other['city']) ?></small></div></header>
                <div class="message-stream">
                    <?php if (!$thread): ?><div class="thread-intro"><span>👋</span><p>Începe conversația cu <?= e($other['first_name']) ?>.</p></div><?php endif; ?>
                    <?php foreach ($thread as $message): ?><div class="message-bubble <?= (int) $message['sender_id'] === (int) $currentUser['id'] ? 'is-mine' : '' ?>"><p><?= nl2br(e($message['body'])) ?></p><time><?= e(time_ago($message['created_at'])) ?></time></div><?php endforeach; ?>
                </div>
                <form class="message-form" action="/actions/message" method="post"><?= csrf_field() ?><input type="hidden" name="recipient_id" value="<?= (int) $other['id'] ?>"><div class="emoji-control"><button class="emoji-toggle" type="button" data-emoji-toggle aria-label="Adaugă emoji">☺</button><div class="emoji-picker" data-emoji-picker hidden><?php foreach (['😀','😂','🥰','😍','😊','😉','😎','🤗','🤔','😢','😮','👍','👏','🙏','❤️','⭐','🎉','🇲🇩'] as $emoji): ?><button type="button" data-emoji="<?= e($emoji) ?>" aria-label="Emoji <?= e($emoji) ?>"><?= e($emoji) ?></button><?php endforeach; ?></div></div><textarea name="body" maxlength="2000" placeholder="Scrie un mesaj…" required data-message-input></textarea><button class="button button-primary">Trimite</button></form>
            <?php else: ?>
                <div class="select-conversation"><span>✉</span><h2>Alege o conversație</h2><p>Sau descoperă un om nou din comunitate.</p><a class="button button-secondary" href="/explore">Descoperă oameni</a></div>
            <?php endif; ?>
        </section>
    </section>
</div>
