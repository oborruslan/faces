<?php

declare(strict_types=1);

$services = require dirname(__DIR__) . '/src/bootstrap.php';
extract($services);

$path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

require dirname(__DIR__) . '/src/feature_routes.php';

if ($path === '/media' && $method === 'GET') {
    $mediaId = (int) ($_GET['id'] ?? 0);
    $statement = $pdo->prepare('SELECT pm.*, p.user_id, p.status AS post_status FROM post_media pm JOIN posts p ON p.id = pm.post_id WHERE pm.id = ?');
    $statement->execute([$mediaId]);
    $media = $statement->fetch();
    $viewer = $auth->user();
    $canView = $media && ($media['status'] === 'approved'
        || ((int) ($viewer['id'] ?? 0) === (int) $media['user_id'])
        || $auth->isModerator());
    if (!$canView || !$media['storage_path'] || !is_file($media['storage_path'])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $media['mime']);
    header('Content-Length: ' . filesize($media['storage_path']));
    header('Cache-Control: private, max-age=86400');
    readfile($media['storage_path']);
    exit;
}

if ($path === '/' && $method === 'GET') {
    if ($auth->user()) {
        $user = $auth->user();
        render('feed', [
            'title' => 'Noutăți',
            'posts' => $social->feed((int) $user['id']),
            'stars' => $social->stars(7),
            'stats' => $social->dashboardStats(),
            'suggestions' => array_slice($social->people((int) $user['id']), 0, 5),
        ]);
    }

    render('landing', [
        'title' => 'Oamenii Moldovei, din nou împreună',
        'stats' => $social->dashboardStats(),
        'stars' => $social->stars(8),
        'countryCode' => $geo->countryCode(),
        'isMoldovanIp' => $geo->isMoldovanIp(),
    ]);
}

if ($path === '/login' && $method === 'GET') {
    if ($auth->user()) {
        redirect('/');
    }
    render('auth/login', ['title' => 'Autentificare']);
}

if ($path === '/login' && $method === 'POST') {
    verify_csrf();
    $login = trim((string) ($_POST['login'] ?? ''));
    if (!$auth->attempt($login, (string) ($_POST['password'] ?? ''))) {
        flash('error', 'Utilizatorul sau parola nu sunt corecte.');
        redirect('/login');
    }
    $intended = (string) ($_SESSION['_intended'] ?? '/');
    unset($_SESSION['_intended']);
    redirect(str_starts_with($intended, '/') ? $intended : '/');
}

if ($path === '/logout' && $method === 'POST') {
    verify_csrf();
    $auth->logout();
    redirect('/');
}

if ($path === '/register' && $method === 'GET') {
    if ($auth->user()) {
        redirect('/');
    }
    render('auth/register', [
        'title' => 'Creează cont',
        'countryCode' => $geo->countryCode(),
        'isMoldovanIp' => $geo->isMoldovanIp(),
        'verifiedPhone' => $_SESSION['verified_md_phone'] ?? null,
    ]);
}

if ($path === '/otp/request' && $method === 'POST') {
    verify_csrf();
    $phone = $geo->normalizeMoldovanPhone((string) ($_POST['phone'] ?? ''));
    if (!$phone) {
        json_response(['ok' => false, 'message' => 'Introdu un număr mobil moldovenesc valid: +373 6x sau 7x.'], 422);
    }

    $ipHash = $geo->hashIp();
    $rate = $pdo->prepare("SELECT COUNT(*) FROM phone_verifications WHERE request_ip_hash = ? AND created_at >= datetime('now', '-15 minutes')");
    $rate->execute([$ipHash]);
    if ((int) $rate->fetchColumn() >= 5) {
        json_response(['ok' => false, 'message' => 'Prea multe încercări. Reîncearcă peste 15 minute.'], 429);
    }

    $code = (string) random_int(100000, 999999);
    $statement = $pdo->prepare("INSERT INTO phone_verifications (phone, code_hash, expires_at, request_ip_hash)
        VALUES (?, ?, datetime('now', '+10 minutes'), ?)");
    $statement->execute([$phone, password_hash($code, PASSWORD_DEFAULT), $ipHash]);

    $smsSent = false;
    if ($config['sms']['endpoint']) {
        $payload = json_encode([
            'to' => $phone,
            'message' => "Codul tău Moldova Faces este {$code}. Expiră în 10 minute.",
            'sender' => $config['sms']['sender'],
        ], JSON_UNESCAPED_UNICODE);
        $headers = "Content-Type: application/json\r\n";
        if ($config['sms']['token']) {
            $headers .= 'Authorization: Bearer ' . $config['sms']['token'] . "\r\n";
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST', 'header' => $headers, 'content' => $payload, 'timeout' => 8, 'ignore_errors' => true,
        ]]);
        $smsSent = @file_get_contents($config['sms']['endpoint'], false, $context) !== false;
    }

    $response = ['ok' => true, 'message' => $smsSent ? 'Codul a fost trimis prin SMS.' : 'Codul a fost generat.'];
    if ($config['app']['env'] === 'local' && !$smsSent) {
        $response['debug_code'] = $code;
        $response['message'] = 'Mod local: folosește codul afișat mai jos.';
    } elseif (!$smsSent) {
        json_response(['ok' => false, 'message' => 'Serviciul SMS nu este disponibil momentan.'], 503);
    }
    json_response($response);
}

if ($path === '/otp/verify' && $method === 'POST') {
    verify_csrf();
    $phone = $geo->normalizeMoldovanPhone((string) ($_POST['phone'] ?? ''));
    $code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
    if (!$phone || strlen($code) !== 6) {
        json_response(['ok' => false, 'message' => 'Numărul sau codul nu este valid.'], 422);
    }

    $statement = $pdo->prepare("SELECT * FROM phone_verifications
        WHERE phone = ? AND verified_at IS NULL AND expires_at > CURRENT_TIMESTAMP
        ORDER BY id DESC LIMIT 1");
    $statement->execute([$phone]);
    $verification = $statement->fetch();
    if (!$verification || (int) $verification['attempts'] >= 5 || !password_verify($code, $verification['code_hash'])) {
        if ($verification) {
            $pdo->prepare('UPDATE phone_verifications SET attempts = attempts + 1 WHERE id = ?')->execute([$verification['id']]);
        }
        json_response(['ok' => false, 'message' => 'Codul este greșit sau a expirat.'], 422);
    }

    $pdo->prepare('UPDATE phone_verifications SET verified_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$verification['id']]);
    $_SESSION['verified_md_phone'] = $phone;
    json_response(['ok' => true, 'message' => 'Numărul a fost verificat. Poți crea contul.']);
}

if ($path === '/register' && $method === 'POST') {
    verify_csrf();
    $username = strtolower(trim((string) ($_POST['username'] ?? '')));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $firstName = trim((string) ($_POST['first_name'] ?? ''));
    $lastName = trim((string) ($_POST['last_name'] ?? ''));
    $birthDate = trim((string) ($_POST['birth_date'] ?? ''));
    $city = normalize_moldova_city((string) ($_POST['city'] ?? ''));
    $gender = (string) ($_POST['gender'] ?? 'other');
    $password = (string) ($_POST['password'] ?? '');
    $acceptedTerms = isset($_POST['terms']);
    $verifiedPhone = $_SESSION['verified_md_phone'] ?? null;

    $errors = [];
    if (!preg_match('/^[a-z0-9._]{3,30}$/', $username)) {
        $errors[] = 'Utilizatorul trebuie să aibă 3–30 caractere: litere, cifre, punct sau underscore.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Adresa de email nu este validă.';
    }
    if (mb_strlen($firstName) < 2 || mb_strlen($firstName) > 50 || mb_strlen($lastName) > 50) {
        $errors[] = 'Completează un nume valid.';
    }
    if (!in_array($gender, ['female', 'male', 'other'], true)) {
        $errors[] = 'Selectează o opțiune validă pentru profil.';
    }
    $birth = DateTimeImmutable::createFromFormat('Y-m-d', $birthDate);
    $age = $birth ? $birth->diff(new DateTimeImmutable('today'))->y : 0;
    if (!$birth || $age < $config['registration']['minimum_age'] || $age > 110) {
        $errors[] = 'Trebuie să ai cel puțin ' . $config['registration']['minimum_age'] . ' ani.';
    }
    if (mb_strlen($city) < 2 || mb_strlen($city) > 80) {
        $errors[] = 'Selectează sau scrie localitatea.';
    }
    if (strlen($password) < 10) {
        $errors[] = 'Parola trebuie să aibă minimum 10 caractere.';
    }
    if (!$acceptedTerms) {
        $errors[] = 'Trebuie să accepți regulile comunității.';
    }
    if (!$geo->isMoldovanIp() && !$verifiedPhone) {
        $errors[] = 'În afara Moldovei, înregistrarea necesită un număr +373 verificat.';
    }

    if ($errors) {
        $_SESSION['_form_errors'] = $errors;
        $_SESSION['_old'] = array_diff_key($_POST, ['password' => true, '_token' => true]);
        redirect('/register');
    }

    try {
        $statement = $pdo->prepare("INSERT INTO users
            (username, email, phone, password_hash, first_name, last_name, gender, birth_date, city, signup_method, registration_country, registration_ip_hash, verified_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
        $signupMethod = $geo->isMoldovanIp() ? 'md_ip' : 'md_phone';
        $statement->execute([
            $username, $email, $verifiedPhone, password_hash($password, PASSWORD_DEFAULT), $firstName, $lastName,
            $gender, $birthDate, $city, $signupMethod, $geo->countryCode() ?: 'UNKNOWN', $geo->hashIp(),
        ]);
        $userId = (int) $pdo->lastInsertId();
        unset($_SESSION['verified_md_phone'], $_SESSION['_old'], $_SESSION['_form_errors']);
        $auth->login($userId);
        flash('success', 'Bine ai venit! Contul tău a fost creat.');
        redirect('/');
    } catch (PDOException $exception) {
        $_SESSION['_form_errors'] = ['Emailul, numărul sau numele de utilizator este deja folosit.'];
        $_SESSION['_old'] = array_diff_key($_POST, ['password' => true, '_token' => true]);
        redirect('/register');
    }
}

if ($path === '/explore' && $method === 'GET') {
    $user = require_auth();
    $query = trim((string) ($_GET['q'] ?? ''));
    $gender = in_array($_GET['gender'] ?? '', ['female', 'male'], true) ? $_GET['gender'] : '';
    $city = mb_substr(normalize_moldova_city((string) ($_GET['city'] ?? '')), 0, 80);
    render('explore', [
        'title' => 'Descoperă oameni',
        'query' => $query,
        'gender' => $gender,
        'city' => $city,
        'cityStats' => $social->cityStats(),
        'people' => $social->people((int) $user['id'], $query, 40, $gender, $city),
        'stars' => $social->stars(10),
    ]);
}

if ($path === '/profile' && $method === 'GET') {
    $viewer = require_auth();
    $username = trim((string) ($_GET['u'] ?? $viewer['username']));
    $profile = $social->profileByUsername($username, (int) $viewer['id']);
    if (!$profile) {
        render('error', ['title' => 'Profil inexistent', 'message' => 'Persoana căutată nu a fost găsită.'], 404);
    }
    $profileTab = in_array($_GET['tab'] ?? '', ['posts', 'about', 'friends', 'photos'], true) ? $_GET['tab'] : 'posts';
    $profileMediaItems = $social->profileMedia((int) $profile['id'], (int) $viewer['id']);
    $currentAvatar = profile_media_record((int) $profile['id'], 'avatar');
    $currentCover = profile_cover_record((int) $profile['id']);
    $profile['media_count'] = count($profileMediaItems) + ($currentAvatar ? 1 : 0);
    render('profile', [
        'title' => user_name($profile),
        'profile' => $profile,
        'profileTab' => $profileTab,
        'posts' => $social->profilePosts((int) $profile['id'], (int) $viewer['id']),
        'friends' => $social->profileFriends((int) $profile['id']),
        'profileMediaItems' => $profileMediaItems,
        'currentAvatar' => $currentAvatar,
        'currentCover' => $currentCover,
    ]);
}

if ($path === '/settings' && $method === 'GET') {
    $user = require_auth();
    render('settings', ['title' => 'Setările profilului', 'profile' => $user]);
}

if ($path === '/settings' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $first = trim((string) ($_POST['first_name'] ?? ''));
    $last = trim((string) ($_POST['last_name'] ?? ''));
    $city = trim((string) ($_POST['city'] ?? ''));
    $bio = trim((string) ($_POST['bio'] ?? ''));
    if (mb_strlen($first) < 2 || mb_strlen($first) > 50 || mb_strlen($last) > 50 || mb_strlen($city) < 2 || mb_strlen($city) > 80 || mb_strlen($bio) > 500) {
        flash('error', 'Verifică lungimea informațiilor introduse.');
        redirect('/settings');
    }
    $pdo->prepare('UPDATE users SET first_name = ?, last_name = ?, city = ?, bio = ? WHERE id = ?')
        ->execute([$first, $last, $city, $bio, $user['id']]);
    flash('success', 'Profilul a fost actualizat.');
    redirect('/profile?u=' . rawurlencode($user['username']));
}

if ($path === '/notifications' && $method === 'GET') {
    $user = require_auth();
    $pdo->prepare('UPDATE notifications SET read_at = CURRENT_TIMESTAMP WHERE user_id = ? AND read_at IS NULL')->execute([$user['id']]);
    render('notifications', ['title' => 'Notificări', 'notifications' => $social->notificationList((int) $user['id'])]);
}

if ($path === '/messages' && $method === 'GET') {
    $user = require_auth();
    $otherId = (int) ($_GET['with'] ?? 0);
    $other = null;
    $thread = [];
    if ($otherId > 0 && $otherId !== (int) $user['id']) {
        $statement = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $statement->execute([$otherId]);
        $other = $statement->fetch() ?: null;
        if ($other) {
            $thread = $social->thread((int) $user['id'], $otherId);
            $pdo->prepare('UPDATE messages SET read_at = CURRENT_TIMESTAMP WHERE recipient_id = ? AND sender_id = ? AND read_at IS NULL')
                ->execute([$user['id'], $otherId]);
        }
    }
    render('messages', [
        'title' => 'Mesaje',
        'conversations' => $social->conversations((int) $user['id']),
        'other' => $other,
        'thread' => $thread,
    ]);
}

if ($path === '/moderation' && $method === 'GET') {
    require_moderator();
    render('moderation', ['title' => 'Moderare', 'queue' => $social->moderationQueue()]);
}

if ($path === '/actions/post' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $body = trim((string) ($_POST['body'] ?? ''));
    $privacy = in_array($_POST['privacy'] ?? '', ['public', 'friends'], true) ? $_POST['privacy'] : 'public';
    $file = $_FILES['image'] ?? null;
    $hasUpload = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($body === '' && !$hasUpload) {
        flash('error', 'Scrie un mesaj sau alege o fotografie.');
        redirect('/');
    }
    if (mb_strlen($body) > 3000) {
        flash('error', 'Mesajul poate avea maximum 3.000 de caractere.');
        redirect('/');
    }

    $textDecision = $moderation->text($body);
    $imageMeta = null;
    $imageDecision = null;
    $storedPath = null;
    if ($hasUpload) {
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int) $file['size'] > $config['uploads']['max_bytes']) {
            flash('error', 'Fotografia nu a putut fi încărcată sau depășește 8 MB.');
            redirect('/');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file['tmp_name']);
        $dimensions = @getimagesize($file['tmp_name']);
        if (!in_array($mime, $config['uploads']['allowed_mime'], true) || !$dimensions) {
            flash('error', 'Acceptăm doar imagini JPG, PNG sau WebP valide.');
            redirect('/');
        }
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $storedPath = $config['uploads']['directory'] . '/' . bin2hex(random_bytes(20)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $storedPath)) {
            flash('error', 'Fotografia nu a putut fi salvată.');
            redirect('/');
        }
        $imageMeta = ['mime' => $mime, 'size' => (int) $file['size'], 'width' => $dimensions[0], 'height' => $dimensions[1]];
        $imageDecision = $moderation->image($storedPath, $mime);
    }

    $finalDecision = $textDecision;
    if ($imageDecision && $textDecision['decision'] !== 'rejected') {
        $finalDecision = $imageDecision;
    }

    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('INSERT INTO posts (user_id, body, privacy, status, moderation_reason) VALUES (?, ?, ?, ?, ?)');
        $statement->execute([$user['id'], $body, $privacy, $finalDecision['decision'], $finalDecision['reason']]);
        $postId = (int) $pdo->lastInsertId();
        if ($imageMeta) {
            $statement = $pdo->prepare('INSERT INTO post_media (post_id, storage_path, mime, size_bytes, width, height, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([$postId, $storedPath, $imageMeta['mime'], $imageMeta['size'], $imageMeta['width'], $imageMeta['height'], $finalDecision['decision']]);
        }
        if ($finalDecision['decision'] !== 'approved') {
            $statement = $pdo->prepare('INSERT INTO moderation_queue (entity_type, entity_id, status, score, categories_json, provider, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([
                'post', $postId, $finalDecision['decision'], $finalDecision['score'] ?? null,
                json_encode($finalDecision['categories'] ?? [], JSON_UNESCAPED_UNICODE), $finalDecision['provider'], $finalDecision['reason'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($storedPath && is_file($storedPath)) {
            unlink($storedPath);
        }
        throw $exception;
    }

    if ($finalDecision['decision'] === 'approved') {
        flash('success', 'Postarea a fost publicată.');
    } elseif ($finalDecision['decision'] === 'pending') {
        flash('info', 'Fotografia este în verificare. Poți continua să navighezi.');
    } else {
        flash('error', 'Postarea a fost oprită: ' . ($finalDecision['reason'] ?: 'conținut nepermis'));
    }
    redirect($_SERVER['HTTP_REFERER'] ?? '/');
}

if ($path === '/actions/react' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $postId = (int) ($_POST['post_id'] ?? 0);
    $kind = in_array($_POST['kind'] ?? '', ['like', 'heart', 'bravo'], true) ? $_POST['kind'] : 'like';
    $post = $pdo->prepare("SELECT user_id FROM posts WHERE id = ? AND status = 'approved'");
    $post->execute([$postId]);
    $ownerId = (int) ($post->fetchColumn() ?: 0);
    if (!$ownerId) {
        json_response(['ok' => false], 404);
    }
    $existing = $pdo->prepare('SELECT id, kind FROM reactions WHERE post_id = ? AND user_id = ?');
    $existing->execute([$postId, $user['id']]);
    $reaction = $existing->fetch();
    if ($reaction && $reaction['kind'] === $kind) {
        $pdo->prepare('DELETE FROM reactions WHERE id = ?')->execute([$reaction['id']]);
        $active = false;
    } elseif ($reaction) {
        $pdo->prepare('UPDATE reactions SET kind = ?, created_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$kind, $reaction['id']]);
        $active = true;
    } else {
        $pdo->prepare('INSERT INTO reactions (post_id, user_id, kind) VALUES (?, ?, ?)')->execute([$postId, $user['id'], $kind]);
        $active = true;
        if ($ownerId !== (int) $user['id']) {
            $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, entity_id) VALUES (?, ?, 'reaction', ?)")
                ->execute([$ownerId, $user['id'], $postId]);
        }
    }
    $count = $pdo->prepare('SELECT COUNT(*) FROM reactions WHERE post_id = ?');
    $count->execute([$postId]);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        json_response(['ok' => true, 'active' => $active, 'count' => (int) $count->fetchColumn(), 'kind' => $kind]);
    }
    redirect($_SERVER['HTTP_REFERER'] ?? '/');
}

if ($path === '/actions/comment' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $postId = (int) ($_POST['post_id'] ?? 0);
    $body = trim((string) ($_POST['body'] ?? ''));
    if ($body === '' || mb_strlen($body) > 1000) {
        flash('error', 'Comentariul trebuie să aibă între 1 și 1.000 de caractere.');
        redirect($_SERVER['HTTP_REFERER'] ?? '/');
    }
    $decision = $moderation->comment($body);
    if ($decision['decision'] === 'rejected') {
        flash('error', 'Comentariul nu a fost publicat: ' . $decision['reason'] . '. Reformulează mesajul fără injurii.');
        redirect($_SERVER['HTTP_REFERER'] ?? '/');
    }
    $post = $pdo->prepare("SELECT user_id FROM posts WHERE id = ? AND status = 'approved'");
    $post->execute([$postId]);
    $ownerId = (int) ($post->fetchColumn() ?: 0);
    if (!$ownerId) {
        render('error', ['title' => 'Postare inexistentă', 'message' => 'Postarea nu mai este disponibilă.'], 404);
    }
    $pdo->prepare('INSERT INTO comments (post_id, user_id, body) VALUES (?, ?, ?)')->execute([$postId, $user['id'], $body]);
    if ($ownerId !== (int) $user['id']) {
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, entity_id) VALUES (?, ?, 'comment', ?)")
            ->execute([$ownerId, $user['id'], $postId]);
    }
    redirect($_SERVER['HTTP_REFERER'] ?? '/');
}

if ($path === '/actions/friend' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $targetId = (int) ($_POST['user_id'] ?? 0);
    if ($targetId > 0 && $targetId !== (int) $user['id']) {
        try {
            $pdo->prepare('INSERT INTO friendships (requester_id, addressee_id, status) VALUES (?, ?, ?)')->execute([$user['id'], $targetId, 'pending']);
            $friendshipId = (int) $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, entity_id) VALUES (?, ?, 'friend_request', ?)")
                ->execute([$targetId, $user['id'], $friendshipId]);
            flash('success', 'Cererea de prietenie a fost trimisă.');
        } catch (PDOException) {
            flash('info', 'Există deja o cerere sau o legătură între voi.');
        }
    }
    redirect($_SERVER['HTTP_REFERER'] ?? '/explore');
}

if ($path === '/actions/friend/respond' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $requesterId = (int) ($_POST['user_id'] ?? 0);
    $decision = ($_POST['decision'] ?? '') === 'accept' ? 'accepted' : 'declined';
    $statement = $pdo->prepare("UPDATE friendships SET status = ?, updated_at = CURRENT_TIMESTAMP
        WHERE requester_id = ? AND addressee_id = ? AND status = 'pending'");
    $statement->execute([$decision, $requesterId, $user['id']]);
    if ($statement->rowCount() && $decision === 'accepted') {
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type) VALUES (?, ?, 'friend_accept')")
            ->execute([$requesterId, $user['id']]);
    }
    redirect($_SERVER['HTTP_REFERER'] ?? '/notifications');
}

if ($path === '/actions/message' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $recipientId = (int) ($_POST['recipient_id'] ?? 0);
    $body = trim((string) ($_POST['body'] ?? ''));
    if ($recipientId < 1 || $recipientId === (int) $user['id'] || $body === '' || mb_strlen($body) > 2000) {
        flash('error', 'Mesajul nu a putut fi trimis.');
        redirect('/messages');
    }
    $decision = $moderation->text($body);
    if ($decision['decision'] === 'rejected') {
        flash('error', 'Mesajul conține expresii nepermise.');
        redirect('/messages?with=' . $recipientId);
    }
    $pdo->prepare('INSERT INTO messages (sender_id, recipient_id, body) VALUES (?, ?, ?)')->execute([$user['id'], $recipientId, $body]);
    $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, entity_id) VALUES (?, ?, 'message', ?)")
        ->execute([$recipientId, $user['id'], (int) $pdo->lastInsertId()]);
    redirect('/messages?with=' . $recipientId);
}

if ($path === '/actions/report' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $postId = (int) ($_POST['post_id'] ?? 0);
    $reason = in_array($_POST['reason'] ?? '', ['sexual', 'drugs', 'violence', 'spam', 'harassment', 'other'], true) ? $_POST['reason'] : 'other';
    $details = mb_substr(trim((string) ($_POST['details'] ?? '')), 0, 500);
    $pdo->prepare('INSERT INTO reports (reporter_id, post_id, reason, details) VALUES (?, ?, ?, ?)')
        ->execute([$user['id'], $postId, $reason, $details]);
    $exists = $pdo->prepare("SELECT id FROM moderation_queue WHERE entity_type = 'post' AND entity_id = ? AND status = 'pending'");
    $exists->execute([$postId]);
    if (!$exists->fetchColumn()) {
        $pdo->prepare("INSERT INTO moderation_queue (entity_type, entity_id, status, provider, notes) VALUES ('post', ?, 'pending', 'user-report', ?)")
            ->execute([$postId, 'Raportare: ' . $reason]);
    }
    flash('success', 'Raportarea a ajuns la echipa de moderare. Mulțumim.');
    redirect($_SERVER['HTTP_REFERER'] ?? '/');
}

if ($path === '/actions/moderate' && $method === 'POST') {
    $moderator = require_moderator();
    verify_csrf();
    $queueId = (int) ($_POST['queue_id'] ?? 0);
    $decision = ($_POST['decision'] ?? '') === 'approve' ? 'approved' : 'rejected';
    $statement = $pdo->prepare("SELECT * FROM moderation_queue WHERE id = ? AND status = 'pending'");
    $statement->execute([$queueId]);
    $item = $statement->fetch();
    if ($item) {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE moderation_queue SET status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$decision, $moderator['id'], $queueId]);
        if ($item['entity_type'] === 'post') {
            $pdo->prepare('UPDATE posts SET status = ?, moderation_reason = NULL WHERE id = ?')->execute([$decision, $item['entity_id']]);
            $pdo->prepare('UPDATE post_media SET status = ? WHERE post_id = ?')->execute([$decision, $item['entity_id']]);
        }
        $pdo->commit();
    }
    redirect('/moderation');
}

if (in_array($path, ['/creator-guide', '/rules', '/privacy', '/safety', '/copyright'], true) && $method === 'GET') {
    $pages = [
        '/creator-guide' => [
            'heading' => 'Ghid pentru o postare bună',
            'intro' => 'Publică pentru oameni: clar, util, autentic și sigur.',
            'sections' => [
                ['title' => 'Pornește de la oamenii cărora le vorbești', 'body' => 'Gândește-te cine are nevoie de informație: prietenii, colegii de clasă, oamenii din localitatea ta sau întreaga comunitate. O postare relevantă ajută mai mult decât una făcută doar pentru a strânge reacții.'],
                ['title' => 'Spune o idee clară', 'body' => 'Folosește limbaj firesc, fără cuvinte complicate. Explică pe scurt ce s-a întâmplat, de ce contează și, dacă vrei conversație, încheie cu o întrebare simplă.'],
                ['title' => 'Combină formatele cu rost', 'body' => 'Textul oferă context, fotografia arată detaliile, iar videoclipul explică o acțiune sau o poveste. Alege formatul potrivit ideii și încarcă imagini clare, fără a publica materiale asupra cărora nu ai drepturi.'],
                ['title' => 'Învață din ce publici', 'body' => 'Privește reacțiile și conversațiile, apoi întreabă-te: ce a funcționat, ce nu a funcționat și ce am învățat? Folosește răspunsurile pentru următoarea postare, fără a urmări interacțiuni artificiale.'],
                ['title' => 'Siguranța are prioritate', 'body' => 'Nu publica date private, conținut sexual explicit, droguri, violență ori hărțuire. Fotografiile și videoclipurile trec prin verificare automată și, când este necesar, prin revizuire umană înainte de distribuire.'],
            ],
            'sources' => [
                ['label' => 'Social Media Report Template — slide 23, Overall Learnings', 'url' => 'https://docs.google.com/presentation/d/1RO8Iv2-Ikykg8ysPjWZZ_US-W9reU1lofZa5_Zjg0xk/edit?slide=id.g306f4df4dee_0_190#slide=id.g306f4df4dee_0_190'],
                ['label' => 'Equinet Academy — Social Media Content Creation Guide', 'url' => 'https://www.equinetacademy.com/blog/the-essential-social-media-content-creation-guide/'],
            ],
        ],
        '/rules' => [
            'heading' => 'Regulile comunității',
            'intro' => 'Un spațiu local bun începe cu reguli clare și aplicate egal.',
            'sections' => [
                ['title' => 'Respectă oamenii', 'body' => 'Nu acceptăm hărțuire, amenințări, ură, impersonare sau publicarea datelor private ale altcuiva.'],
                ['title' => 'Fără conținut sexual explicit', 'body' => 'Nuditatea sexuală, pornografia și exploatarea minorilor sunt interzise. Materialele suspecte rămân blocate până la verificare.'],
                ['title' => 'Fără droguri și violență', 'body' => 'Nu permitem vânzarea, promovarea sau instruirea privind drogurile, armele și violența. Contextele jurnalistice ori educaționale sunt evaluate separat.'],
                ['title' => 'Conturi autentice', 'body' => 'Înregistrarea este limitată la conexiuni din Moldova ori numere mobile +373 verificate. Conturile automate și manipularea coordonată sunt eliminate.'],
            ],
        ],
        '/privacy' => [
            'heading' => 'Confidențialitate',
            'intro' => 'Colectăm doar datele necesare funcționării și siguranței comunității.',
            'sections' => [
                ['title' => 'Date de cont', 'body' => 'Păstrăm numele, emailul, profilul și, când este folosit, numărul verificat. Parolele sunt stocate doar sub formă de hash.'],
                ['title' => 'Verificarea țării', 'body' => 'Țara conexiunii este folosită pentru eligibilitate. Adresa IP este reținută doar ca amprentă criptografică, nu ca text lizibil.'],
                ['title' => 'Conținut și moderare', 'body' => 'Postările și fotografiile pot fi analizate automat și de moderatori pentru aplicarea regulilor și rezolvarea raportărilor.'],
                ['title' => 'Controlul tău', 'body' => 'Poți modifica profilul și poți solicita exportul sau ștergerea contului prin administratorul platformei.'],
            ],
        ],
        '/safety' => [
            'heading' => 'Centrul de siguranță',
            'intro' => 'Prevenirea, raportarea și revizuirea umană lucrează împreună.',
            'sections' => [
                ['title' => 'Verificare înainte de publicare', 'body' => 'Imaginile neverificate sunt vizibile autorului, dar nu intră în feedul altor persoane până la aprobare.'],
                ['title' => 'Raportează simplu', 'body' => 'Meniul fiecărei postări include raportarea pentru conținut sexual, droguri, violență, hărțuire sau spam.'],
                ['title' => 'Decizii și contestații', 'body' => 'Deciziile moderatorilor sunt înregistrate. O versiune viitoare va include contestații direct din profil.'],
                ['title' => 'Pericol imediat', 'body' => 'Într-o situație urgentă contactează serviciile locale de urgență. Platforma nu înlocuiește poliția sau ajutorul medical.'],
            ],
        ],
        '/copyright' => [
            'heading' => 'Drepturi de autor',
            'intro' => 'Respectăm creațiile utilizatorilor și materialele protejate prin lege.',
            'sections' => [
                ['title' => 'Conținutul tău îți aparține', 'body' => 'Autorul păstrează drepturile asupra fotografiilor, videoclipurilor și textelor publicate. Platforma primește doar permisiunea tehnică necesară pentru afișarea conținutului în limitele de confidențialitate alese.'],
                ['title' => 'Publică doar ce ai dreptul să folosești', 'body' => 'Nu încărca filme, muzică, fotografii, logo-uri sau alte materiale protejate fără permisiunea titularului ori fără o excepție legală aplicabilă.'],
                ['title' => 'Sesizări', 'body' => 'Un titular de drepturi poate raporta un material, indicând lucrarea originală, locația conținutului și datele necesare verificării. Materialele contestate pot fi ascunse până la clarificare.'],
                ['title' => 'Identitatea platformei', 'body' => 'Numele, interfața și elementele originale Moldova Faces sunt protejate. Datele cartografice Natural Earth folosite pentru hartă sunt în domeniul public.'],
            ],
        ],
    ];
    render('legal', ['title' => $pages[$path]['heading']] + $pages[$path]);
}

render('error', ['title' => 'Pagina nu a fost găsită', 'message' => 'Adresa cerută nu există sau a fost mutată.'], 404);
