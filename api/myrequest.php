<?php
// Faculty only: the logged-in faculty member's own schedule requests
// GET                 their requests, plus the subject list for the form
// POST (JSON body)    send a new request (saved as 'pending')
// DELETE ?id=3        cancel one of their pending requests
declare(strict_types=1);
require __DIR__ . '/db.php';
require_faculty();

$db        = getDB();
$facultyId = current_faculty_id($db);
$method    = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $db->prepare('
        SELECT r.id, r.created_at, r.day_of_week, r.start_time, r.end_time, r.notes, r.status, s.subject_code
        FROM requests r
        LEFT JOIN subjects s ON s.id = r.subject_id
        WHERE r.faculty_id = ?
        ORDER BY r.id DESC
    ');
    $stmt->execute([$facultyId]);
    json_response([
        'success'  => true,
        'data'     => $stmt->fetchAll(),
        'subjects' => $db->query('SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_code')->fetchAll(),
    ]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $db->prepare("DELETE FROM requests WHERE id = ? AND faculty_id = ? AND status = 'pending'");
    $stmt->execute([$id, $facultyId]);
    if ($stmt->rowCount() === 0) {
        json_response(['success' => false, 'message' => 'Only your own pending requests can be cancelled.'], 404);
    }
    json_response(['success' => true, 'message' => 'Request cancelled.']);
}

if ($method === 'POST') {
    $in        = json_decode(file_get_contents('php://input'), true) ?? [];
    $subjectId = (int)($in['subject_id'] ?? 0);
    $day       = (string)($in['day_of_week'] ?? '');
    $start     = (string)($in['start_time'] ?? '');
    $end       = (string)($in['end_time'] ?? '');
    $notes     = trim((string)($in['notes'] ?? ''));

    $days   = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $timeOk = fn(string $t): bool => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);

    if (!in_array($day, $days, true) || !$timeOk($start) || !$timeOk($end)) {
        json_response(['success' => false, 'message' => 'Please choose a day and a start and end time.'], 422);
    }
    if ($start >= $end) {
        json_response(['success' => false, 'message' => 'End time must be later than start time.'], 422);
    }
    if (strlen($notes) > 300) {
        json_response(['success' => false, 'message' => 'Notes are too long (max 300 characters).'], 422);
    }
    if ($subjectId > 0) {
        $stmt = $db->prepare('SELECT 1 FROM subjects WHERE id = ?');
        $stmt->execute([$subjectId]);
        if (!$stmt->fetch()) {
            json_response(['success' => false, 'message' => 'Subject not found.'], 422);
        }
    }

    // Spam limit: 10 requests per faculty member per hour
    $stmt = $db->prepare("SELECT COUNT(*) FROM requests WHERE faculty_id = ? AND created_at > datetime('now','-1 hour')");
    $stmt->execute([$facultyId]);
    if ((int)$stmt->fetchColumn() >= 10) {
        json_response(['success' => false, 'message' => 'Too many requests. Please try again later.'], 429);
    }

    $db->prepare('INSERT INTO requests (faculty_id, subject_id, day_of_week, start_time, end_time, notes, ip) VALUES (?,?,?,?,?,?,?)')
       ->execute([$facultyId, $subjectId > 0 ? $subjectId : null, $day, $start, $end, $notes === '' ? null : $notes, $_SERVER['REMOTE_ADDR'] ?? '']);

    json_response(['success' => true, 'message' => 'Request sent! The admin will review it.']);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);