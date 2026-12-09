<?php
// Admin only: review the requests that faculty sent
// GET                      list (pending first)
// PUT    ?id=3 {status}    set the status to pending, approved or rejected.
//                          Approving updates the faculty's existing schedule for that subject and section,
//                          or adds a new one only when none exists. The time must be free (no room, faculty or section clash).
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
               EXISTS (SELECT 1 FROM schedules x WHERE x.faculty_id = r.faculty_id AND x.subject_id = r.subject_id AND x.section_id = r.section_id) AS has_existing,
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

        // A request about a class that already exists updates that class. A new schedule is added only when there is none.
        $found = find_existing_schedule($db, $fac, $sub, $sec, $day);
        if ($found['ambiguous']) {
            json_response(['success' => false,
                'message' => 'This faculty already has this subject and section on several days. Edit the right one directly in Schedule Reports, then reject this request.'], 409);
        }
        $existingId = $found['id'];

        // Same scheduling rules as Create New Schedule (1-hour break, duplicate subject, professor and room availability).
        // The schedule being updated is skipped.
        $msg = schedule_conflict($db, $day, $st, $en, $rom, $fac, $sec, $sub, (int)$existingId);
        if ($msg !== null) {
            json_response(['success' => false, 'message' => 'Cannot approve. ' . $msg], 409);
        }

        $db->beginTransaction();
        try {
            if ($existingId) {
                // Only the fields a request can change; the schedule's other details and record stay as they were
                $db->prepare('UPDATE schedules SET room_id = ?, day_of_week = ?, start_time = ?, end_time = ? WHERE id = ?')
                   ->execute([$rom, $day, $st, $en, $existingId]);
            } else {
                $db->prepare('INSERT INTO schedules (faculty_id, subject_id, room_id, section_id, day_of_week, start_time, end_time, created_by)
                              VALUES (?,?,?,?,?,?,?,?)')
                   ->execute([$fac, $sub, $rom, $sec, $day, $st, $en, $_SESSION['user_id']]);
            }
            $db->prepare('UPDATE requests SET status = ? WHERE id = ?')->execute(['approved', $id]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            json_response(['success' => false, 'message' => 'Could not save the schedule.'], 500);
        }
        $note = $existingId ? 'Request approved. The existing schedule was updated.' : 'Request approved. A new schedule was added.';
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