<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KehadiranGuruTu;
use App\Models\KehadiranSiswa;
use App\Models\IzinGuruTu;
use App\Models\Holiday;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log; 
use PhpMqtt\Client\MqttClient;      
use PhpMqtt\Client\ConnectionSettings;

class PresenceController extends Controller
{
    public function store(Request $request)
    {
        // Arduino mengirim "rfid_uid" dan "status" (MASUK atau PULANG)
        $rfid = str_replace(' ', '', strtoupper($request->rfid_uid));
        $mode = strtoupper($request->status); // Tombol Fisik: MASUK / PULANG

        $realIp = $request->header('CF-Connecting-IP')
            ?? $request->header('X-Real-IP')
            ?? $request->header('X-Forwarded-For')
            ?? $request->ip();

        Log::info('RFID_TAP_AUDIT', [
            'endpoint'   => '/api/presensi',
            'rfid_uid'   => $rfid,
            'status'     => $mode,
            'ip'         => $realIp,
            'user_agent' => $request->userAgent(),
        ]);

        // Tolak presensi RFID pada hari Minggu & Hari Libur (mencegah cron/bot harian)
        $now = Carbon::now();
        if ($now->isSunday() || Holiday::whereDate('holiday_date', $now->toDateString())->exists()) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Hari Libur / Akhir Pekan!'
            ]);
        }

        // Blokir request dari skrip/bot/cron (curl, python, wget, postman, dll.)
        $uaLower = strtolower($request->userAgent() ?? '');
        $botSignatures = ['curl', 'python', 'wget', 'postman', 'insomnia', 'httpie', 'guzzle', 'go-http-client', 'powershell', 'libwww-perl', 'axios', 'node-fetch', 'php/'];
        foreach ($botSignatures as $sig) {
            if (str_contains($uaLower, $sig)) {
                Log::warning('RFID_TAP_BLOCKED_BOT', [
                    'endpoint'   => '/api/presensi',
                    'rfid_uid'   => $rfid,
                    'ip'         => $realIp,
                    'user_agent' => $request->userAgent(),
                ]);
                return response()->json([
                    'status'  => 'ERROR',
                    'message' => 'Akses ditolak: bukan dari mesin fisik!'
                ], 403);
            }
        }

        // Blokir khusus jendela detik cronjob (07:59:50 - 08:00:30) untuk UID 14403B03,
        // namun tetap mengizinkan tap fisik normal di waktu lain.
        $timeNow = $now->format('H:i:s');
        if ($rfid === '14403B03' && $timeNow >= '07:59:50' && $timeNow <= '08:00:30') {
            Log::warning('RFID_TAP_BLOCKED_CRON_WINDOW', [
                'endpoint'   => '/api/presensi',
                'rfid_uid'   => $rfid,
                'waktu'      => $timeNow,
                'ip'         => $realIp,
                'user_agent' => $request->userAgent(),
            ]);
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Terdeteksi jadwal otomatis. Silakan tap langsung di mesin atau gunakan Selfie GPS!'
            ], 403);
        }

        // Cari di tabel Students
        $student = Student::where('rfid', $rfid)->first();
        if (!$student && is_numeric($rfid)) {
            $student = Student::where('rfid', strtoupper(dechex((int)$rfid)))->first();
        } elseif (!$student && ctype_xdigit($rfid)) {
            $student = Student::where('rfid', (string)hexdec($rfid))->first();
        }
        if ($student) {
            return $this->handleStudentPresence($student, $rfid, $mode);
        }

        // Cari di tabel Users (Guru/TU)
        $user = User::where('rfid', $rfid)->first();
        if (!$user && is_numeric($rfid)) {
            $user = User::where('rfid', strtoupper(dechex((int)$rfid)))->first();
        } elseif (!$user && ctype_xdigit($rfid)) {
            $user = User::where('rfid', (string)hexdec($rfid))->first();
        }
        if ($user) {
            return $this->handleUserPresence($user, $rfid, $mode);
        }

        return response()->json([
            'status' => 'ERROR',
            'message' => 'Kartu tidak terdaftar!'
        ]);
    }

    private function handleStudentPresence($student, $rfid, $mode)
    {
        $currentTime = Carbon::now();
        
        // ✅ Layer 0: Urutan wajib — tidak bisa PULANG sebelum ada MASUK
        if ($mode === 'PULANG') {
            $hasMasuk = KehadiranSiswa::where('nis', $student->nis)
                ->whereDate('waktu_tap', $currentTime)
                ->whereRaw('LOWER(keterangan) LIKE ?', ['masuk%'])
                ->exists();
            if (!$hasMasuk) {
                return response()->json([
                    'status'  => 'ERROR',
                    'message' => 'Belum Absen MASUK Hari Ini!',
                ]);
            }
        }

        // ✅ Layer 1: Cek duplikat mode yang sama (case-insensitive)
        $alreadyAbsen = KehadiranSiswa::where('nis', $student->nis)
            ->whereDate('waktu_tap', $currentTime)
            ->whereRaw('LOWER(keterangan) LIKE ?', [strtolower($mode) . '%'])
            ->exists();

        if ($alreadyAbsen) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => "Sudah Absen $mode!",
            ]);
        }

        // Tentukan status (Hadir/Terlambat) hanya untuk mode MASUK
        $statusRecord = 'Hadir';
        if ($mode === 'MASUK' && $currentTime->format('H:i') > '07:15') {
            $statusRecord = 'Terlambat';
        }

        $kehadiran = KehadiranSiswa::create([
            'nis'        => $student->nis,
            'rfid_uid'   => $rfid,
            'waktu_tap'  => $currentTime,
            'status'     => $statusRecord,
            'keterangan' => $mode . ' - Tap RFID Mesin',
            'photo'      => 'rfid_placeholder', // Penanda foto dari mesin RFID
        ]);

        // ✅ KIRIM TRIGGER KE MQTT (Pemicu Kamera) - Jalur Latar Belakang (Anti-Lemot)
        dispatch(function () use ($student, $kehadiran) {
            $this->dispatchMqttTrigger($student->nis, $student->name, 'siswa', $kehadiran->id);
        })->afterResponse();

        return response()->json([
            'status'  => 'SUCCESS',
            'message' => "Absen $mode Berhasil!",
            'data'    => [
                'nis'              => (string)$student->nis, // Pastikan jadi String
                'nama'             => (string)$student->name,
                'kelas'            => (string)($student->classRoom ? $student->classRoom->kelas : '-'),
                'status_kehadiran' => $mode,
                'server_time'      => $currentTime->format('Y-m-d H:i:s'),
                'id_kehadiran'     => (string)$kehadiran->id,
            ]
        ]);
    }

    private function handleUserPresence($user, $rfid, $mode)
    {
        $currentTime = Carbon::now();
        $nipy = $user->nipy ?? $user->email;

        // ✅ Layer -1: Cek Status Izin / Sakit
        if (IzinGuruTu::hasActiveIzinToday($nipy, $user->email)) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Anda Sedang Izin/Sakit!',
            ]);
        }

        // ✅ Identifikasi user: cari pakai NIPY dan EMAIL sekaligus
        //    (agar tidak terlewat jika ada user yang NIPY-nya kosong)
        $baseQuery = KehadiranGuruTu::where(function ($q) use ($user, $nipy) {
            $q->where('nipy', $nipy)
              ->orWhere('nipy', $user->email);
        })->whereDate('waktu_tap', $currentTime);

        // Layer 1: Jika sudah ada 2 data atau lebih (Masuk + Pulang sudah lengkap)
        if ($baseQuery->count() >= 2) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Absen Hari Ini Sudah Lengkap!',
            ]);
        }

        // ✅ Layer 0: Urutan wajib — tidak bisa PULANG sebelum MASUK
        if ($mode === 'PULANG') {
            $hasMasuk = (clone $baseQuery)
                ->whereRaw('LOWER(keterangan) LIKE ?', ['masuk%'])
                ->exists();
            if (!$hasMasuk) {
                return response()->json([
                    'status'  => 'ERROR',
                    'message' => 'Belum Absen MASUK Hari Ini!',
                ]);
            }
        }

        // ✅ Layer 2: Cek mode spesifik (case-insensitive, cover RFID & Web)
        $alreadyThisMode = (clone $baseQuery)
            ->whereRaw('LOWER(keterangan) LIKE ?', [strtolower($mode) . '%'])
            ->exists();

        if ($alreadyThisMode) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => "Anda Sudah Absen $mode Hari Ini!",
            ]);
        }

        $kehadiran = KehadiranGuruTu::create([
            'nipy'       => $nipy,
            'rfid_uid'   => $rfid,
            'waktu_tap'  => $currentTime,
            'status'     => 'Hadir',
            'keterangan' => $mode . ' - Tap RFID Mesin',
            'photo'      => 'rfid_placeholder', // Penanda foto dari mesin RFID
        ]);

        // ✅ KIRIM TRIGGER KE MQTT (Pemicu Kamera) - Jalur Latar Belakang (Anti-Lemot)
        dispatch(function () use ($nipy, $user, $kehadiran) {
            $this->dispatchMqttTrigger($nipy, $user->name, 'guru', $kehadiran->id);
        })->afterResponse();

        return response()->json([
            'status'  => 'SUCCESS',
            'message' => "Absen $mode Berhasil!",
            'data'    => [
                'nis'              => (string)$nipy,
                'nama'             => (string)$user->name,
                'kelas'            => 'GURU/TU',
                'status_kehadiran' => $mode,
                'server_time'      => $currentTime->format('Y-m-d H:i:s'),
                'id_kehadiran'     => (string)$kehadiran->id,
            ]
        ]);
    }

    public function getDateTime()
    {
        $now = Carbon::now();
        $days = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
        return response()->json(['date' => $now->format('Y-m-d'), 'time' => $now->format('H:i:s'), 'day' => $days[$now->format('l')]]);
    }

    public function getDashboardStats(Request $request)
    {
        $apiKey = $request->header('X-API-Key') ?? $request->query('api_key');
        $expectedKey = env('DASHBOARD_API_KEY', 'baknus_secret_dashboard_key_2026');

        if (empty($apiKey) || $apiKey !== $expectedKey) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized'
            ], 401);
        }

        $today = Carbon::today();

        // 1. Guru attendance
        $guruPresent = KehadiranGuruTu::whereDate('waktu_tap', $today)
            ->whereHas('user', function ($q) {
                $q->where('role', 'Guru');
            })
            ->distinct('nipy')
            ->count('nipy');

        $totalGuru = User::where('role', 'Guru')->count();

        // 2. TU attendance
        $tuPresent = KehadiranGuruTu::whereDate('waktu_tap', $today)
            ->whereHas('user', function ($q) {
                $q->where('role', 'TU');
            })
            ->distinct('nipy')
            ->count('nipy');

        $totalTU = User::where('role', 'TU')->count();

        // 3. Siswa attendance
        $siswaPresent = KehadiranSiswa::whereDate('waktu_tap', $today)
            ->distinct('nis')
            ->count('nis');

        $totalSiswa = Student::count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'tanggal' => $today->format('Y-m-d'),
                'guru' => [
                    'hadir' => $guruPresent,
                    'total' => $totalGuru,
                ],
                'tu' => [
                    'hadir' => $tuPresent,
                    'total' => $totalTU,
                ],
                'siswa' => [
                    'hadir' => $siswaPresent,
                    'total' => $totalSiswa,
                ]
            ]
        ]);
    }

    /**
     * 🔥 Fungsi untuk mengirim perintah capture ke MQTT
     */
    private function dispatchMqttTrigger($id, $name, $type, $attendanceId)
    {
        try {
            $mqtt = new MqttClient(env('MQTT_HOST', 'mosquitto'), 1883, 'baknus_trigger');
            $mqtt->connect();
            
            $payload = json_encode([
                'id_kehadiran' => (string)$attendanceId,
                'nis'          => (string)$id,
                'nama'         => (string)$name,
                'tipe'         => (string)$type,
                'action'       => 'capture',
                'timestamp'    => now()->toDateTimeString()
            ]);

            // Kirim ke topic sekolah Mas
            $mqtt->publish('baknusattend/trigger/camera', $payload, 0);
            $mqtt->disconnect();
        } catch (\Exception $e) {
            \Log::error("MQTT Trigger Failed: " . $e->getMessage());
        }
    }

    public function getUserStats(Request $request)
    {
        $apiKey = $request->header('X-API-Key') ?? $request->query('api_key');
        $expectedKey = env('DASHBOARD_API_KEY', 'baknus_secret_dashboard_key_2026');

        if (empty($apiKey) || $apiKey !== $expectedKey) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized'
            ], 401);
        }

        $email = $request->query('email');
        if (empty($email)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Email parameter is required'
            ], 400);
        }

        // Find user by email
        $user = User::where('email', strtolower($email))->first();
        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User not found'
            ], 404);
        }

        $month = $request->query('month');
        $year = $request->query('year');

        if ($month && $year) {
            $date = Carbon::createFromDate((int)$year, (int)$month, 1);
            $startOfMonth = $date->copy()->startOfMonth();
            $endOfMonth = $date->copy()->endOfMonth();
        } else {
            $startOfMonth = Carbon::now()->startOfMonth();
            $endOfMonth = Carbon::now()->endOfMonth();
        }

        $totalKehadiran = 0;
        $detailKehadiran = [];

        if (strtolower($user->role) === 'siswa') {
            // Find Student record using NIS extracted from email or directly
            $nis = null;
            if (preg_match('/^([0-9]+)@/', $user->email, $matches)) {
                $nis = $matches[1];
            } else {
                $nis = explode('@', $user->email)[0];
            }

            $student = Student::where('nis', $nis)->first();
            
            if ($student) {
                // Get all tap records for student in this month
                $taps = KehadiranSiswa::where('nis', $student->nis)
                    ->whereBetween('waktu_tap', [$startOfMonth, $endOfMonth])
                    ->orderBy('waktu_tap', 'desc')
                    ->get();

                // Group by date to count unique presence days
                $presentDays = [];
                foreach ($taps as $tap) {
                    $date = Carbon::parse($tap->waktu_tap)->format('Y-m-d');
                    if (strtolower($tap->status) !== 'alpa') {
                        $presentDays[$date] = true;
                    }
                    
                    $photoUrl = null;
                    if (!empty($tap->photo) && $tap->photo !== 'rfid_placeholder') {
                        $photoUrl = url('storage/' . ltrim($tap->photo, '/'));
                    }

                    $detailKehadiran[] = [
                        'waktu_tap' => $tap->waktu_tap,
                        'status' => $tap->status,
                        'keterangan' => $tap->keterangan,
                        'lat' => $tap->lat,
                        'long' => $tap->long,
                        'is_dinas_luar' => $tap->is_dinas_luar,
                        'lokasi_dinas_luar' => $tap->lokasi_dinas_luar,
                        'photo_url' => $photoUrl,
                    ];
                }
                $totalKehadiran = count($presentDays);
            }
        } else {
            // Guru/TU
            $nipy = $user->nipy ?? $user->email;

            $taps = KehadiranGuruTu::where(function ($q) use ($user, $nipy) {
                    $q->where('nipy', $nipy)
                      ->orWhere('nipy', $user->email);
                })
                ->whereBetween('waktu_tap', [$startOfMonth, $endOfMonth])
                ->orderBy('waktu_tap', 'desc')
                ->get();

            $presentDays = [];
            foreach ($taps as $tap) {
                $date = Carbon::parse($tap->waktu_tap)->format('Y-m-d');
                if (strtolower($tap->status) !== 'alpa') {
                    $presentDays[$date] = true;
                }

                $photoUrl = null;
                if (!empty($tap->photo) && $tap->photo !== 'rfid_placeholder') {
                    $photoUrl = url('storage/' . ltrim($tap->photo, '/'));
                }

                $detailKehadiran[] = [
                    'waktu_tap' => $tap->waktu_tap,
                    'status' => $tap->status,
                    'keterangan' => $tap->keterangan,
                    'lat' => $tap->lat,
                    'long' => $tap->long,
                    'is_dinas_luar' => $tap->is_dinas_luar,
                    'lokasi_dinas_luar' => $tap->lokasi_dinas_luar,
                    'photo_url' => $photoUrl,
                ];
            }
            $totalKehadiran = count($presentDays);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'email' => $user->email,
                'name' => $user->name,
                'role' => $user->role,
                'total_kehadiran_bulan_ini' => $totalKehadiran,
                'detail_kehadiran' => $detailKehadiran,
            ]
        ]);
    }

    /**
     * Endpoint API untuk mendapatkan daftar email user yang BELUM presensi hari ini
     * GET /api/presence/unattended-emails?type=masuk atau type=pulang
     */
    public function getUnattendedEmails(Request $request)
    {
        $type = strtolower($request->query('type', 'masuk')); // 'masuk' atau 'pulang'
        $today = Carbon::today();

        // 1. Ambil NIPY / Email Guru/TU yang SUDAH presensi sesuai type hari ini
        $guruTuQuery = KehadiranGuruTu::whereDate('waktu_tap', $today);
        if ($type === 'pulang') {
            $guruTuQuery->where(function($q) {
                $q->whereRaw('LOWER(keterangan) LIKE ?', ['%pulang%'])
                  ->orWhereRaw('LOWER(status) LIKE ?', ['%pulang%']);
            });
        }
        $alreadyAttendedGuruTuNipy = $guruTuQuery->pluck('nipy')->toArray();

        // Izin / Sakit Guru/TU dianggap tidak perlu dikirimi pengingat
        $izinsGuruTu = \App\Models\IzinGuruTu::whereDate('tanggal', $today)
            ->whereIn('status', ['Diajukan', 'Disetujui'])
            ->pluck('nipy')
            ->toArray();

        $excludeGuruTuIdentifiers = array_unique(array_merge($alreadyAttendedGuruTuNipy, $izinsGuruTu));

        // Cari Email Guru/TU yang BELUM presensi
        $unattendedGuruTuEmails = User::whereIn('role', ['Guru', 'TU'])
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get()
            ->filter(function($user) use ($excludeGuruTuIdentifiers) {
                $nipy = !empty($user->nipy) ? $user->nipy : $user->email;
                return !in_array($user->nipy, $excludeGuruTuIdentifiers) && !in_array($user->email, $excludeGuruTuIdentifiers);
            })
            ->pluck('email')
            ->toArray();

        // 2. Ambil NIS / Email Siswa yang SUDAH presensi sesuai type hari ini
        $siswaQuery = KehadiranSiswa::whereDate('waktu_tap', $today);
        if ($type === 'pulang') {
            $siswaQuery->where(function($q) {
                $q->whereRaw('LOWER(keterangan) LIKE ?', ['%pulang%'])
                  ->orWhereRaw('LOWER(status) LIKE ?', ['%pulang%']);
            });
        }
        $alreadyAttendedSiswaNis = $siswaQuery->pluck('nis')->toArray();

        $unattendedSiswaEmails = User::where('role', 'Siswa')
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get()
            ->filter(function($user) use ($alreadyAttendedSiswaNis) {
                $nis = !empty($user->nipy) ? $user->nipy : $user->email;
                return !in_array($nis, $alreadyAttendedSiswaNis) && !in_array($user->email, $alreadyAttendedSiswaNis);
            })
            ->pluck('email')
            ->toArray();

        $allUnattendedEmails = array_values(array_unique(array_merge($unattendedGuruTuEmails, $unattendedSiswaEmails)));

        return response()->json([
            'status' => 'SUCCESS',
            'type' => $type,
            'date' => $today->format('Y-m-d'),
            'total_unattended' => count($allUnattendedEmails),
            'emails' => $allUnattendedEmails
        ]);
    }

    /**
     * Forwarder untuk card-tap jika diakses via PresenceController
     */
    public function cardTap(Request $request)
    {
        return app(\App\Http\Controllers\Api\SelfieAttendanceController::class)->submitCardTap($request);
    }

    /**
     * Forwarder untuk bluetooth challenge jika diakses via PresenceController
     */
    public function getBluetoothChallenge(Request $request)
    {
        return app(\App\Http\Controllers\Api\BluetoothAttendanceController::class)->getBluetoothChallenge($request);
    }

    /**
     * Forwarder untuk bluetooth verify jika diakses via PresenceController
     */
    public function verifyBluetoothAttendance(Request $request)
    {
        return app(\App\Http\Controllers\Api\BluetoothAttendanceController::class)->verifyBluetoothAttendance($request);
    }


    /**
     * Mengambil daftar Guru dan Tenaga Kependidikan (Staf TU) yang SUDAH hadir/presensi hari ini.
     * Fitur Chat Bot "@hadir" BaknusMail
     * GET /api/presence/teachers-today
     */
    public function getTeachersToday(Request $request)
    {
        try {
            // 1. Tentukan tanggal (support query param ?date=YYYY-MM-DD atau default hari ini)
            $today = $request->query('date') ?? $request->input('date') ?? Carbon::today('Asia/Jakarta')->toDateString();

            // 2. Ambil seluruh User yang terdaftar sebagai Guru, TU, Staff, atau Admin
            $allowedRoleKeywords = ['guru', 'tu', 'staff', 'admin', 'administrator', 'kepsek', 'kepala sekolah'];
            $allStaffUsers = User::all()->filter(function ($u) use ($allowedRoleKeywords) {
                $role = strtolower(trim($u->role ?? ''));
                return in_array($role, $allowedRoleKeywords, true) && $role !== 'siswa';
            });

            // Buat index pencarian user berdasarkan ID, NIPY, dan Email
            $staffById = $allStaffUsers->keyBy('id');
            $staffByNipy = $allStaffUsers->filter(fn($u) => !empty($u->nipy))->keyBy('nipy');
            $staffByEmail = $allStaffUsers->filter(fn($u) => !empty($u->email))->keyBy('email');

            // Kumpulan NIPY dan Email staf untuk query presensi
            $validIdentifiers = $allStaffUsers->pluck('nipy')->merge($allStaffUsers->pluck('email'))->filter()->unique()->toArray();
            $validUserIds = $allStaffUsers->pluck('id')->toArray();

            // 3. Query Kehadiran dari tabel kehadiran_guru_tus (Model KehadiranGuruTu)
            $guruTuRecords = KehadiranGuruTu::where(function ($q) use ($today) {
                    $q->whereDate('waktu_tap', $today)
                      ->orWhereDate('created_at', $today);
                })
                ->where(function ($q) use ($validIdentifiers) {
                    if (!empty($validIdentifiers)) {
                        $q->whereIn('nipy', $validIdentifiers);
                    }
                })
                ->orderBy('waktu_tap', 'asc')
                ->get();

            // 4. Query Kehadiran dari tabel attendances (Model Attendance) sebagai fallback/pelengkap
            $attendanceRecords = collect();
            try {
                $attendanceRecords = \App\Models\Attendance::where(function ($q) use ($today) {
                        $q->whereDate('date', $today)
                          ->orWhereDate('created_at', $today);
                    })
                    ->where('attendable_type', User::class)
                    ->whereIn('attendable_id', $validUserIds)
                    ->orderBy('created_at', 'asc')
                    ->get();
            } catch (\Throwable $ex) {
                // Abaikan jika tabel/model Attendance tidak aktif
            }

            // 5. Query Kehadiran dari tabel kehadiran_guru (Model KehadiranGuru) jika ada
            $legacyRecords = collect();
            try {
                $legacyRecords = \App\Models\KehadiranGuru::where(function ($q) use ($today) {
                        $q->whereDate('waktu_tap', $today)
                          ->orWhereDate('created_at', $today);
                    })
                    ->whereIn('nipy', $validIdentifiers)
                    ->orderBy('waktu_tap', 'asc')
                    ->get();
            } catch (\Throwable $ex) {
                // Abaikan jika tabel tidak dipakai
            }

            // 6. Satukan dan Kelompokkan presensi per Guru/Staf (ambil tap pertama / jam masuk)
            $groupedTeachers = [];

            // A. Proses dari KehadiranGuruTu
            foreach ($guruTuRecords as $rec) {
                $matchedUser = $staffByNipy->get($rec->nipy) ?? $staffByEmail->get($rec->nipy);
                if (!$matchedUser) continue;

                $userId = $matchedUser->id;
                if (!isset($groupedTeachers[$userId])) {
                    $groupedTeachers[$userId] = [
                        'user'        => $matchedUser,
                        'waktu_masuk' => $rec->waktu_tap ?? $rec->created_at,
                        'status'      => $rec->status,
                        'keterangan'  => $rec->keterangan,
                        'photo'       => $rec->photo,
                        'is_dinas'    => (bool)$rec->is_dinas_luar,
                    ];
                }
            }

            // B. Proses dari Attendance
            foreach ($attendanceRecords as $att) {
                $userId = $att->attendable_id;
                $matchedUser = $staffById->get($userId);
                if (!$matchedUser) continue;

                if (!isset($groupedTeachers[$userId])) {
                    $groupedTeachers[$userId] = [
                        'user'        => $matchedUser,
                        'waktu_masuk' => $att->created_at ?? $att->date,
                        'status'      => $att->status,
                        'keterangan'  => $att->remarks,
                        'photo'       => null,
                        'is_dinas'    => false,
                    ];
                }
            }

            // C. Proses dari Legacy KehadiranGuru
            foreach ($legacyRecords as $leg) {
                $matchedUser = $staffByNipy->get($leg->nipy) ?? $staffByEmail->get($leg->nipy);
                if (!$matchedUser) continue;

                $userId = $matchedUser->id;
                if (!isset($groupedTeachers[$userId])) {
                    $groupedTeachers[$userId] = [
                        'user'        => $matchedUser,
                        'waktu_masuk' => $leg->waktu_tap ?? $leg->created_at,
                        'status'      => $leg->status,
                        'keterangan'  => $leg->keterangan,
                        'photo'       => null,
                        'is_dinas'    => false,
                    ];
                }
            }

            // 7. Mapping data ke format response yang diharapkan
            $data = [];

            foreach ($groupedTeachers as $item) {
                $u = $item['user'];
                $waktuRaw = $item['waktu_masuk'];
                $statusRaw = trim($item['status'] ?? 'Hadir');
                $keterangan = strtolower($item['keterangan'] ?? '');
                $photo = $item['photo'];
                $hasPhoto = !empty($photo) && $photo !== 'rfid_placeholder';

                // Format Jam Masuk: HH:mm
                $waktuMasuk = Carbon::parse($waktuRaw)->timezone('Asia/Jakarta')->format('H:i');

                // Deteksi Metode Presensi
                if ($hasPhoto || str_contains($keterangan, 'selfie') || str_contains($keterangan, 'mandiri')) {
                    $metode = 'Selfie GPS';
                } elseif (str_contains($keterangan, 'bluetooth') || str_contains($keterangan, 'ble')) {
                    $metode = 'Bluetooth';
                } elseif (str_contains($keterangan, 'nfc')) {
                    $metode = 'NFC Tap';
                } elseif (str_contains($keterangan, 'rfid')) {
                    $metode = 'NFC Tap';
                } elseif ($item['is_dinas'] || str_contains(strtolower($statusRaw), 'dinas')) {
                    $metode = 'Dinas Luar';
                } else {
                    $metode = $hasPhoto ? 'Selfie GPS' : 'NFC Tap';
                }

                // Normalisasi Status: Tepat Waktu / Terlambat / Dinas Luar
                if (strcasecmp($statusRaw, 'Hadir') === 0 || strcasecmp($statusRaw, 'Masuk') === 0 || str_contains(strtolower($statusRaw), 'tepat')) {
                    $statusDisplay = 'Tepat Waktu';
                } elseif (strcasecmp($statusRaw, 'Terlambat') === 0) {
                    $statusDisplay = 'Terlambat';
                } elseif (strcasecmp($statusRaw, 'Dinas Luar') === 0 || $item['is_dinas']) {
                    $statusDisplay = 'Dinas Luar';
                } else {
                    $statusDisplay = $statusRaw ?: 'Tepat Waktu';
                }

                // Foto URL
                $fotoUrl = null;
                if ($hasPhoto) {
                    $cleanPhoto = ltrim(str_replace('public/', '', $photo), '/');
                    $fotoUrl = url('storage/' . $cleanPhoto);
                }

                // Jabatan
                $jabatan = 'Tenaga Pendidik';
                if (!empty($u->jabatan)) {
                    $jabatan = $u->jabatan;
                } elseif ($u->is_kepsek) {
                    $jabatan = 'Kepala Sekolah';
                } elseif (strcasecmp($u->role, 'TU') === 0) {
                    $jabatan = 'Staf Tata Usaha';
                } elseif (strcasecmp($u->role, 'Admin') === 0) {
                    $jabatan = 'Administrator Sistem';
                } elseif (strcasecmp($u->role, 'Guru') === 0) {
                    $jabatan = $u->isWaliKelas() ? 'Guru / Wali Kelas' : 'Guru Mata Pelajaran';
                }

                $data[] = [
                    'nip'         => (string)($u->nip ?? $u->nipy ?? $u->email ?? '-'),
                    'nama'        => $u->name ?? $u->nama ?? 'Guru',
                    'role'        => $u->role ?? 'Guru',
                    'jabatan'     => $jabatan,
                    'waktu_masuk' => $waktuMasuk,
                    'metode'      => $metode,
                    'status'      => $statusDisplay,
                    'foto_url'    => $fotoUrl,
                ];
            }

            // Urutkan berdasarkan waktu kehadiran paling awal (waktu_masuk ASC)
            usort($data, fn($a, $b) => strcmp($a['waktu_masuk'], $b['waktu_masuk']));

            return response()->json([
                'status'      => 'success',
                'message'     => 'Data kehadiran guru hari ini berhasil dimuat',
                'date'        => $today,
                'total_hadir' => count($data),
                'data'        => $data,
            ], 200);

        } catch (\Throwable $e) {
            \Log::error('Error getTeachersToday: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal memuat presensi guru: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Endpoint server-to-server untuk BaknusClass:
     * Mengambil ringkasan presensi masuk hari ini berdasarkan email (Siswa / Guru / TU).
     */
    public function getTodayByEmail(Request $request): JsonResponse
    {
        $expectedKey = env('BAKNUS_ATTEND_API_KEY', 'BAKNUS_ATTEND_SECRET');
        $providedKey = $request->header('X-Attend-API-Key');
        if (empty($providedKey) || !hash_equals((string)$expectedKey, (string)$providedKey)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 401);
        }

        $email = strtolower(trim((string)$request->query('email', '')));
        if ($email === '') {
            return response()->json(['status' => 'error', 'message' => 'Email wajib diisi'], 400);
        }

        try {
            $today = Carbon::today('Asia/Jakarta');
            $todayStr = $today->format('Y-m-d');
            $prefix = str_contains($email, '@') ? explode('@', $email)[0] : $email;
            $record = null;
            $waktuRaw = null;
            $statusRaw = 'Hadir';
            $ketRaw = '';
            $photo = '';

            // 1. Cek sebagai Siswa (Student -> KehadiranSiswa / Attendance)
            $student = null;
            try {
                $student = Student::where('nis', $prefix)->first();
            } catch (\Throwable $ignored) {}

            $nisCandidates = array_values(array_unique(array_filter([
                $student?->nis,
                $prefix,
            ])));

            if (!empty($nisCandidates)) {
                $recSiswa = KehadiranSiswa::whereIn('nis', $nisCandidates)
                    ->where(function ($q) use ($todayStr) {
                        $q->whereDate('waktu_tap', $todayStr)
                          ->orWhereDate('created_at', $todayStr);
                    })
                    ->orderBy('waktu_tap', 'asc')
                    ->first();

                if ($recSiswa) {
                    $record = $recSiswa;
                    $waktuRaw = $recSiswa->waktu_tap ?? $recSiswa->created_at;
                    $statusRaw = $recSiswa->status ?: 'Hadir';
                    $ketRaw = (string)($recSiswa->keterangan ?? '');
                    $photo = (string)($recSiswa->photo ?? '');
                }
            }

            if (!$record && $student) {
                try {
                    $attSiswa = \App\Models\Attendance::where('attendable_type', Student::class)
                        ->where('attendable_id', $student->id)
                        ->where(function ($q) use ($todayStr) {
                            $q->whereDate('date', $todayStr)
                              ->orWhereDate('created_at', $todayStr);
                        })
                        ->orderBy('created_at', 'asc')
                        ->first();
                    if ($attSiswa) {
                        $record = $attSiswa;
                        $waktuRaw = $attSiswa->created_at;
                        $statusRaw = $attSiswa->status ?: 'Hadir';
                        $ketRaw = (string)($attSiswa->remarks ?? '');
                    }
                } catch (\Throwable $ignored) {}
            }

            // 2. Cek sebagai Guru / TU (User -> KehadiranGuruTu / Attendance / KehadiranGuru)
            if (!$record) {
                $staff = User::whereRaw('LOWER(email) = ?', [$email])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$prefix . '@%'])
                    ->first();

                $idCandidates = array_values(array_unique(array_filter([
                    $staff?->nipy,
                    $staff?->email,
                    $email,
                    $prefix,
                ])));

                if (!empty($idCandidates)) {
                    $recStaff = KehadiranGuruTu::where(function ($q) use ($idCandidates) {
                        foreach ($idCandidates as $cand) {
                            $q->orWhereRaw('LOWER(nipy) = ?', [strtolower((string)$cand)]);
                        }
                    })
                    ->where(function ($q) use ($todayStr) {
                        $q->whereDate('waktu_tap', $todayStr)
                          ->orWhereDate('created_at', $todayStr);
                    })
                    ->orderBy('waktu_tap', 'asc')
                    ->first();

                    if ($recStaff) {
                        $record = $recStaff;
                        $waktuRaw = $recStaff->waktu_tap ?? $recStaff->created_at;
                        $statusRaw = $recStaff->status ?: 'Hadir';
                        $ketRaw = (string)($recStaff->keterangan ?? '');
                        $photo = (string)($recStaff->photo ?? '');
                    }
                }

                if (!$record && $staff) {
                    try {
                        $attStaff = \App\Models\Attendance::where('attendable_type', User::class)
                            ->where('attendable_id', $staff->id)
                            ->where(function ($q) use ($todayStr) {
                                $q->whereDate('date', $todayStr)
                                  ->orWhereDate('created_at', $todayStr);
                            })
                            ->orderBy('created_at', 'asc')
                            ->first();
                        if ($attStaff) {
                            $record = $attStaff;
                            $waktuRaw = $attStaff->created_at;
                            $statusRaw = $attStaff->status ?: 'Hadir';
                            $ketRaw = (string)($attStaff->remarks ?? '');
                        }
                    } catch (\Throwable $ignored) {}
                }

                if (!$record && !empty($idCandidates)) {
                    try {
                        $legStaff = \App\Models\KehadiranGuru::where(function ($q) use ($idCandidates) {
                            foreach ($idCandidates as $cand) {
                                $q->orWhereRaw('LOWER(nipy) = ?', [strtolower((string)$cand)]);
                            }
                        })
                        ->where(function ($q) use ($todayStr) {
                            $q->whereDate('waktu_tap', $todayStr)
                              ->orWhereDate('created_at', $todayStr);
                        })
                        ->orderBy('waktu_tap', 'asc')
                        ->first();
                        if ($legStaff) {
                            $record = $legStaff;
                            $waktuRaw = $legStaff->waktu_tap ?? $legStaff->created_at;
                            $statusRaw = $legStaff->status ?: 'Hadir';
                            $ketRaw = (string)($legStaff->keterangan ?? '');
                        }
                    } catch (\Throwable $ignored) {}
                }
            }

            if (!$record || !$waktuRaw) {
                $resp = [
                    'status'   => 'success',
                    'attended' => false,
                    'data'     => null,
                ];
                if ($request->query('debug') === '1') {
                    $resp['debug'] = [
                        'today'       => $todayStr,
                        'email_query' => $email,
                        'staff_found' => isset($staff) && $staff ? [
                            'id' => $staff->id, 'name' => $staff->name, 'email' => $staff->email, 'nipy' => $staff->nipy, 'role' => $staff->role
                        ] : null,
                        'latest_guru_tu' => (isset($idCandidates) && !empty($idCandidates))
                            ? KehadiranGuruTu::whereIn('nipy', $idCandidates)->orderBy('id', 'desc')->first(['id', 'nipy', 'waktu_tap', 'status', 'keterangan', 'created_at'])
                            : null,
                    ];
                }
                return response()->json($resp);
            }

            $waktu = Carbon::parse($waktuRaw)->timezone('Asia/Jakarta');
            $ketLower = strtolower($ketRaw);
            $hasPhoto = $photo !== '' && $photo !== 'rfid_placeholder';

            if (preg_match('/\bvia\s+([A-Za-z0-9_-]+)/i', $ketRaw, $m)) {
                $sumber = 'Mesin RFID (' . $m[1] . ')';
            } elseif (str_contains($ketLower, 'rfid') || str_contains($ketLower, 'mesin')) {
                $sumber = 'Mesin RFID';
            } elseif (str_contains($ketLower, 'bluetooth') || str_contains($ketLower, 'ble')) {
                $sumber = 'Aplikasi BaknusAttend (Bluetooth BLE)';
            } elseif (str_contains($ketLower, 'nfc') || str_contains($ketLower, 'kartu') || str_contains($ketLower, 'card')) {
                $sumber = 'Aplikasi BaknusAttend (Tap Kartu)';
            } elseif ($hasPhoto || str_contains($ketLower, 'selfie') || str_contains($ketLower, 'mandiri')) {
                $sumber = 'Aplikasi BaknusAttend (Selfie)';
            } else {
                $sumber = 'Aplikasi BaknusAttend';
            }

            $months = [
                1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
                7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
            ];
            $tanggalDisplay = $waktu->format('d') . ' ' . ($months[(int)$waktu->format('n')] ?? $waktu->format('M')) . ' ' . $waktu->format('Y');

            return response()->json([
                'status'   => 'success',
                'attended' => true,
                'data'     => [
                    'tanggal'         => $waktu->format('Y-m-d'),
                    'tanggal_display' => $tanggalDisplay,
                    'jam_masuk'       => $waktu->format('H:i:s'),
                    'status'          => $statusRaw,
                    'sumber'          => $sumber,
                    'keterangan'      => $ketRaw,
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('Error getTodayByEmail: ' . $e->getMessage());
            $errResp = [
                'status'   => 'success',
                'attended' => false,
                'data'     => null,
            ];
            if ($request->query('debug') === '1') {
                $errResp['debug_error'] = $e->getMessage();
            }
            return response()->json($errResp);
        }
    }
}
