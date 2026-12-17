<?php

require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['error' => 'Gunakan metode GET untuk melihat inventaris.'], 405);
}

require_user();

$statement = db()->query(
    "SELECT i.id, i.number, i.name, i.specification, i.category, i.unit, i.stock, i.damaged,
            MAX(0, i.stock - i.damaged - COALESCE((
                SELECT SUM(li.quantity)
                FROM loan_items li JOIN loans l ON l.id = li.loan_id
                WHERE li.item_id = i.id
                  AND (l.status = 'Disetujui' OR (i.category = 'alat' AND l.status = 'Dipinjam'))
            ), 0)) AS available
     FROM items i
     ORDER BY i.number"
);

json_response(['items' => $statement->fetchAll()]);
