<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaJemputan;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\AnggotaT2q;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Jemputan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\TargetCapaian;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\KkmPredikat;
use App\Models\Admin\TujuanPembelajaran\TujuanPembelajaran;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyalin setup operasional antar-semester dalam Tahun Ajaran yang sama secara DRY, idempoten, dan anti-N+1.
 */
class SemesterTransitionService
{
    public const int CHUNK_SIZE = 500;

    /**
     * Definisi modul salin setup semester (single source of truth untuk UI, validasi, preview, dan eksekusi).
     *
     * @var array<string, array{
     *     label: string,
     *     description: string,
     *     default: bool,
     *     group: string,
     *     requires: list<string>
     * }>
     */
    public const array MODULE_DEFINITIONS = [
        'kelas' => [
            'label' => 'Kelas & Wali / Pendamping',
            'description' => 'Menyalin daftar rombel, tingkatan, unit sekolah, wali kelas, dan guru pendamping.',
            'default' => true,
            'group' => 'Setup Utama',
            'requires' => [],
        ],
        'anggota_kelas' => [
            'label' => 'Daftar Siswa (Anggota Kelas)',
            'description' => 'Menyalin siswa berstatus Aktif ke kelas pasangannya (siswa lulus/pindah/keluar/nonaktif otomatis dilewati).',
            'default' => true,
            'group' => 'Setup Utama',
            'requires' => ['kelas'],
        ],
        'jadwal_pelajaran' => [
            'label' => 'Jadwal Pelajaran',
            'description' => 'Menyalin hari, jam pelajaran, mata pelajaran, ruang, dan guru pengampu per kelas.',
            'default' => true,
            'group' => 'Setup Utama',
            'requires' => ['kelas'],
        ],
        'kkm' => [
            'label' => 'KKM & Rentang Predikat (SD)',
            'description' => 'Menyalin nilai KKM, bobot TP/Sumatif/Ujian, serta rentang predikat per mapel & tingkat.',
            'default' => true,
            'group' => 'Setup Utama',
            'requires' => [],
        ],
        'ekstrakurikuler' => [
            'label' => 'Ekstrakurikuler & Peserta',
            'description' => 'Menyalin daftar ekskul dan pesertanya (nilai & predikat dikosongkan agar mulai baru di Semester 2).',
            'default' => true,
            'group' => 'Program Pendukung',
            'requires' => ['anggota_kelas'],
        ],
        'anggota_t2q' => [
            'label' => 'Kelompok / Halaqah T2Q',
            'description' => 'Menyalin pembagian siswa per guru pembimbing & tingkat T2Q.',
            'default' => true,
            'group' => 'Program Pendukung',
            'requires' => ['anggota_kelas'],
        ],
        'jemputan' => [
            'label' => 'Jemputan & Penumpang',
            'description' => 'Menyalin layanan jemputan, tarif, dan daftar anggotanya.',
            'default' => true,
            'group' => 'Program Pendukung',
            'requires' => ['anggota_kelas'],
        ],
        'target_capaian' => [
            'label' => 'Target Capaian T2Q',
            'description' => 'Opsional: target surat/jilid per semester biasanya berbeda, centang hanya jika ingin dijadikan template.',
            'default' => false,
            'group' => 'Opsional (Umumnya Berbeda per Semester)',
            'requires' => [],
        ],
        'tujuan_pembelajaran' => [
            'label' => 'Tujuan Pembelajaran (TP)',
            'description' => 'Opsional: materi TP biasanya berbeda tiap semester, centang hanya jika ingin disalin sebagai template.',
            'default' => false,
            'group' => 'Opsional (Umumnya Berbeda per Semester)',
            'requires' => [],
        ],
    ];

    public function __construct(
        protected ?TahunAjaranService $tahunAjaranService = null
    ) {
        $this->tahunAjaranService ??= new TahunAjaranService;
    }

    /**
     * Daftar key modul yang tercentang secara default untuk transisi Semester 1 -> Semester 2.
     *
     * @return list<string>
     */
    public static function defaultModuleKeys(): array
    {
        $defaults = [];
        foreach (self::MODULE_DEFINITIONS as $key => $meta) {
            if ($meta['default']) {
                $defaults[] = $key;
            }
        }

        return $defaults;
    }

    /**
     * Memuat opsi halaman transisi semester (daftar tahun ajaran, sekolah, dan saran pasangan Sem 1 -> Sem 2) tanpa N+1.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function getWorkspaceData(array $input = []): array
    {
        $tahunAjarans = TahunAjaran::query()
            ->orderedForDropdown()
            ->get();

        $sekolahOptions = Sekolah::query()
            ->select(['id', 'kode_unit', 'jenjang_kelas', 'nama_sekolah', 'status', 'urutan'])
            ->where('status', true)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        [$defaultSourceId, $defaultTargetId] = $this->resolveSuggestedPair($tahunAjarans, $input);

        return [
            'tahunAjarans' => $tahunAjarans,
            'sekolahOptions' => $sekolahOptions,
            'moduleDefinitions' => self::MODULE_DEFINITIONS,
            'defaultModules' => self::defaultModuleKeys(),
            'suggestedSourceId' => $defaultSourceId,
            'suggestedTargetId' => $defaultTargetId,
        ];
    }

    /**
     * Menghitung pratinjau (dry-run) jumlah baris yang akan disalin & dilewati tanpa mengubah database.
     *
     * @param  list<string>  $selectedModules
     * @return array<string, mixed>
     */
    public function preview(
        int $sourceTahunAjaranId,
        int $targetTahunAjaranId,
        array $selectedModules,
        ?int $sekolahId = null
    ): array {
        return $this->runPlan($sourceTahunAjaranId, $targetTahunAjaranId, $selectedModules, $sekolahId, false);
    }

    /**
     * Mengeksekusi penyalinan setup antar-semester secara atomik dalam transaksi tunggal (anti-N+1 & idempoten).
     *
     * @param  list<string>  $selectedModules
     * @return array<string, mixed>
     */
    public function execute(
        int $sourceTahunAjaranId,
        int $targetTahunAjaranId,
        array $selectedModules,
        ?int $sekolahId = null
    ): array {
        return DB::transaction(
            fn (): array => $this->runPlan($sourceTahunAjaranId, $targetTahunAjaranId, $selectedModules, $sekolahId, true)
        );
    }

    /**
     * Menjalankan perencanaan (dan eksekusi bila $execute = true) untuk seluruh modul dalam 1 pipeline terpusat.
     *
     * @param  list<string>  $selectedModules
     * @return array<string, mixed>
     */
    private function runPlan(
        int $sourceTahunAjaranId,
        int $targetTahunAjaranId,
        array $selectedModules,
        ?int $sekolahId,
        bool $execute
    ): array {
        [$sourceTa, $targetTa, $selectedSekolah, $enabled] = $this->validateInputs(
            $sourceTahunAjaranId,
            $targetTahunAjaranId,
            $selectedModules,
            $sekolahId
        );

        $now = now();
        $results = [];
        $warnings = [];

        // 1. KELAS + Mapping sourceKelasId -> targetKelasRef
        [$kelasSummary, $sourceKelas, $kelasRefMap] = $this->handleKelas(
            $sourceTa,
            $targetTa,
            $selectedSekolah,
            $enabled['kelas'],
            $execute,
            $now
        );
        if ($enabled['kelas']) {
            $results['kelas'] = $kelasSummary;
        }

        // 2. ANGGOTA KELAS (siswa aktif saja) + Mapping sourceAnggotaId -> targetAnggotaRef
        [$anggotaSummary, $sourceAnggotaIds, $anggotaRefMap, $targetRealAnggotaIds] = $this->handleAnggotaKelas(
            $targetTa,
            $sourceKelas,
            $kelasRefMap,
            $enabled['anggota_kelas'],
            $execute,
            $now
        );
        if ($enabled['anggota_kelas']) {
            $results['anggota_kelas'] = $anggotaSummary;
            if ($anggotaSummary['unmapped_dependency'] > 0) {
                $warnings[] = "{$anggotaSummary['unmapped_dependency']} anggota kelas belum memiliki pasangan kelas di semester tujuan.";
            }
        }

        // 3. JADWAL PELAJARAN
        if ($enabled['jadwal_pelajaran']) {
            $jadwalSummary = $this->handleJadwalPelajaran(
                $sourceTa,
                $targetTa,
                $sourceKelas->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
                $kelasRefMap,
                $execute,
                $now
            );
            $results['jadwal_pelajaran'] = $jadwalSummary;
            if ($jadwalSummary['unmapped_dependency'] > 0) {
                $warnings[] = "{$jadwalSummary['unmapped_dependency']} slot jadwal belum memiliki pasangan kelas di semester tujuan.";
            }
        }

        // 4. KKM & PREDIKAT (SD)
        if ($enabled['kkm']) {
            $results['kkm'] = $this->handleKkm($sourceTa, $targetTa, $selectedSekolah, $execute, $now);
        }

        // 5. EKSTRAKURIKULER & PESERTA (nilai dikosongkan)
        if ($enabled['ekstrakurikuler']) {
            $ekskulSummary = $this->handleEkstrakurikuler(
                $sourceTa,
                $targetTa,
                $selectedSekolah,
                $sourceAnggotaIds,
                $anggotaRefMap,
                $targetRealAnggotaIds,
                $execute,
                $now
            );
            $results['ekstrakurikuler'] = $ekskulSummary;
            if ($ekskulSummary['unmapped_dependency'] > 0) {
                $warnings[] = "{$ekskulSummary['unmapped_dependency']} peserta ekstrakurikuler dilewati karena belum terdaftar di anggota kelas semester tujuan.";
            }
        }

        // 6. KELOMPOK T2Q
        if ($enabled['anggota_t2q']) {
            $t2qSummary = $this->handleAnggotaT2q(
                $sourceAnggotaIds,
                $anggotaRefMap,
                $targetRealAnggotaIds,
                $execute,
                $now
            );
            $results['anggota_t2q'] = $t2qSummary;
            if ($t2qSummary['unmapped_dependency'] > 0) {
                $warnings[] = "{$t2qSummary['unmapped_dependency']} anggota T2Q dilewati karena belum terdaftar di anggota kelas semester tujuan.";
            }
        }

        // 7. JEMPUTAN & PENUMPANG
        if ($enabled['jemputan']) {
            $jemputanSummary = $this->handleJemputan(
                $sourceTa,
                $targetTa,
                $selectedSekolah,
                $sourceAnggotaIds,
                $anggotaRefMap,
                $targetRealAnggotaIds,
                $execute,
                $now
            );
            $results['jemputan'] = $jemputanSummary;
            if ($jemputanSummary['unmapped_dependency'] > 0) {
                $warnings[] = "{$jemputanSummary['unmapped_dependency']} anggota jemputan dilewati karena belum terdaftar di anggota kelas semester tujuan.";
            }
        }

        // 8. OPSIONAL: TARGET CAPAIAN T2Q
        if ($enabled['target_capaian']) {
            $results['target_capaian'] = $this->handleTargetCapaian($sourceTa, $targetTa, $selectedSekolah, $execute, $now);
        }

        // 9. OPSIONAL: TUJUAN PEMBELAJARAN (SD)
        if ($enabled['tujuan_pembelajaran']) {
            $results['tujuan_pembelajaran'] = $this->handleTujuanPembelajaran($sourceTa, $targetTa, $selectedSekolah, $execute, $now);
        }

        // 10. Sinkronkan snapshot Siswa bila target sedang berstatus aktif
        $siswaSyncStats = null;
        if ($execute && $targetTa->is_active) {
            $siswaSyncStats = $this->tahunAjaranService->syncSiswaFromTahunAjaran((int) $targetTa->id);
        }

        $totalCopied = array_sum(array_map(static fn (array $item): int => (int) ($item['copied'] ?? 0), $results));
        $totalSkipped = array_sum(array_map(static fn (array $item): int => (int) ($item['skipped'] ?? 0), $results));

        return [
            'mode' => $execute ? 'execute' : 'preview',
            'sourceTahunAjaran' => $sourceTa,
            'targetTahunAjaran' => $targetTa,
            'selectedSekolah' => $selectedSekolah,
            'modules' => $results,
            'warnings' => $warnings,
            'siswaSyncStats' => $siswaSyncStats,
            'totals' => [
                'copied' => $totalCopied,
                'skipped' => $totalSkipped,
            ],
        ];
    }

    /**
     * Memvalidasi parameter transisi sumber -> tujuan, filter unit, dan daftar modul yang dipilih.
     *
     * @param  list<string>  $selectedModules
     * @return array{0: TahunAjaran, 1: TahunAjaran, 2: ?Sekolah, 3: array<string, bool>}
     */
    private function validateInputs(
        int $sourceTahunAjaranId,
        int $targetTahunAjaranId,
        array $selectedModules,
        ?int $sekolahId
    ): array {
        if ($sourceTahunAjaranId <= 0 || $targetTahunAjaranId <= 0) {
            throw ValidationException::withMessages([
                'source_tahun_ajaran_id' => 'Tahun Ajaran sumber dan tujuan wajib dipilih.',
            ]);
        }

        if ($sourceTahunAjaranId === $targetTahunAjaranId) {
            throw ValidationException::withMessages([
                'target_tahun_ajaran_id' => 'Semester tujuan tidak boleh sama dengan semester sumber.',
            ]);
        }

        $tas = TahunAjaran::query()
            ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
            ->whereIn('id', [$sourceTahunAjaranId, $targetTahunAjaranId])
            ->get()
            ->keyBy('id');

        $sourceTa = $tas->get($sourceTahunAjaranId);
        $targetTa = $tas->get($targetTahunAjaranId);

        if (! $sourceTa instanceof TahunAjaran) {
            throw ValidationException::withMessages([
                'source_tahun_ajaran_id' => 'Semester sumber tidak ditemukan.',
            ]);
        }

        if (! $targetTa instanceof TahunAjaran) {
            throw ValidationException::withMessages([
                'target_tahun_ajaran_id' => 'Semester tujuan tidak ditemukan.',
            ]);
        }

        if (trim((string) $sourceTa->nama_tahun_ajaran) !== trim((string) $targetTa->nama_tahun_ajaran)) {
            throw ValidationException::withMessages([
                'target_tahun_ajaran_id' => "Salin setup semester difokuskan pada tahun ajaran yang sama (mis. {$sourceTa->nama_tahun_ajaran}).",
            ]);
        }

        $selectedSekolah = null;
        if ($sekolahId !== null) {
            $selectedSekolah = Sekolah::query()
                ->select(['id', 'kode_unit', 'jenjang_kelas', 'nama_sekolah'])
                ->find($sekolahId);

            if (! $selectedSekolah instanceof Sekolah) {
                throw ValidationException::withMessages([
                    'sekolah_id' => 'Unit / Sekolah yang dipilih tidak ditemukan.',
                ]);
            }
        }

        $normalizedSelected = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): string => trim((string) $v), $selectedModules),
            static fn (string $k): bool => array_key_exists($k, self::MODULE_DEFINITIONS)
        )));

        if ($normalizedSelected === []) {
            throw ValidationException::withMessages([
                'modules' => 'Pilih minimal satu modul data yang akan disalin.',
            ]);
        }

        $enabled = [];
        foreach (array_keys(self::MODULE_DEFINITIONS) as $key) {
            $enabled[$key] = in_array($key, $normalizedSelected, true);
        }

        return [$sourceTa, $targetTa, $selectedSekolah, $enabled];
    }

    /**
     * Menyarankan pasangan Semester 1 -> Semester 2 dari daftar Tahun Ajaran yang tersedia.
     *
     * @param  EloquentCollection<int, TahunAjaran>  $tahunAjarans
     * @param  array<string, mixed>  $input
     * @return array{0: ?int, 1: ?int}
     */
    private function resolveSuggestedPair(EloquentCollection $tahunAjarans, array $input): array
    {
        $requestedSource = (int) ($input['source_tahun_ajaran_id'] ?? 0);
        $requestedTarget = (int) ($input['target_tahun_ajaran_id'] ?? 0);

        if ($requestedSource > 0 || $requestedTarget > 0) {
            return [
                $requestedSource > 0 ? $requestedSource : null,
                $requestedTarget > 0 ? $requestedTarget : null,
            ];
        }

        $targetCandidate = $tahunAjarans->first(
            static fn (TahunAjaran $ta): bool => in_array(strtolower(trim((string) $ta->semester)), ['2', 'mid 2'], true)
        );

        $sourceCandidate = $targetCandidate instanceof TahunAjaran
            ? $tahunAjarans->first(
                static fn (TahunAjaran $ta): bool => $ta->id !== $targetCandidate->id
                    && trim((string) $ta->nama_tahun_ajaran) === trim((string) $targetCandidate->nama_tahun_ajaran)
                    && in_array(strtolower(trim((string) $ta->semester)), ['1', 'mid 1'], true)
            )
            : null;

        if ($sourceCandidate === null) {
            $sourceCandidate = $tahunAjarans->first(static fn (TahunAjaran $ta): bool => (bool) $ta->is_active)
                ?? $tahunAjarans->first();
        }

        if ($targetCandidate === null && $sourceCandidate instanceof TahunAjaran) {
            $targetCandidate = $tahunAjarans->first(
                static fn (TahunAjaran $ta): bool => $ta->id !== $sourceCandidate->id
                    && trim((string) $ta->nama_tahun_ajaran) === trim((string) $sourceCandidate->nama_tahun_ajaran)
            );
        }

        return [
            $sourceCandidate?->id,
            $targetCandidate?->id,
        ];
    }

    /**
     * Menyalin Kelas serta menyusun peta sourceKelasId => targetKelasRef (real int atau virtual:{id} saat preview).
     *
     * @return array{
     *     0: array<string, mixed>,
     *     1: EloquentCollection<int, Kelas>,
     *     2: array<int, int|string>
     * }
     */
    private function handleKelas(
        TahunAjaran $sourceTa,
        TahunAjaran $targetTa,
        ?Sekolah $selectedSekolah,
        bool $shouldCopy,
        bool $execute,
        CarbonInterface $now
    ): array {
        $baseQuery = static function (int $taId) use ($selectedSekolah): Builder {
            return Kelas::query()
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
                ->where('akademik_master_tahun_ajaran_id', $taId)
                ->when($selectedSekolah !== null, static function (Builder $q) use ($selectedSekolah): void {
                    $jenjang = strtoupper(trim((string) $selectedSekolah->jenjang_kelas));
                    $q->where(static function (Builder $nested) use ($selectedSekolah, $jenjang): void {
                        $nested->where('akademik_master_sekolah_id', $selectedSekolah->id)
                            ->orWhere(static function (Builder $fallback) use ($jenjang): void {
                                $fallback->whereNull('akademik_master_sekolah_id')
                                    ->whereRaw('UPPER(TRIM(jenjang_kelas)) = ?', [$jenjang]);
                            });
                    });
                });
        };

        $sourceKelas = $baseQuery((int) $sourceTa->id)->orderBy('id')->get();
        $targetKelas = $baseQuery((int) $targetTa->id)->orderBy('id')->get();

        $kelasKeyFn = static fn (Kelas $k): string => (int) ($k->akademik_master_sekolah_id ?? 0)
            .'|'.strtoupper(trim((string) $k->jenjang_kelas))
            .'|'.mb_strtolower(trim((string) $k->nama_kelas))
            .'|'.mb_strtolower(trim((string) $k->tingkatan_kelas));

        $plan = $this->planDiffCopy(
            $sourceKelas,
            $targetKelas,
            $kelasKeyFn,
            $kelasKeyFn,
            static fn (Kelas $k): array => [
                'akademik_master_tahun_ajaran_id' => $targetTa->id,
                'akademik_master_sekolah_id' => $k->akademik_master_sekolah_id,
                'karyawan_nipy' => $k->karyawan_nipy,
                'pendamping_nipy' => $k->pendamping_nipy,
                'tingkatan_kelas' => $k->tingkatan_kelas,
                'nama_kelas' => $k->nama_kelas,
                'jenjang_kelas' => $k->jenjang_kelas,
                'romawi' => $k->romawi,
            ]
        );

        if ($execute && $shouldCopy && $plan['to_insert'] !== []) {
            $this->chunkInsert(Kelas::class, $plan['to_insert'], $now);
            $targetKelas = $baseQuery((int) $targetTa->id)->orderBy('id')->get();
        }

        $targetByKey = [];
        foreach ($targetKelas as $tk) {
            $targetByKey[$kelasKeyFn($tk)] = (int) $tk->id;
        }

        $kelasRefMap = [];
        $virtualQueuedKeys = array_flip($plan['queued_keys']);
        foreach ($sourceKelas as $sk) {
            $key = $kelasKeyFn($sk);
            if (isset($targetByKey[$key])) {
                $kelasRefMap[(int) $sk->id] = $targetByKey[$key];
            } elseif (! $execute && $shouldCopy && isset($virtualQueuedKeys[$key])) {
                $kelasRefMap[(int) $sk->id] = 'virtual:'.$sk->id;
            }
        }

        return [
            [
                'label' => self::MODULE_DEFINITIONS['kelas']['label'],
                'total_source' => $plan['total_source'],
                'copied' => $shouldCopy ? count($plan['to_insert']) : 0,
                'skipped' => $plan['already_exists'],
                'unmapped_dependency' => 0,
                'note' => null,
            ],
            $sourceKelas,
            $kelasRefMap,
        ];
    }

    /**
     * Menyalin Anggota Kelas khusus siswa berstatus Aktif serta menyusun peta sourceAnggotaId => targetAnggotaRef.
     *
     * @param  EloquentCollection<int, Kelas>  $sourceKelas
     * @param  array<int, int|string>  $kelasRefMap
     * @return array{
     *     0: array<string, mixed>,
     *     1: list<int>,
     *     2: array<int, int|string>,
     *     3: list<int>
     * }
     */
    private function handleAnggotaKelas(
        TahunAjaran $targetTa,
        EloquentCollection $sourceKelas,
        array $kelasRefMap,
        bool $shouldCopy,
        bool $execute,
        CarbonInterface $now
    ): array {
        $sourceKelasIds = $sourceKelas->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();

        $sourceAnggota = $sourceKelasIds !== []
            ? AnggotaKelas::query()
                ->select(['id', 'siswa_nis', 'akademik_master_kelas_id', 'pendaftaran'])
                ->with(['siswa:nis,status'])
                ->whereIn('akademik_master_kelas_id', $sourceKelasIds)
                ->orderBy('id')
                ->get()
            : new EloquentCollection;

        // Cek NIS yang sudah terdaftar di seluruh kelas pada TA tujuan (anti-duplikat lintas rombel dalam 1 TA).
        $loadTargetAnggota = static function () use ($targetTa): EloquentCollection {
            return AnggotaKelas::query()
                ->join('akademik_master_kelas', 'akademik_master_kelas.id', '=', 'akademik_master_anggota_kelas.akademik_master_kelas_id')
                ->select([
                    'akademik_master_anggota_kelas.id',
                    'akademik_master_anggota_kelas.siswa_nis',
                    'akademik_master_anggota_kelas.akademik_master_kelas_id',
                ])
                ->where('akademik_master_kelas.akademik_master_tahun_ajaran_id', $targetTa->id)
                ->get();
        };

        $targetAnggota = $loadTargetAnggota();
        $targetByNis = [];
        foreach ($targetAnggota as $taRow) {
            $targetByNis[trim((string) $taRow->siswa_nis)] = (int) $taRow->id;
        }

        $toInsert = [];
        $alreadyExists = 0;
        $inactiveSkipped = 0;
        $unmappedClass = 0;
        $virtualQueuedNis = [];
        $seenSourceNis = [];

        foreach ($sourceAnggota as $ak) {
            $nis = trim((string) $ak->siswa_nis);
            $status = strtolower(trim((string) ($ak->siswa?->status ?? '')));
            if ($status !== strtolower(Siswa::STATUS_AKTIF)) {
                $inactiveSkipped++;

                continue;
            }

            if (isset($targetByNis[$nis]) || isset($seenSourceNis[$nis])) {
                $alreadyExists++;

                continue;
            }

            $seenSourceNis[$nis] = true;
            $targetKelasRef = $kelasRefMap[(int) $ak->akademik_master_kelas_id] ?? null;

            if ($targetKelasRef === null) {
                $unmappedClass++;

                continue;
            }

            $virtualQueuedNis[$nis] = true;
            if (is_int($targetKelasRef)) {
                $toInsert[] = [
                    'siswa_nis' => $nis,
                    'akademik_master_kelas_id' => $targetKelasRef,
                    'pendaftaran' => filled($ak->pendaftaran) ? (string) $ak->pendaftaran : 'Siswa Baru',
                ];
            }
        }

        $plannedCopyCount = count($virtualQueuedNis);

        if ($execute && $shouldCopy && $toInsert !== []) {
            $this->chunkInsert(AnggotaKelas::class, $toInsert, $now);
            $targetAnggota = $loadTargetAnggota();
            $targetByNis = [];
            foreach ($targetAnggota as $taRow) {
                $targetByNis[trim((string) $taRow->siswa_nis)] = (int) $taRow->id;
            }
        }

        $anggotaRefMap = [];
        $sourceAnggotaIds = [];
        foreach ($sourceAnggota as $ak) {
            $akId = (int) $ak->id;
            $sourceAnggotaIds[] = $akId;
            $nis = trim((string) $ak->siswa_nis);

            if (isset($targetByNis[$nis])) {
                $anggotaRefMap[$akId] = $targetByNis[$nis];
            } elseif (! $execute && $shouldCopy && isset($virtualQueuedNis[$nis])) {
                $anggotaRefMap[$akId] = 'virtual:'.$akId;
            }
        }

        $targetRealAnggotaIds = array_values(array_unique(array_filter(
            $anggotaRefMap,
            static fn (int|string $v): bool => is_int($v)
        )));

        $noteParts = [];
        if ($inactiveSkipped > 0) {
            $noteParts[] = "{$inactiveSkipped} siswa berstatus nonaktif/lulus/pindah/keluar otomatis dilewati";
        }

        return [
            [
                'label' => self::MODULE_DEFINITIONS['anggota_kelas']['label'],
                'total_source' => $sourceAnggota->count(),
                'copied' => $shouldCopy ? $plannedCopyCount : 0,
                'skipped' => $alreadyExists + $inactiveSkipped + $unmappedClass,
                'unmapped_dependency' => $unmappedClass,
                'note' => $noteParts !== [] ? implode('; ', $noteParts).'.' : null,
            ],
            $sourceAnggotaIds,
            $anggotaRefMap,
            $targetRealAnggotaIds,
        ];
    }

    /**
     * Menyalin Jadwal Pelajaran per kelas.
     *
     * @param  list<int>  $sourceKelasIds
     * @param  array<int, int|string>  $kelasRefMap
     * @return array<string, mixed>
     */
    private function handleJadwalPelajaran(
        TahunAjaran $sourceTa,
        TahunAjaran $targetTa,
        array $sourceKelasIds,
        array $kelasRefMap,
        bool $execute,
        CarbonInterface $now
    ): array {
        $sourceJadwal = $sourceKelasIds !== []
            ? JadwalPelajaran::query()
                ->select([
                    'id',
                    'akademik_master_kelas_id',
                    'akademik_pelajaran_jam_pelajaran_id',
                    'akademik_pelajaran_mata_pelajaran_id',
                    'karyawan_nipy',
                    'hari',
                    'ruang',
                    'keterangan',
                    'status',
                ])
                ->where('akademik_master_tahun_ajaran_id', $sourceTa->id)
                ->whereIn('akademik_master_kelas_id', $sourceKelasIds)
                ->orderBy('id')
                ->get()
            : new EloquentCollection;

        $targetRealKelasIds = array_values(array_unique(array_filter($kelasRefMap, static fn (int|string $v): bool => is_int($v))));
        $targetJadwal = $targetRealKelasIds !== []
            ? JadwalPelajaran::query()
                ->select(['id', 'akademik_master_kelas_id', 'hari', 'akademik_pelajaran_jam_pelajaran_id'])
                ->where('akademik_master_tahun_ajaran_id', $targetTa->id)
                ->whereIn('akademik_master_kelas_id', $targetRealKelasIds)
                ->get()
            : new EloquentCollection;

        $plan = $this->planDiffCopy(
            $sourceJadwal,
            $targetJadwal,
            static function (JadwalPelajaran $j) use ($kelasRefMap): ?string {
                $targetKelasRef = $kelasRefMap[(int) $j->akademik_master_kelas_id] ?? null;

                return $targetKelasRef !== null
                    ? "{$targetKelasRef}|{$j->hari}|{$j->akademik_pelajaran_jam_pelajaran_id}"
                    : null;
            },
            static fn (JadwalPelajaran $j): string => "{$j->akademik_master_kelas_id}|{$j->hari}|{$j->akademik_pelajaran_jam_pelajaran_id}",
            static function (JadwalPelajaran $j) use ($targetTa, $kelasRefMap): array {
                $targetKelasId = $kelasRefMap[(int) $j->akademik_master_kelas_id] ?? 0;

                return [
                    'akademik_master_tahun_ajaran_id' => $targetTa->id,
                    'akademik_master_kelas_id' => is_int($targetKelasId) ? $targetKelasId : 0,
                    'akademik_pelajaran_jam_pelajaran_id' => (int) $j->akademik_pelajaran_jam_pelajaran_id,
                    'akademik_pelajaran_mata_pelajaran_id' => $j->akademik_pelajaran_mata_pelajaran_id,
                    'karyawan_nipy' => $j->karyawan_nipy,
                    'hari' => (int) $j->hari,
                    'ruang' => $j->ruang,
                    'keterangan' => $j->keterangan,
                    'status' => (bool) $j->status,
                ];
            }
        );

        if ($execute && $plan['to_insert'] !== []) {
            $this->chunkInsert(JadwalPelajaran::class, $plan['to_insert'], $now);
        }

        return [
            'label' => self::MODULE_DEFINITIONS['jadwal_pelajaran']['label'],
            'total_source' => $plan['total_source'],
            'copied' => count($plan['to_insert']),
            'skipped' => $plan['already_exists'] + $plan['unmapped_dependency'],
            'unmapped_dependency' => $plan['unmapped_dependency'],
            'note' => null,
        ];
    }

    /**
     * Menyalin KKM SD beserta rentang predikatnya secara batch.
     *
     * @return array<string, mixed>
     */
    private function handleKkm(
        TahunAjaran $sourceTa,
        TahunAjaran $targetTa,
        ?Sekolah $selectedSekolah,
        bool $execute,
        CarbonInterface $now
    ): array {
        if ($selectedSekolah !== null && strtoupper(trim((string) $selectedSekolah->jenjang_kelas)) !== Kkm::TARGET_UNIT) {
            return [
                'label' => self::MODULE_DEFINITIONS['kkm']['label'],
                'total_source' => 0,
                'copied' => 0,
                'skipped' => 0,
                'unmapped_dependency' => 0,
                'note' => 'KKM hanya berlaku untuk jenjang SD (otomatis dilewati untuk unit non-SD).',
            ];
        }

        $sourceKkms = Kkm::query()
            ->select([
                'id',
                'akademik_pelajaran_mata_pelajaran_id',
                'tingkatan_kelas',
                'nilai_kkm',
                'bobot_tp',
                'bobot_sumatif',
                'bobot_ujian',
                'status',
            ])
            ->with(['predikats:id,kkm_id,predikat,keterangan,nilai_min,nilai_max,is_tuntas,urutan'])
            ->where('akademik_master_tahun_ajaran_id', $sourceTa->id)
            ->orderBy('id')
            ->get();

        $targetKkms = Kkm::query()
            ->select(['id', 'akademik_pelajaran_mata_pelajaran_id', 'tingkatan_kelas'])
            ->where('akademik_master_tahun_ajaran_id', $targetTa->id)
            ->get();

        $kkmKeyFn = static fn (Kkm $k): string => (int) $k->akademik_pelajaran_mata_pelajaran_id
            .'|'.mb_strtolower(trim((string) $k->tingkatan_kelas));

        $plan = $this->planDiffCopy(
            $sourceKkms,
            $targetKkms,
            $kkmKeyFn,
            $kkmKeyFn,
            static fn (Kkm $k): array => [
                'akademik_master_tahun_ajaran_id' => $targetTa->id,
                'akademik_pelajaran_mata_pelajaran_id' => (int) $k->akademik_pelajaran_mata_pelajaran_id,
                'tingkatan_kelas' => $k->tingkatan_kelas,
                'nilai_kkm' => $k->nilai_kkm,
                'bobot_tp' => $k->bobot_tp,
                'bobot_sumatif' => $k->bobot_sumatif,
                'bobot_ujian' => $k->bobot_ujian,
                'status' => (bool) $k->status,
            ]
        );

        if ($execute && $plan['to_insert'] !== []) {
            $this->chunkInsert(Kkm::class, $plan['to_insert'], $now);

            $targetByKey = [];
            $refreshedTargetKkms = Kkm::query()
                ->select(['id', 'akademik_pelajaran_mata_pelajaran_id', 'tingkatan_kelas'])
                ->where('akademik_master_tahun_ajaran_id', $targetTa->id)
                ->get();

            foreach ($refreshedTargetKkms as $tk) {
                $targetByKey[$kkmKeyFn($tk)] = (int) $tk->id;
            }

            $insertedKeySet = array_flip($plan['queued_keys']);
            $predikatRows = [];

            foreach ($sourceKkms as $sk) {
                $key = $kkmKeyFn($sk);
                if (! isset($insertedKeySet[$key]) || ! isset($targetByKey[$key])) {
                    continue;
                }

                $newKkmId = $targetByKey[$key];
                foreach ($sk->predikats as $predikat) {
                    $predikatRows[] = [
                        'kkm_id' => $newKkmId,
                        'predikat' => $predikat->predikat,
                        'keterangan' => $predikat->keterangan,
                        'nilai_min' => $predikat->nilai_min,
                        'nilai_max' => $predikat->nilai_max,
                        'is_tuntas' => (bool) $predikat->is_tuntas,
                        'urutan' => (int) $predikat->urutan,
                    ];
                }
            }

            if ($predikatRows !== []) {
                $this->chunkInsert(KkmPredikat::class, $predikatRows, $now);
            }
        }

        return [
            'label' => self::MODULE_DEFINITIONS['kkm']['label'],
            'total_source' => $plan['total_source'],
            'copied' => count($plan['to_insert']),
            'skipped' => $plan['already_exists'],
            'unmapped_dependency' => 0,
            'note' => 'Rentang predikat per KKM ikut disalin otomatis.',
        ];
    }

    /**
     * Menyalin Master Ekstrakurikuler dan daftar pesertanya tanpa menyalin nilai/predikat Semester 1.
     *
     * @param  list<int>  $sourceAnggotaIds
     * @param  array<int, int|string>  $anggotaRefMap
     * @param  list<int>  $targetRealAnggotaIds
     * @return array<string, mixed>
     */
    private function handleEkstrakurikuler(
        TahunAjaran $sourceTa,
        TahunAjaran $targetTa,
        ?Sekolah $selectedSekolah,
        array $sourceAnggotaIds,
        array $anggotaRefMap,
        array $targetRealAnggotaIds,
        bool $execute,
        CarbonInterface $now
    ): array {
        $loadEkskul = static function (int $taId) use ($selectedSekolah): EloquentCollection {
            return Ekstrakurikuler::query()
                ->select(['id', 'karyawan_nipy', 'nama_ekstrakurikuler', 'biaya', 'unit', 'sifat', 'kkm', 'materi'])
                ->where('akademik_master_tahun_ajaran_id', $taId)
                ->when($selectedSekolah !== null, static function (Builder $q) use ($selectedSekolah): void {
                    $q->whereRaw('UPPER(TRIM(unit)) = ?', [strtoupper(trim((string) $selectedSekolah->jenjang_kelas))]);
                })
                ->orderBy('id')
                ->get();
        };

        $sourceEkskuls = $loadEkskul((int) $sourceTa->id);
        $targetEkskuls = $loadEkskul((int) $targetTa->id);

        $ekskulKeyFn = static fn (Ekstrakurikuler $e): string => strtoupper(trim((string) $e->unit))
            .'|'.mb_strtolower(trim((string) $e->nama_ekstrakurikuler));

        $masterPlan = $this->planDiffCopy(
            $sourceEkskuls,
            $targetEkskuls,
            $ekskulKeyFn,
            $ekskulKeyFn,
            static fn (Ekstrakurikuler $e): array => [
                'akademik_master_tahun_ajaran_id' => $targetTa->id,
                'karyawan_nipy' => $e->karyawan_nipy,
                'nama_ekstrakurikuler' => $e->nama_ekstrakurikuler,
                'biaya' => (int) $e->biaya,
                'unit' => $e->unit,
                'sifat' => $e->sifat,
                'kkm' => $e->kkm,
                'materi' => $e->materi,
            ]
        );

        if ($execute && $masterPlan['to_insert'] !== []) {
            $this->chunkInsert(Ekstrakurikuler::class, $masterPlan['to_insert'], $now);
            $targetEkskuls = $loadEkskul((int) $targetTa->id);
        }

        $targetEkskulByKey = [];
        foreach ($targetEkskuls as $te) {
            $targetEkskulByKey[$ekskulKeyFn($te)] = (int) $te->id;
        }

        $ekskulRefMap = [];
        $virtualQueuedEkskulKeys = array_flip($masterPlan['queued_keys']);
        $sourceEkskulIds = [];
        foreach ($sourceEkskuls as $se) {
            $seId = (int) $se->id;
            $sourceEkskulIds[] = $seId;
            $key = $ekskulKeyFn($se);
            if (isset($targetEkskulByKey[$key])) {
                $ekskulRefMap[$seId] = $targetEkskulByKey[$key];
            } elseif (! $execute && isset($virtualQueuedEkskulKeys[$key])) {
                $ekskulRefMap[$seId] = 'virtual_ekskul:'.$seId;
            }
        }

        $sourceAnggotaEkskuls = ($sourceAnggotaIds !== [] && $sourceEkskulIds !== [])
            ? AnggotaEkstrakurikuler::query()
                ->select(['id', 'anggota_kelas_id', 'akademik_master_ekstrakuler_id'])
                ->whereIn('anggota_kelas_id', $sourceAnggotaIds)
                ->whereIn('akademik_master_ekstrakuler_id', $sourceEkskulIds)
                ->orderBy('id')
                ->get()
            : new EloquentCollection;

        $targetAnggotaEkskuls = $targetRealAnggotaIds !== []
            ? AnggotaEkstrakurikuler::query()
                ->select(['id', 'anggota_kelas_id', 'akademik_master_ekstrakuler_id'])
                ->whereIn('anggota_kelas_id', $targetRealAnggotaIds)
                ->get()
            : new EloquentCollection;

        $memberPlan = $this->planDiffCopy(
            $sourceAnggotaEkskuls,
            $targetAnggotaEkskuls,
            static function (AnggotaEkstrakurikuler $ae) use ($anggotaRefMap, $ekskulRefMap): ?string {
                $targetAkRef = $anggotaRefMap[(int) $ae->anggota_kelas_id] ?? null;
                $targetEkRef = $ekskulRefMap[(int) $ae->akademik_master_ekstrakuler_id] ?? null;

                return ($targetAkRef !== null && $targetEkRef !== null)
                    ? "{$targetAkRef}|{$targetEkRef}"
                    : null;
            },
            static fn (AnggotaEkstrakurikuler $ae): string => "{$ae->anggota_kelas_id}|{$ae->akademik_master_ekstrakuler_id}",
            static function (AnggotaEkstrakurikuler $ae) use ($anggotaRefMap, $ekskulRefMap): array {
                $targetAkId = $anggotaRefMap[(int) $ae->anggota_kelas_id] ?? 0;
                $targetEkId = $ekskulRefMap[(int) $ae->akademik_master_ekstrakuler_id] ?? 0;

                return [
                    'anggota_kelas_id' => is_int($targetAkId) ? $targetAkId : 0,
                    'akademik_master_ekstrakuler_id' => is_int($targetEkId) ? $targetEkId : 0,
                    'pendaftaran' => 'Lanjutan',
                    'nilai' => null,
                    'predikat' => null,
                    'keterangan' => null,
                ];
            }
        );

        if ($execute && $memberPlan['to_insert'] !== []) {
            $this->chunkInsert(AnggotaEkstrakurikuler::class, $memberPlan['to_insert'], $now);
        }

        $masterCopied = count($masterPlan['to_insert']);
        $memberCopied = count($memberPlan['to_insert']);

        return [
            'label' => self::MODULE_DEFINITIONS['ekstrakurikuler']['label'],
            'total_source' => $masterPlan['total_source'] + $memberPlan['total_source'],
            'copied' => $masterCopied + $memberCopied,
            'skipped' => $masterPlan['already_exists'] + $memberPlan['already_exists'] + $memberPlan['unmapped_dependency'],
            'unmapped_dependency' => $memberPlan['unmapped_dependency'],
            'note' => "{$masterCopied} master ekskul & {$memberCopied} peserta (nilai & predikat dikosongkan).",
        ];
    }

    /**
     * Menyalin Kelompok / Halaqah T2Q (AnggotaT2q) untuk siswa aktif yang sudah punya anggota_kelas tujuan.
     *
     * @param  list<int>  $sourceAnggotaIds
     * @param  array<int, int|string>  $anggotaRefMap
     * @param  list<int>  $targetRealAnggotaIds
     * @return array<string, mixed>
     */
    private function handleAnggotaT2q(
        array $sourceAnggotaIds,
        array $anggotaRefMap,
        array $targetRealAnggotaIds,
        bool $execute,
        CarbonInterface $now
    ): array {
        $sourceT2qs = $sourceAnggotaIds !== []
            ? AnggotaT2q::query()
                ->select(['id', 'anggota_kelas_id', 'karyawan_nipy', 'tingkat', 'keterangan'])
                ->whereIn('anggota_kelas_id', $sourceAnggotaIds)
                ->orderBy('id')
                ->get()
            : new EloquentCollection;

        $targetT2qs = $targetRealAnggotaIds !== []
            ? AnggotaT2q::query()
                ->select(['id', 'anggota_kelas_id'])
                ->whereIn('anggota_kelas_id', $targetRealAnggotaIds)
                ->get()
            : new EloquentCollection;

        $plan = $this->planDiffCopy(
            $sourceT2qs,
            $targetT2qs,
            static function (AnggotaT2q $t2q) use ($anggotaRefMap): ?string {
                $targetAkRef = $anggotaRefMap[(int) $t2q->anggota_kelas_id] ?? null;

                return $targetAkRef !== null ? (string) $targetAkRef : null;
            },
            static fn (AnggotaT2q $t2q): string => (string) $t2q->anggota_kelas_id,
            static function (AnggotaT2q $t2q) use ($anggotaRefMap): array {
                $targetAkId = $anggotaRefMap[(int) $t2q->anggota_kelas_id] ?? 0;

                return [
                    'anggota_kelas_id' => is_int($targetAkId) ? $targetAkId : 0,
                    'karyawan_nipy' => $t2q->karyawan_nipy,
                    'tingkat' => $t2q->tingkat,
                    'pendaftaran' => 'Lanjutan',
                    'keterangan' => $t2q->keterangan,
                ];
            }
        );

        if ($execute && $plan['to_insert'] !== []) {
            $this->chunkInsert(AnggotaT2q::class, $plan['to_insert'], $now);
        }

        return [
            'label' => self::MODULE_DEFINITIONS['anggota_t2q']['label'],
            'total_source' => $plan['total_source'],
            'copied' => count($plan['to_insert']),
            'skipped' => $plan['already_exists'] + $plan['unmapped_dependency'],
            'unmapped_dependency' => $plan['unmapped_dependency'],
            'note' => null,
        ];
    }

    /**
     * Menyalin Layanan Jemputan dan daftar penumpangnya.
     *
     * @param  list<int>  $sourceAnggotaIds
     * @param  array<int, int|string>  $anggotaRefMap
     * @param  list<int>  $targetRealAnggotaIds
     * @return array<string, mixed>
     */
    private function handleJemputan(
        TahunAjaran $sourceTa,
        TahunAjaran $targetTa,
        ?Sekolah $selectedSekolah,
        array $sourceAnggotaIds,
        array $anggotaRefMap,
        array $targetRealAnggotaIds,
        bool $execute,
        CarbonInterface $now
    ): array {
        $sourceAnggotaJemputans = $sourceAnggotaIds !== []
            ? AnggotaJemputan::query()
                ->select(['id', 'anggota_kelas_id', 'akademik_master_jemputan_id', 'keterangan'])
                ->whereIn('anggota_kelas_id', $sourceAnggotaIds)
                ->orderBy('id')
                ->get()
            : new EloquentCollection;

        $referencedJemputanIds = $sourceAnggotaJemputans
            ->pluck('akademik_master_jemputan_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $sourceJemputans = ($selectedSekolah !== null && $referencedJemputanIds === [])
            ? new EloquentCollection
            : Jemputan::query()
                ->select(['id', 'karyawan_nipy', 'harga_pp', 'harga_setengah'])
                ->where('akademik_master_tahun_ajaran_id', $sourceTa->id)
                ->when($selectedSekolah !== null, static function (Builder $q) use ($referencedJemputanIds): void {
                    $q->whereIn('id', $referencedJemputanIds);
                })
                ->orderBy('id')
                ->get();

        $loadTargetJemputan = static fn (): EloquentCollection => Jemputan::query()
            ->select(['id', 'karyawan_nipy', 'harga_pp', 'harga_setengah'])
            ->where('akademik_master_tahun_ajaran_id', $targetTa->id)
            ->get();

        $targetJemputans = $loadTargetJemputan();

        $jemputanKeyFn = static fn (Jemputan $j): string => trim((string) $j->karyawan_nipy)
            .'|'.(int) $j->harga_pp
            .'|'.(int) $j->harga_setengah;

        $masterPlan = $this->planDiffCopy(
            $sourceJemputans,
            $targetJemputans,
            $jemputanKeyFn,
            $jemputanKeyFn,
            static fn (Jemputan $j): array => [
                'akademik_master_tahun_ajaran_id' => $targetTa->id,
                'karyawan_nipy' => $j->karyawan_nipy,
                'harga_pp' => (int) $j->harga_pp,
                'harga_setengah' => (int) $j->harga_setengah,
            ]
        );

        if ($execute && $masterPlan['to_insert'] !== []) {
            $this->chunkInsert(Jemputan::class, $masterPlan['to_insert'], $now);
            $targetJemputans = $loadTargetJemputan();
        }

        $targetJemputanByKey = [];
        foreach ($targetJemputans as $tj) {
            $targetJemputanByKey[$jemputanKeyFn($tj)] = (int) $tj->id;
        }

        $jemputanRefMap = [];
        $virtualQueuedJemputanKeys = array_flip($masterPlan['queued_keys']);
        foreach ($sourceJemputans as $sj) {
            $sjId = (int) $sj->id;
            $key = $jemputanKeyFn($sj);
            if (isset($targetJemputanByKey[$key])) {
                $jemputanRefMap[$sjId] = $targetJemputanByKey[$key];
            } elseif (! $execute && isset($virtualQueuedJemputanKeys[$key])) {
                $jemputanRefMap[$sjId] = 'virtual_jemputan:'.$sjId;
            }
        }

        $targetAnggotaJemputans = $targetRealAnggotaIds !== []
            ? AnggotaJemputan::query()
                ->select(['id', 'anggota_kelas_id', 'akademik_master_jemputan_id'])
                ->whereIn('anggota_kelas_id', $targetRealAnggotaIds)
                ->get()
            : new EloquentCollection;

        $memberPlan = $this->planDiffCopy(
            $sourceAnggotaJemputans,
            $targetAnggotaJemputans,
            static function (AnggotaJemputan $aj) use ($anggotaRefMap, $jemputanRefMap): ?string {
                $targetAkRef = $anggotaRefMap[(int) $aj->anggota_kelas_id] ?? null;
                $targetJmRef = $jemputanRefMap[(int) $aj->akademik_master_jemputan_id] ?? null;

                return ($targetAkRef !== null && $targetJmRef !== null)
                    ? "{$targetAkRef}|{$targetJmRef}"
                    : null;
            },
            static fn (AnggotaJemputan $aj): string => "{$aj->anggota_kelas_id}|{$aj->akademik_master_jemputan_id}",
            static function (AnggotaJemputan $aj) use ($anggotaRefMap, $jemputanRefMap): array {
                $targetAkId = $anggotaRefMap[(int) $aj->anggota_kelas_id] ?? 0;
                $targetJmId = $jemputanRefMap[(int) $aj->akademik_master_jemputan_id] ?? 0;

                return [
                    'anggota_kelas_id' => is_int($targetAkId) ? $targetAkId : 0,
                    'akademik_master_jemputan_id' => is_int($targetJmId) ? $targetJmId : 0,
                    'pendaftaran' => 'Lanjutan',
                    'keterangan' => $aj->keterangan,
                ];
            }
        );

        if ($execute && $memberPlan['to_insert'] !== []) {
            $this->chunkInsert(AnggotaJemputan::class, $memberPlan['to_insert'], $now);
        }

        $masterCopied = count($masterPlan['to_insert']);
        $memberCopied = count($memberPlan['to_insert']);

        return [
            'label' => self::MODULE_DEFINITIONS['jemputan']['label'],
            'total_source' => $masterPlan['total_source'] + $memberPlan['total_source'],
            'copied' => $masterCopied + $memberCopied,
            'skipped' => $masterPlan['already_exists'] + $memberPlan['already_exists'] + $memberPlan['unmapped_dependency'],
            'unmapped_dependency' => $memberPlan['unmapped_dependency'],
            'note' => "{$masterCopied} rute/petugas jemputan & {$memberCopied} penumpang.",
        ];
    }

    /**
     * Opsional: Menyalin Target Capaian T2Q sebagai template awal.
     *
     * @return array<string, mixed>
     */
    private function handleTargetCapaian(
        TahunAjaran $sourceTa,
        TahunAjaran $targetTa,
        ?Sekolah $selectedSekolah,
        bool $execute,
        CarbonInterface $now
    ): array {
        $sourceTargets = TargetCapaian::query()
            ->select(['id', 'tingkat', 'akademik_master_t2q_daftar_jilid_id', 'akademik_master_t2q_surah_id'])
            ->where('akademik_master_tahun_ajaran_id', $sourceTa->id)
            ->orderBy('id')
            ->get();

        $existingTargets = TargetCapaian::query()
            ->select(['id', 'tingkat', 'akademik_master_t2q_daftar_jilid_id', 'akademik_master_t2q_surah_id'])
            ->where('akademik_master_tahun_ajaran_id', $targetTa->id)
            ->get();

        $tcKeyFn = static fn (TargetCapaian $tc): string => mb_strtolower(trim((string) $tc->tingkat))
            .'|'.(int) ($tc->akademik_master_t2q_daftar_jilid_id ?? 0)
            .'|'.(int) ($tc->akademik_master_t2q_surah_id ?? 0);

        $plan = $this->planDiffCopy(
            $sourceTargets,
            $existingTargets,
            $tcKeyFn,
            $tcKeyFn,
            static fn (TargetCapaian $tc): array => [
                'akademik_master_tahun_ajaran_id' => $targetTa->id,
                'tingkat' => $tc->tingkat,
                'akademik_master_t2q_daftar_jilid_id' => $tc->akademik_master_t2q_daftar_jilid_id,
                'akademik_master_t2q_surah_id' => $tc->akademik_master_t2q_surah_id,
            ]
        );

        if ($execute && $plan['to_insert'] !== []) {
            $this->chunkInsert(TargetCapaian::class, $plan['to_insert'], $now);
        }

        return [
            'label' => self::MODULE_DEFINITIONS['target_capaian']['label'],
            'total_source' => $plan['total_source'],
            'copied' => count($plan['to_insert']),
            'skipped' => $plan['already_exists'],
            'unmapped_dependency' => 0,
            'note' => $selectedSekolah !== null
                ? 'Target Capaian disalin untuk seluruh tingkat karena dikelola per tingkat T2Q.'
                : null,
        ];
    }

    /**
     * Opsional: Menyalin bank Tujuan Pembelajaran (SD) sebagai template (tanpa PeriodeTp).
     *
     * @return array<string, mixed>
     */
    private function handleTujuanPembelajaran(
        TahunAjaran $sourceTa,
        TahunAjaran $targetTa,
        ?Sekolah $selectedSekolah,
        bool $execute,
        CarbonInterface $now
    ): array {
        if ($selectedSekolah !== null && strtoupper(trim((string) $selectedSekolah->jenjang_kelas)) !== Kkm::TARGET_UNIT) {
            return [
                'label' => self::MODULE_DEFINITIONS['tujuan_pembelajaran']['label'],
                'total_source' => 0,
                'copied' => 0,
                'skipped' => 0,
                'unmapped_dependency' => 0,
                'note' => 'Tujuan Pembelajaran (TP) hanya berlaku untuk jenjang SD.',
            ];
        }

        $sourceTps = TujuanPembelajaran::query()
            ->select([
                'id',
                'akademik_pelajaran_mata_pelajaran_id',
                'tingkatan_kelas',
                'fase',
                'elemen',
                'kode_tp',
                'tujuan_pembelajaran',
                'lingkup_materi',
                'urutan',
                'status',
            ])
            ->where('akademik_master_tahun_ajaran_id', $sourceTa->id)
            ->orderBy('id')
            ->get();

        $targetTps = TujuanPembelajaran::query()
            ->select(['id', 'akademik_pelajaran_mata_pelajaran_id', 'tingkatan_kelas', 'kode_tp'])
            ->where('akademik_master_tahun_ajaran_id', $targetTa->id)
            ->get();

        $tpKeyFn = static fn (TujuanPembelajaran $tp): string => (int) $tp->akademik_pelajaran_mata_pelajaran_id
            .'|'.mb_strtolower(trim((string) $tp->tingkatan_kelas))
            .'|'.mb_strtolower(trim((string) $tp->kode_tp));

        $plan = $this->planDiffCopy(
            $sourceTps,
            $targetTps,
            $tpKeyFn,
            $tpKeyFn,
            static fn (TujuanPembelajaran $tp): array => [
                'akademik_master_tahun_ajaran_id' => $targetTa->id,
                'akademik_pelajaran_mata_pelajaran_id' => (int) $tp->akademik_pelajaran_mata_pelajaran_id,
                'tingkatan_kelas' => $tp->tingkatan_kelas,
                'fase' => $tp->fase,
                'elemen' => $tp->elemen,
                'kode_tp' => $tp->kode_tp,
                'tujuan_pembelajaran' => $tp->tujuan_pembelajaran,
                'lingkup_materi' => $tp->lingkup_materi,
                'urutan' => (int) $tp->urutan,
                'status' => (bool) $tp->status,
            ]
        );

        if ($execute && $plan['to_insert'] !== []) {
            $this->chunkInsert(TujuanPembelajaran::class, $plan['to_insert'], $now);
        }

        return [
            'label' => self::MODULE_DEFINITIONS['tujuan_pembelajaran']['label'],
            'total_source' => $plan['total_source'],
            'copied' => count($plan['to_insert']),
            'skipped' => $plan['already_exists'],
            'unmapped_dependency' => 0,
            'note' => null,
        ];
    }

    /**
     * Mesin diff terpusat (DRY) untuk menentukan baris baru vs baris yang sudah ada di TA tujuan dalam O(N).
     *
     * @template TSource of Model
     * @template TTarget of Model
     *
     * @param  iterable<int, TSource>  $sourceRows
     * @param  iterable<int, TTarget>  $targetRows
     * @param  callable(TSource): ?string  $sourceKeyFn
     * @param  callable(TTarget): string  $targetKeyFn
     * @param  callable(TSource): array<string, mixed>  $rowBuilderFn
     * @return array{
     *     total_source: int,
     *     already_exists: int,
     *     unmapped_dependency: int,
     *     queued_keys: list<string>,
     *     to_insert: list<array<string, mixed>>
     * }
     */
    private function planDiffCopy(
        iterable $sourceRows,
        iterable $targetRows,
        callable $sourceKeyFn,
        callable $targetKeyFn,
        callable $rowBuilderFn
    ): array {
        $existingKeys = [];
        foreach ($targetRows as $targetRow) {
            $existingKeys[$targetKeyFn($targetRow)] = true;
        }

        $totalSource = 0;
        $alreadyExists = 0;
        $unmapped = 0;
        $queuedKeys = [];
        $toInsert = [];

        foreach ($sourceRows as $sourceRow) {
            $totalSource++;
            $key = $sourceKeyFn($sourceRow);

            if ($key === null) {
                $unmapped++;

                continue;
            }

            if (isset($existingKeys[$key])) {
                $alreadyExists++;

                continue;
            }

            $existingKeys[$key] = true;
            $queuedKeys[] = $key;
            $toInsert[] = $rowBuilderFn($sourceRow);
        }

        return [
            'total_source' => $totalSource,
            'already_exists' => $alreadyExists,
            'unmapped_dependency' => $unmapped,
            'queued_keys' => $queuedKeys,
            'to_insert' => $toInsert,
        ];
    }

    /**
     * Menyisipkan record secara batch (chunked bulk insert) lengkap dengan timestamp agar scalable & bebas N+1.
     *
     * @param  class-string<Model>  $modelClass
     * @param  list<array<string, mixed>>  $rows
     */
    private function chunkInsert(string $modelClass, array $rows, CarbonInterface $now): void
    {
        if ($rows === []) {
            return;
        }

        $timestamp = $now->toDateTimeString();
        $prepared = array_map(
            static fn (array $row): array => [
                ...$row,
                'created_at' => $row['created_at'] ?? $timestamp,
                'updated_at' => $row['updated_at'] ?? $timestamp,
            ],
            $rows
        );

        foreach (array_chunk($prepared, self::CHUNK_SIZE) as $chunk) {
            $modelClass::query()->insert($chunk);
        }
    }
}
