<?php
// api/public_options.php - PUBLIC: names only, used by the request form
declare(strict_types=1);
require __DIR__ . '/db.php';

$db = getDB();
json_response([
    'success'  => true,
    'faculty'  => $db->query('SELECT id, full_name FROM faculty ORDER BY full_name')->fetchAll(),
    'subjects' => $db->query('SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_code')->fetchAll(),
]);
