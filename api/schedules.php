<?php
// Admin only: list, add, replace and delete schedules.
// Adding or replacing checks for room, faculty and section conflicts.
// GET    schedules.php             all schedules
// GET    schedules.php?day=Mon     only that day (used for "today")
// GET    schedules.php?recent=5    the newest 5
// POST   schedules.php             add a schedule (JSON body)
// PUT    schedules.php?id=3        replace schedule 3 with new details (JSON body)
// DELETE schedules.php?id=3        delete schedule 3
declare(strict_types=1);
require __DIR__ . '/db.php';
require_admin();

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$days   = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

if ($method === 'GET') {
    $sql = "
        SELECT sc.id, sc.day_of_week, sc.start_time, sc.end_time, sc.created_at,
               sc.faculty_id, sc.subject_id, sc.section_id, sc.room_id,
               f.full_name, s.subject_code, s.subject_name, sec.section_name, r.room_name
        FROM schedules sc
        JOIN faculty  f   ON f.id   = sc.faculty_id
        JOIN subjects s   ON s.id   = sc.subject_id
        JOIN sections sec ON sec.id = sc.section_id
        JOIN rooms    r   ON r.id   = sc.room_id
    ";
    $params = [];
    if (!empty($_GET['day']) && in_array($_GET['day'], $days, true)) {
        $sql .= ' WHERE sc.day_of_week = ?';
        $params[] = $_GET['day'];
    }
    if (isset($_GET['recent'])) {
        $sql .= ' ORDER BY sc.id DESC LIMIT ' . max(1, min(50, (int)$_GET['recent']));
    } else {
        $sql .= " ORDER BY CASE sc.day_of_week WHEN 'Mon' THEN 1 WHEN 'Tue' THEN 2 WHEN 'Wed' THEN 3
                  WHEN 'Thu' THEN 4 WHEN 'Fri' THEN 5 WHEN 'Sat' THEN 6 ELSE 7 END, sc.start_time";
    }
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    json_response(['success' => true, 'data' => $stmt->fetchAll()]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_response(['success' => false, 'message' => 'Missing id.'], 422);
    $db->prepare('DELETE FROM schedules WHERE id = ?')->execute([$id]);
    json_response(['success' => true, 'message' => 'Deleted.']);
}

if ($method === 'POST' || $method === 'PUT') {
    // When replacing (PUT), remember which schedule it is. It stays 0 when adding.
    $editId = 0;
    if ($method === 'PUT') {
        $editId = (int)($_GET['id'] ?? 0);
        if ($editId <= 0) json_response(['success' => false, 'message' => 'Missing id.'], 422);
    }

    $in  = json_decode(file_get_contents('php://input'), true) ?? [];
    $fac = (int)($in['faculty_id'] ?? 0);
    $sub = (int)($in['subject_id'] ?? 0);
    $sec = (int)($in['section_id'] ?? 0);
    $rom = (int)($in['room_id'] ?? 0);
    $day = (string)($in['day_of_week'] ?? '');
    $st  = (string)($in['start_time'] ?? '');
    $en  = (string)($in['end_time'] ?? '');

    if (!$fac || !$sub || !$sec || !$rom || !in_array($day, $days, true)) {
        json_response(['success' => false, 'message' => 'Please fill in every field.'], 422);
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $st) || !preg_match('/^\d{2}:\d{2}$/', $en)) {
        json_response(['success' => false, 'message' => 'Invalid time.'], 422);
    }
    if ($st >= $en) {
        json_response(['success' => false, 'message' => 'End time must be after start time.'], 422);
    }

    // Two classes clash when the new one starts before the old one ends
    // AND ends after the old one starts. Back-to-back classes (8-10 and 10-12) are allowed.
    // When replacing, the schedule being replaced is skipped (sc.id != ?).
    $conflicts = [
        'room_id'    => 'That room is already booked',
        'faculty_id' => 'That faculty already has a class',
        'section_id' => 'That section already has a class',
    ];
    $ids = ['room_id' => $rom, 'faculty_id' => $fac, 'section_id' => $sec];
    foreach ($conflicts as $col => $text) {   // $col comes from the fixed list above, so it is safe to use in SQL
        $stmt = $db->prepare("
            SELECT s.subject_code, sc.start_time, sc.end_time
            FROM schedules sc JOIN subjects s ON s.id = sc.subject_id
            WHERE sc.day_of_week = ? AND sc.{$col} = ? AND sc.start_time < ? AND sc.end_time > ?
              AND sc.id != ?
            LIMIT 1
        ");
        $stmt->execute([$day, $ids[$col], $en, $st, $editId]);
        if ($hit = $stmt->fetch()) {
            json_response([
                'success' => false,
                'message' => "{$text} on {$day} {$hit['start_time']}-{$hit['end_time']} ({$hit['subject_code']}).",
            ], 409);
        }
    }

    try {
        if ($method === 'PUT') {
            $stmt = $db->prepare('UPDATE schedules
                                  SET faculty_id = ?, subject_id = ?, room_id = ?, section_id = ?,
                                      day_of_week = ?, start_time = ?, end_time = ?
                                  WHERE id = ?');
            $stmt->execute([$fac, $sub, $rom, $sec, $day, $st, $en, $editId]);
            if ($stmt->rowCount() === 0) {
                json_response(['success' => false, 'message' => 'Schedule not found.'], 404);
            }
            json_response(['success' => true, 'message' => 'Schedule updated.', 'id' => $editId]);
        }

        $db->prepare('INSERT INTO schedules (faculty_id, subject_id, room_id, section_id, day_of_week, start_time, end_time, created_by)
                      VALUES (?,?,?,?,?,?,?,?)')
           ->execute([$fac, $sub, $rom, $sec, $day, $st, $en, $_SESSION['user_id']]);
        json_response(['success' => true, 'message' => 'Schedule created.', 'id' => (int)$db->lastInsertId()]);
    } catch (PDOException $e) {
        json_response(['success' => false, 'message' => 'Invalid faculty, subject, room or section.'], 422);
    }
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);