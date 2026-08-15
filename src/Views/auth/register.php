<?php
$errors = $_SESSION['_form_errors'] ?? [];
$old = $_SESSION['_old'] ?? [];
unset($_SESSION['_form_errors'], $_SESSION['_old']);
?>
<div class="register-page">
    <section class="register-intro">
        <span class="eyebrow"><i></i> MOLDOVA FACES</span>
        <h1>Profilul tău.<br><em>Oamenii tăi.</em></h1>
        <p>Alătură-te unei comunități locale, construite în jurul oamenilor reali și al conversațiilor curate.</p>
        <ol class="register-steps">
            <li class="is-active"><b>1</b><span><strong>Datele tale</strong><small>Creează profilul de bază</small></span></li>
            <li class="is-active"><b>2</b><span><strong>Confirmă Moldova</strong><small>Prin IP sau număr +373</small></span></li>
            <li><b>3</b><span><strong>Descoperă oameni</strong><small>Începe să construiești cercul tău</small></span></li>
        </ol>
        <div class="country-status <?= $isMoldovanIp ? 'is-verified' : '' ?>">
            <span><?= $isMoldovanIp ? '✓' : '+373' ?></span>
            <p><b><?= $isMoldovanIp ? 'Conexiune din Moldova confirmată' : 'Ești în afara Moldovei?' ?></b><small><?= $isMoldovanIp ? 'Poți crea contul fără verificare SMS.' : 'Folosește un număr mobil moldovenesc.' ?></small></p>
        </div>
    </section>
    <section class="register-card card">
        <div class="register-heading"><div><span>ÎNREGISTRARE</span><h2>Creează-ți profilul</h2><p>Durează mai puțin de două minute.</p></div><small>Ai cont? <a href="/login">Intră aici</a></small></div>
        <?php if ($errors): ?><div class="form-errors"><b>Verifică următoarele:</b><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form action="/register" method="post" class="register-form" data-register-form>
            <?= csrf_field() ?>
            <div class="form-grid">
                <label>Prenume<input name="first_name" value="<?= e($old['first_name'] ?? '') ?>" maxlength="50" required placeholder="Ana"></label>
                <label>Nume<input name="last_name" value="<?= e($old['last_name'] ?? '') ?>" maxlength="50" placeholder="Rusu"></label>
                <label>Nume de utilizator<span class="prefixed-input"><i>@</i><input name="username" value="<?= e($old['username'] ?? '') ?>" pattern="[a-zA-Z0-9._]{3,30}" required placeholder="ana.rusu"></span></label>
                <label>Email<input type="email" name="email" value="<?= e($old['email'] ?? '') ?>" required placeholder="ana@email.md"></label>
                <label>Data nașterii<input type="date" name="birth_date" value="<?= e($old['birth_date'] ?? '') ?>" required><small>„Clasa mea” este disponibilă automat numai conturilor de 13–19 ani.</small></label>
                <label>Localitate<input name="city" value="<?= e($old['city'] ?? 'Chișinău') ?>" maxlength="80" list="moldova-cities" required><datalist id="moldova-cities"><option>Chișinău</option><option>Bălți</option><option>Cahul</option><option>Orhei</option><option>Ungheni</option><option>Soroca</option><option>Comrat</option><option>Edineț</option></datalist></label>
            </div>
            <fieldset class="gender-field"><legend>Cum vrei să apari în căutare?</legend><label><input type="radio" name="gender" value="female" <?= ($old['gender'] ?? '') === 'female' ? 'checked' : '' ?> required><span>Femeie</span></label><label><input type="radio" name="gender" value="male" <?= ($old['gender'] ?? '') === 'male' ? 'checked' : '' ?>><span>Bărbat</span></label><label><input type="radio" name="gender" value="other" <?= ($old['gender'] ?? 'other') === 'other' ? 'checked' : '' ?>><span>Nu specific</span></label></fieldset>

            <?php if (!$isMoldovanIp): ?>
                <div class="phone-verification <?= $verifiedPhone ? 'is-verified' : '' ?>" data-phone-verification>
                    <div class="verification-title"><span>MD</span><p><b>Verifică un număr moldovenesc</b><small>Necesar când te înregistrezi din afara țării.</small></p></div>
                    <div class="phone-request-row"><span class="country-prefix">🇲🇩 +373</span><input data-phone-input inputmode="tel" placeholder="69 123 456" value="<?= e($verifiedPhone ? substr($verifiedPhone, 4) : '') ?>" <?= $verifiedPhone ? 'disabled' : '' ?>><button class="button button-secondary" type="button" data-otp-request <?= $verifiedPhone ? 'disabled' : '' ?>>Trimite cod</button></div>
                    <div class="otp-row" data-otp-row hidden><input data-otp-input inputmode="numeric" maxlength="6" placeholder="Cod de 6 cifre"><button class="button button-primary" type="button" data-otp-verify>Confirmă</button></div>
                    <p class="verification-message" data-otp-message><?= $verifiedPhone ? '✓ Număr verificat: ' . e($verifiedPhone) : '' ?></p>
                </div>
            <?php endif; ?>

            <label class="full-field">Parolă<span class="password-field"><input type="password" name="password" minlength="10" required autocomplete="new-password" placeholder="Minimum 10 caractere"><button type="button" data-password-toggle aria-label="Arată parola">○</button></span><small>Folosește o combinație de litere, cifre și simboluri.</small></label>
            <label class="checkbox-label"><input type="checkbox" name="terms" value="1" <?= isset($old['terms']) ? 'checked' : '' ?> required><span>Sunt de acord cu <a href="/rules">Regulile comunității</a> și <a href="/privacy">Politica de confidențialitate</a>.</span></label>
            <button class="button button-accent button-lg button-block" type="submit">Creează profilul meu <span>→</span></button>
            <p class="form-safety">♢ Datele tale sunt protejate și nu vindem informații personale.</p>
        </form>
    </section>
</div>
