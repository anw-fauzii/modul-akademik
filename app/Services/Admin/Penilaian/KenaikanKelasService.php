<?php

namespace App\Services\Admin\Penilaian;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\User;
use App\Services\Admin\DataMaster\AnggotaKelasService;
use App\Services\Admin\UnitScopeService;
use App\Services\WaliKelas\RaporCatatanWaliService;
use App\Services\WaliKelas\WaliKelasScopeService;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class KenaikanKelasService
{
    public function __construct(
        protected ?UnitScopeService $unitScopeService = null,
        protected ?WaliKelasScopeService $waliScopeService = null,
        protected ?AnggotaKelasService $anggotaKelasService = null,
        protected ?RaporCatatanWaliService $catatanWaliService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
        $this->waliScopeService ??= new WaliKelasScopeService;
        $this->anggotaKelasService ??= new AnggotaKelasService;
        $this->catatanWaliService ??= new RaporCatatanWaliService($this->waliScopeService, $this->anggotaKelasService);
    }

    /**
     * Memuat peta KeputusanKenaikanKelas berdasarkan anggota_kelas_id dalam 1 query (anti-N+1).
     *
     * @param  list<int>  $anggotaIds
     * @return array<int, KeputusanKenaikanKelas>
     */
    public function loadDecisionsMapForAnggotaIds(array $anggotaIds): array
    {
        if ($anggotaIds === [] || ! Schema::hasTable('akademik_rapor_keputusan_kenaikan_kelas')) {
            return [];
        }

        return KeputusanKenaikanKelas::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'akademik_master_kelas_id',
                'anggota_kelas_id',
                'status_keputusan',
                'target_tingkat_kelas',
                'catatan_keputusan',
                'updated_by_user_id',
                'updated_by_name',
                'updated_by_role_label',
                'updated_at',
            ])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->get()
            ->keyBy('anggota_kelas_id')
            ->all();
    }

    /**
     * Menyusun payload workspace Keputusan Kenaikan Kelas untuk Admin maupun Wali Kelas (DRY & anti-N+1).
     *
     * @return array<string, mixed>
     */
    public function getWorkspaceData(User $user, ?int $requestedTaId = null, ?int $requestedKelasId = null, bool $preferWaliScope = false): array
    {
        $isAdminUser = $user->hasRole('super admin') || $user->hasRole('admin unit');
        $useAdminMode = $isAdminUser && ! $preferWaliScope;

        $tahunAjaranOptions = new EloquentCollection;
        $isEligible = true;
        $ineligibleReason = null;
        $peranDiKelas = null;
        $selectedTa = null;
        $kelasOptions = new EloquentCollection;
        $selectedKelas = null;

        if ($useAdminMode) {
            $tahunAjaranOptions = TahunAjaran::query()
                ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
                ->orderByDesc('is_active')
                ->orderByDesc('nama_tahun_ajaran')
                ->orderBy('semester')
                ->orderByDesc('id')
                ->get();

            $selectedTa = $requestedTaId !== null
                ? ($tahunAjaranOptions->firstWhere('id', $requestedTaId) ?? $tahunAjaranOptions->firstWhere('is_active', true) ?? $tahunAjaranOptions->first())
                : ($tahunAjaranOptions->firstWhere('is_active', true) ?? $tahunAjaranOptions->first());

            if ($selectedTa instanceof TahunAjaran) {
                $kelasOptions = $this->unitScopeService
                    ->scopeBySekolah(
                        Kelas::query()
                            ->select([
                                'id',
                                'akademik_master_tahun_ajaran_id',
                                'akademik_master_sekolah_id',
                                'karyawan_nipy',
                                'pendamping_nipy',
                                'tingkatan_kelas',
                                'nama_kelas',
                                'jenjang_kelas',
                                'romawi',
                            ])
                            ->with([
                                'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                                'sekolah:id,kode_unit,jenjang_kelas,nama_sekolah',
                                'waliKelas:nipy,nama_lengkap,gelar',
                                'pendamping:nipy,nama_lengkap,gelar',
                            ])
                            ->where('akademik_master_tahun_ajaran_id', $selectedTa->id),
                        $user
                    )
                    ->get()
                    ->sort(static function (Kelas $a, Kelas $b): int {
                        $jenjangCmp = Kelas::compareJenjangOrder((string) $a->jenjang_kelas, (string) $b->jenjang_kelas);

                        return $jenjangCmp !== 0
                            ? $jenjangCmp
                            : strnatcasecmp((string) $a->nama_kelas, (string) $b->nama_kelas);
                    })
                    ->values();

                $selectedKelas = $requestedKelasId !== null
                    ? ($kelasOptions->firstWhere('id', $requestedKelasId) ?? $kelasOptions->first())
                    : $kelasOptions->first();
            }
        } else {
            $scope = $this->waliScopeService->resolveScopeContext($user, null, $requestedKelasId);
            $isEligible = (bool) ($scope['isEligible'] ?? false);
            $ineligibleReason = $scope['ineligibleReason'] ?? null;
            $selectedTa = $scope['activeTahunAjaran'] ?? null;
            $kelasOptions = $scope['assignedClasses'] ?? new EloquentCollection;
            $selectedKelas = $scope['selectedKelas'] ?? null;
            $peranDiKelas = $scope['peranDiKelas'] ?? null;

            if ($selectedTa instanceof TahunAjaran) {
                $tahunAjaranOptions = new EloquentCollection([$selectedTa]);
            }
        }

        if (! $isEligible || ! $selectedTa instanceof TahunAjaran || ! $selectedKelas instanceof Kelas) {
            return [
                'isAdminMode' => $useAdminMode,
                'isEligible' => $isEligible,
                'ineligibleReason' => $ineligibleReason,
                'peranDiKelas' => $peranDiKelas,
                'tahunAjaranOptions' => $tahunAjaranOptions,
                'selectedTahunAjaran' => $selectedTa,
                'selectedTahunAjaranId' => $selectedTa?->id,
                'kelasOptions' => $kelasOptions,
                'selectedKelas' => $selectedKelas,
                'isSemesterDua' => KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($selectedTa),
                'isFinalGrade' => KeputusanKenaikanKelas::isFinalGradeForKelas($selectedKelas),
                'statusOptions' => KeputusanKenaikanKelas::allowedStatusesForKelas($selectedKelas),
                'defaultStatus' => KeputusanKenaikanKelas::isFinalGradeForKelas($selectedKelas)
                    ? KeputusanKenaikanKelas::STATUS_LULUS
                    : KeputusanKenaikanKelas::STATUS_NAIK,
                'suggestedTarget' => '',
                'students' => new EloquentCollection,
                'decisionsByAnggota' => [],
                'rekapSummaryByAnggota' => [],
                'presensiByAnggota' => [],
                'stats' => ['total' => 0, 'decided' => 0, 'pending' => 0, 'positive' => 0, 'retained' => 0],
            ];
        }

        $isSemesterDua = KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($selectedTa);
        $isFinalGrade = KeputusanKenaikanKelas::isFinalGradeForKelas($selectedKelas);
        $statusOptions = KeputusanKenaikanKelas::allowedStatusesForKelas($selectedKelas);
        $defaultStatus = $isFinalGrade ? KeputusanKenaikanKelas::STATUS_LULUS : KeputusanKenaikanKelas::STATUS_NAIK;

        $students = $this->waliScopeService->sortAnggotaByStudentName(
            $this->anggotaKelasService
                ->buildIndexQuery($selectedTa->id, $selectedKelas->id)
                ->with(['siswa:nis,nama_lengkap,nisn,jenis_kelamin,status'])
                ->get()
        );
        $anggotaIds = $students->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();

        $decisionsByAnggota = $this->loadDecisionsMapForAnggotaIds($anggotaIds);
        $rekapSummaryByAnggota = $this->loadSemesterRekapSummary($selectedTa->id, $selectedKelas, $anggotaIds);
        $presensiByAnggota = $this->loadPresensiSummary($anggotaIds);

        $decidedCount = 0;
        $positiveCount = 0;
        $retainedCount = 0;

        foreach ($students as $anggota) {
            $decision = $decisionsByAnggota[$anggota->id] ?? null;
            if (! $decision instanceof KeputusanKenaikanKelas) {
                continue;
            }
            $decidedCount++;
            if (in_array($decision->status_keputusan, [KeputusanKenaikanKelas::STATUS_NAIK, KeputusanKenaikanKelas::STATUS_LULUS], true)) {
                $positiveCount++;
            } else {
                $retainedCount++;
            }
        }

        return [
            'isAdminMode' => $useAdminMode,
            'isEligible' => true,
            'ineligibleReason' => null,
            'peranDiKelas' => $peranDiKelas,
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'selectedTahunAjaran' => $selectedTa,
            'selectedTahunAjaranId' => $selectedTa->id,
            'kelasOptions' => $kelasOptions,
            'selectedKelas' => $selectedKelas,
            'isSemesterDua' => $isSemesterDua,
            'isFinalGrade' => $isFinalGrade,
            'statusOptions' => $statusOptions,
            'defaultStatus' => $defaultStatus,
            'suggestedTarget' => KeputusanKenaikanKelas::suggestTargetTingkat($selectedKelas, $defaultStatus),
            'students' => $students,
            'decisionsByAnggota' => $decisionsByAnggota,
            'rekapSummaryByAnggota' => $rekapSummaryByAnggota,
            'presensiByAnggota' => $presensiByAnggota,
            'stats' => [
                'total' => $students->count(),
                'decided' => $decidedCount,
                'pending' => max(0, $students->count() - $decidedCount),
                'positive' => $positiveCount,
                'retained' => $retainedCount,
            ],
        ];
    }

    /**
     * Menyimpan batch keputusan kenaikan kelas / kelulusan satu kelas secara atomik (hanya Semester 2).
     *
     * @param  array<string|int, mixed>  $statuses
     * @param  array<string|int, mixed>  $targets
     * @param  array<string|int, mixed>  $catatanList
     * @return array{saved_count: int, removed_count: int}
     */
    public function saveBatch(
        User $user,
        int $kelasId,
        array $statuses,
        array $targets = [],
        array $catatanList = []
    ): array {
        $kelas = Kelas::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'akademik_master_sekolah_id',
                'karyawan_nipy',
                'pendamping_nipy',
                'tingkatan_kelas',
                'nama_kelas',
                'jenjang_kelas',
            ])
            ->with(['tahunAjaran:id,nama_tahun_ajaran,semester,is_active'])
            ->findOrFail($kelasId);

        Gate::forUser($user)->authorize('manageKelas', [KeputusanKenaikanKelas::class, $kelas]);

        if (! KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($kelas->tahunAjaran)) {
            throw ValidationException::withMessages([
                'kelas_id' => 'Keputusan kenaikan kelas / kelulusan hanya dapat disimpan pada Tahun Ajaran Semester 2.',
            ]);
        }

        $allowedStatuses = array_keys(KeputusanKenaikanKelas::allowedStatusesForKelas($kelas));
        $validAnggotaIds = AnggotaKelas::query()
            ->where('akademik_master_kelas_id', $kelas->id)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $existingByAnggota = KeputusanKenaikanKelas::query()
            ->where('akademik_master_kelas_id', $kelas->id)
            ->get()
            ->keyBy('anggota_kelas_id');

        $actorRoleLabel = $this->resolveActorRoleLabel($user, $kelas);
        $actorName = trim((string) ($user->name ?? 'Pengguna'));
        $now = now();

        $rowsToUpsert = [];
        $idsToDelete = [];

        foreach ($statuses as $rawAnggotaKey => $rawStatus) {
            $anggotaId = $this->resolveAnggotaIdKey($rawAnggotaKey);
            if ($anggotaId === null || ! isset($validAnggotaIds[$anggotaId])) {
                continue;
            }

            $status = trim((string) ($rawStatus ?? ''));
            if ($status === '') {
                if ($existingByAnggota->has($anggotaId)) {
                    $idsToDelete[] = (int) $existingByAnggota->get($anggotaId)->id;
                }

                continue;
            }

            if (! in_array($status, $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    "status_keputusan.{$rawAnggotaKey}" => 'Status keputusan tidak sesuai dengan tingkatan kelas yang dipilih.',
                ]);
            }

            $rawTarget = $targets[$rawAnggotaKey] ?? $targets[(string) $anggotaId] ?? null;
            $targetLabel = trim((string) ($rawTarget ?? ''));
            if ($targetLabel === '') {
                $targetLabel = KeputusanKenaikanKelas::suggestTargetTingkat($kelas, $status);
            }

            $rawCatatan = $catatanList[$rawAnggotaKey] ?? $catatanList[(string) $anggotaId] ?? null;
            $catatanText = trim((string) ($rawCatatan ?? ''));

            $rowsToUpsert[] = [
                'akademik_master_tahun_ajaran_id' => (int) $kelas->akademik_master_tahun_ajaran_id,
                'akademik_master_kelas_id' => (int) $kelas->id,
                'anggota_kelas_id' => $anggotaId,
                'status_keputusan' => $status,
                'target_tingkat_kelas' => mb_substr($targetLabel, 0, 100),
                'catatan_keputusan' => $catatanText !== '' ? $catatanText : null,
                'updated_by_user_id' => (int) $user->id,
                'updated_by_name' => $actorName,
                'updated_by_role_label' => $actorRoleLabel,
                'created_at' => $existingByAnggota->get($anggotaId)?->created_at ?? $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(static function () use ($rowsToUpsert, $idsToDelete): void {
            if ($idsToDelete !== []) {
                KeputusanKenaikanKelas::query()->whereIn('id', $idsToDelete)->delete();
            }

            if ($rowsToUpsert !== []) {
                KeputusanKenaikanKelas::query()->upsert(
                    $rowsToUpsert,
                    ['anggota_kelas_id'],
                    [
                        'akademik_master_tahun_ajaran_id',
                        'akademik_master_kelas_id',
                        'status_keputusan',
                        'target_tingkat_kelas',
                        'catatan_keputusan',
                        'updated_by_user_id',
                        'updated_by_name',
                        'updated_by_role_label',
                        'updated_at',
                    ]
                );
            }
        });

        return [
            'saved_count' => count($rowsToUpsert),
            'removed_count' => count($idsToDelete),
        ];
    }

    protected function resolveActorRoleLabel(User $user, Kelas $kelas): string
    {
        if ($user->hasRole('super admin')) {
            return 'Super Admin';
        }

        if ($user->hasRole('admin unit')) {
            return 'Admin Unit';
        }

        return $this->catatanWaliService->resolveActorRoleLabel($user, $kelas);
    }

    /**
     * Memuat ringkasan rata-rata nilai semester & mapel belum tuntas per siswa dalam 1 query aggregate.
     *
     * @param  list<int>  $anggotaIds
     * @return array<int, array{mapel_count: int, rata_rapor: ?float, belum_tuntas: int}>
     */
    protected function loadSemesterRekapSummary(int $tahunAjaranId, Kelas $kelas, array $anggotaIds): array
    {
        if ($anggotaIds === [] || strtoupper(trim((string) $kelas->jenjang_kelas)) !== Kkm::TARGET_UNIT) {
            return [];
        }

        return RekapMapel::query()
            ->selectRaw('anggota_kelas_id, COUNT(*) as mapel_count, ROUND(AVG(nilai_akhir_rapor), 1) as rata_rapor, SUM(CASE WHEN tuntas_kkm = 0 THEN 1 ELSE 0 END) as belum_tuntas')
            ->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            ->where('periode', PeriodeTp::PERIODE_SEMESTER)
            ->whereNotNull('nilai_akhir_rapor')
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->groupBy('anggota_kelas_id')
            ->get()
            ->mapWithKeys(static fn ($row): array => [
                (int) $row->anggota_kelas_id => [
                    'mapel_count' => (int) $row->mapel_count,
                    'rata_rapor' => $row->rata_rapor !== null ? (float) $row->rata_rapor : null,
                    'belum_tuntas' => (int) $row->belum_tuntas,
                ],
            ])
            ->all();
    }

    /**
     * Memuat ringkasan S/I/A seluruh anggota kelas dalam 1 query aggregate.
     *
     * @param  list<int>  $anggotaIds
     * @return array<int, array{sakit: int, izin: int, alpa: int}>
     */
    protected function loadPresensiSummary(array $anggotaIds): array
    {
        if ($anggotaIds === []) {
            return [];
        }

        return PresensiSiswa::query()
            ->selectRaw(
                'anggota_kelas_id, '
                ."SUM(CASE WHEN LOWER(TRIM(status)) IN ('sakit', 's') THEN 1 ELSE 0 END) as sakit_count, "
                ."SUM(CASE WHEN LOWER(TRIM(status)) IN ('izin', 'i') THEN 1 ELSE 0 END) as izin_count, "
                ."SUM(CASE WHEN LOWER(TRIM(status)) IN ('alpa', 'alpha', 'a', 'tanpa keterangan') THEN 1 ELSE 0 END) as alpa_count"
            )
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->groupBy('anggota_kelas_id')
            ->get()
            ->mapWithKeys(static fn ($row): array => [
                (int) $row->anggota_kelas_id => [
                    'sakit' => (int) $row->sakit_count,
                    'izin' => (int) $row->izin_count,
                    'alpa' => (int) $row->alpa_count,
                ],
            ])
            ->all();
    }

    private function resolveAnggotaIdKey(int|string $key): ?int
    {
        if (is_int($key) || ctype_digit((string) $key)) {
            $id = (int) $key;

            return $id > 0 ? $id : null;
        }

        $decoded = Sqid::decodeFor(AnggotaKelas::class, trim((string) $key));

        return $decoded !== null ? (int) $decoded : null;
    }
}

