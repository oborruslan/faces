<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Auth
{
    private ?array $cachedUser = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function user(): ?array
    {
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id < 1) {
            return null;
        }

        if ($this->cachedUser !== null && (int) $this->cachedUser['id'] === $id) {
            return $this->cachedUser;
        }

        $this->ensureSettings($id);
        $statement = $this->pdo->prepare('SELECT u.*, s.session_version FROM users u JOIN user_settings s ON s.user_id = u.id WHERE u.id = ?');
        $statement->execute([$id]);
        $user = $statement->fetch();
        if ($user) {
            $sessionVersion = (int) ($_SESSION['session_version'] ?? $user['session_version']);
            if ($sessionVersion !== (int) $user['session_version']) {
                $this->logout();
                return null;
            }
            $_SESSION['session_version'] = (int) $user['session_version'];
        }
        $this->cachedUser = $user ?: null;
        return $this->cachedUser;
    }

    public function id(): int
    {
        return (int) ($this->user()['id'] ?? 0);
    }

    public function attempt(string $login, string $password): bool
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE lower(email) = lower(?) OR lower(username) = lower(?) LIMIT 1');
        $statement->execute([$login, $login]);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $this->ensureSettings((int) $user['id']);
        $_SESSION['session_version'] = $this->sessionVersion((int) $user['id']);
        $this->cachedUser = $user;
        $this->pdo->prepare('UPDATE users SET last_seen_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$user['id']]);
        return true;
    }

    public function login(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $this->ensureSettings($userId);
        $_SESSION['session_version'] = $this->sessionVersion($userId);
        $this->cachedUser = null;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        $this->cachedUser = null;
    }

    public function isModerator(): bool
    {
        return in_array($this->user()['role'] ?? '', ['moderator', 'admin'], true);
    }

    public function keepCurrentSession(int $version): void
    {
        $_SESSION['session_version'] = $version;
        $this->cachedUser = null;
    }

    private function ensureSettings(int $userId): void
    {
        $this->pdo->prepare('INSERT OR IGNORE INTO user_settings (user_id) VALUES (?)')->execute([$userId]);
        $this->pdo->prepare('INSERT OR IGNORE INTO star_wallets (user_id) VALUES (?)')->execute([$userId]);
    }

    private function sessionVersion(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT session_version FROM user_settings WHERE user_id = ?');
        $statement->execute([$userId]);
        return (int) ($statement->fetchColumn() ?: 1);
    }
}
