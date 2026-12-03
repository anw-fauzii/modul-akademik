<?php

namespace App\Services\Admin\Penilaian;

use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\AnggotaT2q;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\Admin\Informasi\KalenderAkademik;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Penilaian\CatatanRaporWali;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\PenilaianFinalisasi;
use App\Models\Admin\Penilaian\PenilaianFinalisasiLog;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\User;
use App\Services\Admin\Informasi\KalenderAkademikService;
use App\Services\Admin\UnitScopeService;
use App\Support\Sqid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Menyusun matriks Monitoring Kesiapan Rapor lintas kelas & rekap tunggakan per guru (anti-N+1).
 */
class MonitoringRaporService
{
    public const string STATUS_ALL = 'semua';

    public const string STATUS_READY = 'siap';

    public const string STATUS_PENDING = 'belum';

    /**
     * @var array<string, string>
     */
    public const array STATUS_OPTIONS = [
        self::STATUS_ALL => 'Semua Status Kelas',
        self::STATUS_PENDING => 'Belum Siap / Ada Draft',
        self::STATUS_READY => 'Siap Cetak Penuh',
    ];

    public function __construct(
        protected ?UnitScopeService $unitScopeService = null,
        protected ?PenilaianFinalisasiService $finalisasiService = null,
        protected ?KalenderAkademikService $kalenderService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
        $this->finalisasiService ??= new PenilaianFinalisasiService;
        $this->kalenderService ??= new KalenderAkademikService;
    }

    public function normalizePeriode(mixed $value): string
    {
        return $this->finalisasiService->normalizePeriode($value);
    }

    public function normalizeStatusFilter(mixed $value): string
    {
        $norm = strtolower(trim((string) $value));

        return array_key_exists($norm, self::STATUS_OPTIONS) ? $norm : self::STATUS_ALL;
    }

    /**
     * Mengambil data lengkap halaman Monitoring Kesiapan Rapor untuk Super Admin & Admin Unit.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getDashboardData(User $user, array $filters = []): array
    {
        $tahunAjaranOptions = TahunAjaran::query()
            ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
            ->orderByDesc('is_active')
            ->orderByDesc('nama_tahun_ajaran')
            ->orderBy('semester')
            ->orderByDesc('id')
            ->get();

        $requestedTaId = $this->resolvePositiveInt($filters['tahun_ajaran_id'] ?? null);
        $selectedTa = $requestedTaId !== null
            ? ($tahunAjaranOptions->firstWhere('id', $requestedTaId)
                ?? $tahunAjaranOptions->firstWhere('is_active', true)
                ?? $tahunAjaranOptions->first())
            : ($tahunAjaranOptions->firstWhere('is_active', true) ?? $tahunAjaranOptions->first());

        $periode = $this->normalizePeriode($filters['periode'] ?? PeriodeTp::PERIODE_MID);
        $statusFilter = $this->normalizeStatusFilter($filters['status'] ?? self::STATUS_ALL);
        $unitContext = $this->unitScopeService->resolveContext($user);

        $jenjangOptions = ($unitContext['allowedJenjangs'] ?? []) !== []
            ? $unitContext['allowedJenjangs']
            : Titimangsa::JENJANG_OPTIONS;

        $rawJenjang = strtoupper(trim((string) ($filters['jenjang'] ?? '')));
        $jenjangFilter = $rawJenjang !== '' && in_array($rawJenjang, $jenjangOptions, true)
            ? $rawJenjang
            : '';

        if (! ($unitContext['isAllUnitsMode'] ?? true)) {
            $jenjangFilter = (string) ($unitContext['activeJenjang'] ?? '');
        }

        if (! $selectedTa instanceof TahunAjaran) {
            return $this->emptyPayload($tahunAjaranOptions, null, $periode, $jenjangFilter, $statusFilter, $unitContext);
        }

        $kelasQuery = Kelas::query()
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
            ->where('akademik_master_tahun_ajaran_id', $selectedTa->id);

        $this->unitScopeService->scopeBySekolah($kelasQuery, $user);

        if ($jenjangFilter !== '' && ($unitContext['isAllUnitsMode'] ?? false)) {
            $kelasQuery->where('jenjang_kelas', $jenjangFilter);
        }

        $kelasList = $kelasQuery->get()
            ->sort(static function (Kelas $a, Kelas $b): int {
                $aSd = strtoupper(trim((string) $a->jenjang_kelas)) === Kkm::TARGET_UNIT ? 0 : 1;
                $bSd = strtoupper(trim((string) $b->jenjang_kelas)) === Kkm::TARGET_UNIT ? 0 : 1;
                if ($aSd !== $bSd) {
                    return $aSd <=> $bSd;
                }

                $jenjangCmp = Kelas::compareJenjangOrder((string) $a->jenjang_kelas, (string) $b->jenjang_kelas);

                return $jenjangCmp !== 0
                    ? $jenjangCmp
                    : strnatcasecmp((string) $a->nama_kelas, (string) $b->nama_kelas);
            })
            ->values();

        $datasets = $this->preloadDatasetsForClasses($selectedTa, $kelasList, $periode);
        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $raporEvent = $this->resolveUpcomingRaporEvent($selectedTa, $user, $today);
        $effectiveDaysUntilRapor = $this->computeEffectiveDaysUntilEvent($raporEvent, $selectedTa, $user, $today);

        $assembled = $this->assembleMonitoringPayload(
            $selectedTa,
            $kelasList,
            $periode,
            $datasets,
            $user,
            $raporEvent,
            $today,
            $statusFilter,
            $effectiveDaysUntilRapor,
            $unitContext
        );

        return [
            ...$assembled,
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'selectedTahunAjaranId' => $selectedTa->id,
            'selectedTahunAjaran' => $selectedTa,
            'periodeOptions' => PeriodeTp::PERIODE_OPTIONS,
            'statusOptions' => self::STATUS_OPTIONS,
            'jenjangOptions' => $jenjangOptions,
            'jenjangFilter' => $jenjangFilter,
            'statusFilter' => $statusFilter,
            'unitContext' => $unitContext,
            'canFilterJenjang' => (bool) ($unitContext['isAllUnitsMode'] ?? false),
        ];
    }

    /**
     * Merakit seluruh metrik kesiapan kelas & daftar tunggu guru di memori dari dataset ter-preload (zero N+1).
     *
     * @param  EloquentCollection<int, Kelas>  $kelasList
     * @param  array{
     *     anggotaIdsByKelas?: array<int, list<int>>,
     *     scheduledMapelsByKelas?: array<int, array<int, array{nipys: list<string>, owners: array<string, string>}>>,
     *     scoredMapelIdsByKelas?: array<int, list<int>>,
     *     mapelsById?: Collection<int, MataPelajaran>,
     *     pilihanEkskulIdsByKelas?: array<int, list<int>>,
     *     ekskulsById?: Collection<int, Ekstrakurikuler>,
     *     t2qByKelas?: array<int, array{count: int, nipys: list<string>, owners: array<string, string>}>,
     *     finalisasiRecords?: Collection<string, PenilaianFinalisasi>,
     *     catatanFilledCountByKelas?: array<int, int>,
     *     kenaikanFilledCountByKelas?: array<int, int>,
     *     titimangsaList?: Collection<int, Titimangsa>,
     *     auditLogs?: Collection<int, PenilaianFinalisasiLog>,
     *     unlockCountByFinalisasiId?: array<int, int>
     * }  $datasets
     * @param  array<string, mixed>|null  $unitContext
     * @return array<string, mixed>
     */
    public function assembleMonitoringPayload(
        TahunAjaran $ta,
        EloquentCollection $kelasList,
        string $periode,
        array $datasets,
        ?User $user = null,
        ?KalenderAkademik $raporEvent = null,
        ?Carbon $today = null,
        string $statusFilter = self::STATUS_ALL,
        ?int $effectiveDaysUntilRapor = null,
        ?array $unitContext = null
    ): array {
        $normPeriode = $this->normalizePeriode($periode);
        $periodeLabel = $this->finalisasiService->resolvePeriodeLabel($normPeriode);
        $isSemesterDua = KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($ta);
        $requiresKenaikan = $normPeriode === PeriodeTp::PERIODE_SEMESTER && $isSemesterDua;
        $today = ($today ?? Carbon::now('Asia/Jakarta'))->copy()->startOfDay();

        $anggotaIdsByKelas = $datasets['anggotaIdsByKelas'] ?? [];
        $scheduledMapelsByKelas = $datasets['scheduledMapelsByKelas'] ?? [];
        $scoredMapelIdsByKelas = $datasets['scoredMapelIdsByKelas'] ?? [];
        $mapelsById = $datasets['mapelsById'] ?? collect();
        $pilihanEkskulIdsByKelas = $datasets['pilihanEkskulIdsByKelas'] ?? [];
        $ekskulsById = $datasets['ekskulsById'] ?? collect();
        $t2qByKelas = $datasets['t2qByKelas'] ?? [];
        $finalisasiRecords = $datasets['finalisasiRecords'] ?? collect();
        $catatanFilledCountByKelas = $datasets['catatanFilledCountByKelas'] ?? [];
        $kenaikanFilledCountByKelas = $datasets['kenaikanFilledCountByKelas'] ?? [];
        $titimangsaList = $datasets['titimangsaList'] ?? collect();

        $isSuperAdmin = $user === null || $user->hasRole('super admin');
        $isAdminUnit = $user !== null && ! $isSuperAdmin && $user->hasRole('admin unit');
        $allowedJenjangs = $unitContext['allowedJenjangs'] ?? [];

        $rows = [];
        $ownerBuckets = [];

        $totalFinalisasiAll = 0;
        $totalFinalizedAll = 0;
        $totalPendingAll = 0;
        $fullyReadyCount = 0;
        $finalisasiReadyCount = 0;
        $titimangsaReadyCount = 0;

        $pendingByCategory = [
            PenilaianFinalisasi::JENIS_MAPEL => 0,
            PenilaianFinalisasi::JENIS_EKSKUL_WAJIB => 0,
            PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN => 0,
            PenilaianFinalisasi::JENIS_T2Q => 0,
            PenilaianFinalisasi::JENIS_PRESENSI => 0,
        ];

        $categoryLabels = [
            PenilaianFinalisasi::JENIS_MAPEL => 'Mata Pelajaran',
            PenilaianFinalisasi::JENIS_EKSKUL_WAJIB => 'Ekskul Wajib',
            PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN => 'Ekskul Pilihan',
            PenilaianFinalisasi::JENIS_T2Q => 'Program T2Q',
            PenilaianFinalisasi::JENIS_PRESENSI => 'Presensi Siswa',
        ];

        $taId = (int) $ta->id;
        $taSqid = Sqid::encodeFor(TahunAjaran::class, $taId);

        foreach ($kelasList as $kelas) {
            $kelasId = (int) $kelas->id;
            $jenjangUpper = strtoupper(trim((string) $kelas->jenjang_kelas));
            $isSd = $jenjangUpper === Kkm::TARGET_UNIT;
            $studentCount = count($anggotaIdsByKelas[$kelasId] ?? []);
            $kelasSqid = Sqid::encodeFor(Kelas::class, $kelasId);

            $schoolLabel = $kelas->relationLoaded('sekolah') && $kelas->sekolah !== null
                ? ($kelas->sekolah->kode_unit ?: $kelas->sekolah->nama_sekolah)
                : ($jenjangUpper !== '' ? $jenjangUpper : '-');

            $waliNames = array_values(array_filter([
                $kelas->relationLoaded('waliKelas') ? $kelas->waliKelas?->nama_gelar : null,
                $kelas->relationLoaded('pendamping') ? $kelas->pendamping?->nama_gelar : null,
            ]));
            $waliOwnerLabel = $waliNames !== [] ? implode(' / ', $waliNames) : 'Wali Kelas belum diatur';
            $waliNipy = trim((string) ($kelas->karyawan_nipy ?? ''));

            $canManageClassComponents = $isSuperAdmin || $isAdminUnit;

            // 1. Komponen Mapel (khusus SD)
            $mapelComponents = [];
            $mapelFinalCount = 0;
            $hasMapelPlaceholder = false;
            if ($isSd) {
                $scheduledMap = $scheduledMapelsByKelas[$kelasId] ?? [];
                $scoredIds = $scoredMapelIdsByKelas[$kelasId] ?? [];
                $requiredIds = array_values(array_unique(array_merge(array_keys($scheduledMap), $scoredIds)));

                $requiredMapels = collect($requiredIds)
                    ->map(static fn (int $id) => $mapelsById->get($id))
                    ->filter(static fn ($mp): bool => $mp instanceof MataPelajaran)
                    ->sortBy([['urutan', 'asc'], ['nama_mata_pelajaran', 'asc']])
                    ->values();

                if ($requiredMapels->isEmpty()) {
                    $hasMapelPlaceholder = true;
                    $mapelComponents[] = [
                        'scope_key' => null,
                        'jenis_komponen' => PenilaianFinalisasi::JENIS_MAPEL,
                        'jenis_label' => 'Mata Pelajaran',
                        'nama' => 'Belum ada mapel dijadwalkan / dinilai',
                        'owner_label' => 'Admin / Jadwal Pelajaran',
                        'owner_nipys' => [],
                        'is_owned_by_user' => false,
                        'is_final' => false,
                        'tahun_ajaran_id' => $taId,
                        'tahun_ajaran_sqid' => $taSqid,
                        'kelas_id' => $kelasId,
                        'kelas_sqid' => $kelasSqid,
                        'mata_pelajaran_id' => null,
                        'mapel_sqid' => '',
                        'ekstrakurikuler_id' => null,
                        'ekskul_sqid' => '',
                        'periode' => $normPeriode,
                        'is_placeholder' => true,
                    ];
                } else {
                    foreach ($requiredMapels as $mp) {
                        $mpId = (int) $mp->id;
                        $scopeKey = $this->finalisasiService->buildScopeKey(
                            $taId,
                            PenilaianFinalisasi::JENIS_MAPEL,
                            $kelasId,
                            $mpId,
                            null,
                            $normPeriode
                        );
                        /** @var PenilaianFinalisasi|null $rec */
                        $rec = $finalisasiRecords->get($scopeKey);
                        $isFinal = $rec?->isFinal() ?? false;
                        if ($isFinal) {
                            $mapelFinalCount++;
                        }

                        $schedInfo = $scheduledMap[$mpId] ?? ['nipys' => [], 'owners' => []];
                        $owners = array_values($schedInfo['owners'] ?? []);
                        $ownerLabel = $owners !== [] ? implode(', ', $owners) : 'Guru Mapel belum dijadwalkan';

                        $comp = [
                            'scope_key' => $scopeKey,
                            'jenis_komponen' => PenilaianFinalisasi::JENIS_MAPEL,
                            'jenis_label' => 'Mata Pelajaran',
                            'nama' => '['.($mp->singkatan ?: 'MP').'] '.$mp->nama_mata_pelajaran,
                            'owner_label' => $ownerLabel,
                            'owner_nipys' => $schedInfo['nipys'] ?? [],
                            'is_owned_by_user' => $canManageClassComponents,
                            'is_final' => $isFinal,
                            'finalized_by_name' => $rec?->finalized_by_name,
                            'tahun_ajaran_id' => $taId,
                            'tahun_ajaran_sqid' => $taSqid,
                            'kelas_id' => $kelasId,
                            'kelas_sqid' => $kelasSqid,
                            'mata_pelajaran_id' => $mpId,
                            'mapel_sqid' => Sqid::encodeFor(MataPelajaran::class, $mpId),
                            'ekstrakurikuler_id' => null,
                            'ekskul_sqid' => '',
                            'periode' => $normPeriode,
                            'is_placeholder' => false,
                        ];

                        $mapelComponents[] = $comp;

                        if (! $isFinal) {
                            $pendingByCategory[PenilaianFinalisasi::JENIS_MAPEL]++;
                            $this->appendOwnerTask($ownerBuckets, $comp, $kelas, $schedInfo['owners'] ?? []);
                        }
                    }
                }
            }

            // 2. Ekskul Wajib (Pramuka)
            $wajibKey = $this->finalisasiService->buildScopeKey(
                $taId,
                PenilaianFinalisasi::JENIS_EKSKUL_WAJIB,
                $kelasId,
                null,
                null,
                $normPeriode
            );
            /** @var PenilaianFinalisasi|null $wajibRec */
            $wajibRec = $finalisasiRecords->get($wajibKey);
            $wajibIsFinal = $wajibRec?->isFinal() ?? false;
            $wajibComp = [
                'scope_key' => $wajibKey,
                'jenis_komponen' => PenilaianFinalisasi::JENIS_EKSKUL_WAJIB,
                'jenis_label' => 'Ekskul Wajib',
                'nama' => 'Pramuka (Wajib)',
                'owner_label' => $waliOwnerLabel,
                'owner_nipys' => $waliNipy !== '' ? [$waliNipy] : [],
                'is_owned_by_user' => $canManageClassComponents,
                'is_final' => $wajibIsFinal,
                'finalized_by_name' => $wajibRec?->finalized_by_name,
                'tahun_ajaran_id' => $taId,
                'tahun_ajaran_sqid' => $taSqid,
                'kelas_id' => $kelasId,
                'kelas_sqid' => $kelasSqid,
                'mata_pelajaran_id' => null,
                'mapel_sqid' => '',
                'ekstrakurikuler_id' => null,
                'ekskul_sqid' => '',
                'periode' => $normPeriode,
                'is_placeholder' => false,
            ];
            if (! $wajibIsFinal) {
                $pendingByCategory[PenilaianFinalisasi::JENIS_EKSKUL_WAJIB]++;
                $this->appendOwnerTask($ownerBuckets, $wajibComp, $kelas, $this->buildSingleOwnerMap($waliNipy, $waliOwnerLabel));
            }

            // 3. Ekskul Pilihan
            $ekskulPilihanComponents = [];
            $ekskulPilihanFinalCount = 0;
            foreach ($pilihanEkskulIdsByKelas[$kelasId] ?? [] as $eksId) {
                /** @var Ekstrakurikuler|null $eks */
                $eks = $ekskulsById->get((int) $eksId);
                if (! $eks instanceof Ekstrakurikuler) {
                    continue;
                }

                $eksKey = $this->finalisasiService->buildScopeKey(
                    $taId,
                    PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN,
                    null,
                    null,
                    (int) $eks->id,
                    $normPeriode
                );
                /** @var PenilaianFinalisasi|null $eksRec */
                $eksRec = $finalisasiRecords->get($eksKey);
                $eksIsFinal = $eksRec?->isFinal() ?? false;
                if ($eksIsFinal) {
                    $ekskulPilihanFinalCount++;
                }

                $pembinaNipy = trim((string) ($eks->karyawan_nipy ?? ''));
                $pembinaName = $eks->relationLoaded('pembina') && $eks->pembina !== null
                    ? $eks->pembina->nama_gelar
                    : ($pembinaNipy !== '' ? $pembinaNipy : 'Pembina belum ditentukan');

                $canManageEkskul = $isSuperAdmin || (
                    $isAdminUnit
                    && in_array(strtoupper(trim((string) ($eks->unit ?? ''))), $allowedJenjangs, true)
                );

                $eksComp = [
                    'scope_key' => $eksKey,
                    'jenis_komponen' => PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN,
                    'jenis_label' => 'Ekskul Pilihan',
                    'nama' => $eks->nama_ekstrakurikuler,
                    'owner_label' => $pembinaName,
                    'owner_nipys' => $pembinaNipy !== '' ? [$pembinaNipy] : [],
                    'is_owned_by_user' => $canManageEkskul,
                    'is_final' => $eksIsFinal,
                    'finalized_by_name' => $eksRec?->finalized_by_name,
                    'tahun_ajaran_id' => $taId,
                    'tahun_ajaran_sqid' => $taSqid,
                    'kelas_id' => null,
                    'kelas_sqid' => '',
                    'mata_pelajaran_id' => null,
                    'mapel_sqid' => '',
                    'ekstrakurikuler_id' => (int) $eks->id,
                    'ekskul_sqid' => Sqid::encodeFor(Ekstrakurikuler::class, (int) $eks->id),
                    'periode' => $normPeriode,
                    'is_placeholder' => false,
                ];

                $ekskulPilihanComponents[] = $eksComp;

                if (! $eksIsFinal) {
                    $pendingByCategory[PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN]++;
                    $this->appendOwnerTask($ownerBuckets, $eksComp, $kelas, $this->buildSingleOwnerMap($pembinaNipy, $pembinaName));
                }
            }

            // 4. Program T2Q
            $t2qInfo = $t2qByKelas[$kelasId] ?? ['count' => 0, 'nipys' => [], 'owners' => []];
            $t2qComponents = [];
            $t2qIsFinal = true;
            $hasT2q = (int) ($t2qInfo['count'] ?? 0) > 0;
            if ($hasT2q) {
                $t2qKey = $this->finalisasiService->buildScopeKey(
                    $taId,
                    PenilaianFinalisasi::JENIS_T2Q,
                    $kelasId,
                    null,
                    null,
                    $normPeriode
                );
                /** @var PenilaianFinalisasi|null $t2qRec */
                $t2qRec = $finalisasiRecords->get($t2qKey);
                $t2qIsFinal = $t2qRec?->isFinal() ?? false;
                $t2qOwners = $t2qInfo['owners'] ?? [];
                $t2qOwnerLabel = $t2qOwners !== [] ? implode(', ', array_values($t2qOwners)) : 'Guru T2Q belum ditentukan';

                $t2qComp = [
                    'scope_key' => $t2qKey,
                    'jenis_komponen' => PenilaianFinalisasi::JENIS_T2Q,
                    'jenis_label' => 'Program T2Q',
                    'nama' => 'Program T2Q ('.$t2qInfo['count'].' peserta)',
                    'owner_label' => $t2qOwnerLabel,
                    'owner_nipys' => $t2qInfo['nipys'] ?? [],
                    'is_owned_by_user' => $canManageClassComponents,
                    'is_final' => $t2qIsFinal,
                    'finalized_by_name' => $t2qRec?->finalized_by_name,
                    'tahun_ajaran_id' => $taId,
                    'tahun_ajaran_sqid' => $taSqid,
                    'kelas_id' => $kelasId,
                    'kelas_sqid' => $kelasSqid,
                    'mata_pelajaran_id' => null,
                    'mapel_sqid' => '',
                    'ekstrakurikuler_id' => null,
                    'ekskul_sqid' => '',
                    'periode' => $normPeriode,
                    'is_placeholder' => false,
                ];
                $t2qComponents[] = $t2qComp;

                if (! $t2qIsFinal) {
                    $pendingByCategory[PenilaianFinalisasi::JENIS_T2Q]++;
                    $this->appendOwnerTask($ownerBuckets, $t2qComp, $kelas, $t2qOwners);
                }
            }

            // 5. Presensi
            $presensiKey = $this->finalisasiService->buildScopeKey(
                $taId,
                PenilaianFinalisasi::JENIS_PRESENSI,
                $kelasId,
                null,
                null,
                $normPeriode
            );
            /** @var PenilaianFinalisasi|null $presensiRec */
            $presensiRec = $finalisasiRecords->get($presensiKey);
            $presensiIsFinal = $presensiRec?->isFinal() ?? false;
            $presensiComp = [
                'scope_key' => $presensiKey,
                'jenis_komponen' => PenilaianFinalisasi::JENIS_PRESENSI,
                'jenis_label' => 'Presensi',
                'nama' => 'Ketidakhadiran & Presensi Siswa',
                'owner_label' => $waliOwnerLabel,
                'owner_nipys' => $waliNipy !== '' ? [$waliNipy] : [],
                'is_owned_by_user' => $canManageClassComponents,
                'is_final' => $presensiIsFinal,
                'finalized_by_name' => $presensiRec?->finalized_by_name,
                'tahun_ajaran_id' => $taId,
                'tahun_ajaran_sqid' => $taSqid,
                'kelas_id' => $kelasId,
                'kelas_sqid' => $kelasSqid,
                'mata_pelajaran_id' => null,
                'mapel_sqid' => '',
                'ekstrakurikuler_id' => null,
                'ekskul_sqid' => '',
                'periode' => $normPeriode,
                'is_placeholder' => false,
            ];
            if (! $presensiIsFinal) {
                $pendingByCategory[PenilaianFinalisasi::JENIS_PRESENSI]++;
                $this->appendOwnerTask($ownerBuckets, $presensiComp, $kelas, $this->buildSingleOwnerMap($waliNipy, $waliOwnerLabel));
            }

            $allComponents = array_merge(
                $mapelComponents,
                [$wajibComp],
                $ekskulPilihanComponents,
                $t2qComponents,
                [$presensiComp]
            );

            $finalisasiTotal = count($allComponents);
            $finalizedComponents = array_values(array_filter($allComponents, static fn (array $c): bool => $c['is_final'] === true));
            $pendingComponents = array_values(array_filter($allComponents, static fn (array $c): bool => $c['is_final'] !== true));
            $finalizedCount = count($finalizedComponents);
            $pendingCount = count($pendingComponents);
            $progressPct = $finalisasiTotal > 0 ? (int) round(($finalizedCount / $finalisasiTotal) * 100) : 0;

            $isFinalisasiReady = $finalisasiTotal > 0 && $pendingCount === 0;

            // 6. Kelengkapan Administrasi Wali Kelas & Titimangsa Unit
            $catatanFilled = (int) ($catatanFilledCountByKelas[$kelasId] ?? 0);
            $catatanComplete = $studentCount === 0 || $catatanFilled >= $studentCount;

            $kenaikanFilled = $requiresKenaikan ? (int) ($kenaikanFilledCountByKelas[$kelasId] ?? 0) : $studentCount;
            $kenaikanComplete = ! $requiresKenaikan || $studentCount === 0 || $kenaikanFilled >= $studentCount;

            $titimangsa = Titimangsa::resolveFromCollection(
                $titimangsaList,
                $taId,
                $jenjangUpper,
                (string) ($kelas->tingkatan_kelas ?? ''),
                $normPeriode,
                $kelas->akademik_master_sekolah_id !== null ? (int) $kelas->akademik_master_sekolah_id : null
            );
            $titimangsaComplete = $titimangsa instanceof Titimangsa;

            $adminGaps = [];
            if (! $catatanComplete) {
                $adminGaps[] = "Catatan Wali ({$catatanFilled}/{$studentCount} siswa)";
                $this->appendAdminTaskToOwner(
                    $ownerBuckets,
                    $waliNipy,
                    $waliOwnerLabel,
                    'Catatan Wali Kelas ('.$catatanFilled.'/'.$studentCount.' siswa)',
                    $kelas
                );
            }
            if ($requiresKenaikan && ! $kenaikanComplete) {
                $adminGaps[] = "Keputusan Kenaikan ({$kenaikanFilled}/{$studentCount} siswa)";
                $this->appendAdminTaskToOwner(
                    $ownerBuckets,
                    $waliNipy,
                    $waliOwnerLabel,
                    'Keputusan Kenaikan Kelas ('.$kenaikanFilled.'/'.$studentCount.' siswa)',
                    $kelas
                );
            }
            if (! $titimangsaComplete) {
                $adminGaps[] = 'Titimangsa Rapor Unit belum diatur';
            }

            $isPelengkapReady = $catatanComplete && $kenaikanComplete && $titimangsaComplete;
            $isFullyReady = $isFinalisasiReady && $isPelengkapReady;

            $statusCode = $isFullyReady
                ? 'ready'
                : ($isFinalisasiReady ? 'print_only' : 'pending');

            $totalFinalisasiAll += $finalisasiTotal;
            $totalFinalizedAll += $finalizedCount;
            $totalPendingAll += $pendingCount;
            if ($isFullyReady) {
                $fullyReadyCount++;
            }
            if ($isFinalisasiReady) {
                $finalisasiReadyCount++;
            }
            if ($titimangsaComplete) {
                $titimangsaReadyCount++;
            }

            $ekskulTotal = 1 + count($ekskulPilihanComponents);
            $ekskulFinal = ($wajibIsFinal ? 1 : 0) + $ekskulPilihanFinalCount;

            $rows[] = [
                'kelas' => $kelas,
                'kelas_id' => $kelasId,
                'kelas_sqid' => $kelasSqid,
                'school_label' => $schoolLabel,
                'jenjang' => $jenjangUpper,
                'is_sd' => $isSd,
                'wali_label' => $waliOwnerLabel,
                'student_count' => $studentCount,
                'mapel_summary' => [
                    'applicable' => $isSd,
                    'final' => $mapelFinalCount,
                    'total' => $isSd ? ($hasMapelPlaceholder ? 0 : count($mapelComponents)) : 0,
                    'has_placeholder' => $hasMapelPlaceholder,
                    'is_complete' => ! $isSd || (! $hasMapelPlaceholder && $mapelFinalCount === count($mapelComponents)),
                ],
                't2q_summary' => [
                    'applicable' => $hasT2q,
                    'is_final' => $t2qIsFinal,
                    'peserta_count' => (int) ($t2qInfo['count'] ?? 0),
                ],
                'ekskul_summary' => [
                    'final' => $ekskulFinal,
                    'total' => $ekskulTotal,
                    'is_complete' => $ekskulFinal === $ekskulTotal,
                ],
                'presensi_summary' => [
                    'is_final' => $presensiIsFinal,
                ],
                'catatan_wali' => [
                    'filled' => $catatanFilled,
                    'total' => $studentCount,
                    'is_complete' => $catatanComplete,
                ],
                'kenaikan_kelas' => [
                    'applicable' => $requiresKenaikan,
                    'filled' => $kenaikanFilled,
                    'total' => $studentCount,
                    'is_complete' => $kenaikanComplete,
                ],
                'titimangsa' => $titimangsa,
                'titimangsa_complete' => $titimangsaComplete,
                'admin_gaps' => $adminGaps,
                'finalisasi_total' => $finalisasiTotal,
                'finalisasi_final' => $finalizedCount,
                'finalisasi_pending' => $pendingCount,
                'progress_pct' => $progressPct,
                'is_finalisasi_ready' => $isFinalisasiReady,
                'is_pelengkap_ready' => $isPelengkapReady,
                'is_fully_ready' => $isFullyReady,
                'status_code' => $statusCode,
                'components' => $allComponents,
                'pending_components' => $pendingComponents,
                'rapor_route' => route('penilaian-rapor.index', Sqid::encodeQueryParams([
                    'tahun_ajaran_id' => $taId,
                    'kelas_id' => $kelasId,
                    'periode' => $normPeriode,
                ])),
                'rapor_pdf_route' => route('penilaian-rapor.nilai.kelas', [
                    'kelas' => $kelas,
                    'periode' => $normPeriode,
                ]),
                'leger_route' => route('penilaian-leger.index', Sqid::encodeQueryParams([
                    'tahun_ajaran_id' => $taId,
                    'kelas_id' => $kelasId,
                    'periode' => $normPeriode,
                ])),
                'search_haystack' => mb_strtolower(implode(' ', array_filter([
                    $kelas->nama_kelas,
                    $schoolLabel,
                    $jenjangUpper,
                    $waliOwnerLabel,
                ]))),
            ];
        }

        $ownerList = $this->finalizeOwnerBuckets($ownerBuckets, $periodeLabel);
        $normalizedFilter = $this->normalizeStatusFilter($statusFilter);
        $filteredRows = array_values(array_filter($rows, static function (array $row) use ($normalizedFilter): bool {
            return match ($normalizedFilter) {
                self::STATUS_READY => $row['is_fully_ready'] === true,
                self::STATUS_PENDING => $row['is_fully_ready'] !== true,
                default => true,
            };
        }));

        $totalClasses = count($rows);
        $avgProgress = $totalFinalisasiAll > 0
            ? (int) round(($totalFinalizedAll / $totalFinalisasiAll) * 100)
            : 0;

        $topCategoryKey = null;
        $topCategoryCount = 0;
        foreach ($pendingByCategory as $catKey => $cnt) {
            if ($cnt > $topCategoryCount) {
                $topCategoryCount = $cnt;
                $topCategoryKey = $catKey;
            }
        }
        $topBottleneckLabel = $topCategoryKey !== null && $topCategoryCount > 0
            ? $categoryLabels[$topCategoryKey].' ('.$topCategoryCount.' Draft)'
            : 'Semua komponen telah final';

        $raporCountdown = $this->buildRaporCountdown($raporEvent, $today, $effectiveDaysUntilRapor);
        $auditData = $this->buildAuditLogData(
            $datasets['auditLogs'] ?? collect(),
            $datasets['unlockCountByFinalisasiId'] ?? []
        );

        return [
            'rows' => $filteredRows,
            'allRowsCount' => $totalClasses,
            'pendingByOwner' => $ownerList,
            'auditLogs' => $auditData['entries'],
            'auditSummary' => $auditData['summary'],
            'bulkWaMessage' => $this->buildBulkReminderMessage($ownerList, $periodeLabel),
            'periode' => $normPeriode,
            'periodeLabel' => $periodeLabel,
            'isSemesterDua' => $isSemesterDua,
            'requiresKenaikan' => $requiresKenaikan,
            'raporCountdown' => $raporCountdown,
            'summary' => [
                'total_classes' => $totalClasses,
                'fully_ready_count' => $fullyReadyCount,
                'finalisasi_ready_count' => $finalisasiReadyCount,
                'pending_classes_count' => max(0, $totalClasses - $fullyReadyCount),
                'avg_progress_pct' => $avgProgress,
                'total_components' => $totalFinalisasiAll,
                'total_finalized' => $totalFinalizedAll,
                'total_pending' => $totalPendingAll,
                'pending_by_category' => $pendingByCategory,
                'top_bottleneck_label' => $topBottleneckLabel,
                'top_bottleneck_count' => $topCategoryCount,
                'titimangsa_ready_classes' => $titimangsaReadyCount,
                'titimangsa_missing_classes' => max(0, $totalClasses - $titimangsaReadyCount),
                'pending_owners_count' => count($ownerList),
            ],
        ];
    }

    /**
     * Memuat seluruh dataset penilaian & kelengkapan kelas dalam batch konstan tanpa query berulang.
     *
     * @param  EloquentCollection<int, Kelas>  $kelasList
     * @return array<string, mixed>
     */
    private function preloadDatasetsForClasses(TahunAjaran $ta, EloquentCollection $kelasList, string $periode): array
    {
        if ($kelasList->isEmpty()) {
            return [];
        }

        $taId = (int) $ta->id;
        $normPeriode = $this->normalizePeriode($periode);
        $kelasIds = $kelasList->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $sdKelasIds = $kelasList
            ->filter(static fn (Kelas $k): bool => strtoupper(trim((string) $k->jenjang_kelas)) === Kkm::TARGET_UNIT)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        // 1. Anggota Kelas (pemetaan siswa -> kelas)
        $anggotaRows = AnggotaKelas::query()
            ->select(['id', 'akademik_master_kelas_id'])
            ->whereIn('akademik_master_kelas_id', $kelasIds)
            ->get();

        $anggotaIdsByKelas = [];
        $kelasIdByAnggotaId = [];
        foreach ($anggotaRows as $row) {
            $kId = (int) $row->akademik_master_kelas_id;
            $aId = (int) $row->id;
            $anggotaIdsByKelas[$kId][] = $aId;
            $kelasIdByAnggotaId[$aId] = $kId;
        }
        $allAnggotaIds = array_keys($kelasIdByAnggotaId);

        // 2. Jadwal & RekapMapel (khusus SD)
        $scheduledMapelsByKelas = [];
        $scoredMapelIdsByKelas = [];
        $mapelsById = collect();

        if ($sdKelasIds !== []) {
            $jadwalRows = JadwalPelajaran::query()
                ->select(['akademik_master_kelas_id', 'akademik_pelajaran_mata_pelajaran_id', 'karyawan_nipy'])
                ->with(['guru:nipy,nama_lengkap,gelar'])
                ->where('akademik_master_tahun_ajaran_id', $taId)
                ->whereIn('akademik_master_kelas_id', $sdKelasIds)
                ->where('status', true)
                ->get();

            foreach ($jadwalRows as $row) {
                $kId = (int) $row->akademik_master_kelas_id;
                $mId = (int) $row->akademik_pelajaran_mata_pelajaran_id;
                if ($mId <= 0) {
                    continue;
                }
                if (! isset($scheduledMapelsByKelas[$kId][$mId])) {
                    $scheduledMapelsByKelas[$kId][$mId] = ['nipys' => [], 'owners' => []];
                }
                $nipy = trim((string) $row->karyawan_nipy);
                if ($nipy !== '') {
                    if (! in_array($nipy, $scheduledMapelsByKelas[$kId][$mId]['nipys'], true)) {
                        $scheduledMapelsByKelas[$kId][$mId]['nipys'][] = $nipy;
                    }
                    $scheduledMapelsByKelas[$kId][$mId]['owners'][$nipy] = $row->guru?->nama_gelar ?? $nipy;
                }
            }

            $sdAnggotaIds = [];
            foreach ($sdKelasIds as $kId) {
                foreach ($anggotaIdsByKelas[$kId] ?? [] as $aId) {
                    $sdAnggotaIds[] = $aId;
                }
            }

            if ($sdAnggotaIds !== []) {
                $rekapPairs = RekapMapel::query()
                    ->select(['anggota_kelas_id', 'akademik_pelajaran_mata_pelajaran_id'])
                    ->where('akademik_master_tahun_ajaran_id', $taId)
                    ->whereIn('anggota_kelas_id', $sdAnggotaIds)
                    ->where('periode', $normPeriode)
                    ->whereNotNull('nilai_akhir_rapor')
                    ->distinct()
                    ->get();

                foreach ($rekapPairs as $pair) {
                    $kId = $kelasIdByAnggotaId[(int) $pair->anggota_kelas_id] ?? null;
                    $mId = (int) $pair->akademik_pelajaran_mata_pelajaran_id;
                    if ($kId !== null && $mId > 0) {
                        $scoredMapelIdsByKelas[$kId][$mId] = $mId;
                    }
                }
                foreach ($scoredMapelIdsByKelas as $kId => $map) {
                    $scoredMapelIdsByKelas[$kId] = array_values($map);
                }
            }

            $mapelsById = MataPelajaran::query()
                ->select(['id', 'singkatan', 'nama_mata_pelajaran', 'urutan'])
                ->where('unit', Kkm::TARGET_UNIT)
                ->where('status', true)
                ->ordered()
                ->get()
                ->keyBy('id');
        }

        // 3. Ekskul Pilihan per kelas
        $pilihanEkskulIdsByKelas = [];
        $ekskulsById = collect();
        $allPilihanEkskulIds = [];

        if ($allAnggotaIds !== []) {
            $anggotaEksRows = AnggotaEkstrakurikuler::query()
                ->select(['anggota_kelas_id', 'akademik_master_ekstrakuler_id'])
                ->whereIn('anggota_kelas_id', $allAnggotaIds)
                ->get();

            $ekskulIdsFound = [];
            foreach ($anggotaEksRows as $row) {
                $kId = $kelasIdByAnggotaId[(int) $row->anggota_kelas_id] ?? null;
                $eId = (int) $row->akademik_master_ekstrakuler_id;
                if ($kId !== null && $eId > 0) {
                    $pilihanEkskulIdsByKelas[$kId][$eId] = $eId;
                    $ekskulIdsFound[$eId] = $eId;
                }
            }

            if ($ekskulIdsFound !== []) {
                $ekskulsById = Ekstrakurikuler::query()
                    ->select(['id', 'nama_ekstrakurikuler', 'karyawan_nipy', 'sifat', 'unit'])
                    ->with(['pembina:nipy,nama_lengkap,gelar'])
                    ->whereIn('id', array_values($ekskulIdsFound))
                    ->where('sifat', '!=', Ekstrakurikuler::SIFAT_WAJIB)
                    ->orderBy('nama_ekstrakurikuler')
                    ->get()
                    ->keyBy('id');

                $allPilihanEkskulIds = $ekskulsById->keys()->map(static fn ($id): int => (int) $id)->values()->all();

                foreach ($pilihanEkskulIdsByKelas as $kId => $map) {
                    $pilihanEkskulIdsByKelas[$kId] = array_values(array_filter(
                        $map,
                        static fn (int $eId): bool => $ekskulsById->has($eId)
                    ));
                }
            }
        }

        // 4. Program T2Q per kelas
        $t2qByKelas = [];
        if ($allAnggotaIds !== []) {
            $t2qRows = AnggotaT2q::query()
                ->select(['id', 'anggota_kelas_id', 'karyawan_nipy'])
                ->with(['guruT2q:nipy,nama_lengkap,gelar'])
                ->whereIn('anggota_kelas_id', $allAnggotaIds)
                ->get();

            foreach ($t2qRows as $row) {
                $kId = $kelasIdByAnggotaId[(int) $row->anggota_kelas_id] ?? null;
                if ($kId === null) {
                    continue;
                }
                if (! isset($t2qByKelas[$kId])) {
                    $t2qByKelas[$kId] = ['count' => 0, 'nipys' => [], 'owners' => []];
                }
                $t2qByKelas[$kId]['count']++;
                $nipy = trim((string) $row->karyawan_nipy);
                if ($nipy !== '') {
                    if (! in_array($nipy, $t2qByKelas[$kId]['nipys'], true)) {
                        $t2qByKelas[$kId]['nipys'][] = $nipy;
                    }
                    $t2qByKelas[$kId]['owners'][$nipy] = $row->guruT2q?->nama_gelar ?? $nipy;
                }
            }
        }

        // 5. Batch-load PenilaianFinalisasi
        $finalisasiRecords = PenilaianFinalisasi::query()
            ->where('akademik_master_tahun_ajaran_id', $taId)
            ->where('periode', $normPeriode)
            ->where(function (Builder $query) use ($kelasIds, $allPilihanEkskulIds): void {
                $query->whereIn('akademik_master_kelas_id', $kelasIds);
                if ($allPilihanEkskulIds !== []) {
                    $query->orWhere(function (Builder $sub) use ($allPilihanEkskulIds): void {
                        $sub->where('jenis_komponen', PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN)
                            ->whereIn('akademik_master_ekstrakuler_id', $allPilihanEkskulIds);
                    });
                }
            })
            ->get()
            ->keyBy('scope_key');

        // 6. Catatan Wali Kelas terisi per kelas
        $catatanFilledCountByKelas = [];
        if ($allAnggotaIds !== [] && Schema::hasTable('akademik_rapor_catatan_wali')) {
            $catatanIds = CatatanRaporWali::query()
                ->whereIn('anggota_kelas_id', $allAnggotaIds)
                ->where('periode', $normPeriode)
                ->whereNotNull('catatan')
                ->whereRaw("TRIM(catatan) != ''")
                ->distinct()
                ->pluck('anggota_kelas_id');

            foreach ($catatanIds as $aId) {
                $kId = $kelasIdByAnggotaId[(int) $aId] ?? null;
                if ($kId !== null) {
                    $catatanFilledCountByKelas[$kId] = ($catatanFilledCountByKelas[$kId] ?? 0) + 1;
                }
            }
        }

        // 7. Keputusan Kenaikan Kelas (Semester 2 / Genap)
        $kenaikanFilledCountByKelas = [];
        $isSemesterDua = KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($ta);
        if (
            $isSemesterDua
            && $normPeriode === PeriodeTp::PERIODE_SEMESTER
            && $allAnggotaIds !== []
            && Schema::hasTable('akademik_rapor_keputusan_kenaikan_kelas')
        ) {
            $keputusanRows = KeputusanKenaikanKelas::query()
                ->select(['akademik_master_kelas_id', 'anggota_kelas_id'])
                ->where('akademik_master_tahun_ajaran_id', $taId)
                ->whereIn('akademik_master_kelas_id', $kelasIds)
                ->get();

            $seenByKelas = [];
            foreach ($keputusanRows as $row) {
                $kId = (int) $row->akademik_master_kelas_id;
                $aId = (int) $row->anggota_kelas_id;
                $seenByKelas[$kId][$aId] = true;
            }
            foreach ($seenByKelas as $kId => $map) {
                $kenaikanFilledCountByKelas[$kId] = count($map);
            }
        }

        // 8. Titimangsa Unit
        $titimangsaList = Titimangsa::query()
            ->with(['kepalaSekolah:nipy,nama_lengkap,gelar'])
            ->where('akademik_master_tahun_ajaran_id', $taId)
            ->where('periode', $normPeriode)
            ->where('status', true)
            ->get();

        // 9. Audit Log Finalisasi & Buka Kunci (batch query anti-N+1)
        $auditLogs = collect();
        $unlockCountByFinalisasiId = [];
        if (Schema::hasTable('akademik_penilaian_finalisasi_logs')) {
            $scopeClosure = static function (Builder $query) use ($kelasIds, $allPilihanEkskulIds): void {
                $query->whereIn('akademik_master_kelas_id', $kelasIds);
                if ($allPilihanEkskulIds !== []) {
                    $query->orWhere(static function (Builder $sub) use ($allPilihanEkskulIds): void {
                        $sub->where('jenis_komponen', PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN)
                            ->whereIn('akademik_master_ekstrakuler_id', $allPilihanEkskulIds);
                    });
                }
            };

            $auditLogs = PenilaianFinalisasiLog::query()
                ->withAuditRelations()
                ->where('akademik_master_tahun_ajaran_id', $taId)
                ->where('periode', $normPeriode)
                ->where($scopeClosure)
                ->latestFirst()
                ->limit(200)
                ->get();

            $unlockCountByFinalisasiId = PenilaianFinalisasiLog::query()
                ->selectRaw('penilaian_finalisasi_id, COUNT(*) as total_unlock')
                ->where('akademik_master_tahun_ajaran_id', $taId)
                ->where('periode', $normPeriode)
                ->where('action', PenilaianFinalisasiLog::ACTION_UNLOCK)
                ->where($scopeClosure)
                ->groupBy('penilaian_finalisasi_id')
                ->pluck('total_unlock', 'penilaian_finalisasi_id')
                ->map(static fn ($cnt): int => (int) $cnt)
                ->all();
        }

        return [
            'anggotaIdsByKelas' => $anggotaIdsByKelas,
            'scheduledMapelsByKelas' => $scheduledMapelsByKelas,
            'scoredMapelIdsByKelas' => $scoredMapelIdsByKelas,
            'mapelsById' => $mapelsById,
            'pilihanEkskulIdsByKelas' => $pilihanEkskulIdsByKelas,
            'ekskulsById' => $ekskulsById,
            't2qByKelas' => $t2qByKelas,
            'finalisasiRecords' => $finalisasiRecords,
            'catatanFilledCountByKelas' => $catatanFilledCountByKelas,
            'kenaikanFilledCountByKelas' => $kenaikanFilledCountByKelas,
            'titimangsaList' => $titimangsaList,
            'auditLogs' => $auditLogs,
            'unlockCountByFinalisasiId' => $unlockCountByFinalisasiId,
        ];
    }

    /**
     * Mencari jadwal pembagian rapor terdekat dari Kalender Akademik.
     */
    private function resolveUpcomingRaporEvent(TahunAjaran $ta, User $user, Carbon $today): ?KalenderAkademik
    {
        try {
            if (! Schema::hasTable('akademik_kalender_akademik')) {
                return null;
            }

            $events = $this->kalenderService->getUpcomingForDashboard(
                (int) $ta->id,
                $today,
                $user,
                null,
                null,
                15,
                true
            );

            $raporEvents = $events->filter(
                static fn (KalenderAkademik $ev): bool => $ev->kategori === KalenderAkademik::KATEGORI_RAPOR
            );

            $upcoming = $raporEvents->first(static fn (KalenderAkademik $ev): bool => $ev->tanggal_mulai !== null
                && ($ev->tanggal_selesai ?? $ev->tanggal_mulai)->gte($today));

            return $upcoming instanceof KalenderAkademik ? $upcoming : $raporEvents->first();
        } catch (\Throwable) {
            return null;
        }
    }

    private function computeEffectiveDaysUntilEvent(
        ?KalenderAkademik $event,
        TahunAjaran $ta,
        User $user,
        Carbon $today
    ): ?int {
        if (! $event instanceof KalenderAkademik || $event->tanggal_mulai === null) {
            return null;
        }

        $targetDate = $event->tanggal_mulai->copy()->startOfDay();
        if ($targetDate->lte($today)) {
            return 0;
        }

        $unitCtx = $this->unitScopeService->resolveContext($user);
        $sekolahId = $unitCtx['activeSekolahId'] ?? null;
        $jenjang = $unitCtx['activeJenjang'] ?? null;

        try {
            $holidayMap = $this->kalenderService->loadHolidayDatesMapForRange(
                $today,
                $targetDate,
                (int) $ta->id,
                is_int($sekolahId) && $sekolahId > 0 ? $sekolahId : null,
                is_string($jenjang) && $jenjang !== '__EMPTY__' ? $jenjang : null
            );

            return $this->kalenderService->countEffectiveWeekdaysBetween($today, $targetDate, $holidayMap);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRaporCountdown(?KalenderAkademik $event, Carbon $today, ?int $effectiveDays): array
    {
        if (! $event instanceof KalenderAkademik || $event->tanggal_mulai === null) {
            return [
                'event' => null,
                'days_remaining' => null,
                'effective_days' => null,
                'badge_label' => 'Belum dijadwalkan',
                'is_urgent' => false,
                'is_past' => false,
            ];
        }

        $targetStart = $event->tanggal_mulai->copy()->startOfDay();
        $daysDiff = (int) $today->diffInDays($targetStart, false);

        $badgeLabel = match (true) {
            $daysDiff === 0 => 'Hari Ini!',
            $daysDiff > 0 => 'H-'.$daysDiff,
            default => 'Sudah Lewat ('.abs($daysDiff).' hari)',
        };

        return [
            'event' => $event,
            'days_remaining' => $daysDiff,
            'effective_days' => $effectiveDays,
            'badge_label' => $badgeLabel,
            'is_urgent' => $daysDiff >= 0 && $daysDiff <= 7,
            'is_past' => $daysDiff < 0,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buildSingleOwnerMap(string $nipy, string $label): array
    {
        $key = $nipy !== '' ? $nipy : 'label:'.mb_strtolower(trim($label));

        return [$key => $label];
    }

    /**
     * @param  array<string, array<string, mixed>>  $buckets
     * @param  array<string, mixed>  $component
     * @param  array<string, string>  $ownersMap
     */
    private function appendOwnerTask(array &$buckets, array $component, Kelas $kelas, array $ownersMap): void
    {
        if ($ownersMap === []) {
            $ownersMap = ['unassigned:'.$component['jenis_komponen'] => $component['owner_label']];
        }

        $kelasName = (string) $kelas->nama_kelas;

        foreach ($ownersMap as $rawKey => $rawName) {
            $ownerKey = trim((string) $rawKey) !== '' ? trim((string) $rawKey) : 'label:'.mb_strtolower((string) $rawName);
            $ownerName = trim((string) $rawName) !== '' ? trim((string) $rawName) : 'Penanggung Jawab';

            if (! isset($buckets[$ownerKey])) {
                $buckets[$ownerKey] = [
                    'owner_key' => $ownerKey,
                    'owner_name' => $ownerName,
                    'items' => [],
                    'seen_keys' => [],
                    'admin_items' => [],
                    'class_names' => [],
                ];
            }

            $buckets[$ownerKey]['class_names'][$kelasName] = $kelasName;

            $dedupKey = (string) ($component['scope_key'] ?: ($component['jenis_komponen'].'|'.$kelas->id.'|'.$component['nama']));
            if (isset($buckets[$ownerKey]['seen_keys'][$dedupKey])) {
                // Jika ekskul pilihan dipakai oleh beberapa kelas sekaligus, gabungkan nama kelasnya
                $buckets[$ownerKey]['items'][$dedupKey]['kelas_names'][$kelasName] = $kelasName;

                continue;
            }

            $buckets[$ownerKey]['seen_keys'][$dedupKey] = true;
            $buckets[$ownerKey]['items'][$dedupKey] = [
                'jenis_label' => $component['jenis_label'],
                'nama' => $component['nama'],
                'kelas_names' => [$kelasName => $kelasName],
                'component' => $component,
            ];
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $buckets
     */
    private function appendAdminTaskToOwner(
        array &$buckets,
        string $nipy,
        string $ownerLabel,
        string $taskLabel,
        Kelas $kelas
    ): void {
        $ownerKey = $nipy !== '' ? $nipy : 'label:'.mb_strtolower(trim($ownerLabel));
        $ownerName = trim($ownerLabel) !== '' ? trim($ownerLabel) : 'Wali Kelas';
        $kelasName = (string) $kelas->nama_kelas;

        if (! isset($buckets[$ownerKey])) {
            $buckets[$ownerKey] = [
                'owner_key' => $ownerKey,
                'owner_name' => $ownerName,
                'items' => [],
                'seen_keys' => [],
                'admin_items' => [],
                'class_names' => [],
            ];
        }

        $buckets[$ownerKey]['class_names'][$kelasName] = $kelasName;
        $buckets[$ownerKey]['admin_items'][] = [
            'kelas_nama' => $kelasName,
            'label' => $taskLabel,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $buckets
     * @return list<array<string, mixed>>
     */
    private function finalizeOwnerBuckets(array $buckets, string $periodeLabel): array
    {
        $result = [];

        foreach ($buckets as $bucket) {
            $finalisasiItems = [];
            foreach ($bucket['items'] as $entry) {
                $kelasNames = array_values($entry['kelas_names']);
                $entry['kelas_label'] = implode(', ', $kelasNames);
                $finalisasiItems[] = $entry;
            }

            $adminItems = $bucket['admin_items'];
            $totalTasks = count($finalisasiItems) + count($adminItems);
            if ($totalTasks === 0) {
                continue;
            }

            $waLines = [
                "Assalamu'alaikum Bapak/Ibu {$bucket['owner_name']},",
                "Izin mengingatkan kelengkapan rapor periode {$periodeLabel} yang masih Draft/belum lengkap:",
            ];
            foreach ($finalisasiItems as $it) {
                $waLines[] = "• {$it['nama']} ({$it['kelas_label']}) — belum difinalkan";
            }
            foreach ($adminItems as $adm) {
                $waLines[] = "• {$adm['label']} (Kelas {$adm['kelas_nama']})";
            }
            $waLines[] = 'Mohon kesediaannya untuk segera melengkapi/memfinalkan ya. Jazakumullahu khairan.';

            $result[] = [
                'owner_key' => $bucket['owner_key'],
                'owner_name' => $bucket['owner_name'],
                'total_tasks' => $totalTasks,
                'finalisasi_items' => $finalisasiItems,
                'admin_items' => $adminItems,
                'class_names' => array_values($bucket['class_names']),
                'wa_message' => implode("\n", $waLines),
                'search_haystack' => mb_strtolower($bucket['owner_name'].' '.implode(' ', $bucket['class_names'])),
            ];
        }

        usort($result, static function (array $a, array $b): int {
            $cntCmp = $b['total_tasks'] <=> $a['total_tasks'];

            return $cntCmp !== 0 ? $cntCmp : strnatcasecmp($a['owner_name'], $b['owner_name']);
        });

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $ownerList
     */
    private function buildBulkReminderMessage(array $ownerList, string $periodeLabel): string
    {
        if ($ownerList === []) {
            return "Alhamdulillah, seluruh komponen rapor periode {$periodeLabel} telah Final dan lengkap.";
        }

        $lines = [
            "Assalamu'alaikum warahmatullahi wabarakatuh Bapak/Ibu Guru,",
            "Berikut rekap komponen rapor periode {$periodeLabel} yang masih perlu dilengkapi/difinalkan:",
            '',
        ];

        foreach ($ownerList as $owner) {
            $lines[] = "*{$owner['owner_name']}* ({$owner['total_tasks']} tugas):";
            foreach ($owner['finalisasi_items'] as $it) {
                $lines[] = "  - {$it['nama']} ({$it['kelas_label']})";
            }
            foreach ($owner['admin_items'] as $adm) {
                $lines[] = "  - {$adm['label']} (Kelas {$adm['kelas_nama']})";
            }
        }

        $lines[] = '';
        $lines[] = 'Mohon segera ditindaklanjuti sebelum jadwal cetak rapor. Terima kasih.';

        return implode("\n", $lines);
    }

    /**
     * @param  EloquentCollection<int, TahunAjaran>  $tahunAjaranOptions
     * @param  array<string, mixed>  $unitContext
     * @return array<string, mixed>
     */
    private function emptyPayload(
        EloquentCollection $tahunAjaranOptions,
        ?TahunAjaran $selectedTa,
        string $periode,
        string $jenjangFilter,
        string $statusFilter,
        array $unitContext
    ): array {
        $periodeLabel = $this->finalisasiService->resolvePeriodeLabel($periode);
        $jenjangOptions = ($unitContext['allowedJenjangs'] ?? []) !== []
            ? $unitContext['allowedJenjangs']
            : Titimangsa::JENJANG_OPTIONS;

        return [
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'selectedTahunAjaranId' => $selectedTa?->id,
            'selectedTahunAjaran' => $selectedTa,
            'periodeOptions' => PeriodeTp::PERIODE_OPTIONS,
            'statusOptions' => self::STATUS_OPTIONS,
            'jenjangOptions' => $jenjangOptions,
            'jenjangFilter' => $jenjangFilter,
            'statusFilter' => $statusFilter,
            'unitContext' => $unitContext,
            'canFilterJenjang' => (bool) ($unitContext['isAllUnitsMode'] ?? false),
            'rows' => [],
            'allRowsCount' => 0,
            'pendingByOwner' => [],
            'auditLogs' => [],
            'auditSummary' => [
                'total_events' => 0,
                'unlock_events_count' => 0,
                'finalize_events_count' => 0,
                'multi_unlock_count' => 0,
            ],
            'bulkWaMessage' => '',
            'periode' => $periode,
            'periodeLabel' => $periodeLabel,
            'isSemesterDua' => false,
            'requiresKenaikan' => false,
            'raporCountdown' => [
                'event' => null,
                'days_remaining' => null,
                'effective_days' => null,
                'badge_label' => 'Belum dijadwalkan',
                'is_urgent' => false,
                'is_past' => false,
            ],
            'summary' => [
                'total_classes' => 0,
                'fully_ready_count' => 0,
                'finalisasi_ready_count' => 0,
                'pending_classes_count' => 0,
                'avg_progress_pct' => 0,
                'total_components' => 0,
                'total_finalized' => 0,
                'total_pending' => 0,
                'pending_by_category' => [],
                'top_bottleneck_label' => 'Belum ada data kelas',
                'top_bottleneck_count' => 0,
                'titimangsa_ready_classes' => 0,
                'titimangsa_missing_classes' => 0,
                'pending_owners_count' => 0,
            ],
        ];
    }

    /**
     * Merakit daftar entri Audit Log finalisasi & buka kunci siap render beserta statistik ringkas (zero N+1).
     *
     * @param  Collection<int, PenilaianFinalisasiLog>  $logs
     * @param  array<int, int>  $unlockCountByFinalisasiId
     * @return array{
     *     entries: list<array<string, mixed>>,
     *     summary: array{total_events: int, unlock_events_count: int, finalize_events_count: int, multi_unlock_count: int}
     * }
     */
    private function buildAuditLogData(Collection $logs, array $unlockCountByFinalisasiId = []): array
    {
        if ($unlockCountByFinalisasiId === []) {
            foreach ($logs as $log) {
                if ($log->isUnlock()) {
                    $fid = (int) $log->penilaian_finalisasi_id;
                    $unlockCountByFinalisasiId[$fid] = ($unlockCountByFinalisasiId[$fid] ?? 0) + 1;
                }
            }
        }

        $entries = [];
        $unlockEventsCount = 0;
        $finalizeEventsCount = 0;

        foreach ($logs as $log) {
            $isUnlock = $log->isUnlock();
            if ($isUnlock) {
                $unlockEventsCount++;
            } else {
                $finalizeEventsCount++;
            }

            $kelas = $log->relationLoaded('kelas') ? $log->kelas : null;
            $ekskul = $log->relationLoaded('ekstrakurikuler') ? $log->ekstrakurikuler : null;
            $schoolLabel = $kelas?->relationLoaded('sekolah') && $kelas->sekolah !== null
                ? ($kelas->sekolah->kode_unit ?: $kelas->sekolah->nama_sekolah)
                : ($kelas !== null
                    ? strtoupper(trim((string) $kelas->jenjang_kelas))
                    : strtoupper(trim((string) ($ekskul?->unit ?? '-'))));

            $kelasLabel = $kelas !== null
                ? (string) $kelas->nama_kelas
                : ($log->jenis_komponen === PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN ? 'Ekskul Lintas Kelas' : '-');

            $komponenLabel = $log->komponen_label;
            $fid = (int) $log->penilaian_finalisasi_id;
            $unlockCount = $unlockCountByFinalisasiId[$fid] ?? 0;

            $entries[] = [
                'id' => (int) $log->id,
                'finalisasi_id' => $fid,
                'action' => (string) $log->action,
                'is_unlock' => $isUnlock,
                'action_label' => $isUnlock ? 'Buka Kunci' : 'Finalisasi',
                'jenis_label' => $log->jenis_label,
                'komponen_label' => $komponenLabel,
                'kelas_label' => $kelasLabel,
                'school_label' => $schoolLabel,
                'actor_name' => (string) ($log->actor_name ?: '-'),
                'actor_role_label' => (string) ($log->actor_role_label ?: 'Pengguna'),
                'reason' => $log->reason !== null && trim((string) $log->reason) !== '' ? trim((string) $log->reason) : null,
                'unlock_count' => $unlockCount,
                'created_at_formatted' => $log->created_at_formatted,
                'search_haystack' => mb_strtolower(implode(' ', array_filter([
                    $komponenLabel,
                    $log->jenis_label,
                    $kelasLabel,
                    $schoolLabel,
                    $log->actor_name,
                    $log->actor_role_label,
                    $log->reason,
                ]))),
            ];
        }

        $multiUnlockCount = count(array_filter(
            $unlockCountByFinalisasiId,
            static fn (int $count): bool => $count > 1
        ));

        return [
            'entries' => $entries,
            'summary' => [
                'total_events' => count($entries),
                'unlock_events_count' => $unlockEventsCount,
                'finalize_events_count' => $finalizeEventsCount,
                'multi_unlock_count' => $multiUnlockCount,
            ],
        ];
    }

    private function resolvePositiveInt(mixed $value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        $raw = trim((string) $value);
        if ($raw === '' || ! ctype_digit($raw)) {
            return null;
        }

        $intVal = (int) $raw;

        return $intVal > 0 ? $intVal : null;
    }
}
