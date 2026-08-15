<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

final class Database
{
    private PDO $pdo;

    public function __construct(private readonly array $config)
    {
        $this->pdo = new PDO(
            $config['dsn'],
            $config['user'],
            $config['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        if ($this->driver() === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
            $this->pdo->exec('PRAGMA journal_mode = WAL');
        }
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function driver(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public function migrate(string $schemaPath): void
    {
        if ($this->driver() !== 'sqlite') {
            return;
        }

        $schema = file_get_contents($schemaPath);
        if ($schema === false) {
            throw new RuntimeException('Schema bazei de date nu poate fi citită.');
        }

        $this->pdo->exec($schema);
        $this->pdo->exec('PRAGMA optimize');
    }

    public function seedDemo(): void
    {
        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($count > 0) {
            $this->ensureDemoStudent();
            $this->seedClassroomDemo();
            $this->seedStarsDemo();
            return;
        }

        $this->pdo->beginTransaction();

        try {
            $users = [
                ['admin', 'admin@faces.local', 'Ana', 'Rusu', 'female', '1994-04-18', 'Chișinău', 'Construim o comunitate sigură pentru Moldova.', 'admin'],
                ['maria.c', 'maria@faces.local', 'Maria', 'Ceban', 'female', '1998-07-11', 'Bălți', 'Fotografie, cafea și călătorii prin Moldova.', 'member'],
                ['ionut.md', 'ionut@faces.local', 'Ionuț', 'Munteanu', 'male', '1995-02-03', 'Chișinău', 'Muzică, tehnologie și oameni buni.', 'member'],
                ['diana_s', 'diana@faces.local', 'Diana', 'Sârbu', 'female', '2000-09-22', 'Orhei', 'Descopăr locuri frumoase în fiecare weekend.', 'member'],
                ['victor.b', 'victor@faces.local', 'Victor', 'Balan', 'male', '1992-12-08', 'Cahul', 'Sport, prieteni și viața de acasă.', 'member'],
                ['natalia.v', 'natalia@faces.local', 'Natalia', 'Vieru', 'female', '1997-03-14', 'Ungheni', 'Designer și iubitoare de tradiții locale.', 'moderator'],
            ];

            $insertUser = $this->pdo->prepare(
                'INSERT INTO users (username, email, password_hash, first_name, last_name, gender, birth_date, city, bio, role, verified_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
            );
            $password = password_hash('Demo1234!', PASSWORD_DEFAULT);
            foreach ($users as $user) {
                $insertUser->execute([$user[0], $user[1], $password, $user[2], $user[3], $user[4], $user[5], $user[6], $user[7], $user[8]]);
            }

            $this->pdo->exec("INSERT INTO friendships (requester_id, addressee_id, status) VALUES
                (1, 2, 'accepted'), (1, 3, 'accepted'), (2, 4, 'accepted'), (3, 5, 'accepted'), (6, 1, 'accepted')");

            $posts = [
                [2, 'Bună dimineața, Moldova! Cine mai ține minte serile petrecute pe vechiul Faces.md? ☀️', '-45 minutes'],
                [3, 'Propun ca aici să redescoperim oamenii din orașele noastre, fără zgomot și fără conținut toxic.', '-2 hours'],
                [4, 'Weekendul acesta merg la Orheiul Vechi. Ce locuri îmi recomandați să fotografiez?', '-5 hours'],
                [6, 'Regula comunității: respectăm oamenii, raportăm conținutul periculos și păstrăm discuțiile curate. 💙', '-1 day'],
                [5, 'Cine este din Cahul? Facem un club local pentru alergare și drumeții.', '-2 days'],
            ];
            $insertPost = $this->pdo->prepare(
                "INSERT INTO posts (user_id, body, status, created_at, updated_at) VALUES (?, ?, 'approved', datetime('now', ?), datetime('now', ?))"
            );
            foreach ($posts as $post) {
                $insertPost->execute([$post[0], $post[1], $post[2], $post[2]]);
            }

            $this->pdo->exec("INSERT INTO reactions (post_id, user_id, kind) VALUES
                (1, 1, 'heart'), (1, 3, 'like'), (1, 4, 'heart'), (2, 1, 'bravo'),
                (2, 2, 'like'), (3, 2, 'like'), (4, 1, 'heart'), (4, 3, 'bravo')");
            $this->pdo->exec("INSERT INTO comments (post_id, user_id, body) VALUES
                (1, 1, 'Ținem minte și îl reconstruim mai frumos.'),
                (3, 2, 'La răsărit este minunat. Ia și un obiectiv larg!'),
                (4, 3, 'Exact comunitatea de care avem nevoie.')");

            $this->pdo->commit();
            $this->ensureDemoStudent();
            $this->seedClassroomDemo();
            $this->seedStarsDemo();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    private function seedClassroomDemo(): void
    {
        $exists = (int) $this->pdo->query('SELECT COUNT(*) FROM classrooms')->fetchColumn();
        $users = (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($users < 4) {
            return;
        }

        if ($exists > 0) {
            $classroomId = (int) $this->pdo->query('SELECT id FROM classrooms ORDER BY id LIMIT 1')->fetchColumn();
            $studentId = (int) $this->pdo->query("SELECT id FROM users WHERE username = 'elev.md' LIMIT 1")->fetchColumn();
            if ($classroomId && $studentId) {
                $this->pdo->prepare("INSERT OR IGNORE INTO classroom_members (classroom_id, user_id, role) VALUES (?, ?, 'student')")
                    ->execute([$classroomId, $studentId]);
            }
            return;
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec("INSERT OR IGNORE INTO user_settings (user_id) SELECT id FROM users");
            $statement = $this->pdo->prepare("INSERT INTO classrooms
                (name, school, grade, letter, city, owner_id, invite_code, description)
                VALUES (?, ?, ?, ?, ?, 1, ?, ?)");
            $statement->execute([
                'Clasa a X-a A', 'Liceul Teoretic Moldova', '10', 'A', 'Chișinău', 'LICEU10A',
                'Camera privată a clasei: teme, anunțuri, sarcini și amintiri.',
            ]);
            $classroomId = (int) $this->pdo->lastInsertId();
            $member = $this->pdo->prepare('INSERT INTO classroom_members (classroom_id, user_id, role) VALUES (?, ?, ?)');
            foreach ([[1, 'class_admin'], [2, 'teacher'], [3, 'student'], [4, 'student']] as [$userId, $role]) {
                $member->execute([$classroomId, $userId, $role]);
            }
            $item = $this->pdo->prepare("INSERT INTO classroom_items (classroom_id, user_id, type, title, body, due_at)
                VALUES (?, ?, ?, ?, ?, ?)");
            $item->execute([$classroomId, 2, 'homework', 'Tema la limba română', 'Citiți capitolul 4 și pregătiți un rezumat de o pagină.', date('Y-m-d 18:00:00', strtotime('+2 days'))]);
            $item->execute([$classroomId, 1, 'task', 'Pregătirea panoului clasei', 'Aduceți câte o fotografie pentru panoul aniversar.', date('Y-m-d 12:00:00', strtotime('+5 days'))]);
            $item->execute([$classroomId, 2, 'announcement', 'Consultație după ore', 'Miercuri, la 15:30, în cabinetul 204.', null]);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    private function ensureDemoStudent(): void
    {
        $exists = $this->pdo->query("SELECT id FROM users WHERE username = 'elev.md' LIMIT 1")->fetchColumn();
        if ($exists) {
            return;
        }
        $birthDate = ((int) date('Y') - 17) . '-09-15';
        $statement = $this->pdo->prepare("INSERT INTO users
            (username, email, password_hash, first_name, last_name, gender, birth_date, city, bio, role, verified_at)
            VALUES (?, ?, ?, ?, ?, 'other', ?, ?, ?, 'member', CURRENT_TIMESTAMP)");
        $statement->execute([
            'elev.md', 'elev@faces.local', password_hash('Demo1234!', PASSWORD_DEFAULT),
            'Alex', 'Lungu', $birthDate, 'Chișinău', 'Elev, pasionat de tehnologie și proiectele clasei.',
        ]);
        $studentId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT OR IGNORE INTO user_settings (user_id) VALUES (?)')->execute([$studentId]);
        $this->pdo->prepare('INSERT OR IGNORE INTO star_wallets (user_id) VALUES (?)')->execute([$studentId]);
    }

    private function seedStarsDemo(): void
    {
        $this->pdo->exec('INSERT OR IGNORE INTO star_wallets (user_id) SELECT id FROM users');
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM profile_stars')->fetchColumn() > 0) {
            return;
        }
        $ids = [];
        foreach ($this->pdo->query("SELECT id, username FROM users WHERE username IN ('admin', 'maria.c', 'ionut.md', 'diana_s', 'natalia.v')") as $row) {
            $ids[$row['username']] = (int) $row['id'];
        }
        $awards = [
            ['admin', 'maria.c', 1], ['maria.c', 'admin', 2], ['ionut.md', 'maria.c', 1], ['diana_s', 'natalia.v', 3],
        ];
        $this->pdo->beginTransaction();
        try {
            $insert = $this->pdo->prepare('INSERT INTO profile_stars (giver_id, receiver_id, stars) VALUES (?, ?, ?)');
            $spend = $this->pdo->prepare('UPDATE star_wallets SET balance = balance - ?, lifetime_spent = lifetime_spent + ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?');
            foreach ($awards as [$giver, $receiver, $stars]) {
                if (isset($ids[$giver], $ids[$receiver])) {
                    $insert->execute([$ids[$giver], $ids[$receiver], $stars]);
                    $spend->execute([$stars, $stars, $ids[$giver]]);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }
}
