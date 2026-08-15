<div class="page-wrap media-page">
    <header class="simple-heading"><span class="eyebrow">AMINTIRILE TALE</span><h1>Foto și video</h1><p>Încarcă materiale în profil. Nimic neverificat nu devine public.</p></header>
    <section class="card media-uploader">
        <form action="/media-library/upload" method="post" enctype="multipart/form-data"><?= csrf_field() ?>
            <label class="upload-drop"><input type="file" name="media" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime" required data-media-input><span>＋</span><b>Alege fotografie sau video</b><small>JPG, PNG, WebP, GIF până la 8 MB · MP4, WebM, MOV până la 120 MB</small></label>
            <div class="media-preview" data-media-preview hidden></div>
            <label>Descriere opțională<input name="caption" maxlength="500" placeholder="Ce vrei să-ți amintești?"></label>
            <div class="upload-policy"><span>♢</span><p><b>Verificare înainte de publicare</b><small>Fișierele trec prin filtre automate și rămân private până la confirmarea unui moderator.</small></p></div>
            <button class="button button-primary" type="submit">Încarcă în siguranță</button>
        </form>
    </section>
    <?php if (!$mediaItems): ?><section class="empty-state card"><span>▧</span><h2>Biblioteca este goală</h2><p>Prima fotografie sau primul videoclip va apărea aici.</p></section><?php endif; ?>
    <section class="media-grid"><?php foreach ($mediaItems as $item): ?><article class="card media-tile <?= $item['status'] !== 'approved' ? 'is-pending' : '' ?>">
        <div class="media-tile-preview"><?php if ($item['type'] === 'video'): ?><video src="/library-media?id=<?= (int) $item['id'] ?>" controls preload="metadata"></video><?php else: ?><img src="/library-media?id=<?= (int) $item['id'] ?>" loading="lazy" alt="<?= e($item['caption'] ?: 'Fotografie din bibliotecă') ?>"><?php endif; ?><?php if ($item['status'] !== 'approved'): ?><span class="review-chip">◷ În verificare</span><?php endif; ?></div>
        <div class="media-tile-info"><p><?= e($item['caption'] ?: ($item['type'] === 'video' ? 'Videoclip' : 'Fotografie')) ?></p><small><?= e(time_ago($item['created_at'])) ?> · <?= number_format($item['size_bytes'] / 1048576, 1) ?> MB</small><form action="/media-library/delete" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button type="submit">Șterge</button></form></div>
    </article><?php endforeach; ?></section>
</div>
