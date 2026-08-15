<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$isFeedPage = $currentUser && $currentPath === '/';
?>
<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#11182a">
    <meta name="description" content="Moldova Faces — comunitatea online pentru oamenii din Republica Moldova și diaspora cu număr moldovenesc.">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Moldova Faces — Oamenii noștri. Din nou împreună.">
    <meta property="og:description" content="Comunitatea online pentru oamenii din Republica Moldova și diaspora +373.">
    <meta property="og:image" content="<?= e(app_config('app.url') . '/assets/og-social.png') ?>">
    <meta property="og:image:alt" content="Moldova Faces — oameni conectați într-o comunitate locală">
    <meta name="twitter:card" content="summary_large_image">
    <title><?= e(($title ?? 'Acasă') . ' · ' . app_config('app.name')) ?></title>
    <link rel="stylesheet" href="/assets/app.css?v=8">
    <script src="/assets/app.js?v=8" defer></script>
</head>
<body class="<?= $currentUser ? 'is-authenticated' : 'is-guest' ?><?= $isFeedPage ? ' is-feed-page' : '' ?>">
<header class="site-header">
    <div class="header-inner">
        <?php if ($currentUser): ?>
            <a class="brand auth-brand" href="/" aria-label="Faces — Acasă">
                <span class="auth-brand-mark" aria-hidden="true">F</span>
                <span class="auth-brand-word"><b>faces</b><small>aproape de ai tăi</small></span>
            </a>
            <form class="header-search" action="/explore" method="get" role="search" data-global-search-form>
                <button class="header-search-submit" type="submit" aria-label="Caută"></button>
                <input name="q" type="search" value="<?= $currentPath === '/explore' ? e((string) ($_GET['q'] ?? '')) : '' ?>" placeholder="Caută" aria-label="Caută oameni sau localități" aria-keyshortcuts="Control+K Meta+K /" autocomplete="off" data-global-search>
            </form>
            <nav class="header-actions" aria-label="Navigare principală">
                <a class="header-action <?= is_active('/messages') ?>" href="/messages" aria-label="Mesaje" title="Mesaje">
                    <span class="header-action-icon" aria-hidden="true">✉</span><span class="sr-only">Mesaje</span>
                </a>
                <a class="header-action <?= is_active('/notifications') ?>" href="/notifications" aria-label="Notificări" title="Notificări">
                    <span class="header-action-icon header-action-bell" aria-hidden="true">♢</span><span class="sr-only">Notificări</span><?php if ($unreadNotifications): ?><b class="badge"><?= min(99, $unreadNotifications) ?></b><?php endif; ?>
                </a>
                <div class="account-menu">
                    <button type="button" class="account-trigger" data-menu-toggle aria-expanded="false" aria-haspopup="menu" aria-label="Deschide meniul contului">
                        <span class="avatar avatar-sm <?= avatar_class((int) $currentUser['id']) ?>"><?= avatar_content($currentUser) ?></span><span class="account-chevron" aria-hidden="true">⌄</span>
                    </button>
                    <div class="account-dropdown" data-menu>
                        <a class="account-summary" href="/profile?u=<?= rawurlencode($currentUser['username']) ?>">
                            <span class="avatar <?= avatar_class((int) $currentUser['id']) ?>"><?= avatar_content($currentUser) ?></span>
                            <span><b><?= e(user_name($currentUser)) ?></b><small>@<?= e($currentUser['username']) ?></small></span>
                        </a>
                        <?php if (is_school_age($currentUser)): ?><a href="/classes">Clasa mea</a><?php endif; ?>
                        <a href="/media-library">Foto și video</a>
                        <a href="/settings">Setările contului</a>
                        <?php if ($auth->isModerator()): ?><a href="/moderation">Centrul de moderare</a><?php endif; ?>
                        <form action="/logout" method="post"><?= csrf_field() ?><button type="submit">Ieșire din cont</button></form>
                    </div>
                </div>
            </nav>
        <?php else: ?>
            <a class="brand" href="/" aria-label="Moldova Faces — Acasă">
                <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
                <span><b>Moldova</b>Faces<small>Oamenii noștri. Din nou împreună.</small></span>
            </a>
            <nav class="guest-nav" aria-label="Acces cont">
                <a href="/login">Intră în cont</a>
                <a class="button button-light" href="/register">Creează cont</a>
                <span class="language">RO <i>•</i> RU</span>
            </nav>
        <?php endif; ?>
    </div>
</header>

<?php if ($flashes): ?>
    <div class="flash-stack" role="status" aria-live="polite">
        <?php foreach ($flashes as $flash): ?>
            <div class="flash flash-<?= e($flash['type']) ?>"><span><?= e($flash['message']) ?></span><button type="button" data-dismiss aria-label="Închide">×</button></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<main><?= $content ?></main>

<?php if ($currentUser): ?>
    <nav class="mobile-nav" aria-label="Navigare mobilă">
        <a class="<?= is_active('/') ?>" href="/"><span>⌂</span>Noutăți</a>
        <a class="<?= is_active('/explore') ?>" href="/explore"><span>♙</span>Oameni</a>
        <?php if (is_school_age($currentUser)): ?><a class="mobile-compose <?= is_active('/classes') ?>" href="/classes"><span>⌁</span>Clasa mea</a><?php else: ?><a class="mobile-compose" href="/media-library"><span>▧</span>Galerie</a><?php endif; ?>
        <a class="<?= is_active('/messages') ?>" href="/messages"><span>✉</span>Mesaje</a>
        <a href="/profile?u=<?= rawurlencode($currentUser['username']) ?>"><span class="avatar avatar-xs <?= avatar_class((int) $currentUser['id']) ?>"><?= avatar_content($currentUser) ?></span>Profil</a>
    </nav>
<?php endif; ?>

<footer class="site-footer">
    <div><b>© <?= date('Y') ?> <?= e(app_config('app.name')) ?></b> · Toate drepturile rezervate.</div>
    <nav><a href="/creator-guide">Ghid de publicare</a><a href="/rules">Reguli</a><a href="/privacy">Confidențialitate</a><a href="/safety">Siguranță</a><a href="/copyright">Drepturi de autor</a></nav>
</footer>
</body>
</html>
