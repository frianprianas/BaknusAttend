<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Hero Card Versi Aktif --}}
        <div class="rounded-2xl bg-gradient-to-r from-indigo-700 to-blue-600 p-6 text-white shadow-lg">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight">BaknusAttend</h2>
                    <p class="mt-1 text-sm text-indigo-100">
                        Informasi Versi &amp; Catatan Pembaruan Aplikasi
                    </p>
                    <p class="mt-3 text-xs text-indigo-100">
                        Tanggal Rilis: <span class="font-semibold">{{ $releaseDate }}</span>
                    </p>
                </div>

                <div class="rounded-xl border border-white/30 bg-white/15 px-5 py-3 text-right backdrop-blur-sm">
                    <div class="text-xs uppercase tracking-wider text-indigo-100">Versi Aktif</div>
                    <div class="mt-0.5 text-2xl font-extrabold">v{{ $version }}</div>
                </div>
            </div>
        </div>

        {{-- Skema Penomoran Versi --}}
        <x-filament::section>
            <x-slot name="heading">
                Skema Penomoran Versi
            </x-slot>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                    <div class="text-sm font-bold text-indigo-600 dark:text-indigo-400">
                        Pembaruan Minor (contoh: 1.1, 1.2)
                    </div>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                        Penambahan fitur kecil, perbaikan bug, peningkatan keamanan, atau optimasi performa.
                    </p>
                </div>

                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                    <div class="text-sm font-bold text-purple-600 dark:text-purple-400">
                        Pembaruan Mayor (contoh: 2.0, 3.0)
                    </div>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                        Perubahan besar pada arsitektur, modul utama, atau pembaruan alur sistem secara menyeluruh.
                    </p>
                </div>
            </div>
        </x-filament::section>

        {{-- Riwayat Rilis --}}
        <div class="space-y-4">
            @foreach ($history as $release)
                <x-filament::section>
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center rounded-full border border-indigo-200 bg-indigo-50 px-3 py-0.5 text-xs font-bold text-indigo-700 dark:border-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">
                                v{{ $release['version'] }}
                            </span>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ ($release['type'] ?? 'Minor') === 'Major' ? 'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' }}">
                                {{ $release['type'] ?? 'Minor' }}
                            </span>
                            <h3 class="text-base font-bold text-gray-900 dark:text-white">
                                {{ $release['title'] }}
                            </h3>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $release['date'] }}
                        </span>
                    </div>

                    <ul class="space-y-2 text-sm text-gray-700 dark:text-gray-300">
                        @foreach ($release['changes'] ?? [] as $change)
                            <li class="flex items-start gap-2">
                                <x-heroicon-o-check-circle class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                                <span>{{ $change }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
