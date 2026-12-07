<?php
// Admin only: review the requests that faculty sent
// GET                      list (pending first)
// PUT    ?id=3 {status}    set the status to pending, approved or rejected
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
               r.faculty_id, r.subject_id,
               f.full_name, s.subject_code
        FROM requests r
        JOIN faculty f ON f.id = r.faculty_id
        LEFT JOIN subjects s ON s.id = r.subject_id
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
    $db->prepare('UPDATE requests SET status = ? WHERE id = ?')->execute([$status, $id]);
    json_response(['success' => true, 'message' => 'Updated.']);
}

if ($method === 'DELETE') {
    $db->prepare('DELETE FROM requests WHERE id = ?')->execute([$id]);
    json_response(['success' => true, 'message' => 'Deleted.']);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);