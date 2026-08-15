<?php

declare(strict_types=1);

namespace App;

use PDO;

final class SocialRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function dashboardStats(): array
    {
        return [
            'members' => (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'online' => (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE last_seen_at >= datetime('now', '-15 minutes')")->fetchColumn(),
            'posts' => (int) $this->pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'approved'")->fetchColumn(),
        ];
    }

    public function feed(int $viewerId, int $limit = 30): array
    {
        $sql = "SELECT p.*, u.username, u.first_name, u.last_name, u.city, u.avatar_url,
                    (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.id) AS reactions_count,
                    (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.status = 'approved') AS comments_count,
                    (SELECT kind FROM reactions mr WHERE mr.post_id = p.id AND mr.user_id = :viewer LIMIT 1) AS my_reaction,
                    EXISTS(
                        SELECT 1 FROM friendships f
                        WHERE f.status = 'accepted'
                          AND ((f.requester_id = :viewer AND f.addressee_id = p.user_id)
                            OR (f.addressee_id = :viewer AND f.requester_id = p.user_id))
                    ) AS is_friend,
                    pm.id AS media_id, pm.mime AS media_mime, pm.status AS media_status
                FROM posts p
                JOIN users u ON u.id = p.user_id
                LEFT JOIN post_media pm ON pm.post_id = p.id AND pm.status != 'rejected'
                WHERE (p.status = 'approved' OR p.user_id = :viewer)
                  AND NOT EXISTS (SELECT 1 FROM blocks b WHERE (b.blocker_id = :viewer AND b.blocked_id = p.user_id) OR (b.blocker_id = p.user_id AND b.blocked_id = :viewer))
                  AND (p.privacy = 'public' OR p.user_id = :viewer OR EXISTS(
                        SELECT 1 FROM friendships fp
                        WHERE fp.status = 'accepted'
                          AND ((fp.requester_id = :viewer AND fp.addressee_id = p.user_id)
                            OR (fp.addressee_id = :viewer AND fp.requester_id = p.user_id))
                  ))
                ORDER BY p.created_at DESC
                LIMIT :limit";
        $statement = $this->pdo->prepare($sql);
        $statement->bindValue(':viewer', $viewerId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();
        $posts = $statement->fetchAll();

        $commentsByPost = $this->commentsForPosts(array_column($posts, 'id'));
        foreach ($posts as &$post) {
            $createdAt = new \DateTimeImmutable($post['created_at'], new \DateTimeZone('UTC'));
            $ageHours = max(0.0, (time() - $createdAt->getTimestamp()) / 3600);
            $post['feed_score'] = round(
                ((int) $post['is_friend'] * 35)
                + min(25, (int) $post['reactions_count'] * 2 + (int) $post['comments_count'] * 3)
                + max(0, 40 - ($ageHours * 1.5)),
                2
            );
            $post['comments'] = $commentsByPost[(int) $post['id']] ?? [];
        }
        unset($post);

        usort($posts, static fn (array $a, array $b): int => $b['feed_score'] <=> $a['feed_score']);
        return $posts;
    }

    public function comments(int $postId): array
    {
        $statement = $this->pdo->prepare("SELECT c.*, u.username, u.first_name, u.last_name
            FROM comments c JOIN users u ON u.id = c.user_id
            WHERE c.post_id = ? AND c.status = 'approved' ORDER BY c.created_at ASC LIMIT 20");
        $statement->execute([$postId]);
        return $statement->fetchAll();
    }

    private function commentsForPosts(array $postIds): array
    {
        $postIds = array_values(array_unique(array_filter(array_map('intval', $postIds), static fn (int $id): bool => $id > 0)));
        if (!$postIds) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $statement = $this->pdo->prepare("SELECT * FROM (
                SELECT c.*, u.username, u.first_name, u.last_name,
                    ROW_NUMBER() OVER (PARTITION BY c.post_id ORDER BY c.created_at ASC) AS comment_rank
                FROM comments c
                JOIN users u ON u.id = c.user_id
                WHERE c.status = 'approved' AND c.post_id IN ({$placeholders})
            ) ranked
            WHERE comment_rank <= 20
            ORDER BY post_id, created_at ASC");
        $statement->execute($postIds);

        $grouped = [];
        foreach ($statement->fetchAll() as $comment) {
            $grouped[(int) $comment['post_id']][] = $comment;
        }
        return $grouped;
    }

    public function stars(int $limit = 8): array
    {
        $statement = $this->pdo->prepare("SELECT u.*,
                COALESCE((SELECT SUM(ps.stars) FROM profile_stars ps WHERE ps.receiver_id = u.id), 0) AS stars
            FROM users u ORDER BY stars DESC, u.last_seen_at DESC LIMIT ?");
        $statement->bindValue(1, $limit, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    public function people(int $viewerId, string $query = '', int $limit = 40, string $gender = '', string $city = ''): array
    {
        $like = '%' . $query . '%';
        $statement = $this->pdo->prepare("SELECT u.*,
                (SELECT status FROM friendships f WHERE
                    (f.requester_id = :viewer AND f.addressee_id = u.id)
                    OR (f.addressee_id = :viewer AND f.requester_id = u.id) LIMIT 1) AS friendship_status,
                (SELECT requester_id FROM friendships f WHERE
                    (f.requester_id = :viewer AND f.addressee_id = u.id)
                    OR (f.addressee_id = :viewer AND f.requester_id = u.id) LIMIT 1) AS friendship_requester,
                (SELECT COUNT(*) FROM users mutual
                    WHERE mutual.id != :viewer AND mutual.id != u.id
                      AND EXISTS (SELECT 1 FROM friendships vf WHERE vf.status = 'accepted' AND ((vf.requester_id = :viewer AND vf.addressee_id = mutual.id) OR (vf.addressee_id = :viewer AND vf.requester_id = mutual.id)))
                      AND EXISTS (SELECT 1 FROM friendships uf WHERE uf.status = 'accepted' AND ((uf.requester_id = u.id AND uf.addressee_id = mutual.id) OR (uf.addressee_id = u.id AND uf.requester_id = mutual.id)))) AS mutual_friends,
                CASE WHEN lower(u.city) = lower((SELECT city FROM users WHERE id = :viewer)) THEN 1 ELSE 0 END AS same_city,
                COALESCE((SELECT SUM(ps.stars) FROM profile_stars ps WHERE ps.receiver_id = u.id), 0) AS received_stars
            FROM users u
            WHERE u.id != :viewer
              AND NOT EXISTS (SELECT 1 FROM blocks b WHERE (b.blocker_id = :viewer AND b.blocked_id = u.id) OR (b.blocker_id = u.id AND b.blocked_id = :viewer))
              AND (:query = '' OR u.first_name || ' ' || u.last_name || ' ' || u.city LIKE :like)
              AND (:gender = '' OR u.gender = :gender)
              AND (:city = '' OR lower(u.city) = lower(:city))
            ORDER BY mutual_friends DESC, same_city DESC, received_stars DESC, RANDOM() LIMIT :limit");
        $statement->bindValue(':viewer', $viewerId, PDO::PARAM_INT);
        $statement->bindValue(':query', $query);
        $statement->bindValue(':like', $like);
        $statement->bindValue(':gender', $gender);
        $statement->bindValue(':city', $city);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    public function cityStats(): array
    {
        return $this->pdo->query("SELECT city, COUNT(*) AS people_count FROM users
            WHERE trim(city) != '' GROUP BY lower(city) ORDER BY people_count DESC, city ASC")->fetchAll();
    }

    public function profileByUsername(string $username, int $viewerId): ?array
    {
        $statement = $this->pdo->prepare("SELECT u.*, s.profile_visibility, s.birthdate_visibility,
                (SELECT COUNT(*) FROM friendships f WHERE f.status = 'accepted' AND (f.requester_id = u.id OR f.addressee_id = u.id)) AS friends_count,
                (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id AND p.status = 'approved') AS posts_count,
                (SELECT COUNT(*) FROM user_media m WHERE m.user_id = u.id AND m.status = 'approved') AS media_count,
                COALESCE((SELECT SUM(ps.stars) FROM profile_stars ps WHERE ps.receiver_id = u.id), 0) AS received_stars,
                COALESCE((SELECT ps.stars FROM profile_stars ps WHERE ps.giver_id = :viewer AND ps.receiver_id = u.id), 0) AS viewer_given_stars,
                COALESCE((SELECT sw.balance FROM star_wallets sw WHERE sw.user_id = :viewer), 0) AS viewer_star_balance,
                (SELECT status FROM friendships f WHERE
                    (f.requester_id = :viewer AND f.addressee_id = u.id)
                    OR (f.addressee_id = :viewer AND f.requester_id = u.id) LIMIT 1) AS friendship_status,
                (SELECT requester_id FROM friendships f WHERE
                    (f.requester_id = :viewer AND f.addressee_id = u.id)
                    OR (f.addressee_id = :viewer AND f.requester_id = u.id) LIMIT 1) AS friendship_requester
            FROM users u JOIN user_settings s ON s.user_id = u.id
            WHERE lower(u.username) = lower(:username)
              AND NOT EXISTS (SELECT 1 FROM blocks b WHERE (b.blocker_id = :viewer AND b.blocked_id = u.id) OR (b.blocker_id = u.id AND b.blocked_id = :viewer))
            LIMIT 1");
        $statement->execute(['viewer' => $viewerId, 'username' => $username]);
        $user = $statement->fetch();
        if (!$user) {
            return null;
        }
        if ((int) $user['id'] !== $viewerId && $user['profile_visibility'] === 'friends' && $user['friendship_status'] !== 'accepted') {
            return null;
        }
        return $user;
    }

    public function profileFriends(int $userId): array
    {
        $statement = $this->pdo->prepare("SELECT u.* FROM users u
            WHERE EXISTS (SELECT 1 FROM friendships f WHERE f.status = 'accepted'
                AND ((f.requester_id = ? AND f.addressee_id = u.id) OR (f.addressee_id = ? AND f.requester_id = u.id)))
            ORDER BY u.first_name, u.last_name");
        $statement->execute([$userId, $userId]);
        return $statement->fetchAll();
    }

    public function profileMedia(int $userId, int $viewerId): array
    {
        $statement = $this->pdo->prepare("SELECT * FROM user_media
            WHERE user_id = ? AND (status = 'approved' OR user_id = ?) AND status != 'rejected'
            ORDER BY created_at DESC LIMIT 100");
        $statement->execute([$userId, $viewerId]);
        return $statement->fetchAll();
    }

    public function profilePosts(int $userId, int $viewerId): array
    {
        $statement = $this->pdo->prepare("SELECT p.*, u.username, u.first_name, u.last_name, u.city, u.avatar_url,
                (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.id) AS reactions_count,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.status = 'approved') AS comments_count,
                (SELECT kind FROM reactions mr WHERE mr.post_id = p.id AND mr.user_id = ? LIMIT 1) AS my_reaction,
                pm.id AS media_id, pm.mime AS media_mime, pm.status AS media_status
            FROM posts p JOIN users u ON u.id = p.user_id
            LEFT JOIN post_media pm ON pm.post_id = p.id AND pm.status != 'rejected'
            WHERE p.user_id = ? AND (p.status = 'approved' OR p.user_id = ?)
            ORDER BY p.created_at DESC LIMIT 30");
        $statement->execute([$viewerId, $userId, $viewerId]);
        $posts = $statement->fetchAll();
        $commentsByPost = $this->commentsForPosts(array_column($posts, 'id'));
        foreach ($posts as &$post) {
            $post['comments'] = $commentsByPost[(int) $post['id']] ?? [];
        }
        unset($post);
        return $posts;
    }

    public function notificationList(int $userId): array
    {
        $statement = $this->pdo->prepare("SELECT n.*, u.username, u.first_name, u.last_name
            FROM notifications n LEFT JOIN users u ON u.id = n.actor_id
            WHERE n.user_id = ? ORDER BY n.created_at DESC LIMIT 50");
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public function unreadNotificationCount(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $statement->execute([$userId]);
        return (int) $statement->fetchColumn();
    }

    public function conversations(int $userId): array
    {
        $statement = $this->pdo->prepare("SELECT u.*,
                (SELECT body FROM messages m WHERE
                    (m.sender_id = :uid AND m.recipient_id = u.id) OR (m.sender_id = u.id AND m.recipient_id = :uid)
                    ORDER BY m.created_at DESC LIMIT 1) AS last_message,
                (SELECT created_at FROM messages m WHERE
                    (m.sender_id = :uid AND m.recipient_id = u.id) OR (m.sender_id = u.id AND m.recipient_id = :uid)
                    ORDER BY m.created_at DESC LIMIT 1) AS last_message_at
            FROM users u WHERE u.id != :uid AND EXISTS(
                SELECT 1 FROM messages m WHERE
                (m.sender_id = :uid AND m.recipient_id = u.id) OR (m.sender_id = u.id AND m.recipient_id = :uid)
            ) ORDER BY last_message_at DESC");
        $statement->execute(['uid' => $userId]);
        return $statement->fetchAll();
    }

    public function thread(int $userId, int $otherId): array
    {
        $statement = $this->pdo->prepare("SELECT m.*, u.first_name, u.last_name, u.username
            FROM messages m JOIN users u ON u.id = m.sender_id
            WHERE (m.sender_id = ? AND m.recipient_id = ?) OR (m.sender_id = ? AND m.recipient_id = ?)
            ORDER BY m.created_at ASC LIMIT 100");
        $statement->execute([$userId, $otherId, $otherId, $userId]);
        return $statement->fetchAll();
    }

    public function moderationQueue(): array
    {
        return $this->pdo->query("SELECT mq.*,
                COALESCE(p.body, um.caption, cm.caption, ci.title || ' — ' || ci.body, CASE prm.kind WHEN 'avatar' THEN 'Poză de profil' WHEN 'cover' THEN 'Copertă profil' END, '') AS body,
                COALESCE(p.user_id, um.user_id, cm.user_id, ci.user_id, prm.user_id) AS owner_id,
                u.username, u.first_name, u.last_name,
                COALESCE(pm.id, um.id, cm.id, prm.id) AS media_id,
                COALESCE(pm.type, um.type, cm.type, 'image') AS media_type
            FROM moderation_queue mq
            LEFT JOIN posts p ON mq.entity_type = 'post' AND p.id = mq.entity_id
            LEFT JOIN post_media pm ON mq.entity_type = 'post' AND pm.post_id = p.id
            LEFT JOIN user_media um ON mq.entity_type = 'user_media' AND um.id = mq.entity_id
            LEFT JOIN classroom_media cm ON mq.entity_type = 'classroom_media' AND cm.id = mq.entity_id
            LEFT JOIN classroom_items ci ON mq.entity_type = 'classroom_item' AND ci.id = mq.entity_id
            LEFT JOIN profile_media prm ON mq.entity_type = 'profile_media' AND prm.id = mq.entity_id
            LEFT JOIN users u ON u.id = COALESCE(p.user_id, um.user_id, cm.user_id, ci.user_id, prm.user_id)
            WHERE mq.status = 'pending' ORDER BY mq.created_at ASC LIMIT 100")->fetchAll();
    }
}
