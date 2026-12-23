<?php

namespace App\Services\Admin\Pelajaran;

use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\User;
use App\Services\Admin\DataMaster\TitimangsaService;
use App\Services\Admin\UnitScopeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\Validator;

class JadwalPelajaranService
{
    public const string FILTER_ALL = 'all';

    public function __construct(
        protected ?UnitScopeService $unitScopeService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
    }

    private function scopeService(): UnitScopeService
    {
        return $this->unitScopeService ??= app(UnitScopeService::class);
    }

    /**
     * Membangun query daftar jadwal pelajaran dengan kolom minimal dan eager loading lengkap tanpa N+1.
     *
     * @param  array{
     *     tahun_ajaran_id?: string|int|null,
     *     unit?: string|null,
     *     kelas_id?: string|int|null,
     *     hari?: string|int|null,
     *     status?: string|null,
     *     search?: string|null
     * }  $filters
     * @return Builder<JadwalPelajaran>
     */
    public function buildIndexQuery(array $filters = [], ?User $user = null): Builder
    {
        $tahunAjaranId = $this->resolvePositiveInt($filters['tahun_ajaran_id'] ?? null);
        $unit = strtoupper(trim((string) ($filters['unit'] ?? '')));
        $kelasId = $this->resolvePositiveInt($filters['kelas_id'] ?? null);
        $hari = $this->resolvePositiveInt($filters['hari'] ?? null);
        $status = trim((string) ($filters['status'] ?? self::FILTER_ALL));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = JadwalPelajaran::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'akademik_master_kelas_id',
                'akademik_pelajaran_jam_pelajaran_id',
                'akademik_pelajaran_mata_pelajaran_id',
                'karyawan_nipy',
                'hari',
                'ruang',
                'keterangan',
                'status',
                'created_at',
            ])
            ->withMasterRelations()
            ->when(
                $tahunAjaranId !== null,
                static fn (Builder $query) => $query->where(
                    $query->qualifyColumn('akademik_master_tahun_ajaran_id'),
                    $tahunAjaranId
                )
            )
            ->when($unit !== '' && $unit !== 'ALL', function (Builder $query) use ($unit): void {
                $variants = $this->unitVariants($unit);
                $query->whereHas('kelas', static function (Builder $kelasQuery) use ($variants): void {
                    $kelasQuery->whereIn($kelasQuery->qualifyColumn('jenjang_kelas'), $variants);
                });
            })
            ->when(
                $kelasId !== null,
                static fn (Builder $query) => $query->where(
                    $query->qualifyColumn('akademik_master_kelas_id'),
                    $kelasId
                )
            )
            ->when(
                $hari !== null && array_key_exists($hari, JadwalPelajaran::HARI_OPTIONS),
                static fn (Builder $query) => $query->where($query->qualifyColumn('hari'), $hari)
            )
            ->when(
                $status === '1' || $status === '0',
                static fn (Builder $query) => $query->where($query->qualifyColumn('status'), $status === '1')
            )
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $likePattern = '%'.$escaped.'%';

                $query->where(static function (Builder $nested) use ($likePattern): void {
                    $nested->where($nested->qualifyColumn('keterangan'), 'like', $likePattern)
                        ->orWhere($nested->qualifyColumn('ruang'), 'like', $likePattern)
                        ->orWhereHas('mataPelajaran', static function (Builder $mpQuery) use ($likePattern): void {
                            $mpQuery->where('singkatan', 'like', $likePattern)
                                ->orWhere('nama_mata_pelajaran', 'like', $likePattern);
                        })
                        ->orWhereHas('guru', static function (Builder $guruQuery) use ($likePattern): void {
                            $guruQuery->where('nama_lengkap', 'like', $likePattern)
                                ->orWhere('nipy', 'like', $likePattern);
                        })
                        ->orWhereHas('kelas', static function (Builder $kelasQuery) use ($likePattern): void {
                            $kelasQuery->where('nama_kelas', 'like', $likePattern);
                        });
                });
            });

        return $this->scopeService()
            ->scopeByKelasSekolah($query, $user, 'kelas')
            ->ordered();
    }

    /**
     * Mengambil semua data jadwal pelajaran sesuai filter opsional tanpa N+1.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, JadwalPelajaran>
     */
    public function getAll(array $filters = [], ?User $user = null): Collection
    {
        return $this->buildIndexQuery($filters, $user)->get();
    }

    /**
     * Mengambil data lengkap halaman indeks jadwal pelajaran:
     * default tahun ajaran aktif, statistik per hari, opsi filter, serta matriks mingguan bila 1 kelas dipilih.
     *
     * @param  array<string, mixed>  $input
     * @param  ?Collection<int, Kelas>  $scopedKelasOptions
     * @param  ?Collection<int, TahunAjaran>  $scopedTahunAjaranOptions
     * @return array{
     *     jadwalPelajaran: Collection<int, JadwalPelajaran>,
     *     summary: array{total: int, aktif: int, nonaktif: int, per_hari: array<int, int>},
     *     filters: array{tahun_ajaran_id: string, unit: string, kelas_id: string, hari: string, status: string, search: string},
     *     tahunAjaranOptions: Collection<int, TahunAjaran>,
     *     kelasOptions: Collection<int, Kelas>,
     *     unitOptions: list<string>,
     *     hariOptions: array<int, string>,
     *     selectedKelas: ?Kelas,
     *     weeklyMatrix: array{jamSlots: Collection<int, JamPelajaran>, grid: array<int, array<int, JadwalPelajaran>>}|null
     * }
     */
    public function getIndexData(
        array $input = [],
        ?Collection $scopedKelasOptions = null,
        ?Collection $scopedTahunAjaranOptions = null,
        ?User $user = null
    ): array {
        $isScoped = $scopedKelasOptions !== null;
        $tahunAjaranOptions = $scopedTahunAjaranOptions ?? $this->getTahunAjaranOptions();
        $activeTahunAjaran = $tahunAjaranOptions->firstWhere('is_active', true) ?? $tahunAjaranOptions->first();

        $rawTa = array_key_exists('tahun_ajaran_id', $input) ? trim((string) $input['tahun_ajaran_id']) : '';
        if (! $isScoped && $rawTa === self::FILTER_ALL) {
            $effectiveTa = self::FILTER_ALL;
        } elseif (! $isScoped && $rawTa !== '' && ctype_digit($rawTa) && (int) $rawTa > 0) {
            $effectiveTa = $rawTa;
        } elseif ($activeTahunAjaran) {
            $effectiveTa = (string) $activeTahunAjaran->id;
        } else {
            $effectiveTa = $isScoped ? '' : self::FILTER_ALL;
        }

        $rawStatus = trim((string) ($input['status'] ?? self::FILTER_ALL));
        $filters = [
            'tahun_ajaran_id' => $effectiveTa,
            'unit' => $isScoped ? '' : strtoupper(trim((string) ($input['unit'] ?? ''))),
            'kelas_id' => trim((string) ($input['kelas_id'] ?? '')),
            'hari' => trim((string) ($input['hari'] ?? '')),
            'status' => in_array($rawStatus, ['1', '0', self::FILTER_ALL], true) ? $rawStatus : self::FILTER_ALL,
            'search' => trim((string) ($input['search'] ?? '')),
        ];

        $kelasOptions = $scopedKelasOptions ?? $this->getKelasOptions(
            $this->resolvePositiveInt($filters['tahun_ajaran_id']),
            $filters['unit'],
            $user
        );

        $jadwalPelajaran = $this->getAll($filters, $isScoped ? null : $user);
        $sortedJadwal = $jadwalPelajaran->sortBy(static function (JadwalPelajaran $row): string {
            $hari = str_pad((string) $row->hari, 2, '0', STR_PAD_LEFT);
            $jamKe = str_pad((string) ($row->jamPelajaran?->jam_ke ?? 99), 3, '0', STR_PAD_LEFT);
            $kelasNama = (string) ($row->kelas?->nama_kelas ?? '');

            return "{$hari}-{$kelasNama}-{$jamKe}-{$row->id}";
        })->values();

        $selectedKelasId = $this->resolvePositiveInt($filters['kelas_id']);
        $selectedKelas = $selectedKelasId !== null ? $kelasOptions->firstWhere('id', $selectedKelasId) : null;
        $weeklyMatrix = $selectedKelas !== null
            ? $this->buildWeeklyMatrix($selectedKelas, $jadwalPelajaran)
            : null;

        $unitContext = $this->scopeService()->resolveContext($user);
        $allowedUnitOptions = $unitContext['allowedJenjangs'] !== [] && $unitContext['activeSekolahId'] !== null
            ? array_values(array_unique([$unitContext['activeJenjang']]))
            : JamPelajaran::UNIT_OPTIONS;

        return [
            'jadwalPelajaran' => $sortedJadwal,
            'summary' => $this->getHariStatistics($filters, $isScoped ? null : $user),
            'teacherWorkload' => self::summarizeTeacherWorkload($sortedJadwal),
            'filters' => $filters,
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'kelasOptions' => $kelasOptions,
            'unitOptions' => $allowedUnitOptions !== [] ? $allowedUnitOptions : JamPelajaran::UNIT_OPTIONS,
            'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
            'selectedKelas' => $selectedKelas,
            'weeklyMatrix' => $weeklyMatrix,
        ];
    }

    /**
     * Mempersiapkan payload lengkap untuk Export Excel & PDF Rekap Beban Mengajar Guru per Semester.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function getTeacherWorkloadExportData(array $input = [], ?User $user = null): array
    {
        $data = $this->getIndexData($input, null, null, $user);

        $selectedTaId = $this->resolvePositiveInt($data['filters']['tahun_ajaran_id'] ?? null);
        $selectedTa = $selectedTaId !== null
            ? $data['tahunAjaranOptions']->firstWhere('id', $selectedTaId)
            : ($data['tahunAjaranOptions']->firstWhere('is_active', true) ?? $data['tahunAjaranOptions']->first());

        $unitContext = $this->scopeService()->resolveContext($user);
        $sekolah = $unitContext['activeSekolah'] ?? null;
        if (! $sekolah instanceof Sekolah) {
            $sekolahQuery = Sekolah::query()
                ->select(['id', 'nama_yayasan', 'nama_sekolah', 'kode_unit', 'jenjang_kelas', 'alamat_lengkap', 'kabupaten', 'telepon', 'email', 'website'])
                ->orderBy('id');
            $unit = strtoupper(trim((string) ($data['filters']['unit'] ?? '')));
            if ($unit !== '' && $unit !== 'ALL') {
                $sekolahQuery->whereRaw('UPPER(jenjang_kelas) = ?', [$unit]);
            }
            $sekolah = $sekolahQuery->first();
        }

        $titimangsa = $data['selectedKelas']
            ? app(TitimangsaService::class)->resolveForKelas($data['selectedKelas'], 'semester')
            : null;

        return [
            ...$data,
            'selectedTahunAjaran' => $selectedTa,
            'sekolah' => $sekolah,
            'titimangsa' => $titimangsa,
            'kelas' => $data['selectedKelas'],
            'logoDataUri' => $this->resolveLogoDataUri(),
            'printedAt' => Carbon::now()->locale('id')->translatedFormat('d F Y H:i'),
            'printedBy' => $user?->name ?? 'Admin',
        ];
    }

    /**
     * Menghitung ringkasan beban mengajar mingguan per guru dari koleksi jadwal pelajaran aktif tanpa query tambahan:
     * Mengajar (jumlah blok pertemuan), JP (jumlah jam pelajaran), Kelas (unik), dan Hari (unik Senin–Jumat).
     *
     * @param  iterable<int, JadwalPelajaran>  $jadwalPelajaran
     * @return array{
     *     rows: SupportCollection<int, array{
     *         nipy: string,
     *         nama_guru: string,
     *         mengajar_count: int,
     *         jp_count: int,
     *         kelas_count: int,
     *         kelas_names: list<string>,
     *         hari_count: int,
     *         hari_names: list<string>
     *     }>,
     *     totals: array{guru: int, mengajar: int, jp: int, kelas: int, hari: int}
     * }
     */
    public static function summarizeTeacherWorkload(iterable $jadwalPelajaran): array
    {
        $teacherBuckets = [];
        $activeByTeacherKelasHari = [];
        $allKelasSet = [];
        $allHariSet = [];

        foreach ($jadwalPelajaran as $slot) {
            if (! $slot instanceof JadwalPelajaran || ! $slot->status) {
                continue;
            }

            $nipy = trim((string) ($slot->karyawan_nipy ?? ''));
            if ($nipy === '') {
                continue;
            }

            $guru = $slot->relationLoaded('guru') ? $slot->guru : null;
            $kelas = $slot->relationLoaded('kelas') ? $slot->kelas : null;
            $kelasId = (int) ($slot->akademik_master_kelas_id ?? 0);
            $kelasNama = trim((string) ($kelas?->nama_kelas ?? ''));
            $hariCode = (int) ($slot->hari ?? 0);

            if (! isset($teacherBuckets[$nipy])) {
                $teacherBuckets[$nipy] = [
                    'nipy' => $nipy,
                    'nama_guru' => $guru?->nama_gelar ?? $nipy,
                    'mengajar_count' => 0,
                    'jp_count' => 0,
                    'kelas_set' => [],
                    'hari_set' => [],
                ];
            }

            $teacherBuckets[$nipy]['jp_count']++;
            if ($kelasId > 0) {
                $teacherBuckets[$nipy]['kelas_set'][$kelasId] = $kelasNama !== '' ? $kelasNama : "Kelas #{$kelasId}";
                $allKelasSet[$kelasId] = true;
            }
            if ($hariCode >= JadwalPelajaran::HARI_SENIN && $hariCode <= JadwalPelajaran::HARI_JUMAT) {
                $teacherBuckets[$nipy]['hari_set'][$hariCode] = true;
                $allHariSet[$hariCode] = true;
            }

            $activeByTeacherKelasHari[$nipy][$kelasId][$hariCode][] = $slot;
        }

        // Hitung jumlah blok mengajar (slot identik berurutan pada kelas & hari sama dihitung 1 sesi mengajar)
        foreach ($activeByTeacherKelasHari as $nipy => $kelasGroups) {
            $mengajarBlocks = 0;
            foreach ($kelasGroups as $hariGroups) {
                foreach ($hariGroups as $daySlots) {
                    $mengajarBlocks += self::mergeConsecutiveAgendaSlots($daySlots, false)->count();
                }
            }
            $teacherBuckets[$nipy]['mengajar_count'] = $mengajarBlocks;
        }

        $totalMengajar = 0;
        $totalJp = 0;

        $rows = (new SupportCollection(array_values($teacherBuckets)))
            ->map(static function (array $row) use (&$totalMengajar, &$totalJp): array {
                $kelasNames = array_values($row['kelas_set']);
                sort($kelasNames, SORT_NATURAL | SORT_FLAG_CASE);

                $hariKeys = array_keys($row['hari_set']);
                sort($hariKeys);
                $hariNames = array_map(
                    static fn (int $h): string => JadwalPelajaran::HARI_OPTIONS[$h] ?? (string) $h,
                    $hariKeys
                );

                $totalMengajar += (int) $row['mengajar_count'];
                $totalJp += (int) $row['jp_count'];

                return [
                    'nipy' => $row['nipy'],
                    'nama_guru' => $row['nama_guru'],
                    'mengajar_count' => (int) $row['mengajar_count'],
                    'jp_count' => (int) $row['jp_count'],
                    'kelas_count' => count($kelasNames),
                    'kelas_names' => $kelasNames,
                    'hari_count' => count($hariNames),
                    'hari_names' => $hariNames,
                ];
            })
            ->sort(static function (array $a, array $b): int {
                $jpCmp = $b['jp_count'] <=> $a['jp_count'];

                return $jpCmp !== 0 ? $jpCmp : strnatcasecmp($a['nama_guru'], $b['nama_guru']);
            })
            ->values();

        return [
            'rows' => $rows,
            'totals' => [
                'guru' => $rows->count(),
                'mengajar' => $totalMengajar,
                'jp' => $totalJp,
                'kelas' => count($allKelasSet),
                'hari' => count($allHariSet),
            ],
        ];
    }

    private function resolveLogoDataUri(): ?string
    {
        $path = public_path('storage/logo/samping.png');
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $binary = @file_get_contents($path);
        if ($binary === false || $binary === '') {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($binary);
    }

    /**
     * Mengambil opsi dropdown untuk form tambah dan edit jadwal pelajaran dalam query minimal tanpa N+1.
     *
     * @param  array<string, mixed>  $defaults
     * @return array{
     *     tahunAjaranOptions: Collection<int, TahunAjaran>,
     *     kelasOptions: Collection<int, Kelas>,
     *     jamPelajaranOptions: Collection<int, JamPelajaran>,
     *     mataPelajaranOptions: Collection<int, MataPelajaran>,
     *     guruOptions: Collection<int, Karyawan>,
     *     hariOptions: array<int, string>,
     *     nonMapelPresets: list<string>,
     *     defaults: array{tahun_ajaran_id: string, kelas_id: string, jam_pelajaran_id: string, hari: string}
     * }
     */
    public function getFormOptions(array $defaults = [], ?User $user = null): array
    {
        $tahunAjaranOptions = $this->getTahunAjaranOptions();
        $activeTahunAjaran = $tahunAjaranOptions->firstWhere('is_active', true);

        $defaultTa = $this->resolvePositiveInt($defaults['tahun_ajaran_id'] ?? null)
            ?? $activeTahunAjaran?->id;

        return [
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'kelasOptions' => $this->scopeService()
                ->scopeBySekolah(
                    Kelas::query()->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'nama_kelas', 'jenjang_kelas', 'tingkatan_kelas']),
                    $user
                )
                ->orderBy('jenjang_kelas')
                ->orderBy('tingkatan_kelas')
                ->orderBy('nama_kelas')
                ->get(),
            'jamPelajaranOptions' => $this->scopeService()
                ->scopeBySekolah(
                    JamPelajaran::query()->select(['id', 'akademik_master_sekolah_id', 'jam_ke', 'unit', 'jam_mulai', 'jam_selesai', 'keterangan']),
                    $user
                )
                ->ordered()
                ->get(),
            'mataPelajaranOptions' => $this->scopeService()
                ->scopeByJenjang(
                    MataPelajaran::query()->select(['id', 'singkatan', 'nama_mata_pelajaran', 'sifat', 'unit', 'urutan', 'status']),
                    $user,
                    'unit'
                )
                ->orderByDesc('status')
                ->orderBy('unit')
                ->orderBy('urutan')
                ->orderBy('nama_mata_pelajaran')
                ->get(),
            'guruOptions' => $this->scopeService()->getOrderedEmployees($user),
            'hariOptions' => JadwalPelajaran::HARI_OPTIONS,
            'nonMapelPresets' => JadwalPelajaran::NON_MAPEL_PRESETS,
            'defaults' => [
                'tahun_ajaran_id' => $defaultTa !== null ? (string) $defaultTa : '',
                'kelas_id' => trim((string) ($defaults['kelas_id'] ?? '')),
                'jam_pelajaran_id' => trim((string) ($defaults['jam_pelajaran_id'] ?? '')),
                'hari' => trim((string) ($defaults['hari'] ?? '')),
            ],
        ];
    }

    /**
     * Memvalidasi aturan konsistensi tahun ajaran, kesesuaian unit, serta anti-bentrok jadwal guru.
     *
     * @param  array<string, mixed>  $data
     */
    public function validateScheduleRules(
        Validator $validator,
        array $data,
        int|string|null $ignoreId = null,
        ?User $user = null
    ): void {
        $tahunAjaranId = (int) ($data['akademik_master_tahun_ajaran_id'] ?? 0);
        $kelasId = (int) ($data['akademik_master_kelas_id'] ?? 0);
        $jamId = (int) ($data['akademik_pelajaran_jam_pelajaran_id'] ?? 0);
        $mapelId = isset($data['akademik_pelajaran_mata_pelajaran_id']) && $data['akademik_pelajaran_mata_pelajaran_id'] !== null
            ? (int) $data['akademik_pelajaran_mata_pelajaran_id']
            : null;
        $guruNipy = isset($data['karyawan_nipy']) ? trim((string) $data['karyawan_nipy']) : '';
        $hari = (int) ($data['hari'] ?? 0);
        $isActive = (bool) ($data['status'] ?? true);

        $kelas = Kelas::query()
            ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'nama_kelas', 'jenjang_kelas'])
            ->find($kelasId);
        $jam = JamPelajaran::query()
            ->select(['id', 'akademik_master_sekolah_id', 'jam_ke', 'unit', 'jam_mulai', 'jam_selesai'])
            ->find($jamId);
        $mapel = $mapelId !== null
            ? MataPelajaran::query()->select(['id', 'unit', 'nama_mata_pelajaran'])->find($mapelId)
            : null;

        if (! $kelas || ! $jam) {
            return;
        }

        if ($user !== null && $user->isAdminUnit() && ! $this->scopeService()->authorizeModelForAdminUnit($user, $kelas)) {
            $validator->errors()->add(
                'akademik_master_kelas_id',
                'Anda tidak memiliki kewenangan mengelola jadwal pada unit kelas tersebut.'
            );
        }

        if ((int) $kelas->akademik_master_tahun_ajaran_id !== $tahunAjaranId) {
            $validator->errors()->add(
                'akademik_master_kelas_id',
                'Kelas yang dipilih tidak termasuk dalam tahun ajaran tersebut.'
            );
        }

        $kelasSekolahId = $kelas->akademik_master_sekolah_id !== null ? (int) $kelas->akademik_master_sekolah_id : null;
        $jamSekolahId = $jam->akademik_master_sekolah_id !== null ? (int) $jam->akademik_master_sekolah_id : null;
        $kelasUnit = strtoupper(trim((string) $kelas->jenjang_kelas));
        $jamUnit = strtoupper(trim((string) $jam->unit));

        if ($kelasSekolahId !== null && $jamSekolahId !== null && $kelasSekolahId !== $jamSekolahId) {
            $validator->errors()->add(
                'akademik_pelajaran_jam_pelajaran_id',
                'Jam pelajaran yang dipilih milik unit sekolah lain.'
            );
        } elseif ($kelasUnit !== '' && $jamUnit !== '' && $kelasUnit !== $jamUnit) {
            $validator->errors()->add(
                'akademik_pelajaran_jam_pelajaran_id',
                "Jam pelajaran unit {$jamUnit} tidak sesuai dengan unit kelas ({$kelasUnit})."
            );
        }

        if ($mapel !== null) {
            $mapelUnit = strtoupper(trim((string) $mapel->unit));
            if ($kelasUnit !== '' && $mapelUnit !== '' && $kelasUnit !== $mapelUnit) {
                $validator->errors()->add(
                    'akademik_pelajaran_mata_pelajaran_id',
                    "Mata pelajaran unit {$mapelUnit} tidak sesuai dengan unit kelas ({$kelasUnit})."
                );
            }
        }

        if (! $isActive || $guruNipy === '') {
            return;
        }

        $targetMulai = JamPelajaran::formatTimeShort($jam->jam_mulai);
        $targetSelesai = JamPelajaran::formatTimeShort($jam->jam_selesai);

        $existingTeacherSchedules = JadwalPelajaran::query()
            ->select([
                'id',
                'akademik_master_kelas_id',
                'akademik_pelajaran_jam_pelajaran_id',
                'karyawan_nipy',
                'hari',
                'status',
            ])
            ->with([
                'kelas:id,nama_kelas,jenjang_kelas',
                'jamPelajaran:id,jam_ke,unit,jam_mulai,jam_selesai',
            ])
            ->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            ->where('hari', $hari)
            ->where('karyawan_nipy', $guruNipy)
            ->where('status', true)
            ->when($ignoreId !== null, static fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->get();

        foreach ($existingTeacherSchedules as $existing) {
            if (! $existing->jamPelajaran) {
                continue;
            }

            $existingMulai = JamPelajaran::formatTimeShort($existing->jamPelajaran->jam_mulai);
            $existingSelesai = JamPelajaran::formatTimeShort($existing->jamPelajaran->jam_selesai);

            if (self::hasTimeOverlap($targetMulai, $targetSelesai, $existingMulai, $existingSelesai)) {
                $conflictKelas = $existing->kelas?->nama_kelas ?? 'kelas lain';
                $validator->errors()->add(
                    'karyawan_nipy',
                    "Jadwal guru bentrok dengan kelas {$conflictKelas} pada pukul {$existingMulai} - {$existingSelesai}."
                );
                break;
            }
        }
    }

    /**
     * Memeriksa apakah dua rentang waktu (H:i) saling beririsan.
     */
    public static function hasTimeOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        if (
            preg_match('/^\d{2}:\d{2}$/', $startA) !== 1
            || preg_match('/^\d{2}:\d{2}$/', $endA) !== 1
            || preg_match('/^\d{2}:\d{2}$/', $startB) !== 1
            || preg_match('/^\d{2}:\d{2}$/', $endB) !== 1
        ) {
            return false;
        }

        return $startA < $endB && $endA > $startB;
    }

    /**
     * Menyimpan data jadwal pelajaran baru.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $user = null): JadwalPelajaran
    {
        if ($user !== null) {
            $kelas = Kelas::query()
                ->select(['id', 'akademik_master_sekolah_id', 'jenjang_kelas'])
                ->findOrFail((int) $data['akademik_master_kelas_id']);
            $this->scopeService()->authorizeSekolahId($user, $kelas->akademik_master_sekolah_id, $kelas->jenjang_kelas);
        }

        return JadwalPelajaran::create($data);
    }

    /**
     * Memperbarui data jadwal pelajaran.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(JadwalPelajaran $jadwalPelajaran, array $data, ?User $user = null): bool
    {
        if ($user !== null) {
            $kelas = Kelas::query()
                ->select(['id', 'akademik_master_sekolah_id', 'jenjang_kelas'])
                ->findOrFail((int) $data['akademik_master_kelas_id']);
            $this->scopeService()->authorizeSekolahId($user, $kelas->akademik_master_sekolah_id, $kelas->jenjang_kelas);
        }

        return $jadwalPelajaran->update($data);
    }

    /**
     * Menghapus data jadwal pelajaran.
     */
    public function delete(JadwalPelajaran $jadwalPelajaran): bool
    {
        return (bool) $jadwalPelajaran->delete();
    }

    /**
     * Mengubah status aktif/nonaktif jadwal pelajaran secara cepat.
     */
    public function toggleStatus(JadwalPelajaran $jadwalPelajaran): bool
    {
        return $jadwalPelajaran->update([
            'status' => ! (bool) $jadwalPelajaran->status,
        ]);
    }

    /**
     * Menghitung ringkasan jumlah jadwal per hari dan status dalam satu query agregat tanpa N+1.
     *
     * @param  array<string, mixed>  $filters
     * @return array{total: int, aktif: int, nonaktif: int, per_hari: array<int, int>}
     */
    private function getHariStatistics(array $filters, ?User $user = null): array
    {
        $tahunAjaranId = $this->resolvePositiveInt($filters['tahun_ajaran_id'] ?? null);
        $unit = strtoupper(trim((string) ($filters['unit'] ?? '')));
        $kelasId = $this->resolvePositiveInt($filters['kelas_id'] ?? null);
        $status = trim((string) ($filters['status'] ?? self::FILTER_ALL));

        $rows = $this->scopeService()
            ->scopeByKelasSekolah(
                JadwalPelajaran::query()
                    ->selectRaw('hari, COUNT(*) as total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as total_aktif')
                    ->when(
                        $tahunAjaranId !== null,
                        static fn (Builder $query) => $query->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
                    )
                    ->when($unit !== '' && $unit !== 'ALL', function (Builder $query) use ($unit): void {
                        $variants = $this->unitVariants($unit);
                        $query->whereHas('kelas', static function (Builder $kelasQuery) use ($variants): void {
                            $kelasQuery->whereIn('jenjang_kelas', $variants);
                        });
                    })
                    ->when(
                        $kelasId !== null,
                        static fn (Builder $query) => $query->where('akademik_master_kelas_id', $kelasId)
                    )
                    ->when(
                        $status === '1' || $status === '0',
                        static fn (Builder $query) => $query->where('status', $status === '1')
                    ),
                $user,
                'kelas'
            )
            ->groupBy('hari')
            ->get();

        $perHari = array_fill_keys(array_keys(JadwalPelajaran::HARI_OPTIONS), 0);
        $total = 0;
        $aktif = 0;

        foreach ($rows as $row) {
            $hariCode = (int) ($row->hari ?? 0);
            $hariTotal = (int) ($row->total ?? 0);
            $hariAktif = (int) ($row->total_aktif ?? 0);

            if (array_key_exists($hariCode, $perHari)) {
                $perHari[$hariCode] = $hariTotal;
            }
            $total += $hariTotal;
            $aktif += $hariAktif;
        }

        return [
            'total' => $total,
            'aktif' => $aktif,
            'nonaktif' => max(0, $total - $aktif),
            'per_hari' => $perHari,
        ];
    }

    /**
     * Membangun matriks mingguan (Senin-Jumat per Jam Ke) di memori tanpa query tambahan per sel.
     *
     * @param  Collection<int, JadwalPelajaran>  $jadwalPelajaran
     * @return array{
     *     jamSlots: Collection<int, JamPelajaran>,
     *     grid: array<int, array<int, JadwalPelajaran>>,
     *     mergedCells: array<int, array<int, array{
     *         skip: bool,
     *         rowspan: int,
     *         slots: list<JadwalPelajaran>,
     *         jamSlots: list<JamPelajaran>,
     *         rentangWaktu: string,
     *         isMerged: bool
     *     }>>
     * }
     */
    private function buildWeeklyMatrix(Kelas $selectedKelas, Collection $jadwalPelajaran): array
    {
        $sekolahId = $selectedKelas->akademik_master_sekolah_id !== null && (int) $selectedKelas->akademik_master_sekolah_id > 0
            ? (int) $selectedKelas->akademik_master_sekolah_id
            : null;
        $unit = strtoupper(trim((string) $selectedKelas->jenjang_kelas));

        $jamSlots = JamPelajaran::query()
            ->select(['id', 'akademik_master_sekolah_id', 'jam_ke', 'unit', 'jam_mulai', 'jam_selesai', 'keterangan'])
            ->when($sekolahId !== null, static function (Builder $q) use ($sekolahId, $unit): void {
                $q->where(static function (Builder $nested) use ($sekolahId, $unit): void {
                    $nested->where('akademik_master_sekolah_id', $sekolahId)
                        ->orWhere(static function (Builder $fallback) use ($unit): void {
                            $fallback->whereNull('akademik_master_sekolah_id')
                                ->when($unit !== '', static fn (Builder $uq) => $uq->where('unit', $unit));
                        });
                });
            })
            ->when($sekolahId === null && $unit !== '', static fn (Builder $q) => $q->where('unit', $unit))
            ->ordered()
            ->get();

        $grid = [];
        foreach ($jadwalPelajaran as $item) {
            if ((int) $item->akademik_master_kelas_id !== (int) $selectedKelas->id) {
                continue;
            }
            $grid[(int) $item->akademik_pelajaran_jam_pelajaran_id][(int) $item->hari] = $item;
        }

        return [
            'jamSlots' => $jamSlots,
            'grid' => $grid,
            'mergedCells' => self::buildMergedMatrixCells($jamSlots, $grid, array_keys(JadwalPelajaran::HARI_OPTIONS)),
        ];
    }

    /**
     * Menghitung sel matriks mingguan dengan penggabungan visual (rowspan) bagi slot berurutan yang identik.
     *
     * @param  iterable<int, JamPelajaran>  $jamSlots
     * @param  array<int, array<int, JadwalPelajaran|list<JadwalPelajaran>|null>>  $grid
     * @param  list<int>  $hariKeys
     * @return array<int, array<int, array{
     *     skip: bool,
     *     rowspan: int,
     *     slots: list<JadwalPelajaran>,
     *     jamSlots: list<JamPelajaran>,
     *     rentangWaktu: string,
     *     isMerged: bool
     * }>>
     */
    public static function buildMergedMatrixCells(
        iterable $jamSlots,
        array $grid,
        array $hariKeys,
        bool $includeClass = false
    ): array {
        /** @var list<JamPelajaran> $orderedJams */
        $orderedJams = [];
        foreach ($jamSlots as $jamSlot) {
            if ($jamSlot instanceof JamPelajaran) {
                $orderedJams[] = $jamSlot;
            }
        }

        $cells = [];
        $totalRows = count($orderedJams);

        foreach ($hariKeys as $hariCode) {
            for ($rowIndex = 0; $rowIndex < $totalRows; $rowIndex++) {
                $currentJam = $orderedJams[$rowIndex];
                $currentJamId = (int) $currentJam->id;

                if (isset($cells[$currentJamId][$hariCode]) && $cells[$currentJamId][$hariCode]['skip']) {
                    continue;
                }

                $cellSlots = self::normalizeCellSlots($grid[$currentJamId][$hariCode] ?? null);
                if (count($cellSlots) !== 1) {
                    $cells[$currentJamId][$hariCode] = [
                        'skip' => false,
                        'rowspan' => 1,
                        'slots' => $cellSlots,
                        'jamSlots' => [$currentJam],
                        'rentangWaktu' => $currentJam->rentang_waktu,
                        'isMerged' => false,
                    ];

                    continue;
                }

                $anchorSlot = $cellSlots[0];
                $mergedSlots = [$anchorSlot];
                $mergedJamSlots = [$currentJam];

                for ($nextIndex = $rowIndex + 1; $nextIndex < $totalRows; $nextIndex++) {
                    $previousJam = $orderedJams[$nextIndex - 1];
                    $nextJam = $orderedJams[$nextIndex];

                    if (! self::areJamSlotsConsecutive($previousJam, $nextJam)) {
                        break;
                    }

                    $nextJamId = (int) $nextJam->id;
                    $nextSlots = self::normalizeCellSlots($grid[$nextJamId][$hariCode] ?? null);
                    if (count($nextSlots) !== 1) {
                        break;
                    }

                    if (! self::areScheduleSlotsEquivalent($anchorSlot, $nextSlots[0], $includeClass)) {
                        break;
                    }

                    $mergedSlots[] = $nextSlots[0];
                    $mergedJamSlots[] = $nextJam;

                    $cells[$nextJamId][$hariCode] = [
                        'skip' => true,
                        'rowspan' => 0,
                        'slots' => [],
                        'jamSlots' => [],
                        'rentangWaktu' => '',
                        'isMerged' => false,
                    ];
                }

                $spanCount = count($mergedSlots);
                $cells[$currentJamId][$hariCode] = [
                    'skip' => false,
                    'rowspan' => $spanCount,
                    'slots' => $mergedSlots,
                    'jamSlots' => $mergedJamSlots,
                    'rentangWaktu' => self::formatMergedTimeRange($mergedJamSlots[0], $mergedJamSlots[$spanCount - 1]),
                    'isMerged' => $spanCount > 1,
                ];
            }
        }

        return $cells;
    }

    /**
     * Mengelompokkan daftar slot jadwal dalam satu hari menjadi blok berurutan yang identik (agenda & mobile view).
     *
     * @param  iterable<int, JadwalPelajaran>  $daySlots
     * @return SupportCollection<int, array{
     *     primary: JadwalPelajaran,
     *     slots: list<JadwalPelajaran>,
     *     jamSlots: list<JamPelajaran>,
     *     span: int,
     *     rentangWaktu: string,
     *     jamRangeLabel: string,
     *     isMerged: bool
     * }>
     */
    public static function mergeConsecutiveAgendaSlots(iterable $daySlots, bool $includeClass = false): SupportCollection
    {
        $sortedSlots = (new SupportCollection($daySlots))
            ->filter(static fn (mixed $slot): bool => $slot instanceof JadwalPelajaran)
            ->sortBy(static function (JadwalPelajaran $slot): array {
                $jam = $slot->relationLoaded('jamPelajaran') ? $slot->jamPelajaran : null;

                return [
                    $jam ? (int) $jam->jam_ke : PHP_INT_MAX,
                    (string) ($jam?->jam_mulai ?? '99:99:99'),
                    (int) ($slot->id ?? 0),
                ];
            })
            ->values();

        if ($sortedSlots->isEmpty()) {
            return new SupportCollection;
        }

        $groups = [];
        foreach ($sortedSlots as $slot) {
            $slotJam = $slot->relationLoaded('jamPelajaran') ? $slot->jamPelajaran : null;
            $lastGroupIndex = count($groups) - 1;

            if ($lastGroupIndex >= 0) {
                $lastSlots = $groups[$lastGroupIndex]['slots'];
                $lastSlot = $lastSlots[count($lastSlots) - 1];
                $lastJam = $lastSlot->relationLoaded('jamPelajaran') ? $lastSlot->jamPelajaran : null;

                if (
                    $lastJam instanceof JamPelajaran
                    && $slotJam instanceof JamPelajaran
                    && self::areJamSlotsConsecutive($lastJam, $slotJam)
                    && self::areScheduleSlotsEquivalent($lastSlot, $slot, $includeClass)
                ) {
                    $groups[$lastGroupIndex]['slots'][] = $slot;
                    $groups[$lastGroupIndex]['jamSlots'][] = $slotJam;
                    $span = count($groups[$lastGroupIndex]['slots']);
                    $groups[$lastGroupIndex]['span'] = $span;
                    $groups[$lastGroupIndex]['rentangWaktu'] = self::formatMergedTimeRange(
                        $groups[$lastGroupIndex]['jamSlots'][0],
                        $slotJam
                    );
                    $groups[$lastGroupIndex]['jamRangeLabel'] = self::formatJamRangeLabel($groups[$lastGroupIndex]['jamSlots']);
                    $groups[$lastGroupIndex]['isMerged'] = $span > 1;

                    continue;
                }
            }

            $jamList = $slotJam instanceof JamPelajaran ? [$slotJam] : [];
            $groups[] = [
                'primary' => $slot,
                'slots' => [$slot],
                'jamSlots' => $jamList,
                'span' => 1,
                'rentangWaktu' => $slotJam?->rentang_waktu ?? '-',
                'jamRangeLabel' => self::formatJamRangeLabel($jamList),
                'isMerged' => false,
            ];
        }

        return new SupportCollection($groups);
    }

    public static function areJamSlotsConsecutive(?JamPelajaran $prev, ?JamPelajaran $next): bool
    {
        if (! $prev instanceof JamPelajaran || ! $next instanceof JamPelajaran) {
            return false;
        }

        if ((int) $next->jam_ke !== (int) $prev->jam_ke + 1) {
            return false;
        }

        $prevUnit = strtoupper(trim((string) ($prev->unit ?? '')));
        $nextUnit = strtoupper(trim((string) ($next->unit ?? '')));
        if ($prevUnit !== '' && $nextUnit !== '' && $prevUnit !== $nextUnit) {
            return false;
        }

        $prevEnd = JamPelajaran::formatTimeShort($prev->jam_selesai);
        $nextStart = JamPelajaran::formatTimeShort($next->jam_mulai);
        if ($prevEnd !== '-' && $nextStart !== '-' && $prevEnd !== $nextStart) {
            return false;
        }

        return true;
    }

    public static function areScheduleSlotsEquivalent(
        JadwalPelajaran $first,
        JadwalPelajaran $second,
        bool $includeClass = false
    ): bool {
        if ((int) ($first->hari ?? 0) !== (int) ($second->hari ?? 0)) {
            return false;
        }

        if ($includeClass && (int) ($first->akademik_master_kelas_id ?? 0) !== (int) ($second->akademik_master_kelas_id ?? 0)) {
            return false;
        }

        if ((bool) $first->status !== (bool) $second->status) {
            return false;
        }

        if ((int) ($first->akademik_pelajaran_mata_pelajaran_id ?? 0) !== (int) ($second->akademik_pelajaran_mata_pelajaran_id ?? 0)) {
            return false;
        }

        if (trim((string) ($first->karyawan_nipy ?? '')) !== trim((string) ($second->karyawan_nipy ?? ''))) {
            return false;
        }

        if (mb_strtolower(trim((string) ($first->ruang ?? ''))) !== mb_strtolower(trim((string) ($second->ruang ?? '')))) {
            return false;
        }

        return mb_strtolower(trim((string) ($first->keterangan ?? ''))) === mb_strtolower(trim((string) ($second->keterangan ?? '')));
    }

    public static function formatMergedTimeRange(?JamPelajaran $start, ?JamPelajaran $end): string
    {
        if (! $start instanceof JamPelajaran) {
            return '-';
        }

        if (! $end instanceof JamPelajaran || $start === $end) {
            return $start->rentang_waktu;
        }

        $mulai = JamPelajaran::formatTimeShort($start->jam_mulai);
        $selesai = JamPelajaran::formatTimeShort($end->jam_selesai);

        if ($mulai === '-' && $selesai === '-') {
            return '-';
        }

        return "{$mulai} - {$selesai}";
    }

    /**
     * @param  list<JamPelajaran>  $jamSlots
     */
    public static function formatJamRangeLabel(array $jamSlots): string
    {
        if ($jamSlots === []) {
            return 'Jam ke--';
        }

        if (count($jamSlots) === 1) {
            return 'Jam ke-'.($jamSlots[0]->jam_ke ?? '-');
        }

        $first = $jamSlots[0]->jam_ke ?? '-';
        $last = $jamSlots[count($jamSlots) - 1]->jam_ke ?? '-';

        return "Jam ke-{$first}–{$last}";
    }

    /**
     * @return list<JadwalPelajaran>
     */
    private static function normalizeCellSlots(mixed $entry): array
    {
        if ($entry instanceof JadwalPelajaran) {
            return [$entry];
        }

        if (! is_array($entry)) {
            return [];
        }

        return array_values(array_filter(
            $entry,
            static fn (mixed $item): bool => $item instanceof JadwalPelajaran
        ));
    }

    /**
     * @return Collection<int, TahunAjaran>
     */
    private function getTahunAjaranOptions(): Collection
    {
        return TahunAjaran::query()
            ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
            ->orderByDesc('is_active')
            ->orderByDesc('nama_tahun_ajaran')
            ->orderBy('semester')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, Kelas>
     */
    private function getKelasOptions(?int $tahunAjaranId, string $unit, ?User $user = null): Collection
    {
        $normalizedUnit = strtoupper(trim($unit));

        return $this->scopeService()
            ->scopeBySekolah(
                Kelas::query()
                    ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'nama_kelas', 'jenjang_kelas', 'tingkatan_kelas'])
                    ->when(
                        $tahunAjaranId !== null,
                        static fn (Builder $query) => $query->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
                    )
                    ->when($normalizedUnit !== '' && $normalizedUnit !== 'ALL', function (Builder $query) use ($normalizedUnit): void {
                        $query->whereIn($query->qualifyColumn('jenjang_kelas'), $this->unitVariants($normalizedUnit));
                    }),
                $user
            )
            ->orderBy('jenjang_kelas')
            ->orderBy('tingkatan_kelas')
            ->orderBy('nama_kelas')
            ->get();
    }

    /**
     * @return list<string>
     */
    private function unitVariants(string $unit): array
    {
        $upper = strtoupper(trim($unit));

        return array_values(array_unique([
            $upper,
            strtolower($upper),
            ucfirst(strtolower($upper)),
        ]));
    }

    private function resolvePositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && $value !== '' && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }
}
