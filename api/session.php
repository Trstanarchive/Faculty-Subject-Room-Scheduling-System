<?php
// Returns the logged-in user (admin or faculty). Pages use this to check the login and the role
declare(strict_types=1);
require __DIR__ . '/db.php';

if (empty($_SESSION['user_id'])) {
    json_response(['loggedIn' => false], 401);
}
json_response([
    'loggedIn' => true,
    'user' => ['id' => $_SESSION['user_id'], 'name' => $_SESSION['full_name'], 'role' => $_SESSION['role']],
]);