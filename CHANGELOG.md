# Changelog BaknusAttend

Aturan Versioning:
- **Minor (`1.1`, `1.2`, dst.)**: Penambahan fitur kecil, perbaikan bug, optimasi performa, atau peningkatan keamanan yang kompatibel.
- **Major (`2.0`, `3.0`, dst.)**: Perubahan arsitektur besar, perombakan modul utama, atau perubahan besar yang memengaruhi alur kerja.

---

## v1.9 (2026-12-03) — Minor Release
**Penambahan Caption Panduan Presensi pada Pesan WA Rekap Link PDF**
- Menambahkan caption panduan cara presensi (mesin RFID/TAP Kartu, Selfie Photo, dan Tap NFC di HP Android melalui `https://baknusattend.smkbn666.sch.id`) pada pesan WhatsApp link PDF manual maupun otomatis tanggal 4.

---

## v1.8 (2026-12-03) — Minor Release
**Pengiriman Otomatis Rekap Bulanan Guru/TU Setiap Tanggal 4 Pukul 08:00**
- Menambahkan command `app:send-monthly-rekap-wa` yang dijadwalkan otomatis di `routes/console.php` setiap tanggal **4 pukul 08:00 WIB** (`monthlyOn(4, '08:00')`).
- Mengirimkan ringkasan periode bulan sebelumnya beserta link PDF aman (Signed URL berlaku 7 hari, dapat dibuka tanpa login) ke WhatsApp Kepala Sekolah.

---

## v1.7 (2026-12-03) — Minor Release
**Sinkronisasi Status Aktif Guru/TU pada Laporan WA Harian Kepsek**
- Menambahkan filter `is_active = true` pada command `app:send-kepsek-attendance-wa` (`SendKepsekAttendanceWa`) agar Guru/TU yang dinonaktifkan tidak ikut terhitung di laporan WA harian.
- Membatasi persentase kehadiran harian maksimal `100%`.

---

## v1.6 (2026-12-03) — Minor Release
**Kirim Link Laporan PDF Aman Tanpa Login via WhatsApp (Signed URL)**
- Mengubah tombol **Kirim WA (Link PDF)** pada Rekap Bulanan Guru/TU agar mengirimkan link bertanda tangan (`URL::temporarySignedRoute`, berlaku 7 hari) melalui `FonnteService::sendMessage()`.
- Penerima pesan WhatsApp dapat langsung membuka/mengunduh file PDF laporan tanpa perlu login ke BaknusAttend, aman dari perubahan parameter URL.

---

## v1.5 (2026-12-03) — Minor Release
**Kirim Laporan PDF Rekap Bulanan Guru/TU via WhatsApp (Fonnte)**
- Menambahkan `FonnteService::sendDocument()` untuk mengirim lampiran file PDF melalui Fonnte API.
- Menambahkan generator PDF server-side (`barryvdh/laravel-dompdf`) di `LaporanGuruTuController`.
- Menambahkan tombol **"Kirim WA (PDF)"** di menu **Rekap Bulanan Guru/TU** agar Admin & Co-Admin dapat mengirim file PDF laporan langsung ke nomor WhatsApp tujuan.

---

## v1.4 (2026-12-03) — Minor Release
**Penyederhanaan Kolom Export Laporan Bulanan Guru/TU**
- Menghapus kolom `Terlambat` dan `Alpa` dari hasil Export PDF dan Excel laporan rekap bulanan Guru/TU.

---

## v1.3 (2026-12-03) — Minor Release
**Penyesuaian Format & Urutan Laporan Rekap Bulanan Guru/TU**
- Membatasi nilai persentase kehadiran maksimal `100%` di tabel rekap dan export PDF/Excel.
- Menyusun urutan laporan mulai dari `Guru` terlebih dahulu lalu `TU` di bawahnya.
- Menghapus kolom tanda tangan pada laporan PDF dan menampilkan footer *"Dibuat otomatis oleh sistem BaknusAttend"*.

---

## v1.2 (2026-12-03) — Minor Release
**Status Aktif / Nonaktif Guru & TU pada Manajemen User & Rekap Laporan**
- Menambahkan toggle **Aktif/Nonaktif** (`is_active`) pada menu Manajemen User (tabel & form edit).
- Guru/TU yang dinonaktifkan otomatis tidak ikut terekap di tabel **Rekap Bulanan Guru/TU** serta hasil **Export PDF & Excel**.
- User yang dinonaktifkan juga tidak dapat masuk ke dashboard panel.

---

## v1.1 (2026-12-03) — Minor Release
**Penyempurnaan Export PDF & Excel Rekap Bulanan Guru/TU**
- Merapikan format Export Excel (`.xls`) dan Export PDF pada menu **Rekap Bulanan Guru/TU** untuk Admin & Co-Admin / Kepala Sekolah.
- Menampilkan informasi `Bulan`, `Tahun`, `Jumlah Hari Aktif`, serta data kehadiran per pegawai (`Hadir Sekolah`, `Dinas Luar`, `Terlambat`, `Total Hadir`, `Sakit`, `Izin`, `Alpa`, `% Kehadiran`).
- Menambahkan catatan resmi pada hasil export PDF maupun Excel: *"Ini adalah laporan Kehadiran versi Aplikasi, Jika Guru/TU tidak merekam dirinya dalam sistem maka data tidak dapat terekap."*

---

## v1.0 (2026-12-03) — Major Release
**Rilis Awal Sistem Versioning BaknusAttend**
- Penerapan standar penomoran versi aplikasi (Minor `1.1`, `1.2`, dst. dan Major `2.0`, `3.0`, dst.).
- Penambahan menu **Versi Aplikasi** yang dapat diakses oleh seluruh pengguna (`Admin`, `Guru`, `TU`, dan peran lainnya).
- Dukungan penuh integrasi presensi Guru/TU/Siswa, manajemen izin/sakit, serta sinkronisasi dengan BaknusClass.
