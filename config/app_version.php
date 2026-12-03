<?php

return [
    'version' => '1.9',
    'release_date' => '3 Desember 2026',
    'history' => [
        [
            'version' => '1.9',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Penambahan Caption Panduan Presensi pada Pesan WA Rekap Link PDF',
            'changes' => [
                'Menambahkan informasi cara presensi (mesin RFID/TAP Kartu, Selfie Photo, dan Tap NFC di HP Android melalui BaknusAttend) pada pesan WhatsApp link PDF.',
            ],
        ],
        [
            'version' => '1.8',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Pengiriman Otomatis Rekap Bulanan Guru/TU Setiap Tanggal 4 Pukul 08:00',
            'changes' => [
                'Menambahkan command terjadwal app:send-monthly-rekap-wa yang berjalan otomatis setiap tanggal 4 pukul 08:00 WIB.',
                'Mengirimkan ringkasan & link PDF (Signed URL 7 hari tanpa login) rekap kehadiran bulan sebelumnya ke WhatsApp Kepala Sekolah.',
            ],
        ],
        [
            'version' => '1.7',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Sinkronisasi Status Aktif Guru/TU pada Laporan WA Harian Kepsek',
            'changes' => [
                'Mengecualikan Guru/TU yang berstatus nonaktif dari perhitungan dan daftar laporan WA harian Kepala Sekolah.',
                'Membatasi persentase kehadiran pada laporan WA harian maksimal 100%.',
            ],
        ],
        [
            'version' => '1.6',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Kirim Link Laporan PDF Aman Tanpa Login via WhatsApp (Signed URL)',
            'changes' => [
                'Mengubah pengiriman laporan WhatsApp menggunakan Signed URL sementara (berlaku 7 hari) agar tetap berjalan pada paket Fonnte tanpa fitur attachment.',
                'Penerima WhatsApp dapat langsung membuka/mengunduh PDF laporan tanpa perlu login ke BaknusAttend.',
            ],
        ],
        [
            'version' => '1.5',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Kirim Laporan PDF Rekap Bulanan Guru/TU via WhatsApp (Fonnte)',
            'changes' => [
                'Menambahkan dukungan kirim file/dokumen PDF di FonnteService::sendDocument().',
                'Menambahkan generator PDF server-side (barryvdh/laravel-dompdf) pada LaporanGuruTuController.',
                'Menambahkan tombol "Kirim WA (PDF)" pada menu Rekap Bulanan Guru/TU untuk langsung mengirim laporan PDF ke nomor WhatsApp tujuan.',
            ],
        ],
        [
            'version' => '1.4',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Penyederhanaan Kolom Export Laporan Bulanan Guru/TU',
            'changes' => [
                'Menghapus kolom Terlambat dan Alpa dari hasil Export PDF dan Excel laporan rekap bulanan Guru/TU.',
            ],
        ],
        [
            'version' => '1.3',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Penyesuaian Format & Urutan Laporan Rekap Bulanan Guru/TU',
            'changes' => [
                'Membatasi persentase kehadiran maksimal 100% pada tampilan tabel dan hasil export laporan.',
                'Mengurutkan daftar laporan mulai dari Guru terlebih dahulu lalu diikuti Staff TU secara alfabetis.',
                'Menghapus blok tanda tangan dan menggantinya dengan keterangan: "Dibuat otomatis oleh sistem BaknusAttend".',
            ],
        ],
        [
            'version' => '1.2',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Status Aktif / Nonaktif Guru & TU pada Manajemen User & Rekap Laporan',
            'changes' => [
                'Menambahkan kolom dan toggle Aktif/Nonaktif pada menu Manajemen User di Admin.',
                'Guru/TU yang dinonaktifkan otomatis dikecualikan dari tabel Rekap Bulanan Guru/TU serta hasil Export PDF dan Excel.',
                'User yang dinonaktifkan juga dibatasi agar tidak dapat mengakses panel aplikasi.',
            ],
        ],
        [
            'version' => '1.1',
            'type' => 'Minor',
            'date' => '3 Desember 2026',
            'title' => 'Penyempurnaan Export PDF & Excel Rekap Bulanan Guru/TU',
            'changes' => [
                'Merapikan format Export Excel (.xls) dan PDF pada menu Rekap Bulanan Guru/TU (Admin & Co-Admin/Kepsek).',
                'Menampilkan informasi Bulan, Tahun, Jumlah Hari Aktif, serta rincian kehadiran (Hadir Sekolah, Dinas Luar, Terlambat, Sakit, Izin, Alpa, dan Persentase).',
                'Menambahkan catatan resmi di bagian bawah laporan mengenai perekaman kehadiran melalui sistem aplikasi.',
            ],
        ],
        [
            'version' => '1.0',
            'type' => 'Major',
            'date' => '3 Desember 2026',
            'title' => 'Rilis Awal Sistem Versioning BaknusAttend',
            'changes' => [
                'Penerapan standar penomoran versi aplikasi (Minor: 1.1, 1.2 dst. | Major: 2.0, 3.0 dst.).',
                'Penambahan menu Versi Aplikasi yang dapat diakses oleh seluruh pengguna untuk melihat versi aktif dan catatan pembaruan.',
                'Dukungan penuh integrasi presensi Guru/TU/Siswa, manajemen izin/sakit, serta sinkronisasi dengan BaknusClass.',
            ],
        ],
    ],
];
