<div class="auth-page">
    <section class="auth-aside">
        <span class="eyebrow"><i></i> COMUNITATEA MOLDOVEI</span>
        <h1>Bine ai revenit<br><em>printre ai tăi.</em></h1>
        <p>Prietenii, locurile și poveștile care contează sunt aici.</p>
        <div class="auth-quote"><span>“</span><p>Un loc simplu și curat unde regăsești oamenii Moldovei.</p></div>
    </section>
    <section class="auth-card card">
        <span class="auth-icon">MF</span><h2>Intră în cont</h2><p>Folosește emailul sau numele de utilizator.</p>
        <form action="/login" method="post" class="stack-form">
            <?= csrf_field() ?>
            <label>Email sau utilizator<input name="login" autocomplete="username" required autofocus placeholder="exemplu@email.md"></label>
            <label>Parolă<span class="password-field"><input type="password" name="password" autocomplete="current-password" required placeholder="Parola ta"><button type="button" data-password-toggle aria-label="Arată parola">○</button></span></label>
            <button class="button button-primary button-block" type="submit">Intră în comunitate</button>
        </form>
        <?php if (app_config('app.env') === 'local' && app_config('app.seed_demo')): ?>
            <div class="demo-access"><b>Acces demonstrativ</b><code>admin@faces.local</code><code>Demo1234!</code></div>
        <?php endif; ?>
        <div class="auth-switch">Nu ai încă un profil? <a href="/register">Creează unul</a></div>
    </section>
</div>

