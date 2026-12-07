<?php
// Admin only: list, add, edit and delete faculty, subjects, rooms and sections
// GET    manage.php?type=faculty           list
// POST   manage.php?type=faculty           add (JSON body)
// PUT    manage.php?type=faculty&id=3      update (JSON body)
// DELETE manage.php?type=faculty&id=3      delete
declare(strict_types=1);
require __DIR__ . '/db.php';
require_admin();

$config = [
    'faculty'  => ['cols' => ['full_name', 'email', 'department'],                      'required' => ['full_name']],
    'subjects' => ['cols' => ['subject_code', 'subject_name', 'units'],                 'required' => ['subject_code', 'subject_name']],
    'rooms'    => ['cols' => ['room_name', 'building', 'capacity', 'room_type'],        'required' => ['room_name']],
    'sections' => ['cols' => ['section_name', 'year_level', 'program'],                 'required' => ['section_name']],
];

$type = $_GET['type'] ?? '';
if (!isset($config[$type])) {
    json_response(['success' => false, 'message' => 'Unknown resource.'], 400);
}
$cfg    = $config[$type];           // $type was checked against $config above, so it is safe to use in SQL
$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($method === 'GET') {
    if ($type === 'faculty') {
        $rows = $db->query("
            SELECT f.id, f.full_name, f.email, f.department, f.user_id,
                   COALESCE(GROUP_CONCAT(DISTINCT s.subject_code), '') AS assignments
            FROM faculty f
            LEFT JOIN schedules sc ON sc.faculty_id = f.id
            LEFT JOIN subjects  s  ON s.id = sc.subject_id
            GROUP BY f.id
            ORDER BY f.full_name
        ")->fetchAll();
    } elseif ($type === 'subjects') {
        $rows = $db->query("
            SELECT s.*, COUNT(DISTINCT sc.faculty_id) AS faculty_count
            FROM subjects s
            LEFT JOIN schedules sc ON sc.subject_id = s.id
            GROUP BY s.id
            ORDER BY s.id DESC
        ")->fetchAll();
    } elseif ($type === 'rooms') {
        $rows = $db->query("SELECT * FROM rooms ORDER BY CAST(room_name AS INTEGER), room_name")->fetchAll();
    } else {
        $rows = $db->query("SELECT * FROM {$type} ORDER BY id DESC")->fetchAll();
    }
    json_response(['success' => true, 'data' => $rows]);
}

if ($method === 'DELETE') {
    if ($id <= 0) json_response(['success' => false, 'message' => 'Missing id.'], 422);

    // A faculty member who signed up also loses their login
    $userId = null;
    if ($type === 'faculty') {
        $stmt = $db->prepare('SELECT user_id FROM faculty WHERE id = ?');
        $stmt->execute([$id]);
        $userId = $stmt->fetchColumn();
    }
    $db->prepare("DELETE FROM {$type} WHERE id = ?")->execute([$id]);
    if ($userId) {
        $db->prepare("DELETE FROM users WHERE id = ? AND role = 'faculty'")->execute([$userId]);
    }
    json_response(['success' => true, 'message' => 'Deleted.']);
}

if ($method === 'POST' || $method === 'PUT') {
    $input  = json_decode(file_get_contents('php://input'), true) ?? [];
    $values = [];
    foreach ($cfg['cols'] as $c) {
        $v = isset($input[$c]) ? trim((string)$input[$c]) : '';
        $values[$c] = ($v === '') ? null : $v;
    }
    foreach ($cfg['required'] as $c) {
        if ($values[$c] === null) {
            json_response(['success' => false, 'message' => 'Please fill in all required fields.'], 422);
        }
    }
    if ($type === 'faculty' && $values['email'] !== null && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        json_response(['success' => false, 'message' => 'Invalid email format.'], 422);
    }

    try {
        if ($method === 'POST') {
            $cols = implode(',', $cfg['cols']);
            $qs   = implode(',', array_fill(0, count($cfg['cols']), '?'));
            $db->prepare("INSERT INTO {$type} ({$cols}) VALUES ({$qs})")->execute(array_values($values));
            json_response(['success' => true, 'message' => 'Added.', 'id' => (int)$db->lastInsertId()]);
        }

        if ($id <= 0) json_response(['success' => false, 'message' => 'Missing id.'], 422);

        // Keep the login in step with the faculty record (the email is what they log in with)
        if ($type === 'faculty') {
            $stmt = $db->prepare('SELECT user_id FROM faculty WHERE id = ?');
            $stmt->execute([$id]);
            $userId = $stmt->fetchColumn();
            if ($userId) {
                if ($values['email'] === null) {
                    json_response(['success' => false, 'message' => 'A faculty member with a login needs an email.'], 422);
                }
                $db->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')
                   ->execute([$values['full_name'], strtolower($values['email']), $userId]);
            }
        }

        $set = implode(',', array_map(fn($c) => "$c = ?", $cfg['cols']));
        $params = array_values($values);
        $params[] = $id;
        $db->prepare("UPDATE {$type} SET {$set} WHERE id = ?")->execute($params);
        json_response(['success' => true, 'message' => 'Updated.']);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            json_response(['success' => false, 'message' => 'That entry already exists.'], 409);
        }
        json_response(['success' => false, 'message' => 'Database error.'], 500);
    }
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);