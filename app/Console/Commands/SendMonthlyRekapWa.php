<?php

namespace App\Console\Commands;

use App\Http\Controllers\LaporanGuruTuController;
use App\Models\SchoolSetting;
use App\Services\FonnteService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

class SendMonthlyRekapWa extends Command
{
    protected $signature = 'app:send-monthly-rekap-wa {--force : Paksa kirim rekap bulan sebelumnya sekarang juga}';
    protected $description = 'Kirim otomatis link PDF rekap kehadiran Guru & TU bulan sebelumnya setiap tanggal 4 pukul 08:00 WIB via Fonnte';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $setting = SchoolSetting::first();

        if (!$force) {
            if (!$setting || !$setting->is_wa_kepsek_active) {
                $this->info('Fitur notifikasi WA Kepala Sekolah sedang dinonaktifkan.');
                return 0;
            }
        }

        $targets = $setting?->wa_kepsek_numbers;
        if (empty($targets)) {
            $msg = 'GAGAL: Nomor WhatsApp tujuan (Kepala Sekolah) belum diisi di Pengaturan Sekolah.';
            $this->error($msg);
            Log::warning("SendMonthlyRekapWa: {$msg}");
            return 1;
        }

        Carbon::setLocale('id');
        $prevMonth = Carbon::now()->subMonthNoOverflow();
        $month = (int) $prevMonth->month;
        $year = (int) $prevMonth->year;
        $namaBulan = $prevMonth->translatedFormat('F');

        $controller = app(LaporanGuruTuController::class);
        $data = $controller->buildRekapData($month, $year, 'all');

        $effectiveDays = $data['effectiveDays'] ?? 0;
        $totalPegawai = count($data['rekapData'] ?? []);

        $signedUrl = URL::temporarySignedRoute(
            'laporan.rekap-guru-tu.signed-pdf',
            now()->addDays(7),
            [
                'bulan' => $month,
                'tahun' => $year,
                'role'  => 'all',
            ]
        );

        $schoolName = $setting?->name ?: 'SMK BAKTI NUSANTARA 666';

        $msg = "📊 *REKAP BULANAN KEHADIRAN GURU & TU*\n";
        $msg .= "🏛 *{$schoolName}*\n";
        $msg .= "🗓️ Periode : *{$namaBulan} {$year}*\n";
        $msg .= "📅 Hari Kerja Aktif : *{$effectiveDays} Hari*\n";
        $msg .= "👥 Jumlah Pegawai Aktif : *{$totalPegawai} Orang*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        $msg .= "📄 *Buka / Unduh Laporan PDF:*\n{$signedUrl}\n\n";
        $msg .= "_(Link berlaku selama 7 hari dan dapat dibuka langsung tanpa login BaknusAttend)_\n\n";
        $msg .= "Anda bisa gunakan presensi kehadiran menggunakan mesin RFID / TAP Kartu guru atau di Aplikasi BaknusAttend (https://baknusattend.smkbn666.sch.id) bisa menggunakan Selfie Photo atau Tap Langsung Kartu ke HP (khusus Android support NFC).\n\n";
        $msg .= "_Catatan: Ini adalah laporan Kehadiran versi Aplikasi, Jika Guru/TU tidak merekam dirinya dalam sistem maka data tidak dapat terekap._\n";
        $msg .= "_Dibuat otomatis oleh sistem BaknusAttend._";

        $result = FonnteService::sendMessage($targets, $msg);

        if ($result['success']) {
            $this->info("BERHASIL: Rekap bulanan {$namaBulan} {$year} terkirim ke {$targets}.");
            return 0;
        }

        $this->error('GAGAL: ' . ($result['message'] ?? 'Unknown error'));
        return 1;
    }
}
