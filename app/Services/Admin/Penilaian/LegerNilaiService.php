<?php

namespace App\Services\Admin\Penilaian;

use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaT2q;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\User;
use App\Services\Admin\DataMaster\AnggotaKelasService;
use App\Services\Admin\DataMaster\SekolahService;
use App\Services\Admin\DataMaster\TitimangsaService;
use App\Services\Admin\T2q\T2qRaporResolverService;
use App\Services\Admin\UnitScopeService;
use App\Services\WaliKelas\WaliKelasScopeService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class LegerNilaiService
{
    public function __construct(
        protected ?UnitScopeService $unitScopeService = null,
        protected ?WaliKelasScopeService $waliScopeService = null,
        protected ?AnggotaKelasService $anggotaKelasService = null,
        protected ?SekolahService $sekolahService = null,
        protected ?TitimangsaService $titimangsaService = null,
        protected ?T2qRaporResolverService $t2qRaporResolver = null,
        protected ?KenaikanKelasService $kenaikanKelasService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
        $this->waliScopeService ??= new WaliKelasScopeService;
        $this->anggotaKelasService ??= new AnggotaKelasService;
        $this->sekolahService ??= new SekolahService;
        $this->titimangsaService ??= new TitimangsaService;
        $this->t2qRaporResolver ??= new T2qRaporResolverService;
        $this->kenaikanKelasService ??= new KenaikanKelasService(
            $this->unitScopeService,
            $this->waliScopeService,
            $this->anggotaKelasService
        );
    }

    public function normalizePeriode(mixed $value): string
    {
        return strtolower(trim((string) $value)) === PeriodeTp::PERIODE_SEMESTER
            ? PeriodeTp::PERIODE_SEMESTER
            : PeriodeTp::PERIODE_MID;
    }

    /**
     * Menyusun payload Leger Nilai & Rekap Rapor untuk Preview Web, Export Excel, dan Export PDF (DRY & anti-N+1).
     *
     * @return array<string, mixed>
     */
    public function getWorkspaceData(
        User $user,
        ?int $requestedTaId = null,
        ?int $requestedKelasId = null,
        string $periodeInput = PeriodeTp::PERIODE_MID,
        bool $preferWaliScope = false
    ): array {
        $isAdminUser = $user->hasRole('super admin') || $user->hasRole('admin unit');
        $useAdminMode = $isAdminUser && ! $preferWaliScope;
        $periode = $this->normalizePeriode($periodeInput);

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
                ...$this->emptyLegerPayload($useAdminMode, $isEligible, $ineligibleReason, $peranDiKelas, $periode),
                'tahunAjaranOptions' => $tahunAjaranOptions,
                'selectedTahunAjaran' => $selectedTa,
                'selectedTahunAjaranId' => $selectedTa?->id,
                'kelasOptions' => $kelasOptions,
                'selectedKelas' => $selectedKelas,
            ];
        }

        return [
            ...$this->buildLegerPayloadForKelas($selectedKelas, $periode),
            'isAdminMode' => $useAdminMode,
            'isEligible' => true,
            'ineligibleReason' => null,
            'peranDiKelas' => $peranDiKelas,
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'selectedTahunAjaran' => $selectedTa,
            'selectedTahunAjaranId' => $selectedTa->id,
            'kelasOptions' => $kelasOptions,
            'selectedKelas' => $selectedKelas,
        ];
    }

    /**
     * Menyusun payload Leger Nilai lengkap untuk 1 kelas (dipakai bersama oleh Preview, Excel Export, & PDF Export).
     *
     * @return array<string, mixed>
     */
    public function buildLegerPayloadForKelas(Kelas $kelas, string $periodeInput = PeriodeTp::PERIODE_MID): array
    {
        $periode = $this->normalizePeriode($periodeInput);
        $kelas->loadMissing([
            'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
            'sekolah:id,kode_unit,jenjang_kelas,nama_sekolah,nama_yayasan,alamat,rt,rw,kelurahan,kecamatan,kabupaten,provinsi,kode_pos,telepon,email,website,npsn',
            'waliKelas:nipy,nama_lengkap,gelar',
            'pendamping:nipy,nama_lengkap,gelar',
        ]);

        $ta = $kelas->tahunAjaran;
        $isSd = strtoupper(trim((string) $kelas->jenjang_kelas)) === Kkm::TARGET_UNIT;
        $isSemesterDua = KeputusanKenaikanKelas::isSemesterDuaTahunAjaran($ta);
        $showKeputusan = $periode === PeriodeTp::PERIODE_SEMESTER && $isSemesterDua;

        $students = $this->waliScopeService->sortAnggotaByStudentName(
            $this->anggotaKelasService
                ->buildIndexQuery((int) $kelas->akademik_master_tahun_ajaran_id, (int) $kelas->id)
                ->with(['siswa:nis,nama_lengkap,nisn,jenis_kelamin,status'])
                ->get()
        );
        $anggotaIds = $students->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();

        $mapels = $isSd
            ? MataPelajaran::query()
                ->select(['id', 'akademik_pelajaran_kelompok_pelajaran_id', 'singkatan', 'nama_mata_pelajaran', 'sifat', 'urutan'])
                ->with(['kelompokPelajaran:id,kode,kelompok,urutan'])
                ->where('unit', Kkm::TARGET_UNIT)
                ->where('status', true)
                ->ordered()
                ->get()
            : new EloquentCollection;

        $rekapLookup = [];
        $ekskulByAnggota = collect();
        $t2qByAnggota = collect();

        if ($anggotaIds !== []) {
            if ($isSd && $mapels->isNotEmpty()) {
                $rekapRows = RekapMapel::query()
                    ->select([
                        'id',
                        'akademik_pelajaran_mata_pelajaran_id',
                        'anggota_kelas_id',
                        'nilai_akhir_rapor',
                        'predikat_rapor',
                        'tuntas_kkm',
                    ])
                    ->where('akademik_master_tahun_ajaran_id', $kelas->akademik_master_tahun_ajaran_id)
                    ->whereIn('anggota_kelas_id', $anggotaIds)
                    ->where('periode', $periode)
                    ->whereNotNull('nilai_akhir_rapor')
                    ->get();

                foreach ($rekapRows as $rekap) {
                    $rekapLookup["{$rekap->anggota_kelas_id}:{$rekap->akademik_pelajaran_mata_pelajaran_id}"] = $rekap;
                }
            }

            $ekskulByAnggota = AnggotaEkstrakurikuler::query()
                ->select(['id', 'anggota_kelas_id', 'akademik_master_ekstrakuler_id', 'nilai', 'predikat'])
                ->with(['ekstrakurikuler:id,nama_ekstrakurikuler,sifat'])
                ->whereIn('anggota_kelas_id', $anggotaIds)
                ->get()
                ->groupBy('anggota_kelas_id');

            $t2qByAnggota = AnggotaT2q::query()
                ->select(['id', 'anggota_kelas_id', 'karyawan_nipy', 'tingkat'])
                ->whereIn('anggota_kelas_id', $anggotaIds)
                ->get()
                ->keyBy('anggota_kelas_id');
        }

        $t2qRaporByT2qId = $t2qByAnggota->isNotEmpty()
            ? $this->t2qRaporResolver->resolveForAnggotaT2qList(
                new EloquentCollection($t2qByAnggota->values()->all()),
                (int) $kelas->akademik_master_tahun_ajaran_id,
                $periode
            )
            : [];

        $presensiByAnggota = PresensiSiswa::summarizeAbsenceByAnggotaIds($anggotaIds);
        $keputusanByAnggota = $showKeputusan
            ? $this->kenaikanKelasService->loadDecisionsMapForAnggotaIds($anggotaIds)
            : [];

        $mapelSums = [];
        $mapelCounts = [];
        foreach ($mapels as $mp) {
            $mapelSums[$mp->id] = 0.0;
            $mapelCounts[$mp->id] = 0;
        }

        $rows = [];
        foreach ($students as $anggota) {
            $scoresByMapel = [];
            $jumlahNilai = 0.0;
            $scoredCount = 0;
            $tuntasCount = 0;
            $belumTuntasCount = 0;

            foreach ($mapels as $mp) {
                $rekap = $rekapLookup["{$anggota->id}:{$mp->id}"] ?? null;
                $nilai = $rekap?->nilai_akhir_rapor !== null ? (float) $rekap->nilai_akhir_rapor : null;

                $scoresByMapel[$mp->id] = [
                    'nilai' => $nilai,
                    'predikat' => $rekap?->predikat_rapor,
                    'tuntas' => $rekap?->tuntas_kkm,
                ];

                if ($nilai !== null) {
                    $jumlahNilai += $nilai;
                    $scoredCount++;
                    $mapelSums[$mp->id] += $nilai;
                    $mapelCounts[$mp->id]++;

                    if ($rekap?->tuntas_kkm === true) {
                        $tuntasCount++;
                    } elseif ($rekap?->tuntas_kkm === false) {
                        $belumTuntasCount++;
                    }
                }
            }

            $rataRapor = $scoredCount > 0 ? round($jumlahNilai / $scoredCount, 2) : null;

            $t2qItem = $t2qByAnggota->get($anggota->id);
            $t2qRapor = $t2qItem instanceof AnggotaT2q ? ($t2qRaporByT2qId[(int) $t2qItem->id] ?? null) : null;
            $t2qSummary = $this->formatT2qSummary($t2qRapor);

            $ekskulItems = $ekskulByAnggota->get($anggota->id, collect());
            $ekskulSummary = $this->formatEkskulSummary($ekskulItems);

            $presensi = $presensiByAnggota[$anggota->id] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
            $keputusan = $keputusanByAnggota[$anggota->id] ?? null;

            $rows[] = [
                'anggota' => $anggota,
                'siswa' => $anggota->siswa,
                'scores_by_mapel' => $scoresByMapel,
                'jumlah_nilai' => $scoredCount > 0 ? round($jumlahNilai, 1) : null,
                'rata_rapor' => $rataRapor,
                'scored_count' => $scoredCount,
                'tuntas_count' => $tuntasCount,
                'belum_tuntas_count' => $belumTuntasCount,
                'rank' => null,
                't2q_summary' => $t2qSummary,
                'ekskul_summary' => $ekskulSummary,
                'presensi' => $presensi,
                'keputusan' => $keputusan,
            ];
        }

        // Hitung peringkat kelas berdasarkan rata_rapor lalu jumlah_nilai tertinggi (tie-safe)
        $rankedIndices = [];
        foreach ($rows as $idx => $r) {
            if ($r['rata_rapor'] !== null) {
                $rankedIndices[$idx] = [$r['rata_rapor'], $r['jumlah_nilai'] ?? 0.0];
            }
        }
        uasort($rankedIndices, static function (array $a, array $b): int {
            $cmp = $b[0] <=> $a[0];

            return $cmp !== 0 ? $cmp : ($b[1] <=> $a[1]);
        });
        $rankNum = 0;
        $prevPair = null;
        $position = 0;
        foreach ($rankedIndices as $idx => $pair) {
            $position++;
            if ($prevPair === null || $prevPair[0] !== $pair[0] || $prevPair[1] !== $pair[1]) {
                $rankNum = $position;
                $prevPair = $pair;
            }
            $rows[$idx]['rank'] = $rankNum;
        }

        $mapelAverages = [];
        foreach ($mapels as $mp) {
            $cnt = $mapelCounts[$mp->id] ?? 0;
            $mapelAverages[$mp->id] = $cnt > 0 ? round(($mapelSums[$mp->id] ?? 0.0) / $cnt, 1) : null;
        }

        $avgValues = array_values(array_filter(array_column($rows, 'rata_rapor'), static fn ($v): bool => $v !== null));
        $classAverage = $avgValues !== [] ? round(array_sum($avgValues) / count($avgValues), 2) : null;
        $highestAverage = $avgValues !== [] ? max($avgValues) : null;

        $sekolah = $this->sekolahService->resolveByIdOrJenjang($kelas->akademik_master_sekolah_id, (string) $kelas->jenjang_kelas);
        $titimangsa = $this->titimangsaService->resolveForKelas($kelas, $periode);

        return [
            'kelas' => $kelas,
            'tahunAjaran' => $ta,
            'periode' => $periode,
            'periodeOptions' => PeriodeTp::PERIODE_OPTIONS,
            'periodeLabel' => PeriodeTp::PERIODE_OPTIONS[$periode] ?? strtoupper($periode),
            'isSd' => $isSd,
            'isSemesterDua' => $isSemesterDua,
            'showKeputusan' => $showKeputusan,
            'sekolah' => $sekolah,
            'titimangsa' => $titimangsa,
            'logoDataUri' => $this->resolveLogoDataUri(),
            'students' => $students,
            'mapels' => $mapels,
            'rows' => $rows,
            'mapelAverages' => $mapelAverages,
            'summaryStats' => [
                'total_siswa' => $students->count(),
                'total_mapel' => $mapels->count(),
                'class_average' => $classAverage,
                'highest_average' => $highestAverage,
            ],
        ];
    }

    /**
     * Memastikan user berhak mengekspor/melihat leger kelas tertentu (Anti-IDOR untuk Admin Unit & Wali Kelas).
     */
    public function authorizeExportForKelas(User $user, Kelas $kelas): void
    {
        if (! $user->hasAnyRole(['super admin', 'admin unit', 'wali kelas'])) {
            abort(403, 'Akses ditolak. Fitur Leger Nilai & Rekap Rapor hanya untuk Admin atau Wali Kelas.');
        }

        Gate::forUser($user)->authorize('view', $kelas);
    }

    public function buildExportFilename(Kelas $kelas, string $periode, string $extension): string
    {
        $slugKelas = Str::slug((string) $kelas->nama_kelas) ?: 'kelas';
        $normPeriode = $this->normalizePeriode($periode);

        return "leger-nilai-{$slugKelas}-{$normPeriode}.{$extension}";
    }

    /**
     * @param  array<string, mixed>|null  $t2qRapor
     */
    private function formatT2qSummary(?array $t2qRapor): string
    {
        if ($t2qRapor === null) {
            return '-';
        }

        $parts = [];
        $tahsin = $t2qRapor['tahsin'] ?? null;
        $tahfizh = $t2qRapor['tahfizh'] ?? null;

        if (is_array($tahsin) && ($tahsin['has_data'] ?? false)) {
            $nilai = $tahsin['nilai'] ?? '-';
            $parts[] = "Ths: {$nilai}";
        }
        if (is_array($tahfizh) && ($tahfizh['has_data'] ?? false)) {
            $nilai = $tahfizh['nilai'] ?? '-';
            $parts[] = "Thf: {$nilai}";
        }

        return $parts !== [] ? implode(' | ', $parts) : '-';
    }

    /**
     * @param  Collection<int, AnggotaEkstrakurikuler>  $ekskulItems
     */
    private function formatEkskulSummary($ekskulItems): string
    {
        if ($ekskulItems->isEmpty()) {
            return '-';
        }

        $parts = [];
        foreach ($ekskulItems as $item) {
            $nama = $item->relationLoaded('ekstrakurikuler') ? trim((string) ($item->ekstrakurikuler?->nama_ekstrakurikuler ?? '')) : '';
            $nilai = trim((string) ($item->nilai ?? ($item->predikat ?? '')));
            if ($nama === '') {
                continue;
            }
            $parts[] = $nilai !== '' ? "{$nama} ({$nilai})" : $nama;
        }

        return $parts !== [] ? implode(', ', $parts) : '-';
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
     * @return array<string, mixed>
     */
    private function emptyLegerPayload(
        bool $isAdminMode,
        bool $isEligible,
        ?string $ineligibleReason,
        ?string $peranDiKelas,
        string $periode
    ): array {
        return [
            'isAdminMode' => $isAdminMode,
            'isEligible' => $isEligible,
            'ineligibleReason' => $ineligibleReason,
            'peranDiKelas' => $peranDiKelas,
            'periode' => $periode,
            'periodeOptions' => PeriodeTp::PERIODE_OPTIONS,
            'periodeLabel' => PeriodeTp::PERIODE_OPTIONS[$periode] ?? strtoupper($periode),
            'isSd' => false,
            'isSemesterDua' => false,
            'showKeputusan' => false,
            'sekolah' => null,
            'titimangsa' => null,
            'logoDataUri' => null,
            'students' => new EloquentCollection,
            'mapels' => new EloquentCollection,
            'rows' => [],
            'mapelAverages' => [],
            'summaryStats' => [
                'total_siswa' => 0,
                'total_mapel' => 0,
                'class_average' => null,
                'highest_average' => null,
            ],
        ];
    }
}
