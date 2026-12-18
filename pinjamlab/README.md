# PinjamLab — Prototipe Aplikasi Mobile (HTML/CSS/JS)

Implementasi web **Sistem Peminjaman Alat & Bahan Lab TRPL Politani Samarinda** dengan antarmuka HTML/CSS/JavaScript dan API PHP yang menggunakan database MySQL.

## Cara Menjalankan

1. Pastikan Apache dan MySQL aktif.
2. Sajikan folder proyek melalui Apache, dengan file `koneksi.php` tetap berada di folder induk `pinjamlab`.
3. Jika folder proyek belum berada di document root Apache, jalankan dari root repository: `php -S 127.0.0.1:8089 -t .`, lalu buka `http://127.0.0.1:8089/pinjamlab/`.
4. Jangan membuka `index.html` langsung atau menggunakan Live Server karena keduanya tidak menjalankan PHP.
5. Masuk menggunakan username, peran, dan kata sandi yang terdaftar pada tabel `pengguna`.
6. Untuk tampilan ponsel, gunakan **Device Mode** di Chrome DevTools (`F12`, lalu `Ctrl + Shift + M`).

## Struktur Proyek

```
pinjamlab/
├── index.html            → Halaman Login
├── dashboard.html         → Dashboard / Beranda
├── katalog.html           → Katalog Alat & Bahan (Pencarian & Filter Kategori)
├── form-pengajuan.html    → Form Pengajuan Peminjaman
├── riwayat.html           → Riwayat Pengajuan (Filter Status & Detail Modal)
├── verifikasi.html        → Persetujuan dan pencatatan pengambilan (Laboran)
├── pengembalian.html      → Pemeriksaan kondisi alat (Laboran)
├── laporan.html           → Ringkasan inventaris dan ekspor CSV (Admin)
├── scanner.html           → Pemindai QR Code Alat (Simulasi Kamera & Flash)
├── konfirmasi.html        → Surat Pengajuan / Konfirmasi Siap Cetak
├── assets/                → Aset gambar pendukung antarmuka
├── api.php                → API PHP untuk autentikasi dan transaksi MySQL
├── css/style.css          → Style & Design Token (tersinkronisasi juga di ./style.css)
├── js/script.js           → Interaktivitas & Mobile Engine (tersinkronisasi juga di ./script.js)
├── js/api.js              → Klien API dan pemuatan data dari server
├── js/data-barang.js      → Tampilan katalog dari data MySQL
└── js/workflow.js         → Alur transaksi aplikasi
```

## Fitur Interaktif Mobile yang Berfungsi Penuh

1. **Login (`index.html`)**:
   - Autentikasi username dan kata sandi melalui tabel `pengguna`.
   - Sesi login dikelola PHP; pilihan peran harus sesuai dengan peran akun di database.
   - Tombol "Eye" untuk melihat/menyembunyikan kata sandi secara dinamis.
   - Checkbox "Ingat saya" interaktif.
   - Tautan "Lupa kata sandi?" membuka modal *bottom sheet* pemulihan akun.
   - Tautan "Hubungi admin lab" membuka lembar informasi kontak admin laboratorium.
   - Tombol "Masuk →" membuka Dashboard setelah akun terverifikasi.

2. **Dashboard (`dashboard.html`)**:
   - Jam digital di status bar berjalan *real-time*.
   - Statistik dan menu menyesuaikan transaksi MySQL serta peran pengguna.
   - Menu Laboran/Admin menyediakan verifikasi dan pengembalian; menu Admin menyediakan laporan.

3. **Katalog (`katalog.html`)**:
   - Memuat barang, spesifikasi, kategori, dan stok langsung dari tabel MySQL.
   - **Live Search**: Mengetik nama, nomor, kategori, spesifikasi, stok, atau kondisi langsung memfilter item secara *real-time*.
   - **State Kosong**: Mengetik kata yang tidak ada (misal "mikroskop") memicu kartu *Hasil tidak ditemukan* sesuai desain. Tombol "Hapus pencarian" mereset daftar kembali.
   - **Tab Kategori**: Pilihan "Semua", "Alat", dan "Bahan" memfilter daftar barang secara instan.
   - **Tombol Tambah (+)**: Menyimpan pilihan sementara di browser; stok dan inventaris tetap bersumber dari MySQL.
   - **Kondisi Skeleton**: Menampilkan komponen *skeleton loading* teranimasi *shimmer*.
   - **Filter Header**: Membuka modal pengaturan filter tambahan.

4. **Form Pengajuan (`form-pengajuan.html`)**:
   - Daftar barang dipilih dapat diubah jumlahnya sesuai stok tersedia atau dihapus.
   - Counter karakter otomatis pada kolom catatan Keperluan (`75/250`).
   - Checkbox persetujuan tanggung jawab wajib dicentang sebelum pengajuan dikirim.
   - Tombol "Kirim pengajuan" memvalidasi data dan berpindah ke halaman konfirmasi surat.
   - Tombol bantuan `(?)` menampilkan aturan masa peminjaman lab.

5. **Scan QR Code (`scanner.html`)**:
   - Animasi garis laser biru yang bergerak memindai *viewfinder*.
   - **Simulasi Pindai**: Mengetuk area kamera akan mendeteksi QR Code dan memunculkan konfirmasi alat ditemukan.
   - Tombol **Flash** berfungsi menghidupkan/mematikan lampu kamera.
   - Tombol **Ganti kamera** beralih antara kamera belakang dan depan.
   - Tombol **Masukkan kode alat manual** membuka lembar input kode inventaris dengan saran cepat.

6. **Riwayat Pengajuan (`riwayat.html`)**:
   - Filter tab menampilkan status Menunggu, Disetujui, Dipinjam, Ditolak, dan Selesai dari transaksi yang tersimpan.
   - Tombol **Lihat / cetak surat** pada setiap transaksi membuka kembali surat untuk dicetak dan ditandatangani.
   - Mahasiswa dapat mengajukan pengembalian untuk transaksi berstatus Dipinjam dan melihat hasil verifikasi Laboran.

7. **Surat Pengajuan & Cetak PDF (`konfirmasi.html`)**:
   - Pratinjau surat memuat identitas, tanggal, keperluan, daftar barang, dan status transaksi.
   - Tombol **Unduh / Cetak PDF** memicu dialog print browser yang sudah dioptimalkan (`@media print`) sehingga hanya mencetak surat bersih tanpa bingkai aplikasi.

## Alur Pengajuan, Verifikasi, dan Stok

Prototipe lokal ini mengikuti alur pada diagram: pilih alat atau bahan di katalog, kirim pengajuan dengan tanggal dan keperluan, lalu Laboran memverifikasi atau menolak dengan alasan. Pengajuan yang disetujui dicatat saat pengambilan. Stok bahan berkurang saat diserahkan; alat tetap tercatat dipinjam sampai Laboran mengisi kondisi pengembalian (baik, rusak, atau hilang). Riwayat dan laporan menampilkan perubahan transaksi dan stok.

- `verifikasi.html`: khusus peran Laboran/Admin untuk menyetujui, menolak, dan mencatat pengambilan.
- `pengembalian.html`: khusus peran Laboran/Admin untuk menerima atau menolak permintaan pengembalian; persetujuan mencatat kondisi alat dan memperbarui stok, penolakan wajib disertai alasan.
- `laporan.html`: ringkasan dan ekspor CSV untuk Admin.
- Inventaris, akun, pengajuan, verifikasi, pengambilan, pengembalian, dan perubahan stok disimpan pada tabel MySQL yang sudah tersedia. Data lama di `localStorage` tidak diimpor; draft pilihan barang saja yang sementara tersimpan di browser.
- API memakai koneksi PHP `../koneksi.php` dan tidak membuat ulang atau mengosongkan tabel database.
- Jalankan migrasi `migrations/20261218_return_requests.sql` untuk menambahkan tabel permintaan pengembalian. Migrasi ini menambah tabel baru tanpa menghapus data yang sudah ada.
