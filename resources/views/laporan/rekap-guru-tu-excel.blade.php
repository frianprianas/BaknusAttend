<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Kehadiran Guru &amp; TU - {{ $namaBulan }} {{ $year }}</title>
</head>
<body>
    <table border="1" cellspacing="0" cellpadding="6" style="border-collapse: collapse; font-family: Arial, sans-serif; font-size: 11pt;">
        <tr>
            <td colspan="12" style="font-size: 14pt; font-weight: bold; text-align: center; background-color: #1e3a8a; color: #ffffff;">
                LAPORAN REKAPITULASI KEHADIRAN GURU &amp; STAFF TU - SMK BHAKTI NUSANTARA 666
            </td>
        </tr>
        <tr>
            <td colspan="2" style="font-weight: bold; background-color: #f1f5f9;">Bulan</td>
            <td colspan="4" style="background-color: #ffffff;">: {{ $namaBulan }}</td>
            <td colspan="2" style="font-weight: bold; background-color: #f1f5f9;">Tahun</td>
            <td colspan="4" style="background-color: #ffffff;">: {{ $year }}</td>
        </tr>
        <tr>
            <td colspan="2" style="font-weight: bold; background-color: #f1f5f9;">Jumlah Hari Aktif</td>
            <td colspan="4" style="background-color: #ffffff;">: {{ $effectiveDays }} Hari</td>
            <td colspan="2" style="font-weight: bold; background-color: #f1f5f9;">Filter Jabatan</td>
            <td colspan="4" style="background-color: #ffffff;">: {{ $roleFilter === 'all' ? 'Semua Pegawai (Guru & TU)' : $roleFilter }}</td>
        </tr>
        <tr>
            <td colspan="12" style="border: none; height: 8px;"></td>
        </tr>
        <tr style="background-color: #1e3a8a; color: #ffffff; font-weight: bold; text-align: center;">
            <th>No</th>
            <th>NIPY / ID</th>
            <th>Nama Pegawai</th>
            <th>Jabatan</th>
            <th>Hadir Sekolah</th>
            <th>Dinas Luar</th>
            <th>Terlambat</th>
            <th>Total Hadir</th>
            <th>Sakit</th>
            <th>Izin</th>
            <th>Alpa</th>
            <th>% Kehadiran</th>
        </tr>
        @forelse($rekapData as $index => $row)
            <tr>
                <td style="text-align: center;">{{ $index + 1 }}</td>
                <td style="mso-number-format:'\@';">{{ $row['nipy'] }}</td>
                <td>{{ $row['name'] }}</td>
                <td style="text-align: center;">{{ $row['role'] }}</td>
                <td style="text-align: center;">{{ $row['hadir_sekolah'] }}</td>
                <td style="text-align: center;">{{ $row['hadir_dl'] }}</td>
                <td style="text-align: center;">{{ $row['terlambat'] }}</td>
                <td style="text-align: center; font-weight: bold;">{{ $row['total_hadir'] }}</td>
                <td style="text-align: center;">{{ $row['sakit'] }}</td>
                <td style="text-align: center;">{{ $row['izin'] }}</td>
                <td style="text-align: center;">{{ $row['alpa'] }}</td>
                <td style="text-align: center;">{{ $row['persentase'] }}%</td>
            </tr>
        @empty
            <tr>
                <td colspan="12" style="text-align: center;">Tidak ada data pegawai untuk periode ini.</td>
            </tr>
        @endforelse
        <tr>
            <td colspan="12" style="border: none; height: 10px;"></td>
        </tr>
        <tr>
            <td colspan="12" style="background-color: #fffbeb; color: #92400e; font-style: italic; font-weight: bold;">
                Catatan : Ini adalah laporan Kehadiran versi Aplikasi, Jika Guru/TU tidak merekam dirinya dalam sistem maka data tidak dapat terekap.
            </td>
        </tr>
        <tr>
            <td colspan="12" style="border: none; text-align: right; color: #64748b; font-style: italic; padding-top: 10px;">
                Dibuat otomatis oleh sistem BaknusAttend
            </td>
        </tr>
    </table>
</body>
</html>
