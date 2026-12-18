<?php

date_default_timezone_set('Asia/Makassar');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

class ApiException extends RuntimeException
{
    public $status;

    public function __construct($status, $message)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

function respond($status, $payload)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function require_method($method)
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        throw new ApiException(405, 'Metode permintaan tidak didukung.');
    }
}

function request_data()
{
    try {
        $data = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new ApiException(400, 'Format data permintaan tidak valid.');
    }

    if (!is_array($data)) {
        throw new ApiException(400, 'Data permintaan tidak valid.');
    }

    return $data;
}

function require_csrf()
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!$expected || !$provided || !hash_equals($expected, $provided)) {
        throw new ApiException(403, 'Sesi tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

function current_user($db)
{
    if (empty($_SESSION['pengguna_id'])) {
        return null;
    }

    $statement = $db->prepare('SELECT id, nama, username, role FROM pengguna WHERE id = ? AND aktif = 1 LIMIT 1');
    $statement->bind_param('i', $_SESSION['pengguna_id']);
    $statement->execute();
    $user = $statement->get_result()->fetch_assoc();

    if (!$user) {
        unset($_SESSION['pengguna_id']);
        return null;
    }

    return [
        'id' => (int) $user['id'],
        'name' => $user['nama'],
        'username' => $user['username'],
        'role' => $user['role']
    ];
}

function require_user($db, $roles = [])
{
    $user = current_user($db);
    if (!$user) {
        throw new ApiException(401, 'Silakan masuk terlebih dahulu.');
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        throw new ApiException(403, 'Akun ini tidak memiliki izin untuk tindakan tersebut.');
    }

    return $user;
}

function fetch_inventory($db)
{
    $result = $db->query(
        'SELECT b.id, b.no_urut, b.nama, b.spesifikasi, b.jenis, b.kategori_id, k.nama AS kategori_nama,
                b.satuan, b.stok_total, b.stok_tersedia, b.stok_dipesan, b.stok_dipinjam,
                b.stok_rusak, b.stok_hilang
         FROM barang b
         JOIN kategori k ON k.id = b.kategori_id
         ORDER BY b.no_urut'
    );
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[] = [
            'nomor' => (int) $row['no_urut'],
            'nama' => $row['nama'],
            'spesifikasi' => $row['spesifikasi'] ?? '',
            'kategori' => $row['jenis'],
            'kategoriId' => (int) $row['kategori_id'],
            'kategoriNama' => $row['kategori_nama'],
            'satuan' => $row['satuan'],
            'volume' => $row['stok_total'] . ' ' . $row['satuan'],
            'stock' => (int) $row['stok_total'],
            'available' => (int) $row['stok_tersedia'],
            'damaged' => (int) $row['stok_rusak'],
            'lost' => (int) $row['stok_hilang']
        ];
    }

    return $items;
}

function fetch_categories($db)
{
    $result = $db->query('SELECT id, nama FROM kategori ORDER BY nama');
    $categories = [];
    while ($row = $result->fetch_assoc()) {
        $categories[] = ['id' => (int) $row['id'], 'name' => $row['nama']];
    }

    return $categories;
}

function app_status($status)
{
    return [
        'diajukan' => 'Menunggu',
        'ditolak' => 'Ditolak',
        'disetujui' => 'Disetujui',
        'diambil' => 'Dipinjam',
        'selesai' => 'Selesai'
    ][$status] ?? $status;
}

function fetch_loans($db, $user)
{
    $staff = in_array($user['role'], ['laboran', 'admin'], true);
    if ($staff) {
        $statement = $db->prepare(
            'SELECT p.id, p.kode, p.pengguna_id, p.tanggal_pengajuan, p.tanggal_pinjam, p.tanggal_kembali,
                    p.keperluan, p.status, p.alasan_penolakan, p.verifikator_id, p.tanggal_verifikasi,
                    p.tanggal_diambil, u.nama AS peminjam_nama, u.username AS peminjam_username,
                    u.role AS peminjam_role, v.nama AS verifikator_nama, v.role AS verifikator_role
             FROM peminjaman p
             JOIN pengguna u ON u.id = p.pengguna_id
             LEFT JOIN pengguna v ON v.id = p.verifikator_id
             ORDER BY p.tanggal_pengajuan DESC'
        );
        $statement->execute();
    } else {
        $statement = $db->prepare(
            'SELECT p.id, p.kode, p.pengguna_id, p.tanggal_pengajuan, p.tanggal_pinjam, p.tanggal_kembali,
                    p.keperluan, p.status, p.alasan_penolakan, p.verifikator_id, p.tanggal_verifikasi,
                    p.tanggal_diambil, u.nama AS peminjam_nama, u.username AS peminjam_username,
                    u.role AS peminjam_role, v.nama AS verifikator_nama, v.role AS verifikator_role
             FROM peminjaman p
             JOIN pengguna u ON u.id = p.pengguna_id
             LEFT JOIN pengguna v ON v.id = p.verifikator_id
             WHERE p.pengguna_id = ?
             ORDER BY p.tanggal_pengajuan DESC'
        );
        $statement->bind_param('i', $user['id']);
        $statement->execute();
    }

    $result = $statement->get_result();
    $loans = [];
    while ($row = $result->fetch_assoc()) {
        $loanId = (int) $row['id'];
        $itemStatement = $db->prepare(
            'SELECT b.no_urut, b.nama, b.jenis, b.satuan, dp.jumlah
             FROM detail_peminjaman dp
             JOIN barang b ON b.id = dp.barang_id
             WHERE dp.peminjaman_id = ?
             ORDER BY b.no_urut'
        );
        $itemStatement->bind_param('i', $loanId);
        $itemStatement->execute();
        $itemResult = $itemStatement->get_result();
        $items = [];
        $hasMaterials = false;
        while ($item = $itemResult->fetch_assoc()) {
            $hasMaterials = $hasMaterials || $item['jenis'] === 'bahan';
            $items[] = [
                'nomor' => (int) $item['no_urut'],
                'nama' => $item['nama'],
                'kategori' => $item['jenis'],
                'jumlah' => (int) $item['jumlah'],
                'unit' => $item['satuan']
            ];
        }

        $returnStatement = $db->prepare(
            'SELECT b.no_urut, dp.jumlah_baik, dp.jumlah_rusak, dp.jumlah_hilang,
                    r.tanggal_dikembalikan, u.nama AS laboran_nama
             FROM pengembalian r
             JOIN detail_pengembalian dp ON dp.pengembalian_id = r.id
             JOIN barang b ON b.id = dp.barang_id
             LEFT JOIN pengguna u ON u.id = r.laboran_id
             WHERE r.peminjaman_id = ?'
        );
        $returnStatement->bind_param('i', $loanId);
        $returnStatement->execute();
        $returnResult = $returnStatement->get_result();
        $conditions = [];
        $returnedAt = null;
        $returnedBy = null;
        while ($returned = $returnResult->fetch_assoc()) {
            $condition = (int) $returned['jumlah_rusak'] > 0
                ? 'Rusak'
                : ((int) $returned['jumlah_hilang'] > 0 ? 'Hilang' : 'Baik');
            $conditions[(string) $returned['no_urut']] = $condition;
            $returnedAt = $returned['tanggal_dikembalikan'];
            $returnedBy = $returned['laboran_nama'];
        }

        $requestStatement = $db->prepare(
            'SELECT pr.status, pr.alasan_penolakan, pr.tanggal_pengajuan, pr.tanggal_verifikasi,
                    v.nama AS verifikator_nama
             FROM permintaan_pengembalian pr
             LEFT JOIN pengguna v ON v.id = pr.verifikator_id
             WHERE pr.peminjaman_id = ?
             ORDER BY pr.id DESC LIMIT 1'
        );
        $requestStatement->bind_param('i', $loanId);
        $requestStatement->execute();
        $returnRequest = $requestStatement->get_result()->fetch_assoc();

        $loans[] = [
            'id' => $row['kode'],
            'borrower' => [
                'name' => $row['peminjam_nama'],
                'username' => $row['peminjam_username'],
                'role' => $row['peminjam_role']
            ],
            'items' => $items,
            'tanggalPinjam' => $row['tanggal_pinjam'],
            'tanggalKembali' => $row['tanggal_kembali'],
            'keperluan' => $row['keperluan'],
            'status' => app_status($row['status']),
            'alasanPenolakan' => $row['alasan_penolakan'],
            'disetujuiOleh' => $row['verifikator_nama'],
            'disetujuiOlehRole' => $row['verifikator_role'],
            'disetujuiPada' => $row['tanggal_verifikasi'],
            'diambilPada' => $row['tanggal_diambil'],
            'dikembalikanPada' => $returnedAt,
            'dicatatKembaliOleh' => $returnedBy,
            'kondisiPengembalian' => $conditions ? $conditions : null,
            'permintaanPengembalian' => $returnRequest ? [
                'status' => app_status($returnRequest['status']),
                'alasanPenolakan' => $returnRequest['alasan_penolakan'],
                'tanggalPengajuan' => $returnRequest['tanggal_pengajuan'],
                'tanggalVerifikasi' => $returnRequest['tanggal_verifikasi'],
                'disetujuiOleh' => $returnRequest['verifikator_nama']
            ] : null,
            'statusBahan' => $hasMaterials && in_array($row['status'], ['diambil', 'selesai'], true)
                ? 'Stok bahan dicatat melalui database saat pengambilan.'
                : '',
            'dibuatPada' => $row['tanggal_pengajuan']
        ];
    }

    return $loans;
}

function valid_date($value)
{
    if (!is_string($value)) {
        return false;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function loan_row($db, $code, $forUpdate = false)
{
    $sql = 'SELECT id, pengguna_id, status FROM peminjaman WHERE kode = ? LIMIT 1';
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }
    $statement = $db->prepare($sql);
    $statement->bind_param('s', $code);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    if (!$row) {
        throw new ApiException(404, 'Pengajuan tidak ditemukan.');
    }

    return $row;
}

function loan_items($db, $loanId)
{
    $statement = $db->prepare(
        'SELECT b.id AS barang_id, b.no_urut, b.nama, b.jenis, dp.jumlah
         FROM detail_peminjaman dp
         JOIN barang b ON b.id = dp.barang_id
         WHERE dp.peminjaman_id = ?
         ORDER BY b.no_urut'
    );
    $statement->bind_param('i', $loanId);
    $statement->execute();
    return $statement->get_result()->fetch_all(MYSQLI_ASSOC);
}

function create_loan($db, $user, $data)
{
    if (!in_array($user['role'], ['mahasiswa', 'dosen'], true)) {
        throw new ApiException(403, 'Hanya Mahasiswa atau Dosen yang dapat mengajukan peminjaman.');
    }

    $start = $data['tanggalPinjam'] ?? '';
    $end = $data['tanggalKembali'] ?? '';
    $purposeValue = $data['keperluan'] ?? null;
    if (!is_string($purposeValue)) {
        throw new ApiException(422, 'Keperluan peminjaman wajib diisi.');
    }
    $purpose = trim($purposeValue);
    $items = $data['items'] ?? null;
    if (!valid_date($start) || !valid_date($end) || $start < date('Y-m-d')) {
        throw new ApiException(422, 'Tanggal peminjaman tidak valid.');
    }
    $days = (int) (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->format('%r%a') + 1;
    if ($days < 1 || $days > 7 || !$purpose || !is_array($items) || !$items) {
        throw new ApiException(422, 'Lengkapi barang, tanggal, dan keperluan peminjaman. Durasi maksimal 7 hari.');
    }

    $normalizedItems = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            throw new ApiException(422, 'Daftar barang atau jumlah tidak valid.');
        }
        $number = filter_var($item['nomor'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($item['jumlah'] ?? null, FILTER_VALIDATE_INT);
        if (!$number || !$quantity || $quantity < 1 || isset($normalizedItems[$number])) {
            throw new ApiException(422, 'Daftar barang atau jumlah tidak valid.');
        }
        $normalizedItems[$number] = $quantity;
    }

    $db->begin_transaction();
    try {
        $lockedItems = [];
        foreach ($normalizedItems as $number => $quantity) {
            $statement = $db->prepare(
                'SELECT id, no_urut, nama, stok_tersedia
                 FROM barang WHERE no_urut = ? LIMIT 1 FOR UPDATE'
            );
            $statement->bind_param('i', $number);
            $statement->execute();
            $item = $statement->get_result()->fetch_assoc();
            if (!$item || (int) $item['stok_tersedia'] < $quantity) {
                throw new ApiException(409, 'Stok barang tidak mencukupi. Muat ulang katalog dan coba lagi.');
            }
            $lockedItems[] = [$item, $quantity];
        }

        $code = 'PJM-' . date('Ymd') . '-' . bin2hex(random_bytes(3));
        $statement = $db->prepare(
            "INSERT INTO peminjaman (kode, pengguna_id, tanggal_pinjam, tanggal_kembali, keperluan, status)
             VALUES (?, ?, ?, ?, ?, 'diajukan')"
        );
        $statement->bind_param('sisss', $code, $user['id'], $start, $end, $purpose);
        $statement->execute();
        $loanId = $db->insert_id;

        $detailStatement = $db->prepare(
            'INSERT INTO detail_peminjaman (peminjaman_id, barang_id, jumlah) VALUES (?, ?, ?)'
        );
        foreach ($lockedItems as [$item, $quantity]) {
            $barangId = (int) $item['id'];
            $detailStatement->bind_param('iii', $loanId, $barangId, $quantity);
            $detailStatement->execute();
        }

        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }

    return ['id' => $code];
}

function review_loan($db, $user, $data)
{
    $codeValue = $data['id'] ?? null;
    $decision = $data['decision'] ?? '';
    $reasonValue = $data['reason'] ?? '';
    if (!is_string($codeValue) || !is_string($decision) || !is_string($reasonValue)) {
        throw new ApiException(422, 'Tindakan verifikasi tidak valid.');
    }
    $code = trim($codeValue);
    $reason = trim($reasonValue);
    if (!$code || !in_array($decision, ['approve', 'reject'], true)) {
        throw new ApiException(422, 'Tindakan verifikasi tidak valid.');
    }
    if ($decision === 'reject' && !$reason) {
        throw new ApiException(422, 'Alasan penolakan wajib diisi.');
    }

    $db->begin_transaction();
    try {
        $loan = loan_row($db, $code, true);
        if ($loan['status'] !== 'diajukan') {
            throw new ApiException(409, 'Pengajuan sudah diproses sebelumnya.');
        }
        if ($decision === 'approve') {
            foreach (loan_items($db, (int) $loan['id']) as $item) {
                $statement = $db->prepare(
                    'SELECT stok_tersedia FROM barang WHERE id = ? FOR UPDATE'
                );
                $statement->bind_param('i', $item['barang_id']);
                $statement->execute();
                $stock = $statement->get_result()->fetch_assoc();
                if (!$stock || (int) $stock['stok_tersedia'] < (int) $item['jumlah']) {
                    throw new ApiException(409, 'Stok ' . $item['nama'] . ' tidak mencukupi untuk disetujui.');
                }
                $updateStock = $db->prepare(
                    'UPDATE barang SET stok_tersedia = stok_tersedia - ?, stok_dipesan = stok_dipesan + ?
                     WHERE id = ? AND stok_tersedia >= ?'
                );
                $updateStock->bind_param('iiii', $item['jumlah'], $item['jumlah'], $item['barang_id'], $item['jumlah']);
                $updateStock->execute();
            }
            $statement = $db->prepare(
                "UPDATE peminjaman SET status = 'disetujui', verifikator_id = ?, tanggal_verifikasi = NOW()
                 WHERE id = ?"
            );
        } else {
            $statement = $db->prepare(
                "UPDATE peminjaman SET status = 'ditolak', alasan_penolakan = ?,
                 verifikator_id = ?, tanggal_verifikasi = NOW() WHERE id = ?"
            );
            $statement->bind_param('sii', $reason, $user['id'], $loan['id']);
            $statement->execute();
            $db->commit();
            return;
        }
        $statement->bind_param('ii', $user['id'], $loan['id']);
        $statement->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function record_pickup($db, $data)
{
    $codeValue = $data['id'] ?? null;
    if (!is_string($codeValue)) {
        throw new ApiException(422, 'Kode pengajuan tidak valid.');
    }
    $code = trim($codeValue);
    if (!$code) {
        throw new ApiException(422, 'Kode pengajuan tidak valid.');
    }

    $db->begin_transaction();
    try {
        $loan = loan_row($db, $code, true);
        if ($loan['status'] !== 'disetujui') {
            throw new ApiException(409, 'Pengajuan belum disetujui atau sudah diambil.');
        }

        $items = loan_items($db, (int) $loan['id']);
        $hasTools = false;
        foreach ($items as $item) {
            $statement = $db->prepare(
                'SELECT stok_dipesan FROM barang WHERE id = ? FOR UPDATE'
            );
            $statement->bind_param('i', $item['barang_id']);
            $statement->execute();
            $stock = $statement->get_result()->fetch_assoc();
            if (!$stock || (int) $stock['stok_dipesan'] < (int) $item['jumlah']) {
                throw new ApiException(409, 'Stok barang berubah. Periksa stok sebelum mencatat pengambilan.');
            }
            $quantity = (int) $item['jumlah'];
            $barangId = (int) $item['barang_id'];
            if ($item['jenis'] === 'alat') {
                $hasTools = true;
                $update = $db->prepare(
                    'UPDATE barang SET stok_dipesan = stok_dipesan - ?,
                     stok_dipinjam = stok_dipinjam + ? WHERE id = ?'
                );
                $update->bind_param('iii', $quantity, $quantity, $barangId);
            } else {
                $update = $db->prepare(
                    'UPDATE barang SET stok_total = stok_total - ?, stok_dipesan = stok_dipesan - ?
                     WHERE id = ?'
                );
                $update->bind_param('iii', $quantity, $quantity, $barangId);
            }
            $update->execute();
        }

        $status = $hasTools ? 'diambil' : 'selesai';
        $statement = $db->prepare(
            'UPDATE peminjaman SET status = ?, tanggal_diambil = NOW() WHERE id = ?'
        );
        $statement->bind_param('si', $status, $loan['id']);
        $statement->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function create_return_request($db, $user, $data)
{
    $codeValue = $data['id'] ?? null;
    if (!is_string($codeValue) || !trim($codeValue)) {
        throw new ApiException(422, 'Kode pengajuan tidak valid.');
    }

    $db->begin_transaction();
    try {
        $loan = loan_row($db, trim($codeValue), true);
        if ((int) $loan['pengguna_id'] !== (int) $user['id']) {
            throw new ApiException(403, 'Anda hanya dapat mengajukan pengembalian untuk pinjaman sendiri.');
        }
        if ($loan['status'] !== 'diambil') {
            throw new ApiException(409, 'Peminjaman ini tidak sedang menunggu pengembalian.');
        }

        $pending = $db->prepare(
            "SELECT id FROM permintaan_pengembalian
             WHERE peminjaman_id = ? AND status = 'diajukan'
             LIMIT 1 FOR UPDATE"
        );
        $pending->bind_param('i', $loan['id']);
        $pending->execute();
        if ($pending->get_result()->fetch_assoc()) {
            throw new ApiException(409, 'Permintaan pengembalian sudah menunggu verifikasi Laboran.');
        }

        $statement = $db->prepare(
            "INSERT INTO permintaan_pengembalian (peminjaman_id, pengguna_id, status)
             VALUES (?, ?, 'diajukan')"
        );
        $statement->bind_param('ii', $loan['id'], $user['id']);
        $statement->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function complete_return($db, $user, $data)
{
    $codeValue = $data['id'] ?? null;
    $decision = $data['decision'] ?? '';
    $reasonValue = $data['reason'] ?? '';
    if (!is_string($codeValue) || !is_string($decision) || !is_string($reasonValue)) {
        throw new ApiException(422, 'Kode pengajuan tidak valid.');
    }
    $code = trim($codeValue);
    $reason = trim($reasonValue);
    if (!$code || !in_array($decision, ['approve', 'reject'], true)) {
        throw new ApiException(422, 'Keputusan pengembalian tidak valid.');
    }
    if ($decision === 'reject' && !$reason) {
        throw new ApiException(422, 'Alasan penolakan pengembalian wajib diisi.');
    }

    $conditionMap = [];
    if ($decision === 'approve') {
        $conditions = $data['items'] ?? null;
        if (!is_array($conditions)) {
            throw new ApiException(422, 'Data kondisi pengembalian tidak valid.');
        }
        foreach ($conditions as $entry) {
            if (!is_array($entry)) {
                throw new ApiException(422, 'Kondisi barang tidak valid.');
            }
            $number = filter_var($entry['nomor'] ?? null, FILTER_VALIDATE_INT);
            $condition = $entry['kondisi'] ?? '';
            if (!$number || !in_array($condition, ['Baik', 'Rusak', 'Hilang'], true) || isset($conditionMap[$number])) {
                throw new ApiException(422, 'Kondisi barang tidak valid.');
            }
            $conditionMap[$number] = $condition;
        }
    }

    $db->begin_transaction();
    try {
        $loan = loan_row($db, $code, true);
        if ($loan['status'] !== 'diambil') {
            throw new ApiException(409, 'Pengajuan ini tidak menunggu pengembalian.');
        }

        $requestStatement = $db->prepare(
            "SELECT id FROM permintaan_pengembalian
             WHERE peminjaman_id = ? AND status = 'diajukan'
             ORDER BY id DESC LIMIT 1 FOR UPDATE"
        );
        $requestStatement->bind_param('i', $loan['id']);
        $requestStatement->execute();
        $returnRequest = $requestStatement->get_result()->fetch_assoc();
        if (!$returnRequest) {
            throw new ApiException(409, 'Tidak ada permintaan pengembalian yang menunggu verifikasi.');
        }

        if ($decision === 'reject') {
            $statement = $db->prepare(
                "UPDATE permintaan_pengembalian
                 SET status = 'ditolak', alasan_penolakan = ?, verifikator_id = ?, tanggal_verifikasi = NOW()
                 WHERE id = ? AND status = 'diajukan'"
            );
            $statement->bind_param('sii', $reason, $user['id'], $returnRequest['id']);
            $statement->execute();
            $db->commit();
            return;
        }

        $toolItems = array_values(array_filter(
            loan_items($db, (int) $loan['id']),
            function ($item) {
                return $item['jenis'] === 'alat';
            }
        ));
        if (!$toolItems || count($conditionMap) !== count($toolItems)) {
            throw new ApiException(422, 'Pilih kondisi untuk setiap alat yang dipinjam.');
        }
        foreach ($toolItems as $item) {
            if (!isset($conditionMap[(int) $item['no_urut']])) {
                throw new ApiException(422, 'Pilih kondisi untuk setiap alat yang dipinjam.');
            }
        }

        $statement = $db->prepare(
            'INSERT INTO pengembalian (peminjaman_id, tanggal_dikembalikan, laboran_id, catatan)
             VALUES (?, NOW(), ?, ?)'
        );
        $notes = '';
        $statement->bind_param('iis', $loan['id'], $user['id'], $notes);
        $statement->execute();
        $returnId = $db->insert_id;

        $detailStatement = $db->prepare(
            'INSERT INTO detail_pengembalian
             (pengembalian_id, barang_id, jumlah_baik, jumlah_rusak, jumlah_hilang)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($toolItems as $item) {
            $quantity = (int) $item['jumlah'];
            $barangId = (int) $item['barang_id'];
            $condition = $conditionMap[(int) $item['no_urut']];
            $good = $condition === 'Baik' ? $quantity : 0;
            $damaged = $condition === 'Rusak' ? $quantity : 0;
            $lost = $condition === 'Hilang' ? $quantity : 0;
            $detailStatement->bind_param('iiiii', $returnId, $barangId, $good, $damaged, $lost);
            $detailStatement->execute();

            $update = $db->prepare(
                'UPDATE barang
                 SET stok_dipinjam = stok_dipinjam - ?, stok_tersedia = stok_tersedia + ?,
                     stok_rusak = stok_rusak + ?, stok_hilang = stok_hilang + ?
                 WHERE id = ? AND stok_dipinjam >= ?'
            );
            $update->bind_param('iiiiii', $quantity, $good, $damaged, $lost, $barangId, $quantity);
            $update->execute();
            if ($update->affected_rows !== 1) {
                throw new ApiException(409, 'Jumlah stok yang dipinjam tidak sesuai. Periksa transaksi ini.');
            }
        }

        $statement = $db->prepare("UPDATE peminjaman SET status = 'selesai' WHERE id = ?");
        $statement->bind_param('i', $loan['id']);
        $statement->execute();
        $statement = $db->prepare(
            "UPDATE permintaan_pengembalian
             SET status = 'disetujui', verifikator_id = ?, tanggal_verifikasi = NOW()
             WHERE id = ? AND status = 'diajukan'"
        );
        $statement->bind_param('ii', $user['id'], $returnRequest['id']);
        $statement->execute();
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

try {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
    require_once __DIR__ . '/../koneksi.php';
    $db->set_charset('utf8mb4');

    $action = $_GET['action'] ?? '';
    if ($action === 'bootstrap' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $user = current_user($db);
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        respond(200, [
            'ok' => true,
            'user' => $user,
            'csrfToken' => $_SESSION['csrf_token'],
            'inventory' => fetch_inventory($db),
            'categories' => fetch_categories($db),
            'loans' => $user ? fetch_loans($db, $user) : []
        ]);
    }

    require_method('POST');
    require_csrf();
    $data = request_data();

    if ($action === 'login') {
        $usernameValue = $data['username'] ?? null;
        $passwordValue = $data['password'] ?? null;
        $roleValue = $data['role'] ?? null;
        if (!is_string($usernameValue) || !is_string($passwordValue) || !is_string($roleValue)) {
            throw new ApiException(422, 'Isi nama pengguna, peran, dan kata sandi.');
        }
        $username = trim($usernameValue);
        $password = $passwordValue;
        $role = $roleValue;
        if (!$username || !$password) {
            throw new ApiException(422, 'Isi nama pengguna dan kata sandi.');
        }

        $statement = $db->prepare(
            'SELECT id, nama, username, password, role FROM pengguna WHERE username = ? AND aktif = 1 LIMIT 1'
        );
        $statement->bind_param('s', $username);
        $statement->execute();
        $account = $statement->get_result()->fetch_assoc();
        if (!$account || !password_verify($password, $account['password'])) {
            throw new ApiException(401, 'Nama pengguna atau kata sandi tidak sesuai.');
        }
        if ($role !== $account['role']) {
            throw new ApiException(403, 'Peran yang dipilih tidak sesuai dengan akun.');
        }

        session_regenerate_id(true);
        $_SESSION['pengguna_id'] = (int) $account['id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        respond(200, ['ok' => true]);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
        }
        session_destroy();
        respond(200, ['ok' => true]);
    }

    if ($action === 'create-loan') {
        $user = require_user($db);
        $created = create_loan($db, $user, $data);
        respond(201, ['ok' => true, 'loan' => $created]);
    }

    if ($action === 'add-item') {
        require_user($db, ['admin']);
        $nameValue = $data['nama'] ?? null;
        $specificationValue = $data['spesifikasi'] ?? null;
        if (!is_string($nameValue) || !is_string($specificationValue)) {
            throw new ApiException(422, 'Lengkapi nama dan spesifikasi barang.');
        }
        $name = trim($nameValue);
        $specification = trim($specificationValue);
        $kind = $data['jenis'] ?? '';
        $categoryId = filter_var($data['kategoriId'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($data['jumlah'] ?? null, FILTER_VALIDATE_INT);
        if (!$name || !$specification || strlen($name) > 150
            || !in_array($kind, ['alat', 'bahan'], true) || !$categoryId || !$quantity || $quantity < 1) {
            throw new ApiException(422, 'Lengkapi nama, spesifikasi, kategori, dan jumlah barang.');
        }
        $db->begin_transaction();
        try {
            $categoryStatement = $db->prepare('SELECT id FROM kategori WHERE id = ?');
            $categoryStatement->bind_param('i', $categoryId);
            $categoryStatement->execute();
            if (!$categoryStatement->get_result()->fetch_assoc()) {
                throw new ApiException(422, 'Kategori barang tidak ditemukan.');
            }
            $nextNumber = (int) $db->query('SELECT COALESCE(MAX(no_urut), 0) + 1 AS next_number FROM barang')
                ->fetch_assoc()['next_number'];
            $statement = $db->prepare(
                'INSERT INTO barang
                 (no_urut, nama, spesifikasi, jenis, kategori_id, satuan, stok_total, stok_tersedia)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $unit = 'Unit';
            $statement->bind_param(
                'isssisii',
                $nextNumber,
                $name,
                $specification,
                $kind,
                $categoryId,
                $unit,
                $quantity,
                $quantity
            );
            $statement->execute();
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
        respond(201, ['ok' => true, 'nomor' => $nextNumber]);
    }

    if ($action === 'review-loan') {
        $user = require_user($db, ['laboran', 'admin']);
        review_loan($db, $user, $data);
        respond(200, ['ok' => true]);
    }

    if ($action === 'pickup') {
        require_user($db, ['laboran', 'admin']);
        record_pickup($db, $data);
        respond(200, ['ok' => true]);
    }

    if ($action === 'request-return') {
        $user = require_user($db, ['mahasiswa', 'dosen']);
        create_return_request($db, $user, $data);
        respond(201, ['ok' => true]);
    }

    if ($action === 'return') {
        $user = require_user($db, ['laboran', 'admin']);
        complete_return($db, $user, $data);
        respond(200, ['ok' => true]);
    }

    throw new ApiException(404, 'Tindakan API tidak dikenal.');
} catch (ApiException $error) {
    respond($error->status, ['ok' => false, 'error' => $error->getMessage()]);
} catch (mysqli_sql_exception $error) {
    error_log('PinjamLab database error: ' . $error->getMessage());
    respond(500, ['ok' => false, 'error' => 'Terjadi kesalahan saat mengakses database.']);
}
