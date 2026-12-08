<?php
// Admin only: review the requests that faculty sent
// GET                      list (pending first)
// PUT    ?id=3 {status}    set the status to pending, approved or rejected.
//                          Approving also adds a new schedule, but only if the time is free (no room, faculty or section clash).
// DELETE ?id=3             delete a request
declare(strict_types=1);
require __DIR__ . '/db.php';
require_admin();

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($method === 'GET') {
    $rows = $db->query("
        SELECT r.id, r.created_at, r.day_of_week, r.start_time, r.end_time, r.notes, r.status,
               r.faculty_id, r.subject_id, r.room_id, r.section_id,
               f.full_name, s.subject_code, rm.room_name, sec.section_name
        FROM requests r
        JOIN faculty f ON f.id = r.faculty_id
        LEFT JOIN subjects s ON s.id = r.subject_id
        LEFT JOIN rooms rm ON rm.id = r.room_id
        LEFT JOIN sections sec ON sec.id = r.section_id
        ORDER BY (r.status = 'pending') DESC, r.id DESC
    ")->fetchAll();
    json_response(['success' => true, 'data' => $rows]);
}

if ($id <= 0) json_response(['success' => false, 'message' => 'Missing id.'], 422);

if ($method === 'PUT') {
    $in = json_decode(file_get_contents('php://input'), true) ?? [];
    $status = (string)($in['status'] ?? '');
    if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
        json_response(['success' => false, 'message' => 'Invalid status.'], 422);
    }
    if ($status === 'approved') {
        $stmt = $db->prepare('SELECT * FROM requests WHERE id = ?');
        $stmt->execute([$id]);
        $req = $stmt->fetch();
        if (!$req) json_response(['success' => false, 'message' => 'Request not found.'], 404);

        if (!$req['subject_id'] || !$req['room_id'] || !$req['section_id']) {
            json_response(['success' => false,
                'message' => 'This request has no subject, room or section (it was sent before they were required). Reject it and ask the faculty to send a new one.'], 422);
        }
        $fac = (int)$req['faculty_id'];  $sub = (int)$req['subject_id'];
        $rom = (int)$req['room_id'];     $sec = (int)$req['section_id'];
        $day = $req['day_of_week'];      $st = $req['start_time'];  $en = $req['end_time'];

        // Same conflict rules as Create New Schedule: the time must be free for the room, the faculty and the section.
        // Back-to-back classes (8-10 and 10-12) are allowed.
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
                LIMIT 1
            ");
            $stmt->execute([$day, $ids[$col], $en, $st]);
            if ($hit = $stmt->fetch()) {
                json_response([
                    'success' => false,
                    'message' => "Cannot approve. {$text} on {$day} {$hit['start_time']}-{$hit['end_time']} ({$hit['subject_code']}).",
                ], 409);
            }
        }

        // Every approved request becomes its own new class; existing classes are never changed
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO schedules (faculty_id, subject_id, room_id, section_id, day_of_week, start_time, end_time, created_by)
                          VALUES (?,?,?,?,?,?,?,?)')
               ->execute([$fac, $sub, $rom, $sec, $day, $st, $en, $_SESSION['user_id']]);
            $db->prepare('UPDATE requests SET status = ? WHERE id = ?')->execute(['approved', $id]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            json_response(['success' => false, 'message' => 'Could not save the schedule.'], 500);
        }
        $note = 'Request approved. The schedule was added.';
        json_response(['success' => true, 'message' => $note]);
    }

    $db->prepare('UPDATE requests SET status = ? WHERE id = ?')->execute([$status, $id]);
    json_response(['success' => true, 'message' => 'Updated.']);
}

if ($method === 'DELETE') {
    $db->prepare('DELETE FROM requests WHERE id = ?')->execute([$id]);
    json_response(['success' => true, 'message' => 'Deleted.']);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);