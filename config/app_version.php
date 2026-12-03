<?php

return [
    'version' => '1.1',
    'release_date' => '3 Desember 2026',
    'history' => [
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
