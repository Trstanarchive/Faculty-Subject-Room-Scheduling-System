<?php
// api/request_submit.php - PUBLIC: faculty send a schedule request (no login).
// It is only saved as 'pending'. Nothing changes in the real schedule.
declare(strict_types=1);
require __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}
$in = json_decode(file_get_contents('php://input'), true) ?? [];

// Honeypot: real people leave this hidden field empty, bots fill it
if (!empty($in['website'])) {
    json_response(['success' => true, 'message' => 'Request sent.']);
}

$facultyId = (int)($in['faculty_id'] ?? 0);
$subjectId = (int)($in['subject_id'] ?? 0);
$day       = (string)($in['day_of_week'] ?? '');
$start     = (string)($in['start_time'] ?? '');
$end       = (string)($in['end_time'] ?? '');
$notes     = trim((string)($in['notes'] ?? ''));

$days   = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
$timeOk = fn(string $t): bool => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);

if ($facultyId <= 0 || !in_array($day, $days, true) || !$timeOk($start) || !$timeOk($end)) {
    json_response(['success' => false, 'message' => 'Please fill in your name, day, and time.'], 422);
}
if ($start >= $end) {
    json_response(['success' => false, 'message' => 'End time must be later than start time.'], 422);
}
if (strlen($notes) > 300) {
    json_response(['success' => false, 'message' => 'Notes are too long (max 300 characters).'], 422);
}

$db = getDB();

$stmt = $db->prepare('SELECT 1 FROM faculty WHERE id = ?');
$stmt->execute([$facultyId]);
if (!$stmt->fetch()) {
    json_response(['success' => false, 'message' => 'Faculty member not found.'], 422);
}
if ($subjectId > 0) {
    $stmt = $db->prepare('SELECT 1 FROM subjects WHERE id = ?');
    $stmt->execute([$subjectId]);
    if (!$stmt->fetch()) {
        json_response(['success' => false, 'message' => 'Subject not found.'], 422);
    }
}

// Spam limit: 10 requests per IP per hour
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$stmt = $db->prepare("SELECT COUNT(*) FROM requests WHERE ip = ? AND created_at > datetime('now','-1 hour')");
$stmt->execute([$ip]);
if ((int)$stmt->fetchColumn() >= 10) {
    json_response(['success' => false, 'message' => 'Too many requests. Please try again later.'], 429);
}

$db->prepare('INSERT INTO requests (faculty_id, subject_id, day_of_week, start_time, end_time, notes, ip) VALUES (?,?,?,?,?,?,?)')
   ->execute([$facultyId, $subjectId > 0 ? $subjectId : null, $day, $start, $end, $notes === '' ? null : $notes, $ip]);

json_response(['success' => true, 'message' => 'Request sent! The admin will review it.']);