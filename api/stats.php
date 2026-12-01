<?php
// api/stats.php - totals for the dashboard cards
declare(strict_types=1);
require __DIR__ . '/db.php';
require_admin();

$db = getDB();
$count = fn(string $t): int => (int)$db->query("SELECT COUNT(*) FROM {$t}")->fetchColumn();

json_response([
    'success' => true,
    'counts'  => [
        'faculty'  => $count('faculty'),
        'subjects' => $count('subjects'),
        'rooms'    => $count('rooms'),
        'sections' => $count('sections'),
    ],
]);
