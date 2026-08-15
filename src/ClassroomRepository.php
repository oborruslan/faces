<?php

declare(strict_types=1);

namespace App;

use PDO;

final class ClassroomRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function forUser(int $userId): array
    {
        $statement = $this->pdo->prepare("SELECT c.*, cm.role,
                (SELECT COUNT(*) FROM classroom_members x WHERE x.classroom_id = c.id AND x.status = 'active') AS members_count,
                (SELECT COUNT(*) FROM classroom_items i WHERE i.classroom_id = c.id AND i.status = 'approved') AS items_count
            FROM classrooms c JOIN classroom_members cm ON cm.classroom_id = c.id
            WHERE cm.user_id = ? AND cm.status = 'active' AND c.status = 'active'
            ORDER BY c.created_at DESC");
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public function membership(int $classroomId, int $userId): ?array
    {
        $statement = $this->pdo->prepare("SELECT cm.*, c.name, c.owner_id, c.invite_code
            FROM classroom_members cm JOIN classrooms c ON c.id = cm.classroom_id
            WHERE cm.classroom_id = ? AND cm.user_id = ? AND cm.status = 'active'");
        $statement->execute([$classroomId, $userId]);
        return $statement->fetch() ?: null;
    }

    public function details(int $classroomId, int $userId): ?array
    {
        if (!$this->membership($classroomId, $userId)) {
            return null;
        }
        $statement = $this->pdo->prepare('SELECT * FROM classrooms WHERE id = ?');
        $statement->execute([$classroomId]);
        return $statement->fetch() ?: null;
    }

    public function members(int $classroomId): array
    {
        $statement = $this->pdo->prepare("SELECT u.id, u.username, u.first_name, u.last_name, u.city, cm.role, cm.joined_at
            FROM classroom_members cm JOIN users u ON u.id = cm.user_id
            WHERE cm.classroom_id = ? AND cm.status = 'active'
            ORDER BY CASE cm.role WHEN 'class_admin' THEN 0 WHEN 'teacher' THEN 1 ELSE 2 END, u.first_name");
        $statement->execute([$classroomId]);
        return $statement->fetchAll();
    }

    public function items(int $classroomId, int $userId): array
    {
        $statement = $this->pdo->prepare("SELECT i.*, u.username, u.first_name, u.last_name,
                COALESCE(s.status, 'todo') AS my_status
            FROM classroom_items i JOIN users u ON u.id = i.user_id
            LEFT JOIN classroom_item_status s ON s.item_id = i.id AND s.user_id = :uid
            WHERE i.classroom_id = :cid AND (i.status = 'approved' OR i.user_id = :uid)
            ORDER BY CASE WHEN i.due_at IS NOT NULL AND i.due_at >= CURRENT_TIMESTAMP THEN 0 ELSE 1 END,
                     i.due_at ASC, i.created_at DESC");
        $statement->execute(['uid' => $userId, 'cid' => $classroomId]);
        return $statement->fetchAll();
    }

    public function media(int $classroomId, int $viewerId, bool $isModerator): array
    {
        $statement = $this->pdo->prepare("SELECT m.*, u.username, u.first_name, u.last_name
            FROM classroom_media m JOIN users u ON u.id = m.user_id
            WHERE m.classroom_id = :cid AND (m.status = 'approved' OR m.user_id = :uid OR :moderator = 1)
            ORDER BY m.created_at DESC LIMIT 80");
        $statement->execute(['cid' => $classroomId, 'uid' => $viewerId, 'moderator' => $isModerator ? 1 : 0]);
        return $statement->fetchAll();
    }

    public function canPublish(int $classroomId, int $userId): bool
    {
        $membership = $this->membership($classroomId, $userId);
        return $membership && in_array($membership['role'], ['teacher', 'class_admin'], true);
    }
}
