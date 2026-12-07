<?php
// Returns the logged-in admin. Pages use this to check that someone is logged in
declare(strict_types=1);
require __DIR__ . '/db.php';

if (empty($_SESSION['user_id'])) {
    json_response(['loggedIn' => false], 401);
}
json_response([
    'loggedIn' => true,
    'user' => ['id' => $_SESSION['user_id'], 'name' => $_SESSION['full_name'], 'role' => $_SESSION['role']],
]);