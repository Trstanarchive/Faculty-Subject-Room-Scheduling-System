<?php
// Faculty sign up: creates a faculty login and adds the person to Faculty Management
declare(strict_types=1);
require __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$in       = json_decode(file_get_contents('php://input'), true) ?? [];
$name     = trim((string)($in['full_name'] ?? ''));
$email    = strtolower(trim((string)($in['email'] ?? '')));
$password = (string)($in['password'] ?? '');

if ($name === '' || $email === '' || $password === '') {
    json_response(['success' => false, 'message' => 'Please fill in every field.'], 422);
}
if (mb_strlen($name) > 100) {
    json_response(['success' => false, 'message' => 'Name is too long (max 100 characters).'], 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(['success' => false, 'message' => 'Invalid email format.'], 422);
}
if (strlen($password) < 8) {
    json_response(['success' => false, 'message' => 'Password must be at least 8 characters.'], 422);
}
if (strlen($password) > 72) {
    json_response(['success' => false, 'message' => 'Password is too long (max 72 characters).'], 422);
}

$db = getDB();
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

// Spam limit: 5 sign ups per IP address per hour (each one is logged in login_attempts as '(signup)')
$stmt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE email = '(signup)' AND ip = ? AND attempted_at > datetime('now','-1 hour')");
$stmt->execute([$ip]);
if ((int)$stmt->fetchColumn() >= 5) {
    json_response(['success' => false, 'message' => 'Too many sign ups. Please try again later.'], 429);
}

$stmt = $db->prepare('SELECT 1 FROM users WHERE email = ?');
$stmt->execute([$email]);
if ($stmt->fetch()) {
    json_response(['success' => false, 'message' => 'An account with that email already exists. Please log in.'], 409);
}

try {
    $db->beginTransaction();
    $db->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES (?,?,?,'faculty')")
       ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$db->lastInsertId();

    // This is what puts the new faculty member in Faculty Management
    link_faculty_record($db, $userId, $name, $email);

    $db->prepare("INSERT INTO login_attempts (email, ip) VALUES ('(signup)', ?)")->execute([$ip]);
    $db->commit();
} catch (PDOException $e) {
    if ($db->inTransaction()) $db->rollBack();
    json_response(['success' => false, 'message' => 'Could not create the account. Please try again.'], 500);
}

// Log them in straight away
session_regenerate_id(true);
$_SESSION['user_id']   = $userId;
$_SESSION['full_name'] = $name;
$_SESSION['role']      = 'faculty';

json_response(['success' => true, 'message' => 'Account created.', 'redirect' => 'faculty.html']);