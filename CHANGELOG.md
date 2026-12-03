# Changelog BaknusAttend

Aturan Versioning:
- **Minor (`1.1`, `1.2`, dst.)**: Penambahan fitur kecil, perbaikan bug, optimasi performa, atau peningkatan keamanan yang kompatibel.
- **Major (`2.0`, `3.0`, dst.)**: Perubahan arsitektur besar, perombakan modul utama, atau perubahan besar yang memengaruhi alur kerja.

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
