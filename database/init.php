<?php

declare(strict_types=1);

require dirname(__DIR__) . '/api/bootstrap.php';

$pdo = db();
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));

$demoUsers = [
    'mahasiswa@pinjamlab.ac.id' => ['Raka Pratama', 'mahasiswa123', 'mahasiswa'],
    'dosen@pinjamlab.ac.id' => ['Dosen Pengampu', 'dosen123', 'dosen'],
    'laboran@pinjamlab.ac.id' => ['Laboran Laboratorium', 'laboran123', 'laboran'],
    'admin@pinjamlab.ac.id' => ['Admin Laboratorium', 'admin123', 'admin'],
];

$insertUser = $pdo->prepare(
    'INSERT INTO users (name, email, password_hash, role)
     VALUES (:name, :email, :password_hash, :role)
     ON CONFLICT(email) DO UPDATE SET name = excluded.name, role = excluded.role'
);

foreach ($demoUsers as $email => [$name, $password, $role]) {
    $insertUser->execute([
        'name' => $name,
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => $role,
    ]);
}

$source = file_get_contents(dirname(__DIR__) . '/js/data-barang.js');
$matches = [];
preg_match_all(
    '~\{\s*nomor:\s*(\d+),\s*nama:\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'),\s*spesifikasi:\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'),\s*volume:\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'),\s*kategori:\s*("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')\s*\}~s',
    $source,
    $matches,
    PREG_SET_ORDER
);

$pdo->beginTransaction();
$insertItem = $pdo->prepare(
    'INSERT INTO items (number, name, specification, category, unit, stock)
     VALUES (:number, :name, :specification, :category, :unit, :stock)
     ON CONFLICT(number) DO UPDATE SET
        name = excluded.name,
        specification = excluded.specification,
        category = excluded.category,
        unit = excluded.unit'
);

$imported = 0;
foreach ($matches as $match) {
    $volume = trim(stripcslashes(substr($match[4], 1, -1)));
    $stock = (int) preg_replace('/\D.*$/', '', $volume);
    $unit = preg_replace('/^\d+\s*/', '', $volume);
    if ($unit === '') {
        $unit = 'Buah';
    }

    $insertItem->execute([
        'number' => (int) $match[1],
        'name' => html_entity_decode(stripcslashes(substr($match[2], 1, -1)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'specification' => html_entity_decode(stripcslashes(substr($match[3], 1, -1)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'category' => stripcslashes(substr($match[5], 1, -1)),
        'unit' => $unit,
        'stock' => $stock,
    ]);
    $imported++;
}
$pdo->commit();

echo json_encode([
    'database' => 'data/pinjamlab.sqlite',
    'users' => count($demoUsers),
    'items' => $imported,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
