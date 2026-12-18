# ABSEN — Sistem Absensi & Manajemen Karyawan Proyek (RPL V2)

Aplikasi PHP + MySQL/MariaDB untuk pencatatan kehadiran, penggajian, penugasan proyek, bon, dan laporan biaya tenaga kerja. UI absensi lama dipertahankan.

## Fitur
- Absensi harian 1, ½, 0, X, R; tambah/edit/hapus karyawan; export Excel dan print.
- Dashboard ringkasan karyawan, proyek, hari kerja, lembur, bon, estimasi gaji.
- Data karyawan: jabatan, nomor telepon, tarif harian.
- Proyek: nama, lokasi, periode, status; penugasan karyawan dengan validasi bentrok tanggal.
- Buku transaksi bon (nominal positif = bon, negatif = pengembalian).
- Rekap gaji otomatis dan slip gaji cetak per karyawan.
- Laporan bulanan, biaya upah dasar per proyek, export CSV untuk Excel, print/PDF.
- Tarif lembur tersimpan di database per bulan.

## Cara instalasi di XAMPP Windows
1. Extract ZIP. Copy **isi folder ABSEN-RPL-V2** ke `C:\xampp.NEW\htdocs\absen_rpl` (jangan membuat folder dobel).
2. Start Apache dan MySQL.
3. Karena kamu **sudah punya database `absen_karyawan` dari versi sebelumnya**, **JANGAN** import ulang `schema.sql`. Import **`database/upgrade_v2.sql`** ke database `absen_karyawan` lewat phpMyAdmin (tab Import). File ini menambah tabel/kolom, tanpa menghapus data absensi lama.
4. Buka `config/database.php`. Default host `127.0.0.1`, port **3307**, user `root`, password kosong. Sesuaikan dengan XAMPP kamu.
5. Buka `http://localhost/absen_rpl/index.php` (absensi) atau `http://localhost/absen_rpl/management.php` (dashboard).

**Untuk instalasi baru tanpa database:** import `database/schema.sql` sekali saja.

## Cara pakai
1. Tambahkan karyawan di halaman Absensi, isi tarif harian.
2. Buka Manajemen > Karyawan untuk melengkapi jabatan/HP.
3. Buat proyek, lalu tugaskan karyawan dengan tanggal mulai dan akhir. Satu karyawan tidak boleh memiliki penugasan tumpang tindih.
4. Isi absensi harian dan lembur. Tarif lembur di halaman Absensi akan disimpan per bulan.
5. Jika ada bon, catat transaksi di Riwayat Bon, **lalu isi jumlah yang benar-benar dipotong pada kolom Bon halaman Absensi**. Buku transaksi tidak otomatis memotong gaji agar tidak terjadi penghitungan ganda.
6. Buka Penggajian untuk melihat slip dan Laporan untuk melihat estimasi biaya per proyek.

## Perhitungan
- Hari kerja: `1 = 1`, `½ = 0,5`; kode lain tidak dihitung.
- Estimasi gaji = `(hari kerja × tarif harian) + (jam lembur × tarif lembur) − potongan bon bulanan`.
- Biaya proyek = `hari kerja yang jatuh dalam rentang penugasan × tarif harian`. Belum termasuk lembur, bon, overhead, dan biaya material.
- Riwayat bon adalah catatan transaksi terpisah dari potongan bon bulanan.
- Slip merupakan estimasi, bukan bukti pembayaran.

## Catatan untuk tugas RPL
Project ini adalah prototipe untuk demo lokal. **Belum memiliki login/otorisasi**, sehingga jangan publikasikan ke internet atau gunakan data karyawan asli tanpa menambahkan autentikasi, kontrol akses, backup, dan keamanan produksi. Perubahan data karyawan dan absensi di UI lama masih mengikuti API yang sudah ada.

## Struktur
- `index.php` — halaman absensi lama
- `management.php` — dashboard, data karyawan, proyek, bon, penggajian, laporan
- `slip.php` — slip gaji cetak
- `admin/api.php` — API absensi dan tarif lembur
- `assets/` — CSS dan JS
- `config/database.php` — konfigurasi database
- `database/schema.sql` — instalasi baru
- `database/upgrade_v2.sql` — upgrade dari versi lama (tidak menghapus data)


## Export, Print, dan Import Excel (V3)
Pada `management.php` menu Karyawan, Proyek, Riwayat Bon, Penggajian, dan Laporan tersedia Print/PDF, Export `.xlsx`, Template Import, dan Import `.xlsx`/`.csv`.

- Perlu ekstensi PHP `zip` dan `simplexml` aktif di XAMPP (`php.ini`).
- **Backup database sebelum import.** Data impor diolah berdasarkan ID (Karyawan, Proyek, Penggajian/Laporan). ID kosong pada Karyawan/Proyek akan membuat data baru.
- Bon selalu menambah transaksi baru; mengimpor file yang sama dua kali akan menggandakan transaksi.
- Import Penggajian/Laporan hanya mengubah kolom `Lembur Jam` dan `Potongan Bon`, **tidak** mengimpor nominal gaji, hari kerja, atau biaya proyek.
- Data biaya proyek dalam laporan hanya untuk export/print, tidak untuk import.
- Import maksimal 2 MB dan 1000 baris per file; cek hasilnya setelah import.
- `database/schema.sql` untuk instalasi baru, `database/upgrade_v2.sql` untuk database V1. Jangan menghapus database lama saat upgrade.
- Penggunaan lokal untuk tugas RPL; **belum memiliki autentikasi** dan belum layak dipasang publik tanpa keamanan tambahan.


ada penambahan slip gaji di bagian "penggajian"

git checkout -b tes-auto-merge
git add .
git commit -m "tes auto merge"
git push -u origin tes-auto-merge

      - name: Tunggu sebentar
        run: sleep 30
