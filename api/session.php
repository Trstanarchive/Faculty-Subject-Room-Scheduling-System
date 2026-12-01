<?php
// api/session.php - returns current user (use it to protect main1.html)
declare(strict_types=1);
require __DIR__ . '/db.php';

if (empty($_SESSION['user_id'])) {
    json_response(['loggedIn' => false], 401);
}
json_response([
    'loggedIn' => true,
    'user' => ['id' => $_SESSION['user_id'], 'name' => $_SESSION['full_name'], 'role' => $_SESSION['role']],
]);