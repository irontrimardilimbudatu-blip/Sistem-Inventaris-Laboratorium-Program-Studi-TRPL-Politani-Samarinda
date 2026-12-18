CREATE TABLE IF NOT EXISTS permintaan_pengembalian (
    id INT(11) NOT NULL AUTO_INCREMENT,
    peminjaman_id INT(11) NOT NULL,
    pengguna_id INT(11) NOT NULL,
    status ENUM('diajukan', 'disetujui', 'ditolak') NOT NULL DEFAULT 'diajukan',
    alasan_penolakan TEXT DEFAULT NULL,
    verifikator_id INT(11) DEFAULT NULL,
    tanggal_pengajuan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tanggal_verifikasi DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_perm_pengembalian_peminjaman (peminjaman_id, status, id),
    KEY idx_perm_pengembalian_pengguna (pengguna_id),
    KEY idx_perm_pengembalian_verifikator (verifikator_id),
    CONSTRAINT fk_perm_pengembalian_peminjaman
        FOREIGN KEY (peminjaman_id) REFERENCES peminjaman (id) ON DELETE CASCADE,
    CONSTRAINT fk_perm_pengembalian_pengguna
        FOREIGN KEY (pengguna_id) REFERENCES pengguna (id) ON DELETE CASCADE,
    CONSTRAINT fk_perm_pengembalian_verifikator
        FOREIGN KEY (verifikator_id) REFERENCES pengguna (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
