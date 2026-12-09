<?php
// Faculty only: the logged-in faculty member's own schedule requests
// GET                 their requests, plus the subject, room and section lists for the form
// POST (JSON body)    send a new request (saved as 'pending')
// DELETE ?id=3        cancel a pending request, or delete an approved / rejected one from their list
//                     (deleting a request never changes the schedules)
declare(strict_types=1);
require __DIR__ . '/db.php';
require_faculty();

$db        = getDB();
$facultyId = current_faculty_id($db);
$method    = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $db->prepare('
        SELECT r.id, r.created_at, r.day_of_week, r.start_time, r.end_time, r.notes, r.status, s.subject_code, rm.room_name, sec.section_name
        FROM requests r
        LEFT JOIN subjects s ON s.id = r.subject_id
        LEFT JOIN rooms rm ON rm.id = r.room_id
        LEFT JOIN sections sec ON sec.id = r.section_id
        WHERE r.faculty_id = ?
        ORDER BY r.id DESC
    ');
    $stmt->execute([$facultyId]);
    json_response([
        'success'  => true,
        'data'     => $stmt->fetchAll(),
        'subjects' => $db->query('SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_code')->fetchAll(),
        'sections' => $db->query('SELECT id, section_name, year_level, program FROM sections ORDER BY section_name')->fetchAll(),
        'rooms'    => $db->query('SELECT id, room_name, building, room_type FROM rooms ORDER BY CAST(room_name AS INTEGER), room_name')->fetchAll(),
    ]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $db->prepare('DELETE FROM requests WHERE id = ? AND faculty_id = ?');
    $stmt->execute([$id, $facultyId]);
    if ($stmt->rowCount() === 0) {
        json_response(['success' => false, 'message' => 'Request not found.'], 404);
    }
    json_response(['success' => true, 'message' => 'Request removed.']);
}

if ($method === 'POST') {
    $in        = json_decode(file_get_contents('php://input'), true) ?? [];
    $subjectId = (int)($in['subject_id'] ?? 0);
    $roomId    = (int)($in['room_id'] ?? 0);
    $sectionId = (int)($in['section_id'] ?? 0);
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
    if ($subjectId <= 0) {
        json_response(['success' => false, 'message' => 'Please choose a subject.'], 422);
    }
    $stmt = $db->prepare('SELECT 1 FROM subjects WHERE id = ?');
    $stmt->execute([$subjectId]);
    if (!$stmt->fetch()) {
        json_response(['success' => false, 'message' => 'Subject not found.'], 422);
    }

    if ($roomId <= 0) {
        json_response(['success' => false, 'message' => 'Please choose a room.'], 422);
    }
    $stmt = $db->prepare('SELECT 1 FROM rooms WHERE id = ?');
    $stmt->execute([$roomId]);
    if (!$stmt->fetch()) {
        json_response(['success' => false, 'message' => 'Room not found.'], 422);
    }

    if ($sectionId <= 0) {
        json_response(['success' => false, 'message' => 'Please choose a section.'], 422);
    }
    $stmt = $db->prepare('SELECT 1 FROM sections WHERE id = ?');
    $stmt->execute([$sectionId]);
    if (!$stmt->fetch()) {
        json_response(['success' => false, 'message' => 'Section not found.'], 422);
    }

    // Spam limit: 10 requests per faculty member per hour
    $stmt = $db->prepare("SELECT COUNT(*) FROM requests WHERE faculty_id = ? AND created_at > datetime('now','-1 hour')");
    $stmt->execute([$facultyId]);
    if ((int)$stmt->fetchColumn() >= 10) {
        json_response(['success' => false, 'message' => 'Too many requests. Please try again later.'], 429);
    }

    $db->prepare('INSERT INTO requests (faculty_id, subject_id, room_id, section_id, day_of_week, start_time, end_time, notes, ip) VALUES (?,?,?,?,?,?,?,?,?)')
       ->execute([$facultyId, $subjectId, $roomId, $sectionId, $day, $start, $end, $notes === '' ? null : $notes, $_SERVER['REMOTE_ADDR'] ?? '']);

    json_response(['success' => true, 'message' => 'Request sent! The admin will review it.']);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);