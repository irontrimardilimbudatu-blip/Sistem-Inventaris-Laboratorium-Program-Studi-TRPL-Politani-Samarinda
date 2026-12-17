<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $databasePath = getenv('PINJAMLAB_DB');
    if (!$databasePath) {
        $dataDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
        $databasePath = $dataDirectory . DIRECTORY_SEPARATOR . 'pinjamlab.sqlite';
    } else {
        $dataDirectory = dirname($databasePath);
    }
    if (!is_dir($dataDirectory)) {
        mkdir($dataDirectory, 0775, true);
    }
    $pdo = new PDO('sqlite:' . $databasePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $usersTable = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();
    if ((int) $usersTable === 0) {
        $schema = file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
        $pdo->exec($schema);
    }
    $loanColumns = array_column($pdo->query('PRAGMA table_info(loans)')->fetchAll(), 'name');
    foreach (['picked_up_at', 'returned_at'] as $column) {
        if (!in_array($column, $loanColumns, true)) {
            $pdo->exec("ALTER TABLE loans ADD COLUMN $column TEXT");
        }
    }

    return $pdo;
}

function current_user(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $statement = db()->prepare('SELECT id, name, email, role FROM users WHERE id = :id');
    $statement->execute(['id' => $_SESSION['user_id']]);
    $user = $statement->fetch();

    return $user ?: null;
}

function require_user(array $roles = []): array
{
    $user = current_user();
    if (!$user) {
        json_response(['error' => 'Anda harus masuk terlebih dahulu.'], 401);
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        json_response(['error' => 'Anda tidak memiliki akses untuk tindakan ini.'], 403);
    }
    return $user;
}

