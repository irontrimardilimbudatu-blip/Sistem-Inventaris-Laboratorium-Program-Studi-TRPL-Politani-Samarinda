<?php

require __DIR__ . '/bootstrap.php';

$actor = require_user(['laboran', 'admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Gunakan metode POST untuk memperbarui pengajuan.'], 405);
}
$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    json_response(['error' => 'Format permintaan tidak valid.'], 400);
}

$publicId = trim((string) ($payload['id'] ?? ''));
$action = (string) ($payload['action'] ?? '');
$pdo = db();
if ($publicId === '') {
    json_response(['error' => 'ID pengajuan wajib diisi.'], 422);
}

try {
    $pdo->exec('BEGIN IMMEDIATE');
    $statement = $pdo->prepare('SELECT * FROM loans WHERE public_id = :id');
    $statement->execute(['id' => $publicId]);
    $loan = $statement->fetch();
    if (!$loan) {
        throw new DomainException('Pengajuan tidak ditemukan.');
    }

    $itemsStatement = $pdo->prepare(
        'SELECT i.*, li.quantity FROM loan_items li JOIN items i ON i.id = li.item_id WHERE li.loan_id = :id'
    );
    $itemsStatement->execute(['id' => $loan['id']]);
    $items = $itemsStatement->fetchAll();
    $updateLoan = $pdo->prepare("UPDATE loans SET status = :status, updated_at = datetime('now') WHERE id = :id");

    if ($action === 'approve' || $action === 'reject') {
        if ($loan['status'] !== 'Menunggu') {
            throw new DomainException('Hanya pengajuan berstatus Menunggu yang dapat diproses.');
        }
        if ($action === 'reject') {
            $reason = trim((string) ($payload['reason'] ?? ''));
            if ($reason === '') {
                throw new DomainException('Alasan penolakan wajib diisi.');
            }
            $pdo->prepare("UPDATE loans SET status = 'Ditolak', rejection_reason = :reason, updated_at = datetime('now') WHERE id = :id")
                ->execute(['reason' => $reason, 'id' => $loan['id']]);
        } else {
            foreach ($items as $item) {
                $reserved = $pdo->prepare(
                    "SELECT COALESCE(SUM(li.quantity), 0)
                     FROM loan_items li JOIN loans l ON l.id = li.loan_id
                     WHERE li.item_id = :item_id AND (l.status = 'Disetujui' OR (:category = 'alat' AND l.status = 'Dipinjam'))"
                );
                $reserved->execute(['item_id' => $item['id'], 'category' => $item['category']]);
                if ((int) $item['stock'] - (int) $item['damaged'] - (int) $reserved->fetchColumn() < (int) $item['quantity']) {
                    throw new DomainException("Stok {$item['name']} tidak mencukupi untuk persetujuan.");
                }
            }
            $updateLoan->execute(['status' => 'Disetujui', 'id' => $loan['id']]);
        }
    } elseif ($action === 'pickup') {
        if ($loan['status'] !== 'Disetujui') {
            throw new DomainException('Hanya pengajuan yang disetujui dapat dicatat pengambilannya.');
        }
        $hasTools = false;
        foreach ($items as $item) {
            if ($item['category'] === 'alat') {
                $hasTools = true;
                continue;
            }
            $deduct = $pdo->prepare('UPDATE items SET stock = stock - :quantity WHERE id = :id AND stock - damaged >= :quantity');
            $deduct->execute(['quantity' => $item['quantity'], 'id' => $item['id']]);
            if ($deduct->rowCount() !== 1) {
                throw new DomainException("Stok {$item['name']} tidak mencukupi saat pengambilan.");
            }
            $pdo->prepare(
                "INSERT INTO inventory_events (item_id, loan_id, actor_id, event_type, quantity, note)
                 VALUES (:item_id, :loan_id, :actor_id, 'bahan_diserahkan', :quantity, 'Stok bahan dikurangi saat diserahkan')"
            )->execute([
                'item_id' => $item['id'], 'loan_id' => $loan['id'], 'actor_id' => $actor['id'], 'quantity' => $item['quantity'],
            ]);
        }
        $pdo->prepare("UPDATE loans SET status = :status, updated_at = datetime('now'), picked_up_at = datetime('now') WHERE id = :id")
            ->execute(['status' => $hasTools ? 'Dipinjam' : 'Selesai', 'id' => $loan['id']]);
    } elseif ($action === 'return') {
        if ($loan['status'] !== 'Dipinjam') {
            throw new DomainException('Pengajuan ini tidak menunggu pengembalian alat.');
        }
        $conditions = $payload['conditions'] ?? [];
        foreach ($items as $item) {
            if ($item['category'] !== 'alat') {
                continue;
            }
            $condition = $conditions[(string) $item['number']] ?? '';
            if (!in_array($condition, ['Baik', 'Rusak', 'Hilang'], true)) {
                throw new DomainException("Pilih kondisi pengembalian untuk {$item['name']}.");
            }
            if ($condition === 'Rusak') {
                $pdo->prepare('UPDATE items SET damaged = damaged + :quantity WHERE id = :id')
                    ->execute(['quantity' => $item['quantity'], 'id' => $item['id']]);
            } elseif ($condition === 'Hilang') {
                $pdo->prepare('UPDATE items SET stock = stock - :quantity WHERE id = :id AND stock - :quantity >= damaged')
                    ->execute(['quantity' => $item['quantity'], 'id' => $item['id']]);
                if ($pdo->query('SELECT changes()')->fetchColumn() !== 1) {
                    throw new DomainException("Stok {$item['name']} tidak konsisten.");
                }
            }
            $pdo->prepare(
                'INSERT INTO inventory_events (item_id, loan_id, actor_id, event_type, quantity, note)
                 VALUES (:item_id, :loan_id, :actor_id, :event_type, :quantity, :note)'
            )->execute([
                'item_id' => $item['id'], 'loan_id' => $loan['id'], 'actor_id' => $actor['id'],
                'event_type' => 'pengembalian_' . strtolower($condition), 'quantity' => $item['quantity'],
                'note' => 'Kondisi alat saat dikembalikan: ' . $condition,
            ]);
        }
        $pdo->prepare("UPDATE loans SET status = 'Selesai', updated_at = datetime('now'), returned_at = datetime('now') WHERE id = :id")
            ->execute(['id' => $loan['id']]);
    } else {
        throw new DomainException('Tindakan tidak dikenal.');
    }

    $pdo->commit();
    json_response(['message' => 'Perubahan berhasil disimpan.']);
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
    json_response(['error' => 'Perubahan gagal disimpan. Coba lagi.'], 500);
}
