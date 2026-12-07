<?php

namespace App\Services\Admin\Komunikasi;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Komunikasi\WaLog;
use App\Models\Admin\Komunikasi\WaTemplate;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use App\Support\WaPhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Layanan pengiriman notifikasi WhatsApp presensi siswa (otomatis & manual per kelas/tanggal, anti-N+1).
 */
class WaPresensiNotificationService
{
    public const string TIMEZONE = 'Asia/Jakarta';

    public function __construct(
        protected ?WaDispatchService $dispatchService = null
    ) {
        $this->dispatchService ??= new WaDispatchService;
    }

    /**
     * Mengirim notifikasi WhatsApp untuk sekumpulan baris presensi siswa yang disimpan atau disinkronkan.
     *
     * @param  list<array{
     *     anggota_kelas_id: int|string,
     *     tanggal: string,
     *     status: string,
     *     jam_masuk?: string|null,
     *     keterlambatan_menit?: int|null
     * }>  $rows
     * @param  array{
     *     trigger?: 'fingerspot'|'manual_save'|'manual_trigger',
     *     only_today?: bool,
     *     status_filter?: list<string>|null,
     *     user_id?: int|null
     * }  $options
     * @return array<string, mixed>
     */
    public function notifyForAttendanceRows(array $rows, array $options = []): array
    {
        if ($rows === [] || ! Schema::hasTable('akademik_wa_logs')) {
            return ['total' => 0, 'queued' => 0, 'skipped_no_phone' => 0, 'skipped_duplicate' => 0, 'skipped_inactive' => 0];
        }

        $trigger = (string) ($options['trigger'] ?? 'manual_trigger');
        $onlyToday = (bool) ($options['only_today'] ?? ($trigger !== 'manual_trigger'));
        $todayYmd = Carbon::now(self::TIMEZONE)->toDateString();
        $customStatuses = is_array($options['status_filter'] ?? null)
            ? array_values(array_filter(array_map(static fn ($s): string => strtolower(trim((string) $s)), $options['status_filter'])))
            : null;

        $candidateRows = [];
        $anggotaIds = [];

        foreach ($rows as $row) {
            $anggotaId = (int) ($row['anggota_kelas_id'] ?? 0);
            $tanggal = trim((string) ($row['tanggal'] ?? ''));
            $status = strtolower(trim((string) ($row['status'] ?? '')));

            if ($anggotaId <= 0 || $tanggal === '' || $status === '') {
                continue;
            }

            if ($onlyToday && $tanggal !== $todayYmd) {
                continue;
            }

            $anggotaIds[$anggotaId] = $anggotaId;
            $candidateRows[] = [
                'anggota_kelas_id' => $anggotaId,
                'tanggal' => $tanggal,
                'status' => $status,
                'jam_masuk' => $row['jam_masuk'] ?? null,
                'keterlambatan_menit' => (int) ($row['keterlambatan_menit'] ?? 0),
            ];
        }

        if ($candidateRows === [] || $anggotaIds === []) {
            return ['total' => 0, 'queued' => 0, 'skipped_no_phone' => 0, 'skipped_duplicate' => 0, 'skipped_inactive' => 0];
        }

        // Batch-load seluruh anggota kelas, siswa, kelas, sekolah, dan wali kelas dalam 1 query eager.
        $anggotaMap = AnggotaKelas::query()
            ->select(['id', 'akademik_master_kelas_id', 'siswa_nis'])
            ->with([
                'siswa:nis,nama_lengkap,whatsapp,nomor_hp',
                'kelas:id,akademik_master_sekolah_id,jenjang_kelas,nama_kelas,karyawan_nipy',
                'kelas.sekolah:id,nama_sekolah,jenjang_kelas',
                'kelas.waliKelas:nipy,nama_lengkap,gelar',
            ])
            ->whereIn('id', array_values($anggotaIds))
            ->get()
            ->keyBy('id');

        $allSchools = Sekolah::query()->active()->get(['id', 'nama_sekolah', 'jenjang_kelas', 'status']);
        $settingsByScope = $this->dispatchService->loadSettingsIndexed();
        $templatesIndexed = $this->dispatchService->loadTemplatesIndexed();

        $configCache = [];
        $dispatchItems = [];

        foreach ($candidateRows as $item) {
            /** @var ?AnggotaKelas $anggota */
            $anggota = $anggotaMap->get($item['anggota_kelas_id']);
            if (! $anggota instanceof AnggotaKelas || ! $anggota->kelas instanceof Kelas) {
                continue;
            }

            $kelas = $anggota->kelas;
            $sekolah = $kelas->sekolah instanceof Sekolah
                ? $kelas->sekolah
                : Sekolah::resolveFromCollection($allSchools, (string) $kelas->jenjang_kelas, $kelas->akademik_master_sekolah_id);
            $sekolahId = $sekolah?->id ?? $kelas->akademik_master_sekolah_id;
            $cacheKey = (string) ($sekolahId ?? 'global');

            $configCache[$cacheKey] ??= $this->dispatchService->resolveConfigForSekolah($sekolahId, $settingsByScope);
            $config = $configCache[$cacheKey];

            if (! $config['is_active']) {
                continue;
            }

            if ($trigger === 'fingerspot' && (! $config['auto_notify_presensi'] || ! $config['notify_on_fingerspot_sync'])) {
                continue;
            }

            if ($trigger === 'manual_save' && (! $config['auto_notify_presensi'] || ! $config['notify_on_manual_save'])) {
                continue;
            }

            $allowedStatuses = $customStatuses !== null && $customStatuses !== []
                ? $customStatuses
                : $config['presensi_notify_statuses'];

            if (! in_array($item['status'], $allowedStatuses, true)) {
                continue;
            }

            $kodeTemplate = match ($item['status']) {
                'hadir' => WaTemplate::KODE_PRESENSI_HADIR,
                'terlambat' => WaTemplate::KODE_PRESENSI_TERLAMBAT,
                default => WaTemplate::KODE_PRESENSI_TIDAK_HADIR,
            };

            $templateBody = $this->dispatchService->resolveTemplateBody($kodeTemplate, $sekolahId, $templatesIndexed);
            $tanggalFormatted = Carbon::parse($item['tanggal'])->locale('id')->translatedFormat('l, d F Y');
            $jamMasukFormatted = $item['jam_masuk'] ? substr((string) $item['jam_masuk'], 0, 5).' WIB' : '-';
            $statusLabel = PresensiSiswa::STATUS_OPTIONS[$item['status']] ?? strtoupper($item['status']);
            $namaSekolah = $sekolah?->nama_sekolah ?: ($kelas->jenjang_kelas ? strtoupper((string) $kelas->jenjang_kelas).' Prima Insani' : 'Sekolah Prima Insani');
            $waliNama = $kelas->waliKelas?->nama_gelar ?: 'Wali Kelas';

            $message = WaTemplate::renderFromString($templateBody, [
                'nama_siswa' => $anggota->siswa?->nama_lengkap ?? $anggota->siswa_nis,
                'nis' => $anggota->siswa_nis,
                'kelas' => $kelas->nama_kelas,
                'nama_sekolah' => $namaSekolah,
                'tanggal' => $tanggalFormatted,
                'jam_masuk' => $jamMasukFormatted,
                'telat_menit' => (string) $item['keterlambatan_menit'],
                'status_label' => $statusLabel,
                'wali_kelas' => $waliNama,
            ]);

            $dispatchItems[] = [
                'sekolah_id' => $sekolahId,
                'kelas_id' => (int) $kelas->id,
                'siswa_nis' => $anggota->siswa_nis,
                'recipient_name' => $anggota->siswa?->nama_lengkap ?? $anggota->siswa_nis,
                'raw_phone' => WaPhoneNormalizer::extractRawSiswaPhone($anggota->siswa),
                'kategori' => WaLog::KATEGORI_PRESENSI,
                'message' => $message,
                'idempotency_key' => "presensi:{$anggota->id}:{$item['tanggal']}:{$item['status']}",
            ];
        }

        if ($dispatchItems === []) {
            return ['total' => 0, 'queued' => 0, 'skipped_no_phone' => 0, 'skipped_duplicate' => 0, 'skipped_inactive' => 0];
        }

        return $this->dispatchService->dispatchBatch($dispatchItems, [
            'user_id' => $options['user_id'] ?? null,
        ]);
    }

    /**
     * Mengirim notifikasi WhatsApp secara manual untuk presensi kelas dan tanggal terpilih.
     *
     * @param  ?list<string>  $statuses
     * @return array<string, mixed>
     */
    public function notifyForClassDate(int $kelasId, string $tanggal, ?array $statuses = null, ?User $user = null, bool $enforceAdminUnitScope = true): array
    {
        $kelas = Kelas::query()
            ->select(['id', 'akademik_master_sekolah_id', 'jenjang_kelas', 'nama_kelas'])
            ->find($kelasId);

        if (! $kelas instanceof Kelas) {
            throw ValidationException::withMessages(['kelas_id' => 'Kelas tidak ditemukan.']);
        }

        if ($enforceAdminUnitScope && $user !== null) {
            app(UnitScopeService::class)->authorizeSekolahId($user, $kelas->akademik_master_sekolah_id, $kelas->jenjang_kelas);
        }

        $sekolahId = $kelas->akademik_master_sekolah_id;
        if ($sekolahId === null && $kelas->jenjang_kelas) {
            $matched = Sekolah::query()->active()->where('jenjang_kelas', strtoupper((string) $kelas->jenjang_kelas))->first();
            $sekolahId = $matched?->id;
        }

        $config = $this->dispatchService->resolveConfigForSekolah($sekolahId);
        if (! $config['is_active'] || ! $config['is_configured']) {
            throw ValidationException::withMessages([
                'wablas' => 'WhatsApp Gateway untuk unit sekolah ini belum aktif atau Token/Base URL Wablas belum lengkap.',
            ]);
        }

        $normalizedDate = Carbon::parse($tanggal)->toDateString();
        $anggotaIds = AnggotaKelas::query()
            ->where('akademik_master_kelas_id', $kelas->id)
            ->pluck('id')
            ->all();

        if ($anggotaIds === []) {
            return ['total' => 0, 'queued' => 0, 'skipped_no_phone' => 0, 'skipped_duplicate' => 0, 'skipped_inactive' => 0];
        }

        $cleanStatuses = is_array($statuses)
            ? array_values(array_filter(array_map(static fn ($s): string => strtolower(trim((string) $s)), $statuses)))
            : [];

        $records = PresensiSiswa::query()
            ->select(['anggota_kelas_id', 'tanggal', 'status', 'jam_masuk', 'keterlambatan_menit'])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->whereDate('tanggal', $normalizedDate)
            ->when($cleanStatuses !== [], fn ($q) => $q->whereIn('status', $cleanStatuses))
            ->get();

        $rows = [];
        foreach ($records as $record) {
            $rows[] = [
                'anggota_kelas_id' => (int) $record->anggota_kelas_id,
                'tanggal' => $normalizedDate,
                'status' => (string) $record->status,
                'jam_masuk' => $record->jam_masuk ? (string) $record->jam_masuk : null,
                'keterlambatan_menit' => (int) $record->keterlambatan_menit,
            ];
        }

        return $this->notifyForAttendanceRows($rows, [
            'trigger' => 'manual_trigger',
            'only_today' => false,
            'status_filter' => $cleanStatuses !== [] ? $cleanStatuses : array_keys(PresensiSiswa::STATUS_OPTIONS),
            'user_id' => $user?->id,
        ]);
    }
}
