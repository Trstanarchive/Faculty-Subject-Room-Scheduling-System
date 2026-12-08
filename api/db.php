<?php
// Database connection, table setup, the default admin account and the login checks
declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Stops the request unless an admin is logged in
function require_admin(): void {
    if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
        json_response(['success' => false, 'message' => 'Not authorized.'], 401);
    }
}

// Stops the request unless a faculty member is logged in
function require_faculty(): void {
    if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'faculty') {
        json_response(['success' => false, 'message' => 'Not authorized.'], 401);
    }
}

// Finds the Faculty Management record that belongs to a login, and creates it if it is missing.
// This is how a faculty member who signs up appears in the admin's Faculty Management list.
function link_faculty_record(PDO $db, int $userId, string $name, string $email): int {
    $stmt = $db->prepare('SELECT id FROM faculty WHERE user_id = ?');
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    if ($id) return (int)$id;

    // The admin may have added this person already, so match them by email
    $stmt = $db->prepare('SELECT id FROM faculty WHERE user_id IS NULL AND lower(email) = lower(?)');
    $stmt->execute([$email]);
    $id = $stmt->fetchColumn();
    if ($id) {
        $db->prepare('UPDATE faculty SET user_id = ? WHERE id = ?')->execute([$userId, $id]);
        return (int)$id;
    }

    $db->prepare('INSERT INTO faculty (full_name, email, user_id) VALUES (?,?,?)')->execute([$name, $email, $userId]);
    return (int)$db->lastInsertId();
}

// The faculty record of the logged-in faculty member (used by the faculty pages)
function current_faculty_id(PDO $db): int {
    $stmt = $db->prepare('SELECT full_name, email FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        json_response(['success' => false, 'message' => 'Not authorized.'], 401);
    }
    return link_faculty_record($db, (int)$_SESSION['user_id'], $user['full_name'], $user['email']);
}

// Returns a message if the room, faculty or section is already booked at that time, or null if everything is free.
// $ignoreId skips one schedule (used when replacing it).
function schedule_conflict(PDO $db, string $day, string $start, string $end, int $roomId, int $facultyId, int $sectionId, int $ignoreId = 0): ?string {
    // Two classes clash when the new one starts before the old one ends
    // AND ends after the old one starts. Back-to-back classes (8-10 and 10-12) are allowed.
    $checks = [
        'room_id'    => [$roomId,    'That room is already booked'],
        'faculty_id' => [$facultyId, 'That faculty already has a class'],
        'section_id' => [$sectionId, 'That section already has a class'],
    ];
    foreach ($checks as $col => [$value, $text]) {   // $col comes from the fixed list above, so it is safe to use in SQL
        $stmt = $db->prepare("
            SELECT s.subject_code, sc.start_time, sc.end_time
            FROM schedules sc JOIN subjects s ON s.id = sc.subject_id
            WHERE sc.day_of_week = ? AND sc.{$col} = ? AND sc.start_time < ? AND sc.end_time > ?
              AND sc.id != ?
            LIMIT 1
        ");
        $stmt->execute([$day, $value, $end, $start, $ignoreId]);
        if ($hit = $stmt->fetch()) {
            return "{$text} on {$day} {$hit['start_time']}-{$hit['end_time']} ({$hit['subject_code']}).";
        }
    }
    return null;
}

function getDB(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;

    $dir = __DIR__ . '/../database';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $pdo = new PDO('sqlite:' . $dir . '/faculty_scheduling.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    initSchema($pdo);
    return $pdo;
}

function initSchema(PDO $pdo): void {
    // users: logins. One admin, plus faculty members who sign up.
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS users (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        full_name     TEXT NOT NULL,
        email         TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role          TEXT NOT NULL DEFAULT 'admin' CHECK (role IN ('admin','faculty')),
        created_at    TEXT NOT NULL DEFAULT (datetime('now'))
    );
    ");

    // One-time upgrade for databases made by the first version, where schedules pointed at users
    $ver = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($ver < 2) {
        $pdo->exec("DROP TABLE IF EXISTS schedules");
        $pdo->exec("DELETE FROM users WHERE role <> 'admin'");
        $pdo->exec("PRAGMA user_version = 2");
    }

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS faculty (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        full_name  TEXT NOT NULL,
        email      TEXT,
        department TEXT,
        user_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS subjects (
        id           INTEGER PRIMARY KEY AUTOINCREMENT,
        subject_code TEXT NOT NULL UNIQUE,
        subject_name TEXT NOT NULL,
        units        INTEGER DEFAULT 3
    );

    CREATE TABLE IF NOT EXISTS rooms (
        id        INTEGER PRIMARY KEY AUTOINCREMENT,
        room_name TEXT NOT NULL UNIQUE,
        building  TEXT,
        capacity  INTEGER,
        room_type TEXT DEFAULT 'Lecture'
    );

    CREATE TABLE IF NOT EXISTS sections (
        id           INTEGER PRIMARY KEY AUTOINCREMENT,
        section_name TEXT NOT NULL UNIQUE,
        year_level   TEXT,
        program      TEXT
    );

    CREATE TABLE IF NOT EXISTS schedules (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        faculty_id  INTEGER NOT NULL REFERENCES faculty(id)  ON DELETE CASCADE,
        subject_id  INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE,
        room_id     INTEGER NOT NULL REFERENCES rooms(id)    ON DELETE CASCADE,
        section_id  INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
        day_of_week TEXT NOT NULL CHECK (day_of_week IN ('Mon','Tue','Wed','Thu','Fri','Sat','Sun')),
        start_time  TEXT NOT NULL,
        end_time    TEXT NOT NULL,
        semester    TEXT,
        school_year TEXT,
        created_by  INTEGER REFERENCES users(id),
        created_at  TEXT NOT NULL DEFAULT (datetime('now')),
        CHECK (start_time < end_time)
    );
    CREATE INDEX IF NOT EXISTS idx_sched_room ON schedules(room_id, day_of_week);
    CREATE INDEX IF NOT EXISTS idx_sched_fac  ON schedules(faculty_id, day_of_week);

    CREATE TABLE IF NOT EXISTS requests (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        faculty_id  INTEGER NOT NULL REFERENCES faculty(id)  ON DELETE CASCADE,
        subject_id  INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
        room_id     INTEGER REFERENCES rooms(id) ON DELETE SET NULL,
        section_id  INTEGER REFERENCES sections(id) ON DELETE SET NULL,
        day_of_week TEXT NOT NULL CHECK (day_of_week IN ('Mon','Tue','Wed','Thu','Fri','Sat','Sun')),
        start_time  TEXT NOT NULL,
        end_time    TEXT NOT NULL,
        notes       TEXT,
        status      TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
        ip          TEXT,
        created_at  TEXT NOT NULL DEFAULT (datetime('now')),
        CHECK (start_time < end_time)
    );

    CREATE TABLE IF NOT EXISTS login_attempts (
        id           INTEGER PRIMARY KEY AUTOINCREMENT,
        email        TEXT NOT NULL,
        ip           TEXT,
        attempted_at TEXT NOT NULL DEFAULT (datetime('now'))
    );
    ");

    // Databases made before faculty logins existed need the user_id column added
    $cols = array_column($pdo->query('PRAGMA table_info(faculty)')->fetchAll(), 'name');
    if (!in_array('user_id', $cols, true)) {
        $pdo->exec('ALTER TABLE faculty ADD COLUMN user_id INTEGER REFERENCES users(id) ON DELETE SET NULL');
    }
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_faculty_user ON faculty(user_id)');

    // Databases made before requests had a preferred room need the room_id column added
    $cols = array_column($pdo->query('PRAGMA table_info(requests)')->fetchAll(), 'name');
    if (!in_array('room_id', $cols, true)) {
        $pdo->exec('ALTER TABLE requests ADD COLUMN room_id INTEGER REFERENCES rooms(id) ON DELETE SET NULL');
    }

    // Databases made before requests had a section need the section_id column added
    $cols = array_column($pdo->query('PRAGMA table_info(requests)')->fetchAll(), 'name');
    if (!in_array('section_id', $cols, true)) {
        $pdo->exec('ALTER TABLE requests ADD COLUMN section_id INTEGER REFERENCES sections(id) ON DELETE SET NULL');
    }

    // Create the default admin account if there is none
    $admins = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    if ($admins === 0) {
        $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role) VALUES (?,?,?,?)')
            ->execute(['Administrator', 'admin@faculty.local', password_hash('Admin@123', PASSWORD_DEFAULT), 'admin']);
    }
}