<?php

require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Gunakan metode POST untuk masuk.'], 405);
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    $payload = $_POST;
}
$email = strtolower(trim((string) ($payload['email'] ?? '')));
$password = (string) ($payload['password'] ?? '');
$role = (string) ($payload['role'] ?? '');

if ($email === '' || $password === '' || $role === '') {
    json_response(['error' => 'Email, kata sandi, dan peran wajib diisi.'], 422);
}

$statement = db()->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = :email');
$statement->execute(['email' => $email]);
$user = $statement->fetch();

if (!$user || $user['role'] !== $role || !password_verify($password, $user['password_hash'])) {
    json_response(['error' => 'Email, kata sandi, atau peran tidak sesuai.'], 401);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];

json_response([
    'user' => [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ],
]);

