<?php

namespace App\Services\GuruT2q;

use App\Models\Admin\DataMaster\AnggotaT2q;
use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\TargetCapaian;
use App\Models\Admin\Informasi\Pengumuman;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\Admin\T2q\RaporT2q;
use App\Models\Admin\T2q\YaumiyahTahfizh;
use App\Models\Admin\T2q\YaumiyahTahsin;
use App\Models\User;
use App\Services\Admin\Informasi\KalenderAkademikService;
use App\Services\Admin\T2q\T2qRaporResolverService;
use App\Services\WaliKelas\WaliKelasEkstrakurikulerService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class GuruT2qDashboardService
{
    public function __construct(
        protected ?GuruT2qScopeService $scopeService = null,
        protected ?WaliKelasEkstrakurikulerService $ekskulService = null,
        protected ?KalenderAkademikService $kalenderService = null,
        protected ?T2qRaporResolverService $raporResolverService = null
    ) {
        $this->scopeService ??= new GuruT2qScopeService;
        $this->ekskulService ??= new WaliKelasEkstrakurikulerService;
        $this->kalenderService ??= new KalenderAkademikService;
        $this->raporResolverService ??= new T2qRaporResolverService;
    }

    /**
     * Menyusun ringkasan dashboard khusus Guru T2Q (lintas jenjang, tanpa relasi menu kelas, anti-N+1).
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(User $user): array
    {
        $today = Carbon::now();
        $todayStr = $today->toDateString();
        $scope = $this->scopeService->getActiveScopeForUser($user, true);
        $activeTahunAjaran = $scope['activeTahunAjaran'];
        $nipy = (string) ($scope['nipy'] ?? '');
        $karyawanProfile = $scope['karyawanProfile'] ?? null;

        if ($activeTahunAjaran === null || $nipy === '') {
            return [
                'isEligible' => false,
                'ineligibleReason' => $activeTahunAjaran === null ? 'no_active_tahun_ajaran' : 'missing_nipy',
                'nipy' => $nipy,
                'karyawanProfile' => $karyawanProfile,
                'activeTahunAjaran' => $activeTahunAjaran,
                'todayDate' => $today,
                'activePeriode' => PeriodeTp::PERIODE_MID,
                'tingkatSummaries' => collect(),
                'studentRows' => collect(),
                'assignedEkskuls' => new EloquentCollection,
                't2qFinalisasi' => [],
                't2qCompleteness' => [],
                'stats' => $this->emptyStats(),
                'upcomingAgendas' => new EloquentCollection,
                'latestPengumuman' => new EloquentCollection,
            ];
        }

        $assignedEkskuls = new EloquentCollection(
            $this->ekskulService
                ->getAssignedEkstrakurikulerForUser($user, $activeTahunAjaran)
                ->reject(static fn (Ekstrakurikuler $eks): bool => $eks->isWajib())
                ->values()
                ->all()
        );

        if (! $scope['isEligible'] && $assignedEkskuls->isEmpty()) {
            return [
                'isEligible' => false,
                'ineligibleReason' => $scope['ineligibleReason'] ?? 'not_assigned_active_year',
                'nipy' => $nipy,
                'karyawanProfile' => $karyawanProfile,
                'activeTahunAjaran' => $activeTahunAjaran,
                'todayDate' => $today,
                'activePeriode' => PeriodeTp::PERIODE_MID,
                'tingkatSummaries' => collect(),
                'studentRows' => collect(),
                'assignedEkskuls' => new EloquentCollection,
                't2qFinalisasi' => [],
                't2qCompleteness' => [],
                'stats' => $this->emptyStats(),
                'upcomingAgendas' => new EloquentCollection,
                'latestPengumuman' => new EloquentCollection,
            ];
        }

        $isMidSemester = str_contains(strtolower((string) $activeTahunAjaran->semester), 'mid');
        $activePeriode = $isMidSemester ? PeriodeTp::PERIODE_MID : PeriodeTp::PERIODE_SEMESTER;

        /** @var EloquentCollection<int, AnggotaT2q> $members */
        $members = $scope['anggotaT2qList'];
        $anggotaIds = $members->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $tingkatOptions = $scope['tingkatOptions'];

        $todayTahsin = YaumiyahTahsin::query()
            ->withMasterRelations()
            ->forAnggotaT2qIds($anggotaIds)
            ->forTanggal($todayStr)
            ->get()
            ->keyBy('anggota_t2q_id');

        $todayTahfizh = YaumiyahTahfizh::query()
            ->withMasterRelations()
            ->forAnggotaT2qIds($anggotaIds)
            ->forTanggal($todayStr)
            ->get()
            ->keyBy('anggota_t2q_id');

        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $weekEnd = $today->copy()->startOfWeek(Carbon::MONDAY)->addDays(3)->toDateString();

        $weekTahsin = YaumiyahTahsin::query()
            ->select(['id', 'anggota_t2q_id', 'nilai', 'tanggal'])
            ->forAnggotaT2qIds($anggotaIds)
            ->forDateRange($weekStart, $weekEnd)
            ->get();

        $weekTahfizh = YaumiyahTahfizh::query()
            ->select(['id', 'anggota_t2q_id', 'nilai', 'tanggal'])
            ->forAnggotaT2qIds($anggotaIds)
            ->forDateRange($weekStart, $weekEnd)
            ->get();

        $weekScoreSum = 0.0;
        $weekScoreCount = 0;
        foreach ([$weekTahsin, $weekTahfizh] as $collection) {
            foreach ($collection as $item) {
                if ($item->nilai !== null) {
                    $weekScoreSum += (float) $item->nilai;
                    $weekScoreCount++;
                }
            }
        }
        $weekAvgScore = $weekScoreCount > 0 ? round($weekScoreSum / $weekScoreCount, 1) : null;

        $targetsByTingkat = $tingkatOptions !== []
            ? TargetCapaian::query()
                ->with([
                    'daftarJilid:id,jilid_latin,jilid_arab,jenis,urutan',
                    'surah:id,nama_surah,nama_surah_arab,jumlah_ayat',
                ])
                ->forTahunAjaran((int) $activeTahunAjaran->id)
                ->whereIn('tingkat', $tingkatOptions)
                ->orderBy('id')
                ->get()
                ->groupBy(static fn (TargetCapaian $tc): string => AnggotaT2q::normalizeTingkat($tc->tingkat))
            : collect();

        $baruCount = 0;
        $lanjutanCount = 0;
        $tingkatBuckets = [];
        $studentRows = [];

        foreach ($members as $anggota) {
            $pendaftaran = trim((string) ($anggota->pendaftaran ?? ''));
            if (strcasecmp($pendaftaran, 'Baru') === 0) {
                $baruCount++;
            } else {
                $lanjutanCount++;
            }

            $tingkat = AnggotaT2q::normalizeTingkat($anggota->tingkat ?? '') ?: '-';
            $tahsinEntry = $todayTahsin->get($anggota->id);
            $tahfizhEntry = $todayTahfizh->get($anggota->id);

            if (! isset($tingkatBuckets[$tingkat])) {
                $targets = $targetsByTingkat->get($tingkat, collect())
                    ->map(static fn (TargetCapaian $tc): string => $tc->ringkasan_target)
                    ->filter(static fn (string $label): bool => $label !== '-')
                    ->values()
                    ->all();

                $tingkatBuckets[$tingkat] = [
                    'tingkat' => $tingkat,
                    'student_count' => 0,
                    'tahsin_today' => 0,
                    'tahfizh_today' => 0,
                    'targets' => $targets,
                ];
            }

            $tingkatBuckets[$tingkat]['student_count']++;
            if ($tahsinEntry !== null) {
                $tingkatBuckets[$tingkat]['tahsin_today']++;
            }
            if ($tahfizhEntry !== null) {
                $tingkatBuckets[$tingkat]['tahfizh_today']++;
            }

            $siswa = $anggota->relationLoaded('anggotaKelas') && $anggota->anggotaKelas?->relationLoaded('siswa')
                ? $anggota->anggotaKelas->siswa
                : null;

            $studentRows[] = [
                'anggota' => $anggota,
                'nama_siswa' => $siswa?->nama_lengkap ?? ($anggota->anggotaKelas?->siswa_nis ?? 'Siswa #'.$anggota->id),
                'nis' => $anggota->anggotaKelas?->siswa_nis ?? '-',
                'tingkat' => $tingkat,
                'pendaftaran' => $pendaftaran !== '' ? $pendaftaran : '-',
                'tahsin_today' => $tahsinEntry,
                'tahfizh_today' => $tahfizhEntry,
                'pending_today' => $tahsinEntry === null || $tahfizhEntry === null,
            ];
        }

        // Prioritaskan siswa yang belum lengkap setor hari ini agar langsung terlihat Guru T2Q
        usort($studentRows, static function (array $a, array $b): int {
            if ($a['pending_today'] !== $b['pending_today']) {
                return $a['pending_today'] ? -1 : 1;
            }

            return strnatcasecmp((string) $a['nama_siswa'], (string) $b['nama_siswa']);
        });

        $t2qFinalisasi = $scope['supervisedKelasIds'] !== []
            ? $this->scopeService->getFinalisasiSummaryForUser(
                (int) $activeTahunAjaran->id,
                $scope['supervisedKelasIds']
            )
            : [];
        $t2qCompleteness = $anggotaIds !== []
            ? $this->buildCompletenessSummary($members, (int) $activeTahunAjaran->id)
            : [];

        $upcomingAgendas = $this->kalenderService->getUpcomingForDashboard(
            $activeTahunAjaran->id,
            $today,
            null,
            null,
            null,
            4,
            true
        );

        $t2qSekolahIds = $members
            ->map(static fn (AnggotaT2q $m): int => (int) ($m->anggotaKelas?->kelas?->akademik_master_sekolah_id ?? 0))
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $t2qJenjangs = $members
            ->map(static fn (AnggotaT2q $m): string => strtoupper(trim((string) ($m->anggotaKelas?->kelas?->jenjang_kelas ?? ''))))
            ->filter(static fn (string $j): bool => $j !== '')
            ->unique()
            ->values()
            ->all();

        $latestPengumuman = Pengumuman::query()
            ->select(['id', 'akademik_master_tahun_ajaran_id', 'unit', 'akademik_master_sekolah_id', 'judul', 'isi', 'jenis', 'created_at'])
            ->with(['sekolah:id,kode_unit,jenjang_kelas,nama_sekolah'])
            ->forSiswa()
            ->where('akademik_master_tahun_ajaran_id', $activeTahunAjaran->id)
            ->visibleForSekolahOrUnits($t2qSekolahIds, $t2qJenjangs)
            ->orderedLatest()
            ->limit(3)
            ->get();

        $totalStudents = $members->count();
        $tahsinTodayCount = $todayTahsin->count();
        $tahfizhTodayCount = $todayTahfizh->count();

        return [
            'isEligible' => true,
            'ineligibleReason' => null,
            'nipy' => $nipy,
            'karyawanProfile' => $karyawanProfile,
            'activeTahunAjaran' => $activeTahunAjaran,
            'todayDate' => $today,
            'weekRangeLabel' => Carbon::parse($weekStart)->locale('id')->translatedFormat('d M').' – '.Carbon::parse($weekEnd)->locale('id')->translatedFormat('d M Y'),
            'activePeriode' => $activePeriode,
            'tingkatSummaries' => collect(array_values($tingkatBuckets)),
            'studentRows' => collect($studentRows),
            'assignedEkskuls' => $assignedEkskuls,
            't2qFinalisasi' => $t2qFinalisasi,
            't2qCompleteness' => $t2qCompleteness,
            'stats' => [
                'total_students' => $totalStudents,
                'baru_count' => $baruCount,
                'lanjutan_count' => $lanjutanCount,
                'tingkat_count' => count($tingkatBuckets),
                'tahsin_today_count' => $tahsinTodayCount,
                'tahfizh_today_count' => $tahfizhTodayCount,
                'tahsin_today_pct' => $totalStudents > 0 ? (int) round(($tahsinTodayCount / $totalStudents) * 100) : 0,
                'tahfizh_today_pct' => $totalStudents > 0 ? (int) round(($tahfizhTodayCount / $totalStudents) * 100) : 0,
                'week_recorded_count' => $weekTahsin->count() + $weekTahfizh->count(),
                'week_avg_score' => $weekAvgScore,
                'ekskul_count' => $assignedEkskuls->count(),
            ],
            'upcomingAgendas' => $upcomingAgendas,
            'latestPengumuman' => $latestPengumuman,
        ];
    }

    /**
     * Menghitung ringkasan kelengkapan Rekap Rapor SD & Catatan T2Q untuk periode Mid & Semester dalam 1 query.
     *
     * @param  EloquentCollection<int, AnggotaT2q>  $members
     * @return array<string, array<string, int|bool>>
     */
    public function buildCompletenessSummary(EloquentCollection $members, int $tahunAjaranId): array
    {
        if ($members->isEmpty() || $tahunAjaranId <= 0 || ! Schema::hasTable('akademik_t2q_rekap_rapor')) {
            return [];
        }

        $anggotaIds = $members->pluck('id')->map(static fn ($id): int => (int) $id)->filter(static fn (int $id): bool => $id > 0)->values()->all();
        if ($anggotaIds === []) {
            return [];
        }

        $hasCatatanStorage = $this->raporResolverService->hasCatatanStorage();
        $columns = [
            'id',
            'anggota_t2q_id',
            'periode',
            'tahsin_nilai',
            'tahsin_deskripsi',
            'tahfizh_nilai',
            'tahfizh_deskripsi',
        ];
        if ($hasCatatanStorage) {
            $columns[] = 'catatan_t2q';
        }

        $raporRows = RaporT2q::query()
            ->select($columns)
            ->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            ->whereIn('anggota_t2q_id', $anggotaIds)
            ->get();

        return $this->computeCompletenessFromRecords($members, $raporRows, $hasCatatanStorage);
    }

    /**
     * Menghitung indikator kelengkapan Rekap Rapor SD & Catatan T2Q di memori (mudah diuji tanpa DB).
     *
     * @param  EloquentCollection<int, AnggotaT2q>  $members
     * @param  Collection<int, RaporT2q>  $raporRows
     * @return array<string, array<string, int|bool>>
     */
    public function computeCompletenessFromRecords(
        EloquentCollection $members,
        Collection $raporRows,
        bool $hasCatatanStorage = true
    ): array {
        if ($members->isEmpty()) {
            return [];
        }

        $sdIdSet = [];
        foreach ($members as $member) {
            $jenjang = strtoupper(trim((string) ($member->relationLoaded('anggotaKelas') ? $member->anggotaKelas?->kelas?->jenjang_kelas : '')));
            if ($jenjang === Kkm::TARGET_UNIT) {
                $sdIdSet[(int) $member->id] = true;
            }
        }

        $allTotal = $members->count();
        $sdTotal = count($sdIdSet);

        $rowsByPeriode = [
            PeriodeTp::PERIODE_MID => [],
            PeriodeTp::PERIODE_SEMESTER => [],
        ];
        foreach ($raporRows as $row) {
            $pKey = strtolower(trim((string) $row->periode)) === PeriodeTp::PERIODE_SEMESTER
                ? PeriodeTp::PERIODE_SEMESTER
                : PeriodeTp::PERIODE_MID;
            $rowsByPeriode[$pKey][(int) $row->anggota_t2q_id] = $row;
        }

        $result = [];
        foreach ([PeriodeTp::PERIODE_MID, PeriodeTp::PERIODE_SEMESTER] as $pKey) {
            $rekapFilled = 0;
            $catatanFilled = 0;

            foreach ($rowsByPeriode[$pKey] as $anggotaT2qId => $row) {
                if (isset($sdIdSet[$anggotaT2qId])) {
                    $hasRekap = $row->tahsin_nilai !== null
                        || $row->tahfizh_nilai !== null
                        || trim((string) ($row->tahsin_deskripsi ?? '')) !== ''
                        || trim((string) ($row->tahfizh_deskripsi ?? '')) !== '';
                    if ($hasRekap) {
                        $rekapFilled++;
                    }
                }

                if ($hasCatatanStorage && trim((string) ($row->catatan_t2q ?? '')) !== '') {
                    $catatanFilled++;
                }
            }

            $result[$pKey] = [
                'sd_total' => $sdTotal,
                'rekap_filled' => $rekapFilled,
                'rekap_complete' => $sdTotal === 0 || $rekapFilled >= $sdTotal,
                'all_total' => $allTotal,
                'catatan_available' => $hasCatatanStorage,
                'catatan_filled' => $catatanFilled,
                'catatan_complete' => ! $hasCatatanStorage || $allTotal === 0 || $catatanFilled >= $allTotal,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, int|float|null>
     */
    private function emptyStats(): array
    {
        return [
            'total_students' => 0,
            'baru_count' => 0,
            'lanjutan_count' => 0,
            'tingkat_count' => 0,
            'tahsin_today_count' => 0,
            'tahfizh_today_count' => 0,
            'tahsin_today_pct' => 0,
            'tahfizh_today_pct' => 0,
            'week_recorded_count' => 0,
            'week_avg_score' => null,
            'ekskul_count' => 0,
        ];
    }
}
