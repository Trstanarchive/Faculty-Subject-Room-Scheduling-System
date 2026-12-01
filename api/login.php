<?php
// api/login.php - admin login only
declare(strict_types=1);
require __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$input    = json_decode(file_get_contents('php://input'), true) ?? [];
$email    = strtolower(trim($input['email'] ?? ''));
$password = $input['password'] ?? '';

if ($email === '' || $password === '') {
    json_response(['success' => false, 'message' => 'Please enter your email and password.'], 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(['success' => false, 'message' => 'Invalid email format.'], 422);
}

$db = getDB();
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

// Throttle: max 5 failed attempts per email in 15 minutes
$stmt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > datetime('now','-15 minutes')");
$stmt->execute([$email]);
if ((int)$stmt->fetchColumn() >= 5) {
    json_response(['success' => false, 'message' => 'Too many failed attempts. Try again in 15 minutes.'], 429);
}

// Only admin accounts can log in
$stmt = $db->prepare("SELECT id, full_name, password_hash, role FROM users WHERE email = ? AND role = 'admin'");
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    $db->prepare('INSERT INTO login_attempts (email, ip) VALUES (?,?)')->execute([$email, $ip]);
    json_response(['success' => false, 'message' => 'Incorrect email or password.'], 401);
}

$db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);

session_regenerate_id(true);
$_SESSION['user_id']   = $user['id'];
$_SESSION['full_name'] = $user['full_name'];
$_SESSION['role']      = $user['role'];

json_response([
    'success'  => true,
    'message'  => 'Login successful.',
    'redirect' => 'main.html',
]);
