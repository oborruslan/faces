<?php
$isOwnProfile = (int) $profile['id'] === (int) $currentUser['id'];
$localProfileMediaAutoApprove = app_config('app.env') === 'local'
    && (bool) app_config('moderation.local_profile_media_auto_approve', true);
?>
<div class="profile-environment<?= $currentCover ? ' has-profile-background' : '' ?>">
    <div class="profile-full-background cover-tone-<?= (($profile['id'] % 4) + 1) ?>" aria-hidden="true">
        <?php if ($currentCover): ?><img src="/profile-media?id=<?= (int) $currentCover['id'] ?>" alt=""><?php endif; ?>
    </div>
<div class="profile-page page-wrap">
    <section class="profile-hero card">
        <div class="profile-main">
            <button class="profile-avatar-trigger" type="button" data-avatar-dialog-open aria-haspopup="dialog" aria-controls="profile-avatar-dialog" aria-label="<?= $isOwnProfile ? 'Privește sau schimbă poza de profil' : 'Privește poza de profil' ?>">
                <span class="avatar avatar-xxl <?= avatar_class((int) $profile['id']) ?>"><?= avatar_content($profile) ?></span>
                <span class="profile-avatar-action"><?= $isOwnProfile ? 'Privește · schimbă' : 'Privește' ?></span>
                <?php if ($isOwnProfile && $currentAvatar && $currentAvatar['status'] !== 'approved'): ?><span class="avatar-review-dot" title="Avatar în verificare">◷</span><?php endif; ?>
            </button>
            <div class="profile-identity"><h1><?= e(user_name($profile)) ?><?= $profile['verified_at'] ? '<i title="Profil verificat">✓</i>' : '' ?></h1><p>@<?= e($profile['username']) ?> · ⌖ <?= e($profile['city']) ?></p><div class="profile-stars-total">★ <b><?= (int) $profile['received_stars'] ?></b> stele primite</div></div>
            <div class="profile-controls">
                <?php if ($isOwnProfile): ?>
                    <a class="button button-secondary" href="/settings">Editează profilul</a>
                    <a class="button button-primary" href="/profile?u=<?= rawurlencode($profile['username']) ?>&tab=photos#profile-media-editor">Schimbă fundalul</a>
                <?php else: ?>
                    <a class="button button-secondary" href="/messages?with=<?= (int) $profile['id'] ?>">✉ Mesaj</a>
                    <?php if (!$profile['friendship_status']): ?><form action="/actions/friend" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $profile['id'] ?>"><button class="button button-primary">＋ Adaugă</button></form><?php endif; ?>
                    <form action="/actions/block" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $profile['id'] ?>"><button class="button button-ghost" type="submit" title="Blochează persoana">Blochează</button></form>
                <?php endif; ?>
            </div>
            <?php if ($isOwnProfile && $currentCover && $currentCover['status'] !== 'approved'): ?><span class="profile-media-pending">◷ Fundal în verificare</span><?php endif; ?>
        </div>
        <nav class="profile-tabs" aria-label="Secțiuni profil">
            <a class="<?= $profileTab === 'posts' ? 'is-active' : '' ?>" href="/profile?u=<?= rawurlencode($profile['username']) ?>&tab=posts">Postări <b><?= (int) $profile['posts_count'] ?></b></a>
            <a class="<?= $profileTab === 'about' ? 'is-active' : '' ?>" href="/profile?u=<?= rawurlencode($profile['username']) ?>&tab=about">Despre</a>
            <a class="<?= $profileTab === 'friends' ? 'is-active' : '' ?>" href="/profile?u=<?= rawurlencode($profile['username']) ?>&tab=friends">Cunoștințe <b><?= (int) $profile['friends_count'] ?></b></a>
            <a class="<?= $profileTab === 'photos' ? 'is-active' : '' ?>" href="/profile?u=<?= rawurlencode($profile['username']) ?>&tab=photos">Fotografii <b><?= (int) $profile['media_count'] ?></b></a>
        </nav>
    </section>

    <dialog class="profile-avatar-dialog" id="profile-avatar-dialog" data-avatar-dialog aria-labelledby="profile-avatar-title">
        <button class="profile-dialog-close" type="button" data-dialog-close aria-label="Închide">×</button>
        <div class="profile-avatar-preview <?= avatar_class((int) $profile['id']) ?>">
            <?php if ($currentAvatar): ?>
                <img src="/profile-media?id=<?= (int) $currentAvatar['id'] ?>" alt="Poza de profil a lui <?= e(user_name($profile)) ?>">
            <?php else: ?>
                <span><?= e(initials($profile)) ?></span>
            <?php endif; ?>
        </div>
        <div class="profile-avatar-dialog-panel">
            <span class="eyebrow">POZĂ DE PROFIL</span>
            <h2 id="profile-avatar-title"><?= e(user_name($profile)) ?></h2>
            <?php if ($isOwnProfile): ?>
                <p>Poți privi imaginea la dimensiune mare sau o poți schimba direct de aici.</p>
                <?php if ($localProfileMediaAutoApprove): ?><div class="local-approval-note">✓ Mod local: poza apare imediat după salvare.</div><?php endif; ?>
                <form class="avatar-quick-form" action="/profile/media" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?><input type="hidden" name="kind" value="avatar">
                    <label class="upload-profile-file"><input type="file" name="media" accept="image/jpeg,image/png,image/webp" data-media-input><span>＋</span> Alege o imagine de pe dispozitiv</label>
                    <div class="media-preview" data-media-preview hidden></div>
                    <label class="profile-library-choice">Sau alege din galerie<select name="library_media_id"><option value="0">— Nicio fotografie selectată —</option><?php foreach ($profileMediaItems as $libraryItem): ?><?php if ($libraryItem['type'] === 'image' && $libraryItem['status'] === 'approved' && $libraryItem['mime'] !== 'image/gif'): ?><option value="<?= (int) $libraryItem['id'] ?>"><?= e($libraryItem['caption'] ?: 'Fotografie din ' . date('d.m.Y', strtotime($libraryItem['created_at']))) ?></option><?php endif; ?><?php endforeach; ?></select></label>
                    <div class="avatar-dialog-actions"><button class="button button-primary" type="submit">Salvează poza</button><?php if ($currentAvatar): ?><button class="button-link-danger" formaction="/profile/media/delete" formmethod="post" type="submit">Elimină poza actuală</button><?php endif; ?></div>
                </form>
            <?php else: ?>
                <p>Fotografia este afișată la dimensiune mare. Doar proprietarul profilului o poate modifica.</p>
            <?php endif; ?>
        </div>
    </dialog>

    <?php if ($isOwnProfile && $profileTab === 'photos'): ?>
        <section class="card profile-media-editor" id="profile-media-editor">
            <div class="card-heading"><h2>Poza de profil și fundalul paginii</h2><small>Fundalul ales se întinde pe întreaga pagină de profil, inclusiv pe smartphone.</small></div>
            <div class="profile-media-forms">
                <?php foreach (['avatar' => ['Poza de profil', 'JPG, PNG sau WebP', 'image/jpeg,image/png,image/webp'], 'cover' => ['Fundalul întregii pagini', 'JPG, PNG, WebP sau GIF animat · maximum 20 MB', 'image/jpeg,image/png,image/webp,image/gif']] as $kind => [$label, $hint, $accept]): ?>
                    <?php $currentProfileMedia = $kind === 'avatar' ? $currentAvatar : $currentCover; ?>
                    <form action="/profile/media" method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="kind" value="<?= $kind ?>"><h3><?= e($label) ?></h3><p><?= e($hint) ?></p><?php if ($currentProfileMedia): ?><div class="profile-current-media"><img src="/profile-media?id=<?= (int) $currentProfileMedia['id'] ?>" loading="lazy" decoding="async" alt="<?= $kind === 'avatar' ? 'Poza de profil actuală' : 'Fundalul actual al profilului' ?>"><span><?= $kind === 'avatar' ? 'Poza actuală' : 'Fundalul actual' ?></span><?php if ($currentProfileMedia['status'] !== 'approved'): ?><b>În verificare</b><?php endif; ?></div><?php endif; ?><label class="upload-profile-file"><input type="file" name="media" accept="<?= e($accept) ?>" data-media-input><span>＋</span> Alege de pe dispozitiv</label><div class="media-preview" data-media-preview hidden></div>
                        <label>Sau alege din galerie<select name="library_media_id"><option value="0">— Nicio fotografie selectată —</option><?php foreach ($profileMediaItems as $libraryItem): ?><?php if ($libraryItem['type'] === 'image' && $libraryItem['status'] === 'approved' && ($kind === 'cover' || $libraryItem['mime'] !== 'image/gif')): ?><option value="<?= (int) $libraryItem['id'] ?>"><?= e($libraryItem['caption'] ?: 'Fotografie din ' . date('d.m.Y', strtotime($libraryItem['created_at']))) ?></option><?php endif; ?><?php endforeach; ?></select></label>
                        <button class="button button-primary" type="submit">Salvează <?= $kind === 'avatar' ? 'poza' : 'fundalul' ?></button>
                        <?php if (($kind === 'avatar' && $currentAvatar) || ($kind === 'cover' && $currentCover)): ?><button class="button-link-danger" formaction="/profile/media/delete" formmethod="post" type="submit">Elimină imaginea actuală</button><?php endif; ?>
                    </form>
                <?php endforeach; ?>
            </div>
            <?php if ($localProfileMediaAutoApprove): ?>
                <p class="profile-media-policy is-local">✓ Mod local activ: avatarul și fundalul sunt afișate imediat. Formatul, dimensiunea și conținutul blocat automat sunt verificate în continuare.</p>
            <?php else: ?>
                <p class="profile-media-policy">♢ Imaginile noi și toate cadrele GIF rămân private până la aprobarea moderatorului. Fundalul se redimensionează automat pentru desktop și telefon.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="profile-layout">
        <aside>
            <section class="card about-card"><h2>Despre</h2><p><?= e($profile['bio'] ?: 'Acest membru își scrie încă povestea.') ?></p><ul><li><span>⌖</span> Locuiește în <b><?= e($profile['city']) ?></b></li><li><span>◷</span> Membru din <b><?= e(date('m.Y', strtotime($profile['created_at']))) ?></b></li><li><span>♢</span> Înscriere prin <b><?= $profile['signup_method'] === 'md_phone' ? 'număr +373' : 'conexiune MD' ?></b></li></ul></section>
            <section class="card profile-star-card"><div class="star-medallion">★</div><h2><?= (int) $profile['received_stars'] ?> stele primite</h2>
                <?php if ($isOwnProfile): ?><p>Mai ai <b><?= (int) $profile['viewer_star_balance'] ?></b> din cele 3 stele unice pe care le poți oferi altor profiluri.</p><?php elseif ((int) $profile['viewer_given_stars'] > 0): ?><p>Ai oferit deja acestui profil <b><?= (int) $profile['viewer_given_stars'] ?></b> stele. Alegerea este permanentă.</p><?php elseif ((int) $profile['viewer_star_balance'] > 0): ?><p>Stelele tale sunt finite și nu se regenerează. Alege atent.</p><form action="/actions/star" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $profile['id'] ?>"><select name="stars" aria-label="Număr de stele"><?php for ($number = 1; $number <= min(3, (int) $profile['viewer_star_balance']); $number++): ?><option value="<?= $number ?>"><?= str_repeat('★', $number) ?> — <?= $number ?></option><?php endfor; ?></select><button class="button button-star" type="submit">Oferă definitiv</button></form><?php else: ?><p>Ai folosit toate cele trei stele ale contului tău.</p><?php endif; ?>
                <small>Fiecare cont primește trei stele o singură dată. Stelele oferite nu pot fi retrase.</small>
            </section>
            <section class="card profile-safety"><span>♢</span><p><b>Profil protejat</b><small>Raportează comportamentul care încalcă regulile.</small></p></section>
        </aside>

        <section class="profile-feed">
            <?php if ($profileTab === 'posts'): ?>
                <?php if ($isOwnProfile): ?><section class="composer card" id="composer"><div class="composer-row"><span class="avatar <?= avatar_class((int) $currentUser['id']) ?>"><?= avatar_content($currentUser) ?></span><button type="button" data-composer-open>Spune ceva comunității…</button></div><form action="/actions/post" method="post" enctype="multipart/form-data" data-composer-form><?= csrf_field() ?><textarea name="body" maxlength="3000" placeholder="Ce vrei să împărtășești?"></textarea><?php require __DIR__ . '/components/composer_guide.php'; ?><div class="image-preview" data-media-preview hidden></div><div class="composer-actions"><label class="file-action"><input type="file" name="media" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" data-media-input><span>▧</span> Foto / video</label><select name="privacy"><option value="public">Public</option><option value="friends">Prieteni</option></select><button class="button button-primary">Publică</button></div></form></section><?php endif; ?>
                <?php if (!$posts): ?><section class="empty-state card"><span>✦</span><h2>Nicio postare încă</h2><p>Aici vor apărea poveștile și fotografiile acestui profil.</p></section><?php endif; ?>
                <?php foreach ($posts as $post): require __DIR__ . '/components/post.php'; endforeach; ?>
            <?php elseif ($profileTab === 'about'): ?>
                <section class="card profile-section-card"><h2>Despre <?= e($profile['first_name']) ?></h2><p><?= nl2br(e($profile['bio'] ?: 'Nu a adăugat încă o descriere.')) ?></p><dl><div><dt>Localitate</dt><dd><?= e($profile['city']) ?></dd></div><div><dt>Vârstă</dt><dd><?= $profile['birthdate_visibility'] === 'hidden' && !$isOwnProfile ? 'Ascunsă' : user_age($profile) . ' ani' ?></dd></div><div><dt>Membru din</dt><dd><?= e(date('d.m.Y', strtotime($profile['created_at']))) ?></dd></div></dl></section>
            <?php elseif ($profileTab === 'friends'): ?>
                <section class="card profile-section-card"><div class="card-heading"><h2>Cunoștințe</h2><small><?= count($friends) ?> persoane conectate</small></div><?php if (!$friends): ?><div class="empty-compact">Nu există încă legături publice.</div><?php endif; ?><div class="profile-friends-grid"><?php foreach ($friends as $friend): ?><a href="/profile?u=<?= rawurlencode($friend['username']) ?>"><span class="avatar <?= avatar_class((int) $friend['id']) ?>"><?= avatar_content($friend) ?></span><p><b><?= e(user_name($friend)) ?></b><small><?= e($friend['city']) ?></small></p></a><?php endforeach; ?></div></section>
            <?php else: ?>
                <section class="card profile-section-card"><div class="card-heading"><h2>Fotografii și video</h2><?php if ($isOwnProfile): ?><a href="/media-library">Deschide biblioteca</a><?php endif; ?></div><?php if (!$currentAvatar && !$profileMediaItems): ?><div class="empty-state"><span>▧</span><h2>Galeria este goală</h2><p>Materialele aprobate vor apărea aici.</p></div><?php endif; ?><div class="profile-gallery-grid"><?php if ($currentAvatar): ?><button type="button" class="profile-gallery-item profile-gallery-avatar" data-avatar-dialog-open aria-label="Privește poza de profil la dimensiune mare"><img src="/profile-media?id=<?= (int) $currentAvatar['id'] ?>" loading="lazy" decoding="async" alt="Poza de profil a lui <?= e(user_name($profile)) ?>"><em class="profile-gallery-label">Poză de profil</em><?php if ($currentAvatar['status'] !== 'approved'): ?><b>În verificare</b><?php endif; ?></button><?php endif; ?><?php foreach ($profileMediaItems as $media): ?><a href="/library-media?id=<?= (int) $media['id'] ?>" class="profile-gallery-item"><?php if ($media['type'] === 'video'): ?><video src="/library-media?id=<?= (int) $media['id'] ?>" muted preload="metadata"></video><span>▶</span><?php else: ?><img src="/library-media?id=<?= (int) $media['id'] ?>" loading="lazy" decoding="async" alt="<?= e($media['caption'] ?: 'Fotografie') ?>"><?php endif; ?><?php if ($media['status'] !== 'approved'): ?><b>În verificare</b><?php endif; ?></a><?php endforeach; ?></div></section>
            <?php endif; ?>
        </section>
    </div>
</div>
</div>
