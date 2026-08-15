<?php
$countsByCity = [];
foreach ($cityStats as $stat) {
    $countsByCity[mb_strtolower((string) $stat['city'])] = (int) $stat['people_count'];
}
$mapCities = [
    ['Briceni', 77, 49], ['Edineț', 108, 78], ['Soroca', 197, 79], ['Bălți', 164, 139],
    ['Fălești', 144, 166], ['Ungheni', 152, 221], ['Orhei', 245, 196], ['Strășeni', 225, 232],
    ['Chișinău', 245, 251], ['Hîncești', 223, 279], ['Tighina', 303, 279], ['Tiraspol', 318, 266],
    ['Căușeni', 297, 307], ['Ștefan Vodă', 320, 327], ['Comrat', 229, 358], ['Cahul', 187, 418],
];
$queryParams = array_filter(['q' => $query, 'gender' => $gender], static fn ($value): bool => $value !== '');
?>
<div class="page-wrap explore-page">
    <header class="page-hero compact-hero people-hero">
        <span class="eyebrow">COMUNITATEA MOLDOVEI</span><h1>Oameni noi în comunitate</h1><p>Alege un oraș pe hartă sau caută după nume. Persoanele cu prieteni comuni apar primele.</p>
        <form action="/explore" method="get" class="people-search"><span>⌕</span><input name="q" value="<?= e($query) ?>" placeholder="Ex: Maria, fotograf, liceu…"><select name="city" aria-label="Localitate"><option value="">Toată Moldova</option><?php foreach ($cityStats as $stat): ?><option value="<?= e($stat['city']) ?>" <?= mb_strtolower($city) === mb_strtolower((string) $stat['city']) ? 'selected' : '' ?>><?= e($stat['city']) ?> (<?= (int) $stat['people_count'] ?>)</option><?php endforeach; ?></select><?php if ($gender): ?><input type="hidden" name="gender" value="<?= e($gender) ?>"><?php endif; ?><button class="button button-primary">Filtrează</button></form>
        <nav class="classic-filters" aria-label="Filtre persoane">
            <?php $base = array_filter(['q' => $query, 'city' => $city], static fn ($v) => $v !== ''); ?>
            <a class="<?= $gender === '' ? 'is-active' : '' ?>" href="/explore<?= $base ? '?' . http_build_query($base) : '' ?>">Toți oamenii</a>
            <a class="<?= $gender === 'female' ? 'is-active' : '' ?>" href="/explore?<?= http_build_query($base + ['gender' => 'female']) ?>">Fete</a>
            <a class="<?= $gender === 'male' ? 'is-active' : '' ?>" href="/explore?<?= http_build_query($base + ['gender' => 'male']) ?>">Băieți</a>
        </nav>
    </header>

    <section class="moldova-map-card card">
        <div class="map-copy"><span class="eyebrow">ALEGE LOCALITATEA</span><h2><?= $city ? 'Persoane din ' . e($city) : 'Harta comunității' ?></h2><p>Fiecare oraș este clicabil. Filtrul folosește localitatea exactă din profil, așa că un cont din Cahul apare la alegerea orașului Cahul.</p><?php if ($city): ?><a class="button button-secondary" href="/explore<?= $queryParams ? '?' . http_build_query($queryParams) : '' ?>">× Elimină filtrul <?= e($city) ?></a><?php endif; ?><small>Contur cartografic: Natural Earth, domeniu public.</small></div>
        <div class="moldova-map-wrap">
            <svg class="moldova-map" viewBox="0 0 400 520" role="img" aria-labelledby="map-title map-description">
                <title id="map-title">Harta clicabilă a Republicii Moldova</title><desc id="map-description">Selectează un oraș pentru a filtra persoanele din comunitate.</desc>
                <defs><linearGradient id="mapFill" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#e8f0ff"/><stop offset="1" stop-color="#c9dafd"/></linearGradient><filter id="mapShadow"><feDropShadow dx="0" dy="10" stdDeviation="12" flood-color="#17336d" flood-opacity=".16"/></filter></defs>
                <path class="country-shape" filter="url(#mapShadow)" d="M 45.7 69.4 L 67.2 47.3 L 127 32.4 L 193.4 79.2 L 230.4 84.8 L 271 125.1 L 264.6 176 L 297.4 200.5 L 310.4 263.2 L 341.8 301.3 L 335.4 323.7 L 352.2 338.9 L 328.4 350 L 275.4 345.6 L 266.5 324.8 L 247.7 336.8 L 254 363.7 L 229.4 411.5 L 213.7 463 L 191 479.3 L 174.9 410.8 L 184.4 346.8 L 181.5 280.9 L 129.6 191.7 L 101 128.5 L 73.2 84 L 45.7 69.4 Z"/>
                <?php foreach ($mapCities as [$mapCity, $x, $y]): $count = $countsByCity[mb_strtolower($mapCity)] ?? 0; $params = $queryParams + ['city' => $mapCity]; ?>
                    <a class="map-city <?= mb_strtolower($city) === mb_strtolower($mapCity) ? 'is-active' : '' ?>" href="/explore?<?= e(http_build_query($params)) ?>" aria-label="<?= e($mapCity) ?>, <?= $count ?> membri"><circle cx="<?= $x ?>" cy="<?= $y ?>" r="<?= $mapCity === 'Chișinău' ? 7 : 5 ?>"/><text x="<?= $x + 9 ?>" y="<?= $y + 4 ?>"><?= e($mapCity) ?></text><?php if ($count): ?><text class="map-count" x="<?= $x + 9 ?>" y="<?= $y + 15 ?>"><?= $count ?> <?= $count === 1 ? 'membru' : 'membri' ?></text><?php endif; ?></a>
                <?php endforeach; ?>
            </svg>
        </div>
    </section>

    <div class="people-section-heading"><h2><?= $city ? 'Oameni din ' . e($city) : ($query ? 'Rezultate pentru „' . e($query) . '”' : 'Cunoștințe recomandate') ?></h2><span><?= count($people) ?> rezultate</span></div>
    <?php if (!$people): ?><section class="empty-state card"><span>⌖</span><h2>Nicio persoană găsită</h2><p>Încearcă alt oraș sau elimină filtrele.</p></section><?php endif; ?>
    <section class="people-grid">
        <?php foreach ($people as $person): ?>
            <article class="person-card card">
                <div class="person-cover cover-tone-<?= (($person['id'] % 4) + 1) ?>"><?php if ($cover = profile_media_record((int) $person['id'], 'cover', false)): ?><img src="/profile-media?id=<?= (int) $cover['id'] ?>" alt="" loading="lazy"><?php endif; ?></div>
                <a class="avatar avatar-xl <?= avatar_class((int) $person['id']) ?>" href="/profile?u=<?= rawurlencode($person['username']) ?>"><?= avatar_content($person) ?></a>
                <h3><a href="/profile?u=<?= rawurlencode($person['username']) ?>"><?= e(user_name($person)) ?></a></h3><p>@<?= e($person['username']) ?></p>
                <span class="location">⌖ <?= e($person['city']) ?></span>
                <div class="person-signals"><span>★ <?= (int) $person['received_stars'] ?></span><?php if ((int) $person['mutual_friends']): ?><b><?= (int) $person['mutual_friends'] ?> <?= (int) $person['mutual_friends'] === 1 ? 'prieten comun' : 'prieteni comuni' ?></b><?php elseif ((int) $person['same_city']): ?><b>Din localitatea ta</b><?php else: ?><b>Persoană nouă</b><?php endif; ?></div>
                <small><?= e(mb_strimwidth($person['bio'], 0, 90, '…')) ?></small>
                <?php if (!$person['friendship_status']): ?>
                    <form action="/actions/friend" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>"><button class="button button-secondary button-block">＋ Adaugă drept cunoștință</button></form>
                <?php elseif ($person['friendship_status'] === 'pending' && (int) $person['friendship_requester'] !== (int) $currentUser['id']): ?>
                    <form action="/actions/friend/respond" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>"><input type="hidden" name="decision" value="accept"><button class="button button-primary button-block">✓ Acceptă cererea</button></form>
                <?php else: ?><span class="relationship-status">✓ <?= $person['friendship_status'] === 'accepted' ? 'Sunteți conectați' : 'Cerere trimisă' ?></span><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="explore-stars card">
        <div class="card-heading"><h2><span>★</span> Topul comunității</h2><small>Clasament după stelele primite de profil</small></div>
        <div class="top-people-grid"><?php foreach ($stars as $index => $star): ?><a href="/profile?u=<?= rawurlencode($star['username']) ?>"><i><?= $index + 1 ?></i><span class="avatar avatar-lg <?= avatar_class((int) $star['id']) ?>"><?= avatar_content($star) ?></span><b><?= e(user_name($star)) ?></b><small><?= e($star['city']) ?></small><em>★ <?= (int) $star['stars'] ?></em></a><?php endforeach; ?></div>
    </section>
</div>
