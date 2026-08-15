<?php

declare(strict_types=1);

function app_config(?string $key = null, mixed $default = null): mixed
{
    global $config;
    if ($key === null) {
        return $config;
    }

    $value = $config;
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return $path === '' ? '/' : $path;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string) ($_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Sesiunea formularului a expirat. Reîncarcă pagina și încearcă din nou.');
    }
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = compact('type', 'message');
}

function pull_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($flashes) ? $flashes : [];
}

function render(string $template, array $data = [], int $status = 200): never
{
    global $auth, $social, $pdo;
    http_response_code($status);
    $currentUser = $auth->user();
    $unreadNotifications = $currentUser ? $social->unreadNotificationCount((int) $currentUser['id']) : 0;
    $flashes = pull_flashes();
    extract($data, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/Views/' . $template . '.php';
    $content = (string) ob_get_clean();
    require __DIR__ . '/Views/layout.php';
    exit;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_auth(): array
{
    global $auth;
    $user = $auth->user();
    if (!$user) {
        $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? '/';
        flash('info', 'Autentifică-te pentru a continua.');
        redirect('/login');
    }
    return $user;
}

function require_moderator(): array
{
    global $auth;
    $user = require_auth();
    if (!$auth->isModerator()) {
        render('error', ['title' => 'Acces restricționat', 'message' => 'Această zonă este rezervată moderatorilor.'], 403);
    }
    return $user;
}

function initials(array $user): string
{
    $first = mb_substr((string) ($user['first_name'] ?? '?'), 0, 1);
    $last = mb_substr((string) ($user['last_name'] ?? ''), 0, 1);
    return mb_strtoupper($first . $last);
}

function user_name(array $user): string
{
    return trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
}

function time_ago(string $timestamp): string
{
    $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $timestamp, new DateTimeZone('UTC'));
    $time = $parsed ? $parsed->getTimestamp() : (strtotime($timestamp) ?: time());
    $diff = max(0, time() - $time);
    return match (true) {
        $diff < 60 => 'acum',
        $diff < 3600 => (int) floor($diff / 60) . ' min',
        $diff < 86400 => (int) floor($diff / 3600) . ' h',
        $diff < 604800 => (int) floor($diff / 86400) . ' zile',
        default => date('d.m.Y', $time),
    };
}

function avatar_class(int $id): string
{
    return 'avatar-tone-' . (($id % 6) + 1);
}

function is_active(string $path): string
{
    $current = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    return $current === $path ? 'is-active' : '';
}

function serve_media_file(string $path, string $mime): never
{
    if (!is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit;
    }
    $size = (int) filesize($path);
    $start = 0;
    $end = max(0, $size - 1);
    $status = 200;
    $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
    if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $matches)) {
        $start = $matches[1] !== '' ? max(0, (int) $matches[1]) : 0;
        $end = $matches[2] !== '' ? min($end, (int) $matches[2]) : $end;
        if ($start > $end || $start >= $size) {
            header('Content-Range: bytes */' . $size);
            http_response_code(416);
            exit;
        }
        $status = 206;
    }
    http_response_code($status);
    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=86400');
    header('Content-Length: ' . ($end - $start + 1));
    if ($status === 206) {
        header("Content-Range: bytes {$start}-{$end}/{$size}");
    }
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        http_response_code(404);
        exit;
    }
    fseek($handle, $start);
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($handle)) {
        $chunk = fread($handle, min(8192, $remaining));
        if ($chunk === false) {
            break;
        }
        echo $chunk;
        $remaining -= strlen($chunk);
        if (connection_aborted()) {
            break;
        }
    }
    fclose($handle);
    exit;
}

function delete_owned_upload(?string $path): void
{
    if (!$path || !is_file($path)) {
        return;
    }
    $root = realpath((string) app_config('uploads.directory'));
    $resolved = realpath($path);
    if ($root && $resolved && str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) {
        @unlink($resolved);
    }
}

function user_age(array $user): int
{
    $birthDate = (string) ($user['birth_date'] ?? '');
    try {
        $birth = new DateTimeImmutable($birthDate);
        return $birth->diff(new DateTimeImmutable('today'))->y;
    } catch (Throwable) {
        return 0;
    }
}

function is_school_age(array $user): bool
{
    $age = user_age($user);
    return $age >= 13 && $age <= 19;
}

function require_school_user(): array
{
    $user = require_auth();
    if (!is_school_age($user)) {
        render('error', [
            'title' => 'Clasa mea este pentru elevi',
            'message' => 'Această secțiune apare doar conturilor cu vârsta compatibilă claselor gimnaziale și liceale, până la clasa a XII-a.',
        ], 403);
    }
    return $user;
}

function profile_media_record(int $userId, string $kind, bool $includeOwnerPending = true): ?array
{
    global $pdo, $auth;
    static $cache = [];
    $viewerId = (int) ($auth->user()['id'] ?? 0);
    $cacheKey = $userId . ':' . $kind . ':' . $viewerId . ':' . (int) $includeOwnerPending;
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }
    $ownerPending = $includeOwnerPending && $viewerId === $userId ? 1 : 0;
    $statement = $pdo->prepare("SELECT * FROM profile_media
        WHERE user_id = ? AND kind = ? AND (status = 'approved' OR (? = 1 AND status = 'pending'))
        ORDER BY CASE status WHEN 'pending' THEN 0 ELSE 1 END, created_at DESC, id DESC LIMIT 1");
    $statement->execute([$userId, $kind, $ownerPending]);
    $record = $statement->fetch() ?: null;
    $cache[$cacheKey] = $record;
    return $record;
}

function avatar_content(array $user): string
{
    $userId = (int) ($user['profile_user_id'] ?? $user['actor_id'] ?? $user['user_id'] ?? $user['id'] ?? 0);
    if ($userId > 0 && ($media = profile_media_record($userId, 'avatar'))) {
        return '<img src="/profile-media?id=' . (int) $media['id'] . '" alt="" loading="lazy">';
    }
    return e(initials($user));
}

function profile_cover_record(int $userId): ?array
{
    return profile_media_record($userId, 'cover');
}

function normalize_moldova_city(string $city): string
{
    $city = trim(preg_replace('/\s+/u', ' ', $city) ?? $city);
    if ($city === '') {
        return '';
    }
    $key = mb_strtolower($city);
    $key = strtr($key, ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);
    $canonical = [
        'chisinau' => 'Chișinău', 'balti' => 'Bălți', 'cahul' => 'Cahul', 'orhei' => 'Orhei',
        'ungheni' => 'Ungheni', 'soroca' => 'Soroca', 'edinet' => 'Edineț', 'briceni' => 'Briceni',
        'falesti' => 'Fălești', 'straseni' => 'Strășeni', 'hincesti' => 'Hîncești',
        'causeni' => 'Căușeni', 'stefan voda' => 'Ștefan Vodă', 'comrat' => 'Comrat',
        'tiraspol' => 'Tiraspol', 'tighina' => 'Tighina', 'bender' => 'Tighina',
    ];
    return $canonical[$key] ?? mb_convert_case($city, MB_CASE_TITLE, 'UTF-8');
}
