<?php
// Faculty only: the logged-in faculty member's own schedules (read only)
declare(strict_types=1);
require __DIR__ . '/db.php';
require_faculty();

$db        = getDB();
$facultyId = current_faculty_id($db);

$stmt = $db->prepare("
    SELECT sc.id, sc.subject_id, sc.section_id, sc.room_id, sc.day_of_week, sc.start_time, sc.end_time,
           s.subject_code, s.subject_name, sec.section_name, r.room_name
    FROM schedules sc
    JOIN subjects s   ON s.id   = sc.subject_id
    JOIN sections sec ON sec.id = sc.section_id
    JOIN rooms    r   ON r.id   = sc.room_id
    WHERE sc.faculty_id = ?
    ORDER BY CASE sc.day_of_week WHEN 'Mon' THEN 1 WHEN 'Tue' THEN 2 WHEN 'Wed' THEN 3
             WHEN 'Thu' THEN 4 WHEN 'Fri' THEN 5 WHEN 'Sat' THEN 6 ELSE 7 END, sc.start_time
");
$stmt->execute([$facultyId]);

json_response(['success' => true, 'data' => $stmt->fetchAll()]);