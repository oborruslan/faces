<div class="page-wrap settings-page">
    <header class="simple-heading"><span class="eyebrow">CONTROLUL CONTULUI</span><h1>Setări</h1><p>Profil, securitate, confidențialitate și datele tale.</p></header>
    <div class="settings-shell">
        <nav class="card settings-nav" aria-label="Categorii setări">
            <?php foreach ([
                'profile' => ['Profil', 'Nume, oraș și descriere'],
                'account' => ['Cont', 'Utilizator și email'],
                'security' => ['Securitate', 'Parolă și sesiuni'],
                'privacy' => ['Confidențialitate', 'Cine te poate vedea'],
                'notifications' => ['Notificări', 'Alerte importante'],
                'blocked' => ['Persoane blocate', 'Controlează interacțiunile'],
                'danger' => ['Date și ștergere', 'Export sau eliminare cont'],
            ] as $key => [$label, $hint]): ?>
                <a class="<?= $tab === $key ? 'is-active' : '' ?>" href="/settings?tab=<?= $key ?>"><b><?= e($label) ?></b><small><?= e($hint) ?></small></a>
            <?php endforeach; ?>
        </nav>

        <section class="card settings-card">
            <?php if ($tab === 'profile'): ?>
                <div class="settings-profile-preview"><span class="avatar avatar-xl <?= avatar_class((int) $profile['id']) ?>"><?= avatar_content($profile) ?></span><div><b><?= e(user_name($profile)) ?></b><small>@<?= e($profile['username']) ?> · <?= e($profile['city']) ?></small></div></div>
                <h2>Profil public</h2><p class="section-note">Informațiile de bază pe care le văd oamenii autorizați.</p>
                <form class="stack-form" action="/settings/profile" method="post"><?= csrf_field() ?>
                    <div class="form-grid"><label>Prenume<input name="first_name" maxlength="50" required value="<?= e($profile['first_name']) ?>"></label><label>Nume<input name="last_name" maxlength="50" value="<?= e($profile['last_name']) ?>"></label></div>
                    <label>Localitate<input name="city" maxlength="80" required value="<?= e($profile['city']) ?>"></label>
                    <label>Despre tine<textarea name="bio" maxlength="500" rows="5"><?= e($profile['bio']) ?></textarea><small>Maximum 500 de caractere.</small></label>
                    <button class="button button-primary" type="submit">Salvează profilul</button>
                </form>
            <?php elseif ($tab === 'account'): ?>
                <h2>Datele contului</h2><p class="section-note">Pentru schimbare este necesară parola curentă.</p>
                <form class="stack-form" action="/settings/account" method="post"><?= csrf_field() ?>
                    <label>Nume de utilizator<div class="input-prefix"><span>@</span><input name="username" pattern="[a-z0-9._]{3,30}" required value="<?= e($profile['username']) ?>"></div></label>
                    <label>Email<input name="email" type="email" required value="<?= e($profile['email']) ?>"></label>
                    <label>Parola curentă<input name="current_password" type="password" autocomplete="current-password" required></label>
                    <button class="button button-primary" type="submit">Actualizează contul</button>
                </form>
            <?php elseif ($tab === 'security'): ?>
                <h2>Schimbă parola</h2><p class="section-note">O parolă nouă închide automat toate celelalte sesiuni.</p>
                <form class="stack-form" action="/settings/password" method="post"><?= csrf_field() ?>
                    <label>Parola curentă<input name="current_password" type="password" autocomplete="current-password" required></label>
                    <label>Parola nouă<input name="new_password" type="password" minlength="12" autocomplete="new-password" required><small>Minimum 12 caractere; recomandăm o frază unică.</small></label>
                    <label>Confirmă parola<input name="confirm_password" type="password" minlength="12" autocomplete="new-password" required></label>
                    <button class="button button-primary" type="submit">Schimbă parola</button>
                </form>
                <div class="settings-separator"></div>
                <h2>Sesiuni active</h2><p class="section-note">Dacă ai folosit un calculator străin, închide sesiunile de pe celelalte dispozitive.</p>
                <form action="/settings/logout-all" method="post"><?= csrf_field() ?><button class="button button-secondary" type="submit">Închide celelalte sesiuni</button></form>
            <?php elseif ($tab === 'privacy'): ?>
                <h2>Confidențialitate</h2><p class="section-note">Setările se aplică imediat.</p>
                <form class="stack-form" action="/settings/privacy" method="post"><?= csrf_field() ?>
                    <label>Vizibilitatea profilului<select name="profile_visibility"><option value="public" <?= $profile['profile_visibility'] === 'public' ? 'selected' : '' ?>>Comunitatea autentificată</option><option value="friends" <?= $profile['profile_visibility'] === 'friends' ? 'selected' : '' ?>>Doar prietenii</option></select></label>
                    <label>Cine îți poate scrie<select name="messages_permission"><option value="everyone" <?= $profile['messages_permission'] === 'everyone' ? 'selected' : '' ?>>Orice membru</option><option value="friends" <?= $profile['messages_permission'] === 'friends' ? 'selected' : '' ?>>Doar prietenii</option><option value="nobody" <?= $profile['messages_permission'] === 'nobody' ? 'selected' : '' ?>>Nimeni</option></select></label>
                    <label>Data nașterii<select name="birthdate_visibility"><option value="full" <?= $profile['birthdate_visibility'] === 'full' ? 'selected' : '' ?>>Data completă</option><option value="age" <?= $profile['birthdate_visibility'] === 'age' ? 'selected' : '' ?>>Doar vârsta</option><option value="hidden" <?= $profile['birthdate_visibility'] === 'hidden' ? 'selected' : '' ?>>Ascunsă</option></select></label>
                    <label class="switch-row"><input type="checkbox" name="class_discoverability" <?= $profile['class_discoverability'] ? 'checked' : '' ?>><span><b>Poți fi găsit după clasă</b><small>Numele apare doar membrilor aceleiași camere private.</small></span></label>
                    <button class="button button-primary" type="submit">Salvează confidențialitatea</button>
                </form>
            <?php elseif ($tab === 'notifications'): ?>
                <h2>Notificări</h2><p class="section-note">Alege ce actualizări importante pot fi trimise prin email.</p>
                <form class="stack-form" action="/settings/notifications" method="post"><?= csrf_field() ?>
                    <label class="switch-row"><input type="checkbox" name="email_reactions" <?= $profile['email_reactions'] ? 'checked' : '' ?>><span><b>Reacții și comentarii</b><small>Când cineva interacționează cu postarea ta.</small></span></label>
                    <label class="switch-row"><input type="checkbox" name="email_messages" <?= $profile['email_messages'] ? 'checked' : '' ?>><span><b>Mesaje</b><small>Pentru mesaje noi necitite.</small></span></label>
                    <label class="switch-row"><input type="checkbox" name="email_class_updates" <?= $profile['email_class_updates'] ? 'checked' : '' ?>><span><b>Clasa mea</b><small>Teme, sarcini și anunțuri noi.</small></span></label>
                    <button class="button button-primary" type="submit">Salvează notificările</button>
                </form>
            <?php elseif ($tab === 'blocked'): ?>
                <h2>Persoane blocate</h2><p class="section-note">O persoană blocată nu îți poate scrie și nu vă mai vedeți postările.</p>
                <?php if (!$blockedUsers): ?><div class="empty-compact">Nu ai blocat nicio persoană.</div><?php endif; ?>
                <div class="blocked-list"><?php foreach ($blockedUsers as $blocked): ?><div><span class="avatar <?= avatar_class((int) $blocked['id']) ?>"><?= avatar_content($blocked) ?></span><p><b><?= e(user_name($blocked)) ?></b><small>@<?= e($blocked['username']) ?></small></p><form action="/actions/unblock" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $blocked['id'] ?>"><button class="button button-secondary" type="submit">Deblochează</button></form></div><?php endforeach; ?></div>
            <?php else: ?>
                <h2>Datele tale</h2><p class="section-note">Descarcă o copie JSON cu profilul, setările, postările, fișierele și clasele tale.</p>
                <a class="button button-secondary" href="/settings/export">Descarcă datele mele</a>
                <div class="danger-zone"><h2>Șterge definitiv contul</h2><p>Acțiunea elimină profilul, postările, mesajele și fișierele asociate. Nu poate fi anulată.</p>
                    <form class="stack-form" action="/settings/delete" method="post" data-delete-account><?= csrf_field() ?>
                        <label>Parola curentă<input name="current_password" type="password" required></label>
                        <label>Scrie <b><?= e($profile['username']) ?></b> sau <b>STERGE</b><input name="confirmation" required autocomplete="off"></label>
                        <label class="confirm-row"><input type="checkbox" required> <span>Înțeleg că datele vor fi șterse definitiv.</span></label>
                        <button class="button button-danger" type="submit">Șterge definitiv contul</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
