<?php

declare(strict_types=1);

$combineModeration = static function (array ...$decisions): array {
    foreach ($decisions as $decision) {
        if (($decision['decision'] ?? '') === 'rejected') {
            return $decision;
        }
    }
    foreach ($decisions as $decision) {
        if (($decision['decision'] ?? '') === 'pending') {
            return $decision;
        }
    }
    return $decisions[0] ?? ['decision' => 'approved', 'provider' => 'none', 'reason' => null, 'score' => 0, 'categories' => []];
};

$queueModeration = static function (string $entityType, int $entityId, array $decision) use ($pdo): void {
    if (($decision['decision'] ?? 'approved') !== 'pending') {
        return;
    }
    $statement = $pdo->prepare("INSERT INTO moderation_queue
        (entity_type, entity_id, status, score, categories_json, provider, notes)
        VALUES (?, ?, 'pending', ?, ?, ?, ?)");
    $statement->execute([
        $entityType, $entityId, $decision['score'] ?? null,
        json_encode($decision['categories'] ?? [], JSON_UNESCAPED_UNICODE),
        $decision['provider'] ?? 'unknown', $decision['reason'] ?? null,
    ]);
};

if ($path === '/media' && $method === 'GET') {
    $mediaId = (int) ($_GET['id'] ?? 0);
    $statement = $pdo->prepare('SELECT pm.*, p.user_id, p.status AS post_status FROM post_media pm JOIN posts p ON p.id = pm.post_id WHERE pm.id = ?');
    $statement->execute([$mediaId]);
    $media = $statement->fetch();
    $viewer = $auth->user();
    $canView = $media && ($media['status'] === 'approved'
        || ((int) ($viewer['id'] ?? 0) === (int) $media['user_id'])
        || $auth->isModerator());
    if (!$canView) {
        http_response_code(404);
        exit;
    }
    serve_media_file((string) $media['storage_path'], (string) $media['mime']);
}

if ($path === '/library-media' && $method === 'GET') {
    $viewer = require_auth();
    $statement = $pdo->prepare('SELECT m.* FROM user_media m WHERE m.id = ?');
    $statement->execute([(int) ($_GET['id'] ?? 0)]);
    $media = $statement->fetch();
    if (!$media || ($media['status'] !== 'approved' && (int) $media['user_id'] !== (int) $viewer['id'] && !$auth->isModerator())) {
        http_response_code(404);
        exit;
    }
    serve_media_file((string) $media['storage_path'], (string) $media['mime']);
}

if ($path === '/class-media' && $method === 'GET') {
    $viewer = require_auth();
    $statement = $pdo->prepare('SELECT m.* FROM classroom_media m WHERE m.id = ?');
    $statement->execute([(int) ($_GET['id'] ?? 0)]);
    $media = $statement->fetch();
    if (!$media || (!$classrooms->membership((int) $media['classroom_id'], (int) $viewer['id']) && !$auth->isModerator())
        || ($media['status'] !== 'approved' && (int) $media['user_id'] !== (int) $viewer['id'] && !$auth->isModerator())) {
        http_response_code(404);
        exit;
    }
    serve_media_file((string) $media['storage_path'], (string) $media['mime']);
}

if ($path === '/profile-media' && $method === 'GET') {
    $viewer = $auth->user();
    $statement = $pdo->prepare('SELECT * FROM profile_media WHERE id = ?');
    $statement->execute([(int) ($_GET['id'] ?? 0)]);
    $media = $statement->fetch();
    if (!$media || ($media['status'] !== 'approved' && (int) $media['user_id'] !== (int) ($viewer['id'] ?? 0) && !$auth->isModerator())) {
        http_response_code(404);
        exit;
    }
    serve_media_file((string) $media['storage_path'], (string) $media['mime']);
}

if ($path === '/profile/media' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $kind = in_array($_POST['kind'] ?? '', ['avatar', 'cover'], true) ? $_POST['kind'] : 'avatar';
    $libraryId = (int) ($_POST['library_media_id'] ?? 0);
    $upload = null;
    $autoApproveLocally = $config['app']['env'] === 'local'
        && !empty($config['moderation']['local_profile_media_auto_approve']);
    try {
        if ($libraryId > 0) {
            $statement = $pdo->prepare("SELECT * FROM user_media WHERE id = ? AND user_id = ? AND type = 'image' AND status = 'approved'");
            $statement->execute([$libraryId, $user['id']]);
            $source = $statement->fetch();
            if (!$source || !is_file((string) $source['storage_path'])) {
                throw new \RuntimeException('Fotografia aleasă din galerie nu este disponibilă.');
            }
            if ($kind === 'avatar' && $source['mime'] === 'image/gif') {
                throw new \RuntimeException('GIF-ul animat poate fi folosit pentru fundalul paginii, nu pentru avatar.');
            }
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            if (!isset($extensions[$source['mime']])) {
                throw new \RuntimeException('Formatul fotografiei nu este acceptat.');
            }
            $destination = rtrim($config['uploads']['directory'], '/\\') . DIRECTORY_SEPARATOR . bin2hex(random_bytes(24)) . '.' . $extensions[$source['mime']];
            if (!copy((string) $source['storage_path'], $destination)) {
                throw new \RuntimeException('Fotografia din galerie nu a putut fi copiată.');
            }
            $upload = ['path' => $destination, 'mime' => $source['mime'], 'size' => (int) $source['size_bytes'], 'width' => $source['width'], 'height' => $source['height']];
            $decision = ['decision' => 'approved', 'reason' => null, 'provider' => 'approved-library', 'score' => 0, 'categories' => []];
        } else {
            $upload = $mediaUploads->store($_FILES['media'] ?? null, (int) $config['uploads']['max_profile_image_bytes']);
            if ($upload['type'] !== 'image') {
                delete_owned_upload($upload['path']);
                throw new \RuntimeException('Poza de profil și fundalul trebuie să fie imagini.');
            }
            if ($kind === 'avatar' && $upload['mime'] === 'image/gif') {
                delete_owned_upload($upload['path']);
                throw new \RuntimeException('GIF-ul animat poate fi folosit pentru fundalul paginii, nu pentru avatar.');
            }
            $decision = $upload['decision'];
            if ($autoApproveLocally && $decision['decision'] === 'pending') {
                $decision = ['decision' => 'approved', 'reason' => null, 'provider' => 'local-development', 'score' => 0, 'categories' => []];
            }
        }
        if ($decision['decision'] === 'rejected') {
            delete_owned_upload($upload['path']);
            throw new \RuntimeException('Imaginea a fost blocată: ' . ($decision['reason'] ?? 'conținut interzis'));
        }
        $pdo->beginTransaction();
        $statement = $pdo->prepare('INSERT INTO profile_media (user_id, kind, storage_path, mime, size_bytes, width, height, status, moderation_reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$user['id'], $kind, $upload['path'], $upload['mime'], $upload['size'], $upload['width'], $upload['height'], $decision['decision'], $decision['reason']]);
        $profileMediaId = (int) $pdo->lastInsertId();
        $oldPaths = [];
        if ($decision['decision'] === 'approved') {
            $old = $pdo->prepare("SELECT id, storage_path FROM profile_media WHERE user_id = ? AND kind = ? AND status = 'approved' AND id != ?");
            $old->execute([$user['id'], $kind, $profileMediaId]);
            $oldRows = $old->fetchAll();
            $oldPaths = array_column($oldRows, 'storage_path');
            $pdo->prepare("UPDATE profile_media SET status = 'rejected' WHERE user_id = ? AND kind = ? AND status = 'approved' AND id != ?")
                ->execute([$user['id'], $kind, $profileMediaId]);
        }
        $queueModeration('profile_media', $profileMediaId, $decision);
        $pdo->commit();
        foreach ($oldPaths as $oldPath) {
            delete_owned_upload((string) $oldPath);
        }
        $successMessage = $kind === 'avatar' ? 'Poza de profil a fost schimbată.' : 'Fundalul profilului a fost schimbat.';
        if ($autoApproveLocally && $decision['decision'] === 'approved') {
            $successMessage .= ' Este vizibil imediat în modul local.';
        }
        flash($decision['decision'] === 'approved' ? 'success' : 'info', $decision['decision'] === 'approved' ? $successMessage : 'Imaginea este în verificare. Fundalul sau avatarul actual rămâne public până la aprobare.');
    } catch (\RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', $exception->getMessage());
    } catch (\Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($upload && !empty($upload['path'])) {
            delete_owned_upload((string) $upload['path']);
        }
        throw $exception;
    }
    redirect('/profile?u=' . rawurlencode($user['username']) . '&tab=photos');
}

if ($path === '/profile/media/delete' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $kind = in_array($_POST['kind'] ?? '', ['avatar', 'cover'], true) ? $_POST['kind'] : 'avatar';
    $statement = $pdo->prepare('SELECT id, storage_path FROM profile_media WHERE user_id = ? AND kind = ?');
    $statement->execute([$user['id'], $kind]);
    $rows = $statement->fetchAll();
    foreach ($rows as $row) {
        delete_owned_upload((string) $row['storage_path']);
        $pdo->prepare("DELETE FROM moderation_queue WHERE entity_type = 'profile_media' AND entity_id = ?")->execute([$row['id']]);
    }
    $pdo->prepare('DELETE FROM profile_media WHERE user_id = ? AND kind = ?')->execute([$user['id'], $kind]);
    flash('success', $kind === 'avatar' ? 'Poza de profil a fost eliminată.' : 'Fundalul profilului a fost eliminat.');
    redirect('/profile?u=' . rawurlencode($user['username']) . '&tab=photos');
}

if ($path === '/actions/star' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $receiverId = (int) ($_POST['user_id'] ?? 0);
    $stars = (int) ($_POST['stars'] ?? 0);
    if ($receiverId < 1 || $receiverId === (int) $user['id'] || $stars < 1 || $stars > 3) {
        flash('error', 'Aprecierea cu stele nu este validă.');
        redirect($_SERVER['HTTP_REFERER'] ?? '/explore');
    }
    try {
        $pdo->beginTransaction();
        $existing = $pdo->prepare('SELECT id FROM profile_stars WHERE giver_id = ? AND receiver_id = ?');
        $existing->execute([$user['id'], $receiverId]);
        if ($existing->fetchColumn()) {
            throw new \RuntimeException('Ai oferit deja stele acestui profil. Alegerea este permanentă.');
        }
        $spend = $pdo->prepare('UPDATE star_wallets SET balance = balance - ?, lifetime_spent = lifetime_spent + ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ? AND balance >= ?');
        $spend->execute([$stars, $stars, $user['id'], $stars]);
        if (!$spend->rowCount()) {
            throw new \RuntimeException('Nu mai ai suficiente stele disponibile. Stelele folosite nu se regenerează.');
        }
        $pdo->prepare('INSERT INTO profile_stars (giver_id, receiver_id, stars) VALUES (?, ?, ?)')->execute([$user['id'], $receiverId, $stars]);
        $starId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, entity_id) VALUES (?, ?, 'profile_star', ?)")->execute([$receiverId, $user['id'], $starId]);
        $pdo->commit();
        flash('success', 'Ai oferit ' . $stars . ($stars === 1 ? ' stea.' : ' stele. Ele au fost folosite definitiv.'));
    } catch (\Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', $exception instanceof \RuntimeException ? $exception->getMessage() : 'Stelele nu au putut fi oferite.');
    }
    redirect($_SERVER['HTTP_REFERER'] ?? '/explore');
}

if ($path === '/settings' && $method === 'GET') {
    $user = require_auth();
    $statement = $pdo->prepare('SELECT u.*, s.* FROM users u JOIN user_settings s ON s.user_id = u.id WHERE u.id = ?');
    $statement->execute([$user['id']]);
    $profile = $statement->fetch();
    $blocked = $pdo->prepare('SELECT u.id, u.username, u.first_name, u.last_name FROM blocks b JOIN users u ON u.id = b.blocked_id WHERE b.blocker_id = ? ORDER BY b.created_at DESC');
    $blocked->execute([$user['id']]);
    render('settings', [
        'title' => 'Setări',
        'profile' => $profile,
        'tab' => in_array($_GET['tab'] ?? '', ['profile', 'account', 'security', 'privacy', 'notifications', 'blocked', 'danger'], true) ? $_GET['tab'] : 'profile',
        'blockedUsers' => $blocked->fetchAll(),
    ]);
}

if ($path === '/settings/profile' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $first = trim((string) ($_POST['first_name'] ?? ''));
    $last = trim((string) ($_POST['last_name'] ?? ''));
    $city = normalize_moldova_city((string) ($_POST['city'] ?? ''));
    $bio = trim((string) ($_POST['bio'] ?? ''));
    if (mb_strlen($first) < 2 || mb_strlen($first) > 50 || mb_strlen($last) > 50 || mb_strlen($city) < 2 || mb_strlen($city) > 80 || mb_strlen($bio) > 500) {
        flash('error', 'Verifică lungimea informațiilor introduse.');
        redirect('/settings?tab=profile');
    }
    $pdo->prepare('UPDATE users SET first_name = ?, last_name = ?, city = ?, bio = ? WHERE id = ?')->execute([$first, $last, $city, $bio, $user['id']]);
    flash('success', 'Profilul a fost actualizat.');
    redirect('/settings?tab=profile');
}

if ($path === '/settings/account' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $username = strtolower(trim((string) ($_POST['username'] ?? '')));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!password_verify((string) ($_POST['current_password'] ?? ''), $user['password_hash'])) {
        flash('error', 'Parola curentă nu este corectă.');
        redirect('/settings?tab=account');
    }
    if (!preg_match('/^[a-z0-9._]{3,30}$/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Numele de utilizator sau emailul nu este valid.');
        redirect('/settings?tab=account');
    }
    try {
        $pdo->prepare('UPDATE users SET username = ?, email = ? WHERE id = ?')->execute([$username, $email, $user['id']]);
        flash('success', 'Datele contului au fost actualizate.');
    } catch (\PDOException) {
        flash('error', 'Emailul sau numele de utilizator este deja folosit.');
    }
    redirect('/settings?tab=account');
}

if ($path === '/settings/password' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $newPassword = (string) ($_POST['new_password'] ?? '');
    if (!password_verify((string) ($_POST['current_password'] ?? ''), $user['password_hash'])) {
        flash('error', 'Parola curentă nu este corectă.');
    } elseif (strlen($newPassword) < 12 || $newPassword !== (string) ($_POST['confirm_password'] ?? '')) {
        flash('error', 'Parola nouă trebuie să aibă minimum 12 caractere, iar confirmarea să coincidă.');
    } else {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($newPassword, PASSWORD_DEFAULT), $user['id']]);
        $pdo->prepare('UPDATE user_settings SET session_version = session_version + 1, password_changed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?')->execute([$user['id']]);
        $version = (int) $pdo->query('SELECT session_version FROM user_settings WHERE user_id = ' . (int) $user['id'])->fetchColumn();
        $pdo->commit();
        $auth->keepCurrentSession($version);
        flash('success', 'Parola a fost schimbată, iar celelalte sesiuni au fost închise.');
    }
    redirect('/settings?tab=security');
}

if ($path === '/settings/privacy' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $profileVisibility = in_array($_POST['profile_visibility'] ?? '', ['public', 'friends'], true) ? $_POST['profile_visibility'] : 'public';
    $messagesPermission = in_array($_POST['messages_permission'] ?? '', ['everyone', 'friends', 'nobody'], true) ? $_POST['messages_permission'] : 'friends';
    $birthdateVisibility = in_array($_POST['birthdate_visibility'] ?? '', ['full', 'age', 'hidden'], true) ? $_POST['birthdate_visibility'] : 'age';
    $pdo->prepare('UPDATE user_settings SET profile_visibility = ?, messages_permission = ?, birthdate_visibility = ?, class_discoverability = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?')
        ->execute([$profileVisibility, $messagesPermission, $birthdateVisibility, isset($_POST['class_discoverability']) ? 1 : 0, $user['id']]);
    flash('success', 'Preferințele de confidențialitate au fost salvate.');
    redirect('/settings?tab=privacy');
}

if ($path === '/settings/notifications' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $pdo->prepare('UPDATE user_settings SET email_reactions = ?, email_messages = ?, email_class_updates = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?')
        ->execute([isset($_POST['email_reactions']) ? 1 : 0, isset($_POST['email_messages']) ? 1 : 0, isset($_POST['email_class_updates']) ? 1 : 0, $user['id']]);
    flash('success', 'Notificările au fost actualizate.');
    redirect('/settings?tab=notifications');
}

if ($path === '/settings/logout-all' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $pdo->prepare('UPDATE user_settings SET session_version = session_version + 1, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?')->execute([$user['id']]);
    $version = (int) $pdo->query('SELECT session_version FROM user_settings WHERE user_id = ' . (int) $user['id'])->fetchColumn();
    $auth->keepCurrentSession($version);
    flash('success', 'Toate celelalte sesiuni au fost închise.');
    redirect('/settings?tab=security');
}

if ($path === '/settings/export' && $method === 'GET') {
    $user = require_auth();
    $export = ['generated_at' => gmdate(DATE_ATOM)];
    foreach (['profile' => 'SELECT id, username, email, phone, first_name, last_name, birth_date, city, bio, created_at FROM users WHERE id = ?',
              'settings' => 'SELECT profile_visibility, messages_permission, birthdate_visibility, class_discoverability, email_reactions, email_messages, email_class_updates FROM user_settings WHERE user_id = ?',
              'posts' => 'SELECT id, body, privacy, status, created_at FROM posts WHERE user_id = ? ORDER BY created_at',
              'media' => 'SELECT id, caption, type, mime, size_bytes, status, created_at FROM user_media WHERE user_id = ? ORDER BY created_at',
              'classes' => 'SELECT c.id, c.name, c.school, c.grade, c.letter, c.city, cm.role, cm.joined_at FROM classroom_members cm JOIN classrooms c ON c.id = cm.classroom_id WHERE cm.user_id = ?'] as $key => $sql) {
        $statement = $pdo->prepare($sql);
        $statement->execute([$user['id']]);
        $export[$key] = in_array($key, ['profile', 'settings'], true) ? $statement->fetch() : $statement->fetchAll();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="moldova-faces-export-' . date('Y-m-d') . '.json"');
    echo json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($path === '/settings/delete' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $confirmation = trim((string) ($_POST['confirmation'] ?? ''));
    if (!password_verify((string) ($_POST['current_password'] ?? ''), $user['password_hash'])
        || !in_array($confirmation, [$user['username'], 'STERGE', 'ȘTERGE'], true)) {
        flash('error', 'Parola sau textul de confirmare nu este corect.');
        redirect('/settings?tab=danger');
    }
    $paths = $pdo->prepare("SELECT storage_path FROM post_media WHERE post_id IN (SELECT id FROM posts WHERE user_id = ?)
        UNION SELECT storage_path FROM user_media WHERE user_id = ?
        UNION SELECT storage_path FROM classroom_media WHERE user_id = ? OR classroom_id IN (SELECT id FROM classrooms WHERE owner_id = ?)
        UNION SELECT storage_path FROM profile_media WHERE user_id = ?");
    $paths->execute([$user['id'], $user['id'], $user['id'], $user['id'], $user['id']]);
    foreach ($paths->fetchAll(\PDO::FETCH_COLUMN) as $storedPath) {
        delete_owned_upload((string) $storedPath);
    }
    $pdo->prepare("DELETE FROM moderation_queue WHERE
        (entity_type = 'post' AND entity_id IN (SELECT id FROM posts WHERE user_id = ?)) OR
        (entity_type = 'user_media' AND entity_id IN (SELECT id FROM user_media WHERE user_id = ?)) OR
        (entity_type = 'classroom_media' AND entity_id IN (SELECT id FROM classroom_media WHERE user_id = ? OR classroom_id IN (SELECT id FROM classrooms WHERE owner_id = ?))) OR
        (entity_type = 'classroom_item' AND entity_id IN (SELECT id FROM classroom_items WHERE user_id = ? OR classroom_id IN (SELECT id FROM classrooms WHERE owner_id = ?))) OR
        (entity_type = 'profile_media' AND entity_id IN (SELECT id FROM profile_media WHERE user_id = ?))")
        ->execute([$user['id'], $user['id'], $user['id'], $user['id'], $user['id'], $user['id'], $user['id']]);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$user['id']]);
    $auth->logout();
    session_start();
    flash('success', 'Contul și conținutul asociat au fost șterse definitiv.');
    redirect('/');
}

if ($path === '/actions/block' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $targetId = (int) ($_POST['user_id'] ?? 0);
    if ($targetId > 0 && $targetId !== (int) $user['id']) {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT OR IGNORE INTO blocks (blocker_id, blocked_id) VALUES (?, ?)')->execute([$user['id'], $targetId]);
        $pdo->prepare('DELETE FROM friendships WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)')->execute([$user['id'], $targetId, $targetId, $user['id']]);
        $pdo->commit();
        flash('success', 'Persoana a fost blocată. Nu vă mai puteți trimite mesaje.');
    }
    redirect('/settings?tab=blocked');
}

if ($path === '/actions/unblock' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $pdo->prepare('DELETE FROM blocks WHERE blocker_id = ? AND blocked_id = ?')->execute([$user['id'], (int) ($_POST['user_id'] ?? 0)]);
    flash('success', 'Persoana a fost deblocată.');
    redirect('/settings?tab=blocked');
}

if ($path === '/media-library' && $method === 'GET') {
    $user = require_auth();
    $statement = $pdo->prepare("SELECT * FROM user_media WHERE user_id = ? AND status != 'rejected' ORDER BY created_at DESC");
    $statement->execute([$user['id']]);
    render('media_library', ['title' => 'Foto și video', 'mediaItems' => $statement->fetchAll()]);
}

if ($path === '/media-library/upload' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $caption = mb_substr(trim((string) ($_POST['caption'] ?? '')), 0, 500);
    try {
        $upload = $mediaUploads->store($_FILES['media'] ?? null);
        $final = $combineModeration($moderation->text($caption), $upload['decision']);
        if ($final['decision'] === 'rejected') {
            delete_owned_upload($upload['path']);
            flash('error', 'Fișierul a fost blocat: ' . ($final['reason'] ?? 'conținut interzis'));
            redirect('/media-library');
        }
        $statement = $pdo->prepare('INSERT INTO user_media (user_id, caption, type, storage_path, mime, size_bytes, width, height, duration_seconds, status, moderation_reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$user['id'], $caption, $upload['type'], $upload['path'], $upload['mime'], $upload['size'], $upload['width'], $upload['height'], $upload['duration'], $final['decision'], $final['reason']]);
        $id = (int) $pdo->lastInsertId();
        $queueModeration('user_media', $id, $final);
        flash($final['decision'] === 'approved' ? 'success' : 'info', $final['decision'] === 'approved' ? 'Fișierul a fost publicat.' : 'Fișierul este în verificare și nu este încă public.');
    } catch (\RuntimeException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect('/media-library');
}

if ($path === '/media-library/delete' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $statement = $pdo->prepare('SELECT * FROM user_media WHERE id = ? AND user_id = ?');
    $statement->execute([(int) ($_POST['id'] ?? 0), $user['id']]);
    if ($media = $statement->fetch()) {
        delete_owned_upload($media['storage_path']);
        $pdo->prepare("DELETE FROM moderation_queue WHERE entity_type = 'user_media' AND entity_id = ?")->execute([$media['id']]);
        $pdo->prepare('DELETE FROM user_media WHERE id = ?')->execute([$media['id']]);
        flash('success', 'Fișierul a fost șters.');
    }
    redirect('/media-library');
}

if ($path === '/classes' && $method === 'GET') {
    $user = require_school_user();
    render('classes', ['title' => 'Clasa mea', 'rooms' => $classrooms->forUser((int) $user['id'])]);
}

if ($path === '/classes/create' && $method === 'POST') {
    $user = require_school_user();
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $school = trim((string) ($_POST['school'] ?? ''));
    $grade = trim((string) ($_POST['grade'] ?? ''));
    $letter = mb_substr(trim((string) ($_POST['letter'] ?? '')), 0, 4);
    $city = normalize_moldova_city((string) ($_POST['city'] ?? ''));
    $description = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 500);
    if (mb_strlen($name) < 3 || mb_strlen($school) < 3 || !preg_match('/^(?:[1-9]|1[0-2])$/', $grade) || mb_strlen($city) < 2) {
        flash('error', 'Completează numele, liceul, clasa (1–12) și localitatea.');
        redirect('/classes');
    }
    $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
    $pdo->beginTransaction();
    $statement = $pdo->prepare('INSERT INTO classrooms (name, school, grade, letter, city, owner_id, invite_code, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $statement->execute([$name, $school, $grade, $letter, $city, $user['id'], $code, $description]);
    $classId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO classroom_members (classroom_id, user_id, role) VALUES (?, ?, 'class_admin')")->execute([$classId, $user['id']]);
    $pdo->commit();
    flash('success', 'Clasa a fost creată. Trimite colegilor codul privat ' . $code . '.');
    redirect('/class?id=' . $classId);
}

if ($path === '/classes/join' && $method === 'POST') {
    $user = require_school_user();
    verify_csrf();
    $code = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) ($_POST['invite_code'] ?? '')));
    $statement = $pdo->prepare("SELECT id FROM classrooms WHERE invite_code = ? AND status = 'active'");
    $statement->execute([$code]);
    $classId = (int) ($statement->fetchColumn() ?: 0);
    if (!$classId) {
        flash('error', 'Codul clasei nu este valid.');
        redirect('/classes');
    }
    $pdo->prepare("INSERT OR IGNORE INTO classroom_members (classroom_id, user_id, role) VALUES (?, ?, 'student')")->execute([$classId, $user['id']]);
    flash('success', 'Ai intrat în camera clasei.');
    redirect('/class?id=' . $classId);
}

if ($path === '/class' && $method === 'GET') {
    $user = require_school_user();
    $classId = (int) ($_GET['id'] ?? 0);
    $room = $classrooms->details($classId, (int) $user['id']);
    if (!$room) {
        render('error', ['title' => 'Cameră privată', 'message' => 'Nu ești membru al acestei clase sau camera nu există.'], 403);
    }
    render('classroom', [
        'title' => $room['name'], 'room' => $room,
        'membership' => $classrooms->membership($classId, (int) $user['id']),
        'members' => $classrooms->members($classId),
        'items' => $classrooms->items($classId, (int) $user['id']),
        'mediaItems' => $classrooms->media($classId, (int) $user['id'], $auth->isModerator()),
        'canPublish' => $classrooms->canPublish($classId, (int) $user['id']),
    ]);
}

if ($path === '/class/item' && $method === 'POST') {
    $user = require_school_user();
    verify_csrf();
    $classId = (int) ($_POST['classroom_id'] ?? 0);
    if (!$classrooms->canPublish($classId, (int) $user['id'])) {
        render('error', ['title' => 'Acces restricționat', 'message' => 'Doar profesorii și administratorii clasei pot publica teme și sarcini.'], 403);
    }
    $type = in_array($_POST['type'] ?? '', ['announcement', 'homework', 'task'], true) ? $_POST['type'] : 'announcement';
    $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 120);
    $body = mb_substr(trim((string) ($_POST['body'] ?? '')), 0, 3000);
    $dueAt = trim((string) ($_POST['due_at'] ?? '')) ?: null;
    if (mb_strlen($title) < 3 || ($type !== 'announcement' && !$dueAt)) {
        flash('error', 'Adaugă un titlu și termenul pentru temă sau sarcină.');
        redirect('/class?id=' . $classId);
    }
    $decision = $moderation->text($title . "\n" . $body);
    if ($decision['decision'] === 'rejected') {
        flash('error', 'Conținutul a fost blocat: ' . $decision['reason']);
        redirect('/class?id=' . $classId);
    }
    $statement = $pdo->prepare('INSERT INTO classroom_items (classroom_id, user_id, type, title, body, due_at, status, moderation_reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $statement->execute([$classId, $user['id'], $type, $title, $body, $dueAt ? str_replace('T', ' ', $dueAt) . ':00' : null, $decision['decision'], $decision['reason']]);
    $itemId = (int) $pdo->lastInsertId();
    $queueModeration('classroom_item', $itemId, $decision);
    flash($decision['decision'] === 'approved' ? 'success' : 'info', $decision['decision'] === 'approved' ? 'Informația a fost publicată în clasă.' : 'Informația așteaptă verificarea.');
    redirect('/class?id=' . $classId);
}

if ($path === '/class/task/toggle' && $method === 'POST') {
    $user = require_school_user();
    verify_csrf();
    $itemId = (int) ($_POST['item_id'] ?? 0);
    $statement = $pdo->prepare('SELECT i.classroom_id FROM classroom_items i WHERE i.id = ? AND i.status = ?');
    $statement->execute([$itemId, 'approved']);
    $classId = (int) ($statement->fetchColumn() ?: 0);
    if (!$classId || !$classrooms->membership($classId, (int) $user['id'])) {
        render('error', ['title' => 'Acces restricționat', 'message' => 'Sarcina nu este disponibilă.'], 403);
    }
    $current = $pdo->prepare('SELECT status FROM classroom_item_status WHERE item_id = ? AND user_id = ?');
    $current->execute([$itemId, $user['id']]);
    $next = $current->fetchColumn() === 'done' ? 'todo' : 'done';
    $pdo->prepare("INSERT INTO classroom_item_status (item_id, user_id, status) VALUES (?, ?, ?)
        ON CONFLICT(item_id, user_id) DO UPDATE SET status = excluded.status, updated_at = CURRENT_TIMESTAMP")
        ->execute([$itemId, $user['id'], $next]);
    redirect('/class?id=' . $classId);
}

if ($path === '/class/media' && $method === 'POST') {
    $user = require_school_user();
    verify_csrf();
    $classId = (int) ($_POST['classroom_id'] ?? 0);
    if (!$classrooms->membership($classId, (int) $user['id'])) {
        render('error', ['title' => 'Acces restricționat', 'message' => 'Doar membrii pot încărca fișiere în clasă.'], 403);
    }
    $caption = mb_substr(trim((string) ($_POST['caption'] ?? '')), 0, 500);
    try {
        $upload = $mediaUploads->store($_FILES['media'] ?? null);
        $final = $combineModeration($moderation->text($caption), $upload['decision']);
        if ($final['decision'] === 'rejected') {
            delete_owned_upload($upload['path']);
            flash('error', 'Fișierul a fost blocat: ' . ($final['reason'] ?? 'conținut interzis'));
            redirect('/class?id=' . $classId);
        }
        $statement = $pdo->prepare('INSERT INTO classroom_media (classroom_id, user_id, caption, type, storage_path, mime, size_bytes, width, height, duration_seconds, status, moderation_reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$classId, $user['id'], $caption, $upload['type'], $upload['path'], $upload['mime'], $upload['size'], $upload['width'], $upload['height'], $upload['duration'], $final['decision'], $final['reason']]);
        $mediaId = (int) $pdo->lastInsertId();
        $queueModeration('classroom_media', $mediaId, $final);
        flash($final['decision'] === 'approved' ? 'success' : 'info', $final['decision'] === 'approved' ? 'Fișierul a fost adăugat clasei.' : 'Fișierul este vizibil doar ție până la verificare.');
    } catch (\RuntimeException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect('/class?id=' . $classId);
}

if ($path === '/actions/post' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $body = trim((string) ($_POST['body'] ?? ''));
    $privacy = in_array($_POST['privacy'] ?? '', ['public', 'friends'], true) ? $_POST['privacy'] : 'public';
    $file = $_FILES['media'] ?? $_FILES['image'] ?? null;
    $hasUpload = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if (($body === '' && !$hasUpload) || mb_strlen($body) > 3000) {
        flash('error', 'Scrie un mesaj sau alege o fotografie/un videoclip.');
        redirect('/');
    }
    $upload = null;
    try {
        if ($hasUpload) {
            $upload = $mediaUploads->store($file);
        }
        $decisions = [$moderation->text($body)];
        if ($upload) {
            $decisions[] = $upload['decision'];
        }
        $final = $combineModeration(...$decisions);
        if ($final['decision'] === 'rejected') {
            if ($upload) {
                delete_owned_upload($upload['path']);
            }
            flash('error', 'Postarea a fost blocată: ' . ($final['reason'] ?? 'conținut interzis'));
            redirect('/');
        }
        $pdo->beginTransaction();
        $statement = $pdo->prepare('INSERT INTO posts (user_id, body, privacy, status, moderation_reason) VALUES (?, ?, ?, ?, ?)');
        $statement->execute([$user['id'], $body, $privacy, $final['decision'], $final['reason']]);
        $postId = (int) $pdo->lastInsertId();
        if ($upload) {
            $statement = $pdo->prepare('INSERT INTO post_media (post_id, type, storage_path, mime, size_bytes, width, height, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([$postId, $upload['type'], $upload['path'], $upload['mime'], $upload['size'], $upload['width'], $upload['height'], $final['decision']]);
        }
        $queueModeration('post', $postId, $final);
        $pdo->commit();
        flash($final['decision'] === 'approved' ? 'success' : 'info', $final['decision'] === 'approved' ? 'Postarea a fost publicată.' : 'Postarea este în verificare și nu apare încă altor persoane.');
    } catch (\RuntimeException $exception) {
        if ($upload) {
            delete_owned_upload($upload['path']);
        }
        flash('error', $exception->getMessage());
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($upload) {
            delete_owned_upload($upload['path']);
        }
        throw $exception;
    }
    redirect($_SERVER['HTTP_REFERER'] ?? '/');
}

if ($path === '/actions/message' && $method === 'POST') {
    $user = require_auth();
    verify_csrf();
    $recipientId = (int) ($_POST['recipient_id'] ?? 0);
    $body = trim((string) ($_POST['body'] ?? ''));
    $recipient = $pdo->prepare('SELECT u.id, s.messages_permission FROM users u JOIN user_settings s ON s.user_id = u.id WHERE u.id = ?');
    $recipient->execute([$recipientId]);
    $target = $recipient->fetch();
    $blocked = $pdo->prepare('SELECT COUNT(*) FROM blocks WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)');
    $blocked->execute([$user['id'], $recipientId, $recipientId, $user['id']]);
    $friends = $pdo->prepare("SELECT COUNT(*) FROM friendships WHERE status = 'accepted' AND ((requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?))");
    $friends->execute([$user['id'], $recipientId, $recipientId, $user['id']]);
    $isFriend = (int) $friends->fetchColumn() > 0;
    $allowed = $target && !$blocked->fetchColumn() && ($target['messages_permission'] === 'everyone' || ($target['messages_permission'] === 'friends' && $isFriend));
    if (!$allowed || $recipientId === (int) $user['id'] || $body === '' || mb_strlen($body) > 2000) {
        flash('error', 'Mesajul nu poate fi trimis din cauza setărilor de confidențialitate sau a blocării.');
        redirect('/messages' . ($recipientId ? '?with=' . $recipientId : ''));
    }
    $decision = $moderation->text($body);
    if ($decision['decision'] !== 'approved') {
        flash('error', $decision['decision'] === 'rejected' ? 'Mesajul conține expresii interzise.' : 'Mesajul necesită verificare și nu a fost trimis.');
        redirect('/messages?with=' . $recipientId);
    }
    $pdo->prepare('INSERT INTO messages (sender_id, recipient_id, body) VALUES (?, ?, ?)')->execute([$user['id'], $recipientId, $body]);
    $messageId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, entity_id) VALUES (?, ?, 'message', ?)")->execute([$recipientId, $user['id'], $messageId]);
    redirect('/messages?with=' . $recipientId);
}

if ($path === '/actions/moderate' && $method === 'POST') {
    $moderator = require_moderator();
    verify_csrf();
    $queueId = (int) ($_POST['queue_id'] ?? 0);
    $decision = ($_POST['decision'] ?? '') === 'approve' ? 'approved' : 'rejected';
    $statement = $pdo->prepare("SELECT * FROM moderation_queue WHERE id = ? AND status = 'pending'");
    $statement->execute([$queueId]);
    if ($item = $statement->fetch()) {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE moderation_queue SET status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$decision, $moderator['id'], $queueId]);
        $pathToDelete = null;
        if ($item['entity_type'] === 'post') {
            $pdo->prepare('UPDATE posts SET status = ?, moderation_reason = NULL WHERE id = ?')->execute([$decision, $item['entity_id']]);
            $media = $pdo->prepare('SELECT storage_path FROM post_media WHERE post_id = ?');
            $media->execute([$item['entity_id']]);
            $pathToDelete = $media->fetchColumn() ?: null;
            $pdo->prepare('UPDATE post_media SET status = ? WHERE post_id = ?')->execute([$decision, $item['entity_id']]);
        } elseif (in_array($item['entity_type'], ['user_media', 'classroom_media'], true)) {
            $table = $item['entity_type'];
            $media = $pdo->prepare("SELECT storage_path FROM {$table} WHERE id = ?");
            $media->execute([$item['entity_id']]);
            $pathToDelete = $media->fetchColumn() ?: null;
            $pdo->prepare("UPDATE {$table} SET status = ?, moderation_reason = NULL WHERE id = ?")->execute([$decision, $item['entity_id']]);
        } elseif ($item['entity_type'] === 'classroom_item') {
            $pdo->prepare('UPDATE classroom_items SET status = ?, moderation_reason = NULL WHERE id = ?')->execute([$decision, $item['entity_id']]);
        } elseif ($item['entity_type'] === 'profile_media') {
            $media = $pdo->prepare('SELECT * FROM profile_media WHERE id = ?');
            $media->execute([$item['entity_id']]);
            $profileMedia = $media->fetch();
            if ($profileMedia) {
                $pathToDelete = $profileMedia['storage_path'];
                if ($decision === 'approved') {
                    $old = $pdo->prepare("SELECT storage_path FROM profile_media WHERE user_id = ? AND kind = ? AND status = 'approved' AND id != ?");
                    $old->execute([$profileMedia['user_id'], $profileMedia['kind'], $profileMedia['id']]);
                    $oldPaths = $old->fetchAll(\PDO::FETCH_COLUMN);
                    $pdo->prepare("UPDATE profile_media SET status = 'rejected' WHERE user_id = ? AND kind = ? AND status = 'approved' AND id != ?")
                        ->execute([$profileMedia['user_id'], $profileMedia['kind'], $profileMedia['id']]);
                    $pdo->prepare("UPDATE profile_media SET status = 'approved', moderation_reason = NULL WHERE id = ?")->execute([$profileMedia['id']]);
                    $pathToDelete = null;
                } else {
                    $oldPaths = [];
                    $pdo->prepare("UPDATE profile_media SET status = 'rejected' WHERE id = ?")->execute([$profileMedia['id']]);
                }
            }
        }
        $pdo->commit();
        foreach ($oldPaths ?? [] as $oldPath) {
            delete_owned_upload((string) $oldPath);
        }
        if ($decision === 'rejected' && $pathToDelete) {
            delete_owned_upload((string) $pathToDelete);
        }
    }
    redirect('/moderation');
}
