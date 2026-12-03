<?php

namespace App\Filament\Resources\KehadiranGuruTuMonthlyResource\Pages;

use App\Filament\Resources\KehadiranGuruTuMonthlyResource;
use App\Services\FonnteService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

class ManageKehadiranGuruTuMonthlies extends ManageRecords
{
    protected static string $resource = KehadiranGuruTuMonthlyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('printReport')
                ->label('Export PDF / Cetak')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->url(function() {
                    $formDate = $this->tableFilters ?? [];
                    $bulan = $formDate['bulan']['value'] ?? request()->query('tableFilters')['bulan']['value'] ?? now()->format('m');
                    $tahun = $formDate['tahun']['value'] ?? request()->query('tableFilters')['tahun']['value'] ?? now()->format('Y');
                    $role = $formDate['role']['value'] ?? request()->query('tableFilters')['role']['value'] ?? 'all';

                    return route('admin.rekap-guru-tu.print', [
                        'bulan' => $bulan,
                        'tahun' => $tahun,
                        'role'  => $role,
                    ]);
                })
                ->openUrlInNewTab(),

            Actions\Action::make('exportCsv')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->url(function() {
                    $formDate = $this->tableFilters ?? [];
                    $bulan = $formDate['bulan']['value'] ?? request()->query('tableFilters')['bulan']['value'] ?? now()->format('m');
                    $tahun = $formDate['tahun']['value'] ?? request()->query('tableFilters')['tahun']['value'] ?? now()->format('Y');
                    $role = $formDate['role']['value'] ?? request()->query('tableFilters')['role']['value'] ?? 'all';

                    return route('admin.rekap-guru-tu.export-csv', [
                        'bulan' => $bulan,
                        'tahun' => $tahun,
                        'role'  => $role,
                    ]);
                })
                ->openUrlInNewTab(),

            Actions\Action::make('sendWhatsappPdf')
                ->label('Kirim WA (Link PDF)')
                ->icon('heroicon-o-paper-airplane')
                ->color('warning')
                ->modalHeading('Kirim Link Laporan PDF via WhatsApp (Fonnte)')
                ->modalDescription('Sistem akan membuat link aman (berlaku 7 hari, dapat dibuka tanpa login) menuju file PDF laporan rekap bulanan Guru/TU lalu mengirimkannya via WhatsApp.')
                ->form([
                    Forms\Components\TextInput::make('target')
                        ->label('Nomor WhatsApp Tujuan')
                        ->placeholder('Contoh: 085181955469 atau 6285181955469')
                        ->required(),
                    Forms\Components\Textarea::make('message')
                        ->label('Pesan Pengantar')
                        ->rows(3)
                        ->default(function () {
                            $formDate = $this->tableFilters ?? [];
                            $bulan = (int) ($formDate['bulan']['value'] ?? now()->format('m'));
                            $tahun = (int) ($formDate['tahun']['value'] ?? now()->format('Y'));
                            Carbon::setLocale('id');
                            $namaBulan = Carbon::create($tahun, $bulan, 1)->translatedFormat('F');
                            return "Berikut link Laporan Rekapitulasi Kehadiran Guru & Staff TU Bulan {$namaBulan} {$tahun} dari sistem BaknusAttend:";
                        })
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $formDate = $this->tableFilters ?? [];
                    $bulan = (int) ($formDate['bulan']['value'] ?? request()->query('tableFilters')['bulan']['value'] ?? now()->format('m'));
                    $tahun = (int) ($formDate['tahun']['value'] ?? request()->query('tableFilters')['tahun']['value'] ?? now()->format('Y'));
                    $role = $formDate['role']['value'] ?? request()->query('tableFilters')['role']['value'] ?? 'all';

                    $signedUrl = URL::temporarySignedRoute(
                        'laporan.rekap-guru-tu.signed-pdf',
                        now()->addDays(7),
                        [
                            'bulan' => $bulan,
                            'tahun' => $tahun,
                            'role'  => $role,
                        ]
                    );

                    $fullMessage = trim($data['message'])
                        . "\n\n📄 *Buka / Unduh Laporan PDF:*\n{$signedUrl}\n\n"
                        . "_(Link berlaku selama 7 hari dan dapat dibuka langsung tanpa login BaknusAttend)_\n\n"
                        . "Anda bisa gunakan presensi kehadiran menggunakan mesin RFID / TAP Kartu guru atau di Aplikasi BaknusAttend (https://baknusattend.smkbn666.sch.id) bisa menggunakan Selfie Photo atau Tap Langsung Kartu ke HP (khusus Android support NFC).";

                    $res = FonnteService::sendMessage(
                        $data['target'],
                        $fullMessage
                    );

                    if ($res['success']) {
                        Notification::make()
                            ->title('Link Laporan PDF Terkirim')
                            ->body($res['message'])
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Gagal Mengirim ke WhatsApp')
                            ->body($res['message'])
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
