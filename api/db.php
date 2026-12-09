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

// Checks every scheduling rule. Returns an error message, or null when the schedule can be saved.
// Used by both Create/Edit Schedule (schedules.php) and Approve Request (requests.php).
// $ignoreId skips one schedule (the one being replaced or updated).
//   1. Professor cannot have two classes at overlapping times
//   2. Professor needs at least a 1-hour break between classes on the same day
//   3. The same subject cannot be scheduled twice on the same day, unless it is a Laboratory or OG
//      session or it is handled by a different professor
//   4. A room cannot be used by two classes at the same time
//   5. A section cannot have two classes at the same time
function schedule_conflict(PDO $db, string $day, string $start, string $end, int $roomId, int $facultyId, int $sectionId, int $subjectId, int $ignoreId = 0): ?string {
    $mins = fn(string $t): int => (int)substr($t, 0, 2) * 60 + (int)substr($t, 3, 2);
    $fmt  = fn(string $t): string => date('g:i A', strtotime($t));
    $newStart = $mins($start);
    $newEnd   = $mins($end);

    // Lecture, Laboratory or OG (Open-Ground) comes from the room's type.
    // Laboratory and OG sessions are exempt from the duplicate-subject rule.
    $exempt = fn($type): bool => strcasecmp((string)$type, 'Laboratory') === 0 || stripos((string)$type, 'OG') === 0;
    $stmt = $db->prepare('SELECT room_type FROM rooms WHERE id = ?');
    $stmt->execute([$roomId]);
    $newIsLab = $exempt($stmt->fetchColumn());

    // Every other class of this professor on that day
    $stmt = $db->prepare("
        SELECT sc.subject_id, sc.section_id, sc.start_time, sc.end_time, s.subject_code, r.room_type
        FROM schedules sc
        JOIN subjects s ON s.id = sc.subject_id
        JOIN rooms    r ON r.id = sc.room_id
        WHERE sc.faculty_id = ? AND sc.day_of_week = ? AND sc.id != ?
    ");
    $stmt->execute([$facultyId, $day, $ignoreId]);
    $mine = $stmt->fetchAll();

    // Rule 3 (professor availability): overlapping times
    foreach ($mine as $c) {
        if ($newStart < $mins($c['end_time']) && $newEnd > $mins($c['start_time'])) {
            return "Professor Unavailable: This professor already has an assigned class during this time ({$c['subject_code']}, {$fmt($c['start_time'])} - {$fmt($c['end_time'])}).";
        }
    }
    // Rule 1: at least a 1-hour break before or after another class
    foreach ($mine as $c) {
        if ($newStart < $mins($c['end_time']) + 60 && $newEnd + 60 > $mins($c['start_time'])) {
            return "Scheduling Conflict: A minimum one-hour break is required between consecutive classes for this professor ({$c['subject_code']}, {$fmt($c['start_time'])} - {$fmt($c['end_time'])}).";
        }
    }
    // Rule 2: the same subject cannot be scheduled again on the same day in the same section or the same room,
    // whichever professor teaches it. A different section AND a different room is fine, and so is a Laboratory or OG session.
    $stmt = $db->prepare("
        SELECT sc.section_id, sc.room_id, sc.start_time, sc.end_time, s.subject_code, r.room_type
        FROM schedules sc
        JOIN subjects s ON s.id = sc.subject_id
        JOIN rooms    r ON r.id = sc.room_id
        WHERE sc.subject_id = ? AND sc.day_of_week = ? AND sc.id != ?
    ");
    $stmt->execute([$subjectId, $day, $ignoreId]);
    foreach ($stmt->fetchAll() as $c) {
        $sameSection = (int)$c['section_id'] === $sectionId;
        $sameRoom    = (int)$c['room_id'] === $roomId;
        $oldIsLab    = $exempt($c['room_type']);
        if (($sameSection || $sameRoom) && !$newIsLab && !$oldIsLab) {
            $why = $sameSection ? 'for this section' : 'in this room';
            return "Duplicate Subject: This subject has already been scheduled on this day {$why} ({$c['subject_code']}, {$fmt($c['start_time'])} - {$fmt($c['end_time'])}).";
        }
    }

    // Rule 4 (room) and the section check: plain overlap
    $checks = [
        'room_id'    => [$roomId,    'Room Unavailable: This room is already occupied during the selected time'],
        'section_id' => [$sectionId, 'Section Unavailable: This section already has a class during the selected time'],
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
            return "{$text} ({$hit['subject_code']}, {$fmt($hit['start_time'])} - {$fmt($hit['end_time'])}).";
        }
    }

    // One-hour interval for the same section, whichever professor teaches the other class
    $stmt = $db->prepare("
        SELECT s.subject_code, sc.start_time, sc.end_time
        FROM schedules sc JOIN subjects s ON s.id = sc.subject_id
        WHERE sc.section_id = ? AND sc.day_of_week = ? AND sc.id != ?
    ");
    $stmt->execute([$sectionId, $day, $ignoreId]);
    foreach ($stmt->fetchAll() as $c) {
        if ($newStart < $mins($c['end_time']) + 60 && $newEnd + 60 > $mins($c['start_time'])) {
            return "Scheduling Conflict: A minimum one-hour break is required between consecutive classes for this section ({$c['subject_code']}, {$fmt($c['start_time'])} - {$fmt($c['end_time'])}).";
        }
    }
    return null;
}

// Finds the schedule a request is about, so approving it can update that schedule instead of adding a copy.
// It is the same faculty, subject and section. If that class is held on several days, the one on the
// requested day is used. Returns ['id' => int|null, 'ambiguous' => bool]
function find_existing_schedule(PDO $db, int $facultyId, int $subjectId, int $sectionId, string $day): array {
    $stmt = $db->prepare('SELECT id, day_of_week FROM schedules WHERE faculty_id = ? AND subject_id = ? AND section_id = ? ORDER BY id');
    $stmt->execute([$facultyId, $subjectId, $sectionId]);
    $rows = $stmt->fetchAll();
    if (!$rows) return ['id' => null, 'ambiguous' => false];
    foreach ($rows as $r) {
        if ($r['day_of_week'] === $day) return ['id' => (int)$r['id'], 'ambiguous' => false];
    }
    if (count($rows) === 1) return ['id' => (int)$rows[0]['id'], 'ambiguous' => false];
    return ['id' => null, 'ambiguous' => true];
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