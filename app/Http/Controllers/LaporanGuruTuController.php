<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\KehadiranGuruTu;
use App\Models\IzinGuruTu;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LaporanGuruTuController extends Controller
{
    private function authorizeReportAccess(): void
    {
        $user = auth()->user();
        $allowed = $user && (
            in_array($user->role, ['Admin', 'Co-Admin'], true) ||
            (bool) $user->is_kepsek
        );
        if (!$allowed) {
            abort(403, 'Akses ditolak. Menu ini hanya untuk Admin atau Co-Admin / Kepala Sekolah.');
        }
    }

    private function buildRekapData(int $month, int $year, string $roleFilter): array
    {
        Carbon::setLocale('id');
        $attendanceService = new AttendanceService();
        $effectiveDays = $attendanceService->getEffectiveWorkingDays($month, $year);

        $query = User::whereIn('role', ['Guru', 'TU'])
            ->where('is_active', true);
        if ($roleFilter !== 'all') {
            $query->where('role', $roleFilter);
        }
        $users = $query
            ->orderByRaw("CASE WHEN role = 'Guru' THEN 0 WHEN role = 'TU' THEN 1 ELSE 2 END ASC")
            ->orderBy('name', 'asc')
            ->get();

        $rekapData = [];
        foreach ($users as $user) {
            $identifier = !empty($user->nipy) ? $user->nipy : $user->email;

            $allMonthRecords = KehadiranGuruTu::where(function ($q) use ($user) {
                    $q->where('nipy', $user->nipy)->orWhere('nipy', $user->email);
                })
                ->whereMonth('waktu_tap', $month)
                ->whereYear('waktu_tap', $year)
                ->whereIn('status', ['Hadir', 'Terlambat', 'Dinas Luar'])
                ->get()
                ->groupBy(fn($item) => Carbon::parse($item->waktu_tap)->format('Y-m-d'));

            $hadirSekolah = 0;
            $hadirDL = 0;
            $terlambatCount = 0;

            foreach ($allMonthRecords as $dayRecords) {
                if ($dayRecords->contains('is_dinas_luar', true) || $dayRecords->contains('status', 'Dinas Luar')) {
                    $hadirDL++;
                } else {
                    $hadirSekolah++;
                }

                if ($dayRecords->contains('status', 'Terlambat')) {
                    $terlambatCount++;
                }
            }

            $totalHadir = $hadirSekolah + $hadirDL;

            $izins = IzinGuruTu::where(function ($q) use ($user) {
                    $q->where('nipy', $user->nipy)->orWhere('nipy', $user->email);
                })
                ->whereMonth('tanggal', $month)
                ->whereYear('tanggal', $year)
                ->whereIn('status', ['Diajukan', 'Disetujui'])
                ->get();

            $sakitCount = $izins->where('tipe', 'Sakit')->count();
            $izinCount = $izins->whereNotIn('tipe', ['Sakit'])->count();

            $alpaCount = max(0, $effectiveDays - $totalHadir - $sakitCount - $izinCount);
            $persentase = $effectiveDays > 0 ? min(100, round(($totalHadir / $effectiveDays) * 100, 1)) : 0;

            $rekapData[] = [
                'user' => $user,
                'nipy' => $identifier,
                'name' => $user->name,
                'role' => $user->role,
                'hadir_sekolah' => $hadirSekolah,
                'hadir_dl' => $hadirDL,
                'terlambat' => $terlambatCount,
                'total_hadir' => $totalHadir,
                'sakit' => $sakitCount,
                'izin' => $izinCount,
                'alpa' => $alpaCount,
                'persentase' => $persentase,
            ];
        }

        $namaBulan = Carbon::create($year, $month, 1)->translatedFormat('F');

        return [
            'rekapData' => $rekapData,
            'month' => $month,
            'year' => $year,
            'namaBulan' => $namaBulan,
            'effectiveDays' => $effectiveDays,
            'roleFilter' => $roleFilter,
        ];
    }

    public function generatePdfBytes(int $month, int $year, string $roleFilter = 'all'): array
    {
        $data = $this->buildRekapData($month, $year, $roleFilter);
        $data['isPdf'] = true;

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('laporan.rekap-guru-tu-print', $data)
            ->setPaper('a4', 'landscape');

        $namaBulan = $data['namaBulan'];
        $fileName = "Rekap_Kehadiran_GuruTU_{$namaBulan}_{$year}.pdf";

        return [
            'bytes' => $pdf->output(),
            'fileName' => $fileName,
            'data' => $data,
        ];
    }

    /**
     * Unduh / tampilkan PDF Rekap Bulanan Guru/TU melalui Signed URL (tanpa perlu login)
     */
    public function downloadSignedPdf(Request $request)
    {
        $month = (int) ($request->query('bulan') ?? now()->format('m'));
        $year = (int) ($request->query('tahun') ?? now()->format('Y'));
        $roleFilter = $request->query('role') ?? 'all';

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdfResult = $this->generatePdfBytes($month, $year, $roleFilter);
            return response($pdfResult['bytes'], 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $pdfResult['fileName'] . '"',
            ]);
        }

        return view('laporan.rekap-guru-tu-print', $this->buildRekapData($month, $year, $roleFilter));
    }

    /**
     * Tampilkan halaman cetak / simpan PDF laporan rekap bulanan Guru/TU
     */
    public function print(Request $request)
    {
        $this->authorizeReportAccess();

        $month = (int) ($request->query('bulan') ?? now()->format('m'));
        $year = (int) ($request->query('tahun') ?? now()->format('Y'));
        $roleFilter = $request->query('role') ?? 'all';

        return view('laporan.rekap-guru-tu-print', $this->buildRekapData($month, $year, $roleFilter));
    }

    /**
     * Download Excel (.xls) Rekap Bulanan Guru/TU tersusun rapi
     */
    public function exportCsv(Request $request)
    {
        $this->authorizeReportAccess();

        $month = (int) ($request->query('bulan') ?? now()->format('m'));
        $year = (int) ($request->query('tahun') ?? now()->format('Y'));
        $roleFilter = $request->query('role') ?? 'all';

        $data = $this->buildRekapData($month, $year, $roleFilter);
        $namaBulan = $data['namaBulan'];
        $fileName = "Rekap_Kehadiran_GuruTU_{$namaBulan}_{$year}.xls";

        $html = view('laporan.rekap-guru-tu-excel', $data)->render();

        return response("\xEF\xBB\xBF" . $html, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }
}
