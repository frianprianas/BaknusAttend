<?php

namespace App\Filament\Resources\KehadiranGuruTuMonthlyResource\Pages;

use App\Filament\Resources\KehadiranGuruTuMonthlyResource;
use App\Http\Controllers\LaporanGuruTuController;
use App\Services\FonnteService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Carbon;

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
                ->label('Kirim WA (PDF)')
                ->icon('heroicon-o-paper-airplane')
                ->color('warning')
                ->modalHeading('Kirim Laporan PDF via WhatsApp (Fonnte)')
                ->modalDescription('Laporan rekap bulanan Guru/TU sesuai filter bulan, tahun, dan jabatan akan dibuat dalam format PDF lalu dikirim ke nomor WhatsApp tujuan.')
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
                            return "Berikut terlampir Laporan Rekapitulasi Kehadiran Guru & Staff TU Bulan {$namaBulan} {$tahun} dari sistem BaknusAttend.";
                        })
                        ->required(),
                ])
                ->action(function (array $data): void {
                    if (!class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
                        Notification::make()
                            ->title('Library PDF belum terpasang')
                            ->body('Jalankan "composer install" di server agar barryvdh/laravel-dompdf aktif.')
                            ->danger()
                            ->send();
                        return;
                    }

                    $formDate = $this->tableFilters ?? [];
                    $bulan = (int) ($formDate['bulan']['value'] ?? request()->query('tableFilters')['bulan']['value'] ?? now()->format('m'));
                    $tahun = (int) ($formDate['tahun']['value'] ?? request()->query('tableFilters')['tahun']['value'] ?? now()->format('Y'));
                    $role = $formDate['role']['value'] ?? request()->query('tableFilters')['role']['value'] ?? 'all';

                    $controller = app(LaporanGuruTuController::class);
                    $pdfResult = $controller->generatePdfBytes($bulan, $tahun, $role);

                    $res = FonnteService::sendDocument(
                        $data['target'],
                        $data['message'],
                        $pdfResult['bytes'],
                        $pdfResult['fileName']
                    );

                    if ($res['success']) {
                        Notification::make()
                            ->title('Laporan PDF Terkirim')
                            ->body($res['message'])
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Gagal Mengirim PDF ke WhatsApp')
                            ->body($res['message'])
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
