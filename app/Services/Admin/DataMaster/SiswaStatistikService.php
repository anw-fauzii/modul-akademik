<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\AnggotaEkstrakurikuler;
use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\AnggotaT2q;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\Penilaian\CatatanRaporWali;
use App\Models\Admin\Penilaian\KeputusanKenaikanKelas;
use App\Models\Admin\Penilaian\Kkm;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\Admin\Penilaian\RekapMapel;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\Admin\T2q\RaporT2q;
use App\Models\Admin\T2q\YaumiyahTahfizh;
use App\Models\Admin\T2q\YaumiyahTahsin;
use App\Models\User;
use App\Services\Admin\Penilaian\PenilaianFinalisasiService;
use App\Services\Admin\UnitScopeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SiswaStatistikService
{
    public function __construct(
        protected ?UnitScopeService $unitScopeService = null,
        protected ?SekolahService $sekolahService = null,
        protected ?TitimangsaService $titimangsaService = null,
        protected ?PenilaianFinalisasiService $finalisasiService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
        $this->sekolahService ??= new SekolahService;
        $this->titimangsaService ??= new TitimangsaService;
        $this->finalisasiService ??= new PenilaianFinalisasiService;
    }

    /**
     * Merakit statistik terpadu seorang siswa lintas modul (Nilai, Presensi, T2Q, Ekskul, Prestasi) dan lintas semester (DRY & anti-N+1).
     *
     * @return array<string, mixed>
     */
    public function buildStatistikPayload(
        Siswa $siswa,
        ?int $requestedAnggotaKelasId = null,
        string $periodeInput = PeriodeTp::PERIODE_SEMESTER,
        ?User $viewer = null,
        ?AnggotaKelas $contextAnggotaKelas = null
    ): array {
        $periode = strtolower(trim($periodeInput)) === PeriodeTp::PERIODE_MID
            ? PeriodeTp::PERIODE_MID
            : PeriodeTp::PERIODE_SEMESTER;

        $siswa->loadMissing(['kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,nama_kelas,jenjang_kelas,tingkatan_kelas']);

        $anggotaHistory = $this->resolveVisibleTimelineAnggota($siswa, $viewer);
        $selectedAnggota = $this->resolveSelectedAnggota($anggotaHistory, $requestedAnggotaKelasId, $contextAnggotaKelas);

        $allAnggotaIds = $anggotaHistory
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $allowedTaIds = $anggotaHistory
            ->map(static fn (AnggotaKelas $ak): ?int => $ak->kelas?->akademik_master_tahun_ajaran_id)
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $rekapByAnggota = $this->loadRekapMapelGrouped($allAnggotaIds);
        $presensiByAnggota = $this->loadPresensiCountsGrouped($allAnggotaIds);
        $presensiMonthly = $selectedAnggota !== null
            ? $this->loadMonthlyPresensiForAnggota((int) $selectedAnggota->id)
            : collect();

        $t2qData = $this->loadT2qGrouped($allAnggotaIds, $selectedAnggota?->id);
        $ekskulByAnggota = $this->loadEkskulGrouped($allAnggotaIds);
        $catatanByAnggota = $this->loadCatatanWaliGrouped($allAnggotaIds);
        $keputusanByAnggota = $this->loadKeputusanKenaikanGrouped($allAnggotaIds);
        $prestasiAll = $this->loadVisiblePrestasi($siswa, $viewer, $allowedTaIds);
        $prestasiByTa = $prestasiAll->groupBy(static fn ($item): int => (int) ($item->akademik_master_tahun_ajaran_id ?? 0));

        $timelineRows = $this->assembleTimelineRows(
            $anggotaHistory,
            $selectedAnggota,
            $periode,
            $rekapByAnggota,
            $presensiByAnggota,
            $t2qData,
            $ekskulByAnggota,
            $prestasiByTa,
            $keputusanByAnggota
        );

        $cumulativeSummary = $this->assembleCumulativeSummary($timelineRows, $prestasiAll, $ekskulByAnggota);
        $selectedPeriod = $this->assembleSelectedPeriodDetail(
            $selectedAnggota,
            $periode,
            $rekapByAnggota,
            $presensiByAnggota,
            $presensiMonthly,
            $t2qData,
            $ekskulByAnggota,
            $prestasiByTa,
            $catatanByAnggota,
            $keputusanByAnggota
        );

        if ($selectedPeriod !== null) {
            $selectedPeriod['rapor_print_status'] = $this->resolveRaporPrintStatus($selectedAnggota, $periode, $viewer);
        }

        return [
            'siswa' => $siswa,
            'periode' => $periode,
            'timelineRows' => $timelineRows,
            'cumulativeSummary' => $cumulativeSummary,
            'selectedPeriod' => $selectedPeriod,
            'prestasiList' => $prestasiAll,
            'hasHistory' => $timelineRows->isNotEmpty(),
            ...$this->resolvePdfMetadata($siswa, $selectedAnggota?->kelas ?? $siswa->kelas),
        ];
    }

    /**
     * Menghasilkan nama file PDF profil statistik siswa yang aman dan deskriptif.
     */
    public function buildPdfFilename(Siswa $siswa, ?Kelas $kelas = null): string
    {
        $namaSlug = Str::slug((string) $siswa->nama_lengkap) ?: 'siswa';
        $nisSlug = Str::slug((string) $siswa->nis);
        $kelasSlug = $kelas instanceof Kelas
            ? Str::slug(str_replace('/', '-', (string) $kelas->nama_kelas))
            : '';

        $parts = array_filter(['statistik-siswa', $nisSlug, $namaSlug, $kelasSlug], static fn (string $p): bool => $p !== '');

        return implode('-', $parts).'.pdf';
    }

    /**
     * Mengotorisasi target AnggotaKelas (aktif maupun historis) milik siswa untuk cetak ulang PDF Rapor.
     */
    public function authorizeAnggotaForRapor(
        Siswa $siswa,
        ?int $requestedAnggotaKelasId = null,
        ?User $viewer = null,
        ?AnggotaKelas $contextAnggotaKelas = null
    ): AnggotaKelas {
        if ($contextAnggotaKelas !== null && (string) $contextAnggotaKelas->siswa_nis !== (string) $siswa->nis) {
            abort(403, 'Akses rapor tidak sesuai dengan keanggotaan kelas aktif siswa.');
        }

        $history = $this->resolveVisibleTimelineAnggota($siswa, $viewer);
        if ($history->isEmpty()) {
            abort(404, 'Riwayat penempatan kelas siswa tidak ditemukan atau di luar cakupan akses.');
        }

        if ($requestedAnggotaKelasId !== null && $requestedAnggotaKelasId > 0) {
            $matched = $history->firstWhere('id', $requestedAnggotaKelasId);
            abort_unless(
                $matched instanceof AnggotaKelas && (string) $matched->siswa_nis === (string) $siswa->nis,
                403,
                'Anda tidak memiliki akses untuk mencetak rapor pada riwayat kelas tersebut.'
            );

            return $matched;
        }

        $selected = $this->resolveSelectedAnggota($history, null, $contextAnggotaKelas);
        abort_unless(
            $selected instanceof AnggotaKelas && (string) $selected->siswa_nis === (string) $siswa->nis,
            404,
            'Riwayat kelas siswa tidak ditemukan.'
        );

        return $selected;
    }

    /**
     * Mengecek status kesiapan cetak PDF Rapor (Identitas & Nilai) untuk semester terpilih tanpa N+1.
     *
     * @return array{
     *     is_sd: bool,
     *     can_print_identitas: bool,
     *     can_print_nilai: bool,
     *     status_label: string,
     *     badge_class: string,
     *     blocked_reason: ?string,
     *     finalized_count: int,
     *     pending_count: int,
     *     total_components: int
     * }
     */
    public function resolveRaporPrintStatus(
        ?AnggotaKelas $selectedAnggota,
        string $periode = PeriodeTp::PERIODE_SEMESTER,
        ?User $viewer = null
    ): array {
        $kelas = $selectedAnggota?->kelas;
        if (! $selectedAnggota instanceof AnggotaKelas || ! $kelas instanceof Kelas) {
            return [
                'is_sd' => false,
                'can_print_identitas' => false,
                'can_print_nilai' => false,
                'status_label' => 'Belum Tersedia',
                'badge_class' => 'badge-secondary',
                'blocked_reason' => 'Riwayat kelas siswa belum tersedia untuk mencetak rapor.',
                'finalized_count' => 0,
                'pending_count' => 0,
                'total_components' => 0,
            ];
        }

        $isSd = strtoupper(trim((string) $kelas->jenjang_kelas)) === Kkm::TARGET_UNIT;
        if (! $isSd) {
            return [
                'is_sd' => false,
                'can_print_identitas' => true,
                'can_print_nilai' => false,
                'status_label' => 'Identitas Saja (Non-SD)',
                'badge_class' => 'badge-secondary',
                'blocked_reason' => 'Cetak PDF Nilai Rapor saat ini tersedia khusus untuk jenjang SD.',
                'finalized_count' => 0,
                'pending_count' => 0,
                'total_components' => 0,
            ];
        }

        $readiness = $this->finalisasiService->getClassReadiness($kelas, $periode, $viewer);
        $isReady = (bool) ($readiness['is_ready'] ?? false);
        $finalizedCount = (int) ($readiness['finalized_count'] ?? 0);
        $pendingCount = (int) ($readiness['pending_count'] ?? 0);
        $totalComponents = (int) ($readiness['total_components'] ?? 0);
        $periodeLabel = (string) ($readiness['periode_label'] ?? $periode);

        if ($isReady) {
            return [
                'is_sd' => true,
                'can_print_identitas' => true,
                'can_print_nilai' => true,
                'status_label' => 'Siap Cetak',
                'badge_class' => 'badge-success',
                'blocked_reason' => null,
                'finalized_count' => $finalizedCount,
                'pending_count' => 0,
                'total_components' => $totalComponents,
            ];
        }

        $reason = $totalComponents === 0
            ? "Belum ada komponen penilaian yang dijadwalkan untuk kelas {$kelas->nama_kelas} periode {$periodeLabel}."
            : "Cetak Nilai Rapor {$kelas->nama_kelas} periode {$periodeLabel} belum difinalkan ({$pendingCount} dari {$totalComponents} komponen masih belum Final).";

        return [
            'is_sd' => true,
            'can_print_identitas' => true,
            'can_print_nilai' => false,
            'status_label' => "Belum Final ({$finalizedCount}/{$totalComponents})",
            'badge_class' => 'badge-warning text-dark',
            'blocked_reason' => $reason,
            'finalized_count' => $finalizedCount,
            'pending_count' => $pendingCount,
            'total_components' => $totalComponents,
        ];
    }

    /**
     * Mengambil riwayat AnggotaKelas siswa secara kronologis sesuai aturan akses role.
     *
     * @return EloquentCollection<int, AnggotaKelas>
     */
    protected function resolveVisibleTimelineAnggota(Siswa $siswa, ?User $viewer): EloquentCollection
    {
        $rows = AnggotaKelas::query()
            ->select(['id', 'siswa_nis', 'akademik_master_kelas_id', 'pendaftaran'])
            ->with([
                'kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,karyawan_nipy,pendamping_nipy,nama_kelas,jenjang_kelas,tingkatan_kelas,romawi',
                'kelas.tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'kelas.waliKelas:nipy,nama_lengkap,gelar',
                'kelas.sekolah:id,kode_unit,jenjang_kelas,nama_sekolah,nama_yayasan,alamat,rt,rw,kelurahan,kecamatan,kabupaten,provinsi,kode_pos,telepon,email,website',
            ])
            ->where('siswa_nis', $siswa->nis)
            ->get();

        $isAdminUnitOnly = $viewer !== null
            && ! $viewer->hasRole('super admin')
            && $viewer->hasRole('admin unit');

        if ($isAdminUnitOnly) {
            $rows = $rows->filter(function (AnggotaKelas $ak) use ($viewer): bool {
                $kelas = $ak->kelas;

                return $kelas instanceof Kelas
                    && $this->unitScopeService->authorizeModelForAdminUnit($viewer, $kelas);
            })->values();
        }

        $sorted = $rows->sort(static function (AnggotaKelas $a, AnggotaKelas $b): int {
            $taA = $a->kelas?->tahunAjaran;
            $taB = $b->kelas?->tahunAjaran;

            $cmpYear = strcmp((string) ($taA?->nama_tahun_ajaran ?? ''), (string) ($taB?->nama_tahun_ajaran ?? ''));
            if ($cmpYear !== 0) {
                return $cmpYear;
            }

            $cmpSem = strcmp((string) ($taA?->semester ?? ''), (string) ($taB?->semester ?? ''));
            if ($cmpSem !== 0) {
                return $cmpSem;
            }

            return $a->id <=> $b->id;
        })->values();

        return new EloquentCollection($sorted->all());
    }

    /**
     * Memilih periode AnggotaKelas fokus berdasarkan request, konteks wali kelas, TA aktif, atau terbaru.
     *
     * @param  EloquentCollection<int, AnggotaKelas>  $history
     */
    private function resolveSelectedAnggota(
        EloquentCollection $history,
        ?int $requestedId,
        ?AnggotaKelas $contextAnggotaKelas
    ): ?AnggotaKelas {
        if ($history->isEmpty()) {
            return null;
        }

        if ($requestedId !== null && $requestedId > 0) {
            $matched = $history->firstWhere('id', $requestedId);
            if ($matched instanceof AnggotaKelas) {
                return $matched;
            }
        }

        if ($contextAnggotaKelas !== null) {
            $matchedContext = $history->firstWhere('id', (int) $contextAnggotaKelas->id);
            if ($matchedContext instanceof AnggotaKelas) {
                return $matchedContext;
            }
        }

        $activeEntry = $history->last(static fn (AnggotaKelas $ak): bool => (bool) ($ak->kelas?->tahunAjaran?->is_active ?? false));

        return $activeEntry instanceof AnggotaKelas ? $activeEntry : $history->last();
    }

    /**
     * Memuat seluruh RekapMapel siswa untuk seluruh riwayat anggota_kelas_id dalam 1 query.
     *
     * @param  list<int>  $anggotaIds
     * @return Collection<int, Collection<int, RekapMapel>>
     */
    private function loadRekapMapelGrouped(array $anggotaIds): Collection
    {
        if ($anggotaIds === []) {
            return collect();
        }

        return RekapMapel::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'akademik_pelajaran_mata_pelajaran_id',
                'anggota_kelas_id',
                'periode',
                'rata_rata_tp',
                'rata_rata_sumatif',
                'nilai_ujian',
                'nilai_akhir_rapor',
                'jumlah_tp_dinilai',
                'nilai_kkm_snapshot',
                'predikat_rapor',
                'keterangan_predikat',
                'tuntas_kkm',
            ])
            ->with(['mataPelajaran:id,singkatan,nama_mata_pelajaran,urutan'])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->whereIn('periode', [PeriodeTp::PERIODE_MID, PeriodeTp::PERIODE_SEMESTER])
            ->get()
            ->groupBy('anggota_kelas_id');
    }

    /**
     * Mengagregasi status presensi & keterlambatan seluruh riwayat kelas siswa dalam 1 query SQL.
     *
     * @param  list<int>  $anggotaIds
     * @return array<int, array<string, mixed>>
     */
    private function loadPresensiCountsGrouped(array $anggotaIds): array
    {
        if ($anggotaIds === []) {
            return [];
        }

        $rawRows = PresensiSiswa::query()
            ->selectRaw('anggota_kelas_id, status, COUNT(*) as total_status, COALESCE(SUM(keterlambatan_menit), 0) as total_telat')
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->groupBy('anggota_kelas_id', 'status')
            ->get();

        $buckets = [];
        foreach ($anggotaIds as $id) {
            $buckets[$id] = $this->emptyPresensiCounts();
        }

        foreach ($rawRows as $row) {
            $akId = (int) $row->anggota_kelas_id;
            $status = strtolower(trim((string) $row->status));
            $count = (int) $row->total_status;
            $telat = (int) $row->total_telat;

            if (! isset($buckets[$akId])) {
                $buckets[$akId] = $this->emptyPresensiCounts();
            }

            if (array_key_exists($status, $buckets[$akId])) {
                $buckets[$akId][$status] += $count;
            }
            $buckets[$akId]['total_telat_menit'] += $telat;
            $buckets[$akId]['total_catatan'] += $count;
        }

        foreach ($buckets as $akId => $counts) {
            $buckets[$akId] = $this->finalizePresensiCounts($counts);
        }

        return $buckets;
    }

    /**
     * Memuat rincian bulanan presensi siswa untuk 1 periode anggota kelas yang dipilih.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function loadMonthlyPresensiForAnggota(int $anggotaKelasId): Collection
    {
        $rows = PresensiSiswa::query()
            ->select(['id', 'anggota_kelas_id', 'tanggal', 'status', 'keterlambatan_menit'])
            ->where('anggota_kelas_id', $anggotaKelasId)
            ->orderBy('tanggal')
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $monthly = [];
        foreach ($rows as $row) {
            $date = $row->tanggal;
            $ym = $date?->format('Y-m') ?? substr((string) $row->tanggal, 0, 7);
            if ($ym === '') {
                continue;
            }

            if (! isset($monthly[$ym])) {
                $monthly[$ym] = [
                    'bulan' => $ym,
                    'label' => $date instanceof Carbon
                        ? $date->copy()->locale('id')->translatedFormat('F Y')
                        : Carbon::createFromFormat('Y-m', $ym)->locale('id')->translatedFormat('F Y'),
                    'counts' => $this->emptyPresensiCounts(),
                ];
            }

            $status = strtolower(trim((string) $row->status));
            if (array_key_exists($status, $monthly[$ym]['counts'])) {
                $monthly[$ym]['counts'][$status]++;
            }
            $monthly[$ym]['counts']['total_telat_menit'] += (int) $row->keterlambatan_menit;
            $monthly[$ym]['counts']['total_catatan']++;
        }

        ksort($monthly);

        return collect($monthly)->map(function (array $bucket): array {
            $bucket['counts'] = $this->finalizePresensiCounts($bucket['counts']);

            return $bucket;
        })->values();
    }

    /**
     * Memuat keanggotaan T2Q, agregat setoran Tahsin/Tahfizh lintas semester, serta detail periode terpilih.
     *
     * @param  list<int>  $allAnggotaIds
     * @return array<string, mixed>
     */
    private function loadT2qGrouped(array $allAnggotaIds, ?int $selectedAnggotaId): array
    {
        if ($allAnggotaIds === []) {
            return [
                'anggota_by_ak' => collect(),
                'tahsin_stats' => [],
                'tahfizh_stats' => [],
                'rapor_by_t2q' => collect(),
                'recent_tahsin' => collect(),
                'recent_tahfizh' => collect(),
            ];
        }

        $anggotaT2qList = AnggotaT2q::query()
            ->select(['id', 'anggota_kelas_id', 'karyawan_nipy', 'tingkat', 'pendaftaran'])
            ->with(['guruT2q:nipy,nama_lengkap,gelar'])
            ->whereIn('anggota_kelas_id', $allAnggotaIds)
            ->get();

        $allT2qIds = $anggotaT2qList->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $tahsinTable = (new YaumiyahTahsin)->getTable();
        $tahfizhTable = (new YaumiyahTahfizh)->getTable();

        $tahsinStats = $this->aggregateYaumiyahStats($tahsinTable, $allT2qIds);
        $tahfizhStats = $this->aggregateYaumiyahStats($tahfizhTable, $allT2qIds);

        $raporByT2q = $allT2qIds !== []
            ? RaporT2q::query()
                ->select([
                    'id',
                    'akademik_master_tahun_ajaran_id',
                    'anggota_t2q_id',
                    'periode',
                    'tahsin_materi',
                    'tahsin_nilai',
                    'tahsin_predikat',
                    'tahsin_deskripsi',
                    'tahfizh_materi',
                    'tahfizh_nilai',
                    'tahfizh_predikat',
                    'tahfizh_deskripsi',
                    'catatan_t2q',
                ])
                ->whereIn('anggota_t2q_id', $allT2qIds)
                ->get()
                ->groupBy('anggota_t2q_id')
            : collect();

        $selectedT2qIds = $selectedAnggotaId !== null
            ? $anggotaT2qList
                ->where('anggota_kelas_id', $selectedAnggotaId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all()
            : [];

        $recentTahsin = $selectedT2qIds !== []
            ? YaumiyahTahsin::query()
                ->select([
                    'id',
                    'anggota_t2q_id',
                    'akademik_master_t2q_daftar_jilid_id',
                    'akademik_master_t2q_surah_id',
                    'akademik_master_t2q_angka_arab_id',
                    'tanggal',
                    'nilai',
                ])
                ->with(YaumiyahTahsin::MASTER_RELATIONS)
                ->whereIn('anggota_t2q_id', $selectedT2qIds)
                ->orderByDesc('tanggal')
                ->orderByDesc('id')
                ->limit(5)
                ->get()
            : collect();

        $recentTahfizh = $selectedT2qIds !== []
            ? YaumiyahTahfizh::query()
                ->select([
                    'id',
                    'anggota_t2q_id',
                    'akademik_master_t2q_surah_id',
                    'akademik_master_t2q_angka_arab_id',
                    'tanggal',
                    'nilai',
                ])
                ->with(YaumiyahTahfizh::MASTER_RELATIONS)
                ->whereIn('anggota_t2q_id', $selectedT2qIds)
                ->orderByDesc('tanggal')
                ->orderByDesc('id')
                ->limit(5)
                ->get()
            : collect();

        return [
            'anggota_by_ak' => $anggotaT2qList->groupBy('anggota_kelas_id'),
            'tahsin_stats' => $tahsinStats,
            'tahfizh_stats' => $tahfizhStats,
            'rapor_by_t2q' => $raporByT2q,
            'recent_tahsin' => $recentTahsin,
            'recent_tahfizh' => $recentTahfizh,
        ];
    }

    /**
     * Mengagregasi setoran Yaumiyah (Tahsin atau Tahfizh) dalam 1 query SQL ringan per tabel.
     *
     * @param  list<int>  $t2qIds
     * @return array<int, array<string, mixed>>
     */
    private function aggregateYaumiyahStats(string $table, array $t2qIds): array
    {
        if ($t2qIds === []) {
            return [];
        }

        $rows = DB::table($table)
            ->selectRaw('
                anggota_t2q_id,
                COUNT(*) as total_setoran,
                AVG(nilai) as rata_nilai,
                MIN(nilai) as min_nilai,
                MAX(nilai) as max_nilai,
                SUM(CASE WHEN nilai IS NOT NULL AND nilai >= 85 THEN 1 ELSE 0 END) as tier_excellent,
                SUM(CASE WHEN nilai IS NOT NULL AND nilai >= 75 AND nilai < 85 THEN 1 ELSE 0 END) as tier_good,
                SUM(CASE WHEN nilai IS NOT NULL AND nilai >= 60 AND nilai < 75 THEN 1 ELSE 0 END) as tier_fair,
                SUM(CASE WHEN nilai IS NOT NULL AND nilai < 60 THEN 1 ELSE 0 END) as tier_poor
            ')
            ->whereIn('anggota_t2q_id', $t2qIds)
            ->groupBy('anggota_t2q_id')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $t2qId = (int) $row->anggota_t2q_id;
            $avg = $row->rata_nilai !== null ? round((float) $row->rata_nilai, 1) : null;
            $tier = $avg !== null ? YaumiyahTahsin::tierFromScore($avg) : 'none';

            $result[$t2qId] = [
                'total_setoran' => (int) $row->total_setoran,
                'rata_nilai' => $avg,
                'min_nilai' => $row->min_nilai !== null ? round((float) $row->min_nilai, 1) : null,
                'max_nilai' => $row->max_nilai !== null ? round((float) $row->max_nilai, 1) : null,
                'predikat_label' => YaumiyahTahsin::labelForTier($tier),
                'tiers' => [
                    'excellent' => (int) $row->tier_excellent,
                    'good' => (int) $row->tier_good,
                    'fair' => (int) $row->tier_fair,
                    'poor' => (int) $row->tier_poor,
                ],
            ];
        }

        return $result;
    }

    /**
     * Memuat seluruh riwayat ekstrakurikuler siswa berdasarkan anggota_kelas_id dalam 1 query.
     *
     * @param  list<int>  $anggotaIds
     * @return Collection<int, Collection<int, AnggotaEkstrakurikuler>>
     */
    private function loadEkskulGrouped(array $anggotaIds): Collection
    {
        if ($anggotaIds === []) {
            return collect();
        }

        return AnggotaEkstrakurikuler::query()
            ->select(['id', 'anggota_kelas_id', 'akademik_master_ekstrakuler_id', 'pendaftaran', 'nilai', 'predikat', 'keterangan'])
            ->with([
                'ekstrakurikuler:id,karyawan_nipy,nama_ekstrakurikuler,unit,sifat,kkm',
                'ekstrakurikuler.pembina:nipy,nama_lengkap,gelar',
            ])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->get()
            ->groupBy('anggota_kelas_id');
    }

    /**
     * Memuat catatan wali kelas untuk seluruh anggota_kelas_id dalam 1 query.
     *
     * @param  list<int>  $anggotaIds
     * @return Collection<int, Collection<int, CatatanRaporWali>>
     */
    private function loadCatatanWaliGrouped(array $anggotaIds): Collection
    {
        if ($anggotaIds === [] || ! Schema::hasTable('akademik_rapor_catatan_wali')) {
            return collect();
        }

        return CatatanRaporWali::query()
            ->select(['id', 'akademik_master_tahun_ajaran_id', 'anggota_kelas_id', 'periode', 'catatan', 'updated_by_name', 'updated_by_role_label'])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->get()
            ->groupBy('anggota_kelas_id');
    }

    /**
     * Memuat keputusan kenaikan kelas per anggota_kelas_id dalam 1 query.
     *
     * @param  list<int>  $anggotaIds
     * @return Collection<int, KeputusanKenaikanKelas>
     */
    private function loadKeputusanKenaikanGrouped(array $anggotaIds): Collection
    {
        if ($anggotaIds === [] || ! Schema::hasTable('akademik_rapor_keputusan_kenaikan_kelas')) {
            return collect();
        }

        return KeputusanKenaikanKelas::query()
            ->select(['id', 'anggota_kelas_id', 'status_keputusan', 'target_tingkat_kelas', 'catatan_keputusan', 'updated_by_name'])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->get()
            ->keyBy('anggota_kelas_id');
    }

    /**
     * Mengambil prestasi siswa yang sesuai dengan cakupan unit/TA yang terlihat.
     *
     * @param  list<int>  $allowedTaIds
     * @return Collection<int, mixed>
     */
    private function loadVisiblePrestasi(Siswa $siswa, ?User $viewer, array $allowedTaIds): Collection
    {
        $prestasi = $siswa->relationLoaded('prestasi')
            ? $siswa->getRelation('prestasi')
            : $siswa->prestasi()
                ->with(['tahunAjaran:id,nama_tahun_ajaran,semester,is_active'])
                ->get();

        $isAdminUnitOnly = $viewer !== null
            && ! $viewer->hasRole('super admin')
            && $viewer->hasRole('admin unit');

        if ($isAdminUnitOnly && $allowedTaIds !== []) {
            return $prestasi->filter(
                static fn ($item): bool => in_array((int) ($item->akademik_master_tahun_ajaran_id ?? 0), $allowedTaIds, true)
            )->values();
        }

        return $prestasi;
    }

    /**
     * Merakit baris timeline terurut per semester beserta ringkasan nilai, presensi, T2Q, ekskul, dan prestasi.
     *
     * @param  EloquentCollection<int, AnggotaKelas>  $history
     * @param  Collection<int, Collection<int, RekapMapel>>  $rekapByAnggota
     * @param  array<int, array<string, mixed>>  $presensiByAnggota
     * @param  array<string, mixed>  $t2qData
     * @param  Collection<int, Collection<int, AnggotaEkstrakurikuler>>  $ekskulByAnggota
     * @param  Collection<int, Collection<int, mixed>>  $prestasiByTa
     * @param  Collection<int, KeputusanKenaikanKelas>  $keputusanByAnggota
     * @return Collection<int, array<string, mixed>>
     */
    private function assembleTimelineRows(
        EloquentCollection $history,
        ?AnggotaKelas $selectedAnggota,
        string $periode,
        Collection $rekapByAnggota,
        array $presensiByAnggota,
        array $t2qData,
        Collection $ekskulByAnggota,
        Collection $prestasiByTa,
        Collection $keputusanByAnggota
    ): Collection {
        return $history->map(function (AnggotaKelas $ak) use (
            $selectedAnggota,
            $periode,
            $rekapByAnggota,
            $presensiByAnggota,
            $t2qData,
            $ekskulByAnggota,
            $prestasiByTa,
            $keputusanByAnggota
        ): array {
            $akId = (int) $ak->id;
            $kelas = $ak->kelas;
            $ta = $kelas?->tahunAjaran;
            $taId = (int) ($ta?->id ?? 0);
            $isSd = strtoupper(trim((string) ($kelas?->jenjang_kelas ?? ''))) === Kkm::TARGET_UNIT;

            $rekaps = $rekapByAnggota->get($akId, collect());
            $midScores = $rekaps->where('periode', PeriodeTp::PERIODE_MID)->pluck('nilai_akhir_rapor')->filter(static fn ($v): bool => $v !== null)->map(static fn ($v): float => (float) $v);
            $semScores = $rekaps->where('periode', PeriodeTp::PERIODE_SEMESTER)->pluck('nilai_akhir_rapor')->filter(static fn ($v): bool => $v !== null)->map(static fn ($v): float => (float) $v);
            $focusRekaps = $rekaps->where('periode', $periode);
            $focusScores = $focusRekaps->pluck('nilai_akhir_rapor')->filter(static fn ($v): bool => $v !== null)->map(static fn ($v): float => (float) $v);

            if ($focusScores->isEmpty() && $periode === PeriodeTp::PERIODE_SEMESTER && $midScores->isNotEmpty()) {
                $focusScores = $midScores;
                $focusRekaps = $rekaps->where('periode', PeriodeTp::PERIODE_MID);
            }

            $t2qMembers = $t2qData['anggota_by_ak']->get($akId, collect());
            $primaryT2q = $t2qMembers->first();
            $t2qMetrics = $this->summarizeT2qMetricsForMembers($t2qMembers, $t2qData, $periode);

            $ekskuls = $ekskulByAnggota->get($akId, collect());
            $prestasiItems = $taId > 0 ? $prestasiByTa->get($taId, collect()) : collect();
            $keputusan = $keputusanByAnggota->get($akId);

            return [
                'anggota' => $ak,
                'kelas' => $kelas,
                'tahun_ajaran' => $ta,
                'wali_label' => $kelas?->waliKelas?->nama_gelar ?? ($kelas?->karyawan_nipy ?: '-'),
                'periode_label' => $ta ? $ta->nama_tahun_ajaran.' (Sem '.$ta->semester.')' : '-',
                'short_label' => $ta ? $ta->nama_tahun_ajaran.' S'.$ta->semester : ($kelas?->nama_kelas ?? '-'),
                'is_selected' => $selectedAnggota !== null && (int) $selectedAnggota->id === $akId,
                'is_active_ta' => (bool) ($ta?->is_active ?? false),
                'akademik' => [
                    'is_sd' => $isSd,
                    'avg_mid' => $midScores->isNotEmpty() ? round($midScores->avg(), 2) : null,
                    'avg_semester' => $semScores->isNotEmpty() ? round($semScores->avg(), 2) : null,
                    'avg_focus' => $focusScores->isNotEmpty() ? round($focusScores->avg(), 2) : null,
                    'dinilai_count' => $focusScores->count(),
                    'tuntas_count' => $focusRekaps->where('tuntas_kkm', true)->count(),
                ],
                'presensi' => $presensiByAnggota[$akId] ?? $this->emptyPresensiCounts(),
                't2q' => [
                    'has_t2q' => $primaryT2q !== null,
                    'tingkat' => $primaryT2q?->tingkat ?: '-',
                    'guru_nama' => $primaryT2q?->guruT2q?->nama_gelar ?? '-',
                    ...$t2qMetrics,
                ],
                'ekskul_count' => $ekskuls->count(),
                'ekskul_names' => $ekskuls->map(static fn (AnggotaEkstrakurikuler $e): ?string => $e->ekstrakurikuler?->nama_ekstrakurikuler)->filter()->values()->all(),
                'prestasi_count' => $prestasiItems->count(),
                'keputusan' => $keputusan !== null ? [
                    'status' => $keputusan->status_keputusan,
                    'label' => KeputusanKenaikanKelas::STATUS_LABELS[$keputusan->status_keputusan] ?? ucfirst(str_replace('_', ' ', (string) $keputusan->status_keputusan)),
                    'target_tingkat' => $keputusan->target_tingkat_kelas,
                ] : null,
            ];
        })->values();
    }

    /**
     * Merangkum metrik T2Q gabungan untuk seluruh keanggotaan T2Q milik satu anggota kelas.
     *
     * @param  Collection<int, AnggotaT2q>  $members
     * @param  array<string, mixed>  $t2qData
     * @return array<string, mixed>
     */
    private function summarizeT2qMetricsForMembers(Collection $members, array $t2qData, string $periode): array
    {
        $tahsinCounts = 0;
        $tahsinWeightedSum = 0.0;
        $tahfizhCounts = 0;
        $tahfizhWeightedSum = 0.0;
        $selectedRapor = null;

        foreach ($members as $member) {
            $t2qId = (int) $member->id;

            $tsStat = $t2qData['tahsin_stats'][$t2qId] ?? null;
            if ($tsStat !== null && $tsStat['total_setoran'] > 0) {
                $tahsinCounts += (int) $tsStat['total_setoran'];
                if ($tsStat['rata_nilai'] !== null) {
                    $tahsinWeightedSum += ((float) $tsStat['rata_nilai']) * (int) $tsStat['total_setoran'];
                }
            }

            $tfStat = $t2qData['tahfizh_stats'][$t2qId] ?? null;
            if ($tfStat !== null && $tfStat['total_setoran'] > 0) {
                $tahfizhCounts += (int) $tfStat['total_setoran'];
                if ($tfStat['rata_nilai'] !== null) {
                    $tahfizhWeightedSum += ((float) $tfStat['rata_nilai']) * (int) $tfStat['total_setoran'];
                }
            }

            $rapors = $t2qData['rapor_by_t2q']->get($t2qId, collect());
            if ($rapors->isNotEmpty() && $selectedRapor === null) {
                $selectedRapor = $rapors->firstWhere('periode', $periode) ?? $rapors->first();
            }
        }

        $tahsinAvg = $tahsinCounts > 0 ? round($tahsinWeightedSum / $tahsinCounts, 1) : null;
        $tahfizhAvg = $tahfizhCounts > 0 ? round($tahfizhWeightedSum / $tahfizhCounts, 1) : null;
        $combinedAvgs = array_values(array_filter([$tahsinAvg, $tahfizhAvg], static fn ($v): bool => $v !== null));

        return [
            'tahsin_count' => $tahsinCounts,
            'tahsin_avg' => $tahsinAvg,
            'tahfizh_count' => $tahfizhCounts,
            'tahfizh_avg' => $tahfizhAvg,
            'avg_yaumiyah' => $combinedAvgs !== [] ? round(array_sum($combinedAvgs) / count($combinedAvgs), 1) : null,
            'tahsin_rapor_nilai' => $selectedRapor?->tahsin_nilai,
            'tahsin_rapor_predikat' => $selectedRapor?->tahsin_predikat,
            'tahsin_materi' => $selectedRapor?->tahsin_materi,
            'tahfizh_rapor_nilai' => $selectedRapor?->tahfizh_nilai,
            'tahfizh_rapor_predikat' => $selectedRapor?->tahfizh_predikat,
            'tahfizh_materi' => $selectedRapor?->tahfizh_materi,
        ];
    }

    /**
     * Merakit KPI kumulatif keseluruhan riwayat belajar siswa lintas semester.
     *
     * @param  Collection<int, array<string, mixed>>  $timelineRows
     * @param  Collection<int, mixed>  $prestasiAll
     * @param  Collection<int, Collection<int, AnggotaEkstrakurikuler>>  $ekskulByAnggota
     * @return array<string, mixed>
     */
    private function assembleCumulativeSummary(
        Collection $timelineRows,
        Collection $prestasiAll,
        Collection $ekskulByAnggota
    ): array {
        $nilaiAvgs = $timelineRows
            ->pluck('akademik.avg_focus')
            ->filter(static fn ($v): bool => $v !== null)
            ->map(static fn ($v): float => (float) $v);

        $presensiTotals = $this->emptyPresensiCounts();
        foreach ($timelineRows as $row) {
            $p = $row['presensi'];
            foreach (['hadir', 'terlambat', 'izin', 'sakit', 'alpa', 'total_telat_menit', 'total_catatan'] as $key) {
                $presensiTotals[$key] += (int) ($p[$key] ?? 0);
            }
        }
        $presensiTotals = $this->finalizePresensiCounts($presensiTotals);

        $t2qAvgs = $timelineRows
            ->pluck('t2q.avg_yaumiyah')
            ->filter(static fn ($v): bool => $v !== null)
            ->map(static fn ($v): float => (float) $v);

        $latestT2qRow = $timelineRows->last(static fn (array $r): bool => (bool) ($r['t2q']['has_t2q'] ?? false));

        $uniqueEkskulNames = $ekskulByAnggota
            ->flatten(1)
            ->map(static fn (AnggotaEkstrakurikuler $e): ?string => $e->ekstrakurikuler?->nama_ekstrakurikuler)
            ->filter()
            ->unique()
            ->values();

        return [
            'semester_count' => $timelineRows->count(),
            'avg_nilai' => $nilaiAvgs->isNotEmpty() ? round($nilaiAvgs->avg(), 2) : null,
            'presensi' => $presensiTotals,
            'avg_t2q' => $t2qAvgs->isNotEmpty() ? round($t2qAvgs->avg(), 1) : null,
            'latest_t2q_tingkat' => $latestT2qRow['t2q']['tingkat'] ?? null,
            'latest_tahsin_materi' => $latestT2qRow['t2q']['tahsin_materi'] ?? null,
            'latest_tahfizh_materi' => $latestT2qRow['t2q']['tahfizh_materi'] ?? null,
            'total_prestasi' => $prestasiAll->count(),
            'prestasi_akademik' => $prestasiAll->where('kategori', 'akademik')->count(),
            'prestasi_non_akademik' => $prestasiAll->where('kategori', 'non_akademik')->count(),
            'total_ekskul_unik' => $uniqueEkskulNames->count(),
            'ekskul_names' => $uniqueEkskulNames->all(),
        ];
    }

    /**
     * Merakit rincian lengkap untuk 1 semester/periode terpilih (nilai mapel, presensi bulanan, T2Q, ekskul, prestasi).
     *
     * @param  Collection<int, Collection<int, RekapMapel>>  $rekapByAnggota
     * @param  array<int, array<string, mixed>>  $presensiByAnggota
     * @param  Collection<int, array<string, mixed>>  $presensiMonthly
     * @param  array<string, mixed>  $t2qData
     * @param  Collection<int, Collection<int, AnggotaEkstrakurikuler>>  $ekskulByAnggota
     * @param  Collection<int, Collection<int, mixed>>  $prestasiByTa
     * @param  Collection<int, Collection<int, CatatanRaporWali>>  $catatanByAnggota
     * @param  Collection<int, KeputusanKenaikanKelas>  $keputusanByAnggota
     * @return ?array<string, mixed>
     */
    private function assembleSelectedPeriodDetail(
        ?AnggotaKelas $selectedAnggota,
        string $periode,
        Collection $rekapByAnggota,
        array $presensiByAnggota,
        Collection $presensiMonthly,
        array $t2qData,
        Collection $ekskulByAnggota,
        Collection $prestasiByTa,
        Collection $catatanByAnggota,
        Collection $keputusanByAnggota
    ): ?array {
        if ($selectedAnggota === null) {
            return null;
        }

        $akId = (int) $selectedAnggota->id;
        $kelas = $selectedAnggota->kelas;
        $ta = $kelas?->tahunAjaran;
        $taId = (int) ($ta?->id ?? 0);
        $isSd = strtoupper(trim((string) ($kelas?->jenjang_kelas ?? ''))) === Kkm::TARGET_UNIT;

        $rekaps = $rekapByAnggota->get($akId, collect());
        $subjectRows = $rekaps
            ->groupBy('akademik_pelajaran_mata_pelajaran_id')
            ->map(function (Collection $pair) use ($periode): array {
                $mid = $pair->firstWhere('periode', PeriodeTp::PERIODE_MID);
                $sem = $pair->firstWhere('periode', PeriodeTp::PERIODE_SEMESTER);
                $focus = ($periode === PeriodeTp::PERIODE_SEMESTER ? ($sem ?? $mid) : ($mid ?? $sem));
                $mapel = $focus?->mataPelajaran;

                return [
                    'mapel' => $mapel,
                    'urutan' => (int) ($mapel?->urutan ?? 999),
                    'nama_mapel' => $mapel?->nama_mata_pelajaran ?? 'Mata Pelajaran',
                    'kode_mapel' => $mapel?->singkatan ?? '-',
                    'kkm' => $focus?->nilai_kkm_snapshot ?? Kkm::DEFAULT_KKM,
                    'mid' => $mid,
                    'semester' => $sem,
                    'focus' => $focus,
                ];
            })
            ->sortBy([['urutan', 'asc'], ['nama_mapel', 'asc']])
            ->values();

        $t2qMembers = $t2qData['anggota_by_ak']->get($akId, collect());
        $t2qSummary = $this->summarizeT2qMetricsForMembers($t2qMembers, $t2qData, $periode);
        $primaryT2q = $t2qMembers->first();
        $primaryT2qStatTahsin = $primaryT2q !== null ? ($t2qData['tahsin_stats'][(int) $primaryT2q->id] ?? null) : null;
        $primaryT2qStatTahfizh = $primaryT2q !== null ? ($t2qData['tahfizh_stats'][(int) $primaryT2q->id] ?? null) : null;
        $primaryRapors = $primaryT2q !== null ? $t2qData['rapor_by_t2q']->get((int) $primaryT2q->id, collect()) : collect();

        $catatanRows = $catatanByAnggota->get($akId, collect());
        $catatanFocus = $catatanRows->firstWhere('periode', $periode) ?? $catatanRows->first();

        return [
            'anggota' => $selectedAnggota,
            'kelas' => $kelas,
            'tahun_ajaran' => $ta,
            'periode_label' => $ta ? $ta->nama_tahun_ajaran.' (Semester '.$ta->semester.')' : '-',
            'wali_label' => $kelas?->waliKelas?->nama_gelar ?? ($kelas?->karyawan_nipy ?: '-'),
            'is_sd' => $isSd,
            'subject_rows' => $subjectRows,
            'presensi_summary' => $presensiByAnggota[$akId] ?? $this->emptyPresensiCounts(),
            'presensi_monthly' => $presensiMonthly,
            't2q' => [
                'anggota_t2q' => $primaryT2q,
                'summary' => $t2qSummary,
                'tahsin_stat' => $primaryT2qStatTahsin,
                'tahfizh_stat' => $primaryT2qStatTahfizh,
                'rapor_mid' => $primaryRapors->firstWhere('periode', PeriodeTp::PERIODE_MID),
                'rapor_semester' => $primaryRapors->firstWhere('periode', PeriodeTp::PERIODE_SEMESTER),
                'recent_tahsin' => $t2qData['recent_tahsin'],
                'recent_tahfizh' => $t2qData['recent_tahfizh'],
            ],
            'ekstrakurikuler' => $ekskulByAnggota->get($akId, collect()),
            'prestasi' => $taId > 0 ? $prestasiByTa->get($taId, collect()) : collect(),
            'catatan_wali' => $catatanFocus,
            'keputusan' => $keputusanByAnggota->get($akId),
        ];
    }

    /**
     * Melengkapi metadata sekolah & logo untuk cetak PDF profil statistik siswa tanpa lazy loading.
     *
     * @return array{kelas: ?Kelas, sekolah: ?Sekolah, titimangsa: mixed, logoDataUri: ?string, printedAt: string}
     */
    private function resolvePdfMetadata(Siswa $siswa, ?Kelas $focusKelas): array
    {
        $sekolah = null;
        $titimangsa = null;

        if ($focusKelas instanceof Kelas) {
            $sekolah = $focusKelas->relationLoaded('sekolah') && $focusKelas->sekolah
                ? $focusKelas->sekolah
                : $this->sekolahService->resolveByIdOrJenjang($focusKelas->akademik_master_sekolah_id, (string) $focusKelas->jenjang_kelas);

            $titimangsa = $this->titimangsaService->resolveForKelas($focusKelas, PeriodeTp::PERIODE_SEMESTER);
        } elseif ($siswa->akademik_master_sekolah_id !== null) {
            $sekolah = $this->sekolahService->resolveByIdOrJenjang((int) $siswa->akademik_master_sekolah_id, null);
        }

        return [
            'kelas' => $focusKelas,
            'sekolah' => $sekolah,
            'titimangsa' => $titimangsa,
            'logoDataUri' => $this->resolveLogoDataUri(),
            'printedAt' => now()->locale('id')->translatedFormat('d F Y H:i'),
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
     * @return array<string, mixed>
     */
    private function emptyPresensiCounts(): array
    {
        return [
            'hadir' => 0,
            'terlambat' => 0,
            'izin' => 0,
            'sakit' => 0,
            'alpa' => 0,
            'total_telat_menit' => 0,
            'total_catatan' => 0,
            'hadir_efektif' => 0,
            'persentase_hadir' => 0.0,
            'persentase_tepat_waktu' => 0.0,
            'persentase_terlambat' => 0.0,
            'predikat' => ['label' => 'Belum Ada Data', 'badge_class' => 'badge-secondary'],
        ];
    }

    /**
     * @param  array<string, mixed>  $counts
     * @return array<string, mixed>
     */
    private function finalizePresensiCounts(array $counts): array
    {
        $totalCatatan = (int) ($counts['total_catatan'] ?? 0);
        $hadirEfektif = (int) ($counts['hadir'] ?? 0) + (int) ($counts['terlambat'] ?? 0);
        $counts['hadir_efektif'] = $hadirEfektif;

        if ($totalCatatan > 0) {
            $counts['persentase_hadir'] = round(($hadirEfektif / $totalCatatan) * 100, 1);
            $counts['persentase_tepat_waktu'] = round((((int) ($counts['hadir'] ?? 0)) / $totalCatatan) * 100, 1);
            $counts['persentase_terlambat'] = round((((int) ($counts['terlambat'] ?? 0)) / $totalCatatan) * 100, 1);
        }

        $pct = (float) $counts['persentase_hadir'];
        if ($totalCatatan === 0) {
            $counts['predikat'] = ['label' => 'Belum Ada Data', 'badge_class' => 'badge-secondary'];
        } elseif ($pct >= 95) {
            $counts['predikat'] = ['label' => 'Sangat Baik', 'badge_class' => 'badge-success'];
        } elseif ($pct >= 85) {
            $counts['predikat'] = ['label' => 'Baik', 'badge_class' => 'badge-info'];
        } elseif ($pct >= 75) {
            $counts['predikat'] = ['label' => 'Perlu Perhatian', 'badge_class' => 'badge-warning text-dark'];
        } else {
            $counts['predikat'] = ['label' => 'Kritis', 'badge_class' => 'badge-danger'];
        }

        return $counts;
    }
}
