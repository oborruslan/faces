<?php

declare(strict_types=1);

use App\Auth;
use App\Database;
use App\GeoGate;
use App\ModerationService;
use App\SocialRepository;
use App\ClassroomRepository;
use App\MediaUploadService;

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

$baseConfig = require dirname(__DIR__) . '/config.example.php';
$localConfigPath = dirname(__DIR__) . '/config.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
$config = array_replace_recursive($baseConfig, is_array($localConfig) ? $localConfig : []);

date_default_timezone_set($config['app']['timezone']);

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name($config['app']['session_name']);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");

foreach ([$config['uploads']['directory'], dirname(__DIR__) . '/storage/logs'] as $directory) {
    if (!is_dir($directory)) {
        mkdir($directory, 0775, true);
    }
}

$database = new Database($config['database']);
$database->migrate(dirname(__DIR__) . '/database/schema.sql');
if ($config['app']['seed_demo']) {
    $database->seedDemo();
}

$pdo = $database->pdo();
$autoApproveProfileMediaLocally = $config['app']['env'] === 'local'
    && !empty($config['moderation']['local_profile_media_auto_approve']);
if ($autoApproveProfileMediaLocally) {
    $pendingProfileMedia = $pdo->query("SELECT id, user_id, kind FROM profile_media WHERE status = 'pending' ORDER BY id DESC")->fetchAll();
    if ($pendingProfileMedia) {
        $pdo->beginTransaction();
        try {
            $selected = [];
            $approveMedia = $pdo->prepare("UPDATE profile_media SET status = 'approved', moderation_reason = NULL WHERE id = ?");
            $rejectMedia = $pdo->prepare("UPDATE profile_media SET status = 'rejected' WHERE id = ?");
            $replaceOldMedia = $pdo->prepare("UPDATE profile_media SET status = 'rejected' WHERE user_id = ? AND kind = ? AND status = 'approved' AND id != ?");
            $finishQueue = $pdo->prepare("UPDATE moderation_queue SET status = ?, reviewed_at = CURRENT_TIMESTAMP WHERE entity_type = 'profile_media' AND entity_id = ? AND status = 'pending'");
            foreach ($pendingProfileMedia as $media) {
                $selectionKey = $media['user_id'] . ':' . $media['kind'];
                if (isset($selected[$selectionKey])) {
                    $rejectMedia->execute([$media['id']]);
                    $finishQueue->execute(['rejected', $media['id']]);
                    continue;
                }
                $selected[$selectionKey] = true;
                $replaceOldMedia->execute([$media['user_id'], $media['kind'], $media['id']]);
                $approveMedia->execute([$media['id']]);
                $finishQueue->execute(['approved', $media['id']]);
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }
}
$auth = new Auth($pdo);
$geo = new GeoGate($config['registration']);
$moderation = new ModerationService($config['moderation'], $config['app']['env']);
$social = new SocialRepository($pdo);
$classrooms = new ClassroomRepository($pdo);
$mediaUploads = new MediaUploadService($config['uploads'], $moderation);

require __DIR__ . '/support.php';

return compact('config', 'database', 'pdo', 'auth', 'geo', 'moderation', 'social', 'classrooms', 'mediaUploads');
