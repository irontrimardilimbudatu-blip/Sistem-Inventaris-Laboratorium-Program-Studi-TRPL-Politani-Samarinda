<?php

require __DIR__ . '/bootstrap.php';

$user = require_user();
$pdo = db();

function loan_response(PDO $pdo, array $loan): array
{
    $items = $pdo->prepare(
        'SELECT i.number, i.name, i.category, i.unit, li.quantity
         FROM loan_items li JOIN items i ON i.id = li.item_id
         WHERE li.loan_id = :loan_id ORDER BY i.number'
    );
    $items->execute(['loan_id' => $loan['id']]);
    $rows = array_map(static fn(array $item): array => [
        'nomor' => (int) $item['number'],
        'nama' => $item['name'],
        'kategori' => $item['category'],
        'unit' => $item['unit'],
        'jumlah' => (int) $item['quantity'],
    ], $items->fetchAll());
    $events = $pdo->prepare(
        "SELECT i.number, e.event_type FROM inventory_events e
         JOIN items i ON i.id = e.item_id
         WHERE e.loan_id = :loan_id AND e.event_type LIKE 'pengembalian_%'"
    );
    $events->execute(['loan_id' => $loan['id']]);
    $conditions = [];
    foreach ($events->fetchAll() as $event) {
        $conditions[(string) $event['number']] = ucfirst(substr($event['event_type'], strlen('pengembalian_')));
    }

    return [
        'id' => $loan['public_id'],
        'borrower' => [
            'name' => $loan['borrower_name'],
            'email' => $loan['borrower_email'],
            'role' => $loan['borrower_role'],
        ],
        'items' => $rows,
        'tanggalPinjam' => $loan['start_date'],
        'tanggalKembali' => $loan['end_date'],
        'keperluan' => $loan['purpose'],
        'status' => $loan['status'],
        'alasanPenolakan' => $loan['rejection_reason'],
        'dibuatPada' => $loan['created_at'],
        'diambilPada' => $loan['picked_up_at'] ?? null,
        'dikembalikanPada' => $loan['returned_at'] ?? null,
        'kondisiPengembalian' => $conditions,
    ];
}

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    $loanId = trim((string) ($_GET['id'] ?? ''));
    $params = [];
    $where = '';
    if ($loanId !== '') {
        $where = 'WHERE l.public_id = :public_id';
        $params['public_id'] = $loanId;
        if (!in_array($user['role'], ['laboran', 'admin'], true)) {
            $where .= ' AND l.borrower_id = :borrower_id';
            $params['borrower_id'] = $user['id'];
        }
    } elseif (!in_array($user['role'], ['laboran', 'admin'], true)) {
        $where = 'WHERE l.borrower_id = :borrower_id';
        $params['borrower_id'] = $user['id'];
    }

    $statement = $pdo->prepare(
        "SELECT l.*, u.name AS borrower_name, u.email AS borrower_email, u.role AS borrower_role
         FROM loans l JOIN users u ON u.id = l.borrower_id
         $where ORDER BY l.created_at DESC"
    );
    $statement->execute($params);
    $loans = array_map(static fn(array $loan): array => loan_response($pdo, $loan), $statement->fetchAll());
    if ($loanId !== '' && !$loans) {
        json_response(['error' => 'Pengajuan tidak ditemukan.'], 404);
    }
    json_response(['loans' => $loans]);
}

if ($method !== 'POST') {
    json_response(['error' => 'Gunakan GET atau POST untuk pengajuan.'], 405);
}
if (!in_array($user['role'], ['mahasiswa', 'dosen'], true)) {
    json_response(['error' => 'Hanya Mahasiswa dan Dosen yang dapat mengajukan peminjaman.'], 403);
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    json_response(['error' => 'Format pengajuan tidak valid.'], 400);
}
$startDate = (string) ($payload['startDate'] ?? '');
$endDate = (string) ($payload['endDate'] ?? '');
$purpose = trim((string) ($payload['purpose'] ?? ''));
$requestedItems = $payload['items'] ?? [];
$start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
$end = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);
$today = new DateTimeImmutable('today');

if (!$start || !$end || $start->format('Y-m-d') !== $startDate || $end->format('Y-m-d') !== $endDate
    || $start < $today || $end < $start || $end->diff($start)->days > 6) {
    json_response(['error' => 'Tanggal harus valid, tidak di masa lalu, dan durasi maksimal 7 hari.'], 422);
}
if ($purpose === '' || mb_strlen($purpose) > 250 || !is_array($requestedItems) || !$requestedItems) {
    json_response(['error' => 'Keperluan dan minimal satu barang wajib diisi.'], 422);
}

try {
    $pdo->exec('BEGIN IMMEDIATE');
    $publicId = 'PJM-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $insertLoan = $pdo->prepare(
        "INSERT INTO loans (public_id, borrower_id, start_date, end_date, purpose, status)
         VALUES (:public_id, :borrower_id, :start_date, :end_date, :purpose, 'Menunggu')"
    );
    $insertLoan->execute([
        'public_id' => $publicId,
        'borrower_id' => $user['id'],
        'start_date' => $startDate,
        'end_date' => $endDate,
        'purpose' => $purpose,
    ]);
    $loanDbId = (int) $pdo->lastInsertId();

    $findItem = $pdo->prepare('SELECT * FROM items WHERE number = :number');
    $reserved = $pdo->prepare(
        "SELECT COALESCE(SUM(li.quantity), 0)
         FROM loan_items li JOIN loans l ON l.id = li.loan_id
         WHERE li.item_id = :item_id
           AND (l.status = 'Disetujui' OR (:category = 'alat' AND l.status = 'Dipinjam'))"
    );
    $insertLine = $pdo->prepare('INSERT INTO loan_items (loan_id, item_id, quantity) VALUES (:loan_id, :item_id, :quantity)');

    foreach ($requestedItems as $entry) {
        $number = filter_var($entry['number'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($entry['quantity'] ?? null, FILTER_VALIDATE_INT);
        if (!$number || !$quantity || $quantity < 1) {
            throw new DomainException('Nomor barang atau jumlah tidak valid.');
        }
        $findItem->execute(['number' => $number]);
        $item = $findItem->fetch();
        if (!$item) {
            throw new DomainException("Barang nomor $number tidak ditemukan.");
        }
        $reserved->execute(['item_id' => $item['id'], 'category' => $item['category']]);
        $available = (int) $item['stock'] - (int) $item['damaged'] - (int) $reserved->fetchColumn();
        if ($quantity > $available) {
            throw new DomainException("Stok {$item['name']} tidak mencukupi.");
        }
        $insertLine->execute(['loan_id' => $loanDbId, 'item_id' => $item['id'], 'quantity' => $quantity]);
    }

    $pdo->commit();
    json_response(['loan' => ['id' => $publicId, 'status' => 'Menunggu']], 201);
} catch (DomainException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($error->getMessage());
    json_response(['error' => 'Pengajuan gagal disimpan. Coba lagi.'], 500);
}
