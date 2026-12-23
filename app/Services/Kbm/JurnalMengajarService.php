<?php

namespace App\Services\Kbm;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Kbm\JurnalMengajar;
use App\Models\Admin\Kbm\JurnalMengajarPresensi;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\Admin\TujuanPembelajaran\TujuanPembelajaran;
use App\Models\User;
use App\Services\Admin\Pelajaran\JadwalPelajaranService;
use App\Services\Admin\UnitScopeService;
use App\Services\WaliKelas\WaliKelasScopeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

class JurnalMengajarService
{
    public const string PORTAL_ADMIN = 'admin';

    public const string PORTAL_WALI_KELAS = 'wali_kelas';

    public const string PORTAL_GURU_MAPEL = 'guru_mapel';

    public const string TAB_AKTIVITAS = 'aktivitas';

    public const string TAB_REKAP = 'rekap';

    public const string PERIODE_HARIAN = 'harian';

    public const string PERIODE_BULANAN = 'bulanan';

    public const string PERIODE_SEMESTER = 'semester';

    /**
     * Status presensi harian yang otomatis berarti siswa tidak mengikuti KBM di hari tersebut.
     *
     * @var list<string>
     */
    public const array DAILY_ABSENT_STATUSES = [
        'sakit',
        'izin',
        'alpa',
    ];

    public function __construct(
        protected ?UnitScopeService $unitScopeService = null,
        protected ?WaliKelasScopeService $waliScopeService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
        $this->waliScopeService ??= new WaliKelasScopeService;
    }

    private function unitScope(): UnitScopeService
    {
        return $this->unitScopeService ??= app(UnitScopeService::class);
    }

    private function waliScope(): WaliKelasScopeService
    {
        return $this->waliScopeService ??= new WaliKelasScopeService;
    }

    /**
     * Menentukan apakah tanggal target valid untuk filter dan mengembalikan objek Carbon Y-m-d.
     */
    public function resolveFilterDate(?string $rawDate, ?Carbon $fallback = null): Carbon
    {
        $trimmed = trim((string) ($rawDate ?? ''));
        if ($trimmed !== '') {
            try {
                return Carbon::createFromFormat('Y-m-d', $trimmed)->startOfDay();
            } catch (\Throwable) {
                // Jatuh ke default tanggal sekarang bila format tidak valid
            }
        }

        return ($fallback ?? Carbon::now())->copy()->startOfDay();
    }

    /**
     * Memuat seluruh data halaman utama Jurnal Mengajar KBM SD (Tab Aktivitas Harian & Tab Rekap Semester).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getIndexData(User $user, string $portalMode, array $filters = [], bool $forceRekap = false): array
    {
        $context = $this->resolvePortalContext($user, $portalMode, $filters);
        $rawTab = strtolower(trim((string) ($filters['tab'] ?? self::TAB_AKTIVITAS)));
        $activeTab = $forceRekap
            ? self::TAB_REKAP
            : (in_array($rawTab, [self::TAB_AKTIVITAS, self::TAB_REKAP], true) ? $rawTab : self::TAB_AKTIVITAS);

        $selectedDate = $this->resolveFilterDate($filters['tanggal'] ?? null);
        $selectedDateString = $selectedDate->toDateString();
        $dateFilterActive = trim((string) ($filters['tanggal'] ?? '')) !== '';
        $bulanFilter = $this->resolveFilterMonth($filters['bulan'] ?? null);

        $rawPeriodeMode = strtolower(trim((string) ($filters['periode_mode'] ?? '')));
        $periodeMode = match (true) {
            in_array($rawPeriodeMode, [self::PERIODE_HARIAN, self::PERIODE_BULANAN, self::PERIODE_SEMESTER], true) => $rawPeriodeMode,
            $bulanFilter !== null => self::PERIODE_BULANAN,
            $dateFilterActive && $activeTab !== self::TAB_REKAP => self::PERIODE_HARIAN,
            default => self::PERIODE_SEMESTER,
        };

        $monthOptions = $this->buildAcademicMonthOptions($context['selectedTahunAjaran'] ?? null);
        if ($periodeMode === self::PERIODE_BULANAN && ($bulanFilter === null || $bulanFilter === '') && $monthOptions !== []) {
            $bulanFilter = array_key_first($monthOptions);
        }

        $statusKbm = trim((string) ($filters['status_kbm'] ?? ''));
        $pengajarFilter = trim((string) ($filters['pengajar_nipy'] ?? ''));
        $hanyaTerlambat = filter_var($filters['hanya_terlambat'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $search = trim((string) ($filters['search'] ?? ''));

        $basePayload = [
            ...$context,
            'portalMode' => $portalMode,
            'routePrefix' => $this->routePrefixForPortal($portalMode),
            'activeTab' => $activeTab,
            'periodeMode' => $periodeMode,
            'periodLabel' => $this->resolvePeriodLabel($periodeMode, $selectedDate, $bulanFilter, $monthOptions, $context['selectedTahunAjaran'] ?? null),
            'monthOptions' => $monthOptions,
            'selectedDate' => $selectedDate,
            'selectedDateString' => $selectedDateString,
            'isToday' => $selectedDate->isToday(),
            'dateFilterActive' => $dateFilterActive,
            'filters' => [
                'tab' => $activeTab,
                'periode_mode' => $periodeMode,
                'tahun_ajaran_id' => $context['selectedTahunAjaran'] ? (string) $context['selectedTahunAjaran']->id : '',
                'kelas_id' => $context['selectedKelas'] ? (string) $context['selectedKelas']->id : '',
                'tanggal' => $selectedDateString,
                'bulan' => $bulanFilter ?? '',
                'status_kbm' => $statusKbm,
                'pengajar_nipy' => $pengajarFilter,
                'hanya_terlambat' => $hanyaTerlambat ? '1' : '',
                'search' => $search,
            ],
            'statusOptions' => JurnalMengajar::STATUS_OPTIONS,
            'agendaBlocks' => new SupportCollection,
            'jurnalList' => new EloquentCollection,
            'summary' => $this->emptySummary(),
            'rekapSemester' => $this->emptySemesterRekap(),
            'guruOptions' => new EloquentCollection,
            'unfilledSdClassesCount' => 0,
        ];

        if (! $context['isEligible'] || $context['selectedTahunAjaran'] === null) {
            return $basePayload;
        }

        /** @var TahunAjaran $selectedTa */
        $selectedTa = $context['selectedTahunAjaran'];
        /** @var EloquentCollection<int, Kelas> $scopedClasses */
        $scopedClasses = $context['kelasOptions'];
        /** @var ?Kelas $selectedKelas */
        $selectedKelas = $context['selectedKelas'];

        // 1. Bangun blok jadwal gabungan untuk tanggal terpilih (hanya saat tab aktivitas & hari Senin–Jumat)
        $agendaBlocks = $activeTab === self::TAB_AKTIVITAS
            ? $this->buildScheduleBlocksForDate($user, $portalMode, $selectedTa, $selectedDate, $scopedClasses, $selectedKelas)
            : new SupportCollection;

        // 2. Query riwayat jurnal KBM sesuai cakupan portal & periode/filter aktif (zero N+1)
        $query = JurnalMengajar::query()
            ->withMasterRelations()
            ->forUnitSd()
            ->where('akademik_master_tahun_ajaran_id', $selectedTa->id);

        $this->applyPortalScopeToQuery($query, $user, $portalMode, $scopedClasses, $selectedKelas);

        if ($periodeMode === self::PERIODE_HARIAN) {
            $query->whereDate('tanggal', $selectedDateString);
        } elseif ($periodeMode === self::PERIODE_BULANAN && $bulanFilter !== null) {
            $monthStart = Carbon::createFromFormat('Y-m', $bulanFilter)->startOfMonth()->toDateString();
            $monthEnd = Carbon::createFromFormat('Y-m', $bulanFilter)->endOfMonth()->toDateString();
            $query->whereBetween('tanggal', [$monthStart, $monthEnd]);
        }

        if ($selectedKelas !== null && in_array($portalMode, [self::PORTAL_ADMIN, self::PORTAL_GURU_MAPEL], true)) {
            $query->where('akademik_master_kelas_id', $selectedKelas->id);
        }

        if ($statusKbm !== '' && array_key_exists($statusKbm, JurnalMengajar::STATUS_OPTIONS)) {
            $query->where('status_kbm', $statusKbm);
        }

        if ($pengajarFilter !== '') {
            $query->where('pengajar_nipy', $pengajarFilter);
        }

        if ($hanyaTerlambat) {
            $query->where('is_guru_terlambat', true);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function (Builder $nested) use ($like): void {
                $nested->where('ringkasan_materi', 'like', $like)
                    ->orWhere('kegiatan_label', 'like', $like)
                    ->orWhere('tugas_pr', 'like', $like)
                    ->orWhere('catatan_kbm', 'like', $like)
                    ->orWhere('keterangan_keterlambatan_guru', 'like', $like)
                    ->orWhereHas('mataPelajaran', static function (Builder $mq) use ($like): void {
                        $mq->where('nama_mata_pelajaran', 'like', $like)
                            ->orWhere('singkatan', 'like', $like);
                    })
                    ->orWhereHas('pengajar', static function (Builder $gq) use ($like): void {
                        $gq->where('nama_lengkap', 'like', $like);
                    })
                    ->orWhereHas('kelas', static function (Builder $kq) use ($like): void {
                        $kq->where('nama_kelas', 'like', $like);
                    });
            });
        }

        $jurnalList = $query->ordered()->get();

        // 3. Hitung summary & jumlah kelas SD yang belum punya jurnal pada tanggal terpilih (untuk Admin)
        $unfilledSdClassesCount = 0;
        if ($portalMode === self::PORTAL_ADMIN && $scopedClasses->isNotEmpty() && $selectedDate->dayOfWeekIso <= 5) {
            $filledClassIds = JurnalMengajar::query()
                ->where('akademik_master_tahun_ajaran_id', $selectedTa->id)
                ->whereIn('akademik_master_kelas_id', $scopedClasses->pluck('id')->all())
                ->whereDate('tanggal', $selectedDateString)
                ->distinct()
                ->pluck('akademik_master_kelas_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $unfilledSdClassesCount = max(0, $scopedClasses->count() - count($filledClassIds));
        }

        // 4. Hitung Rekap Semester on-demand (hanya saat tab Rekap aktif atau saat Export)
        $rekapSemester = $activeTab === self::TAB_REKAP
            ? $this->buildSemesterRekapData(
                $jurnalList,
                $selectedTa,
                $scopedClasses,
                $selectedKelas,
                $portalMode,
                $user,
                $basePayload['filters']
            )
            : $this->emptySemesterRekap();

        $guruOptions = $portalMode === self::PORTAL_ADMIN
            ? $this->getSdTeacherOptions()
            : new EloquentCollection;

        return [
            ...$basePayload,
            'agendaBlocks' => $agendaBlocks,
            'jurnalList' => $jurnalList,
            'summary' => $this->buildSummary($jurnalList, $agendaBlocks, $unfilledSdClassesCount),
            'rekapSemester' => $rekapSemester,
            'guruOptions' => $guruOptions,
            'unfilledSdClassesCount' => $unfilledSdClassesCount,
        ];
    }

    /**
     * Mempersiapkan payload lengkap untuk Export Excel (.xlsx) dan PDF Rekap Semester Jurnal KBM.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getRekapExportData(User $user, string $portalMode, array $filters = []): array
    {
        $payload = $this->getIndexData($user, $portalMode, $filters, forceRekap: true);

        $selectedKelas = $payload['selectedKelas'] ?? null;
        /** @var EloquentCollection<int, Kelas> $kelasOptions */
        $kelasOptions = $payload['kelasOptions'] ?? new EloquentCollection;

        $sekolahId = $selectedKelas?->akademik_master_sekolah_id
            ?? $kelasOptions->first()?->akademik_master_sekolah_id;

        $sekolah = null;
        if ($sekolahId !== null && (int) $sekolahId > 0) {
            $sekolah = Sekolah::query()
                ->select(['id', 'nama_yayasan', 'nama_sekolah', 'kode_unit', 'jenjang_kelas', 'alamat_lengkap', 'telepon', 'email', 'website'])
                ->find((int) $sekolahId);
        } else {
            $sekolah = Sekolah::query()
                ->select(['id', 'nama_yayasan', 'nama_sekolah', 'kode_unit', 'jenjang_kelas', 'alamat_lengkap', 'telepon', 'email', 'website'])
                ->whereRaw('UPPER(jenjang_kelas) = ?', [JurnalMengajar::TARGET_UNIT])
                ->first();
        }

        return [
            ...$payload,
            'sekolah' => $sekolah,
            'kelas' => $selectedKelas,
            'logoDataUri' => $this->resolveLogoDataUri(),
            'printedAt' => Carbon::now()->locale('id')->translatedFormat('d F Y H:i'),
            'printedBy' => $user->name,
        ];
    }

    /**
     * Mengagregasi data Rekap Semester (Rekap Guru, Progres TP vs Master TP, dan Kejadian Siswa) tanpa N+1.
     *
     * @param  EloquentCollection<int, JurnalMengajar>  $jurnalList
     * @param  EloquentCollection<int, TujuanPembelajaran>  $masterTps
     * @param  array<int, array{kelas: Kelas, mapel: MataPelajaran}>  $scheduledPairs
     * @return array{
     *     teacherRows: SupportCollection<int, array<string, mixed>>,
     *     mapelTpRows: SupportCollection<int, array<string, mixed>>,
     *     studentEventRows: SupportCollection<int, array<string, mixed>>,
     *     totals: array<string, int|float|null>
     * }
     */
    public static function aggregateSemesterRekap(
        EloquentCollection $jurnalList,
        EloquentCollection $masterTps,
        array $scheduledPairs = []
    ): array {
        // 1. Index Master TP per "tingkatan_kelas:mapel_id"
        $masterTpByGroup = [];
        foreach ($masterTps as $tp) {
            $key = trim((string) $tp->tingkatan_kelas).':'.(int) $tp->akademik_pelajaran_mata_pelajaran_id;
            $masterTpByGroup[$key][] = $tp;
        }

        $teacherMap = [];
        $mapelGroupMap = [];
        $studentMap = [];
        $totalJpAll = 0;

        // Seed pasangan kelas-mapel yang terjadwal di semester aktif agar mapel dengan 0 jurnal tetap terpantau progres TP-nya
        foreach ($scheduledPairs as $pair) {
            $pKelas = $pair['kelas'];
            $pMapel = $pair['mapel'];
            $pairKey = (int) $pKelas->id.':mapel:'.(int) $pMapel->id;

            if (! isset($mapelGroupMap[$pairKey])) {
                $mapelGroupMap[$pairKey] = [
                    'kelas_id' => (int) $pKelas->id,
                    'kelas_nama' => (string) $pKelas->nama_kelas,
                    'tingkatan_kelas' => (string) $pKelas->tingkatan_kelas,
                    'mapel_id' => (int) $pMapel->id,
                    'mapel_singkatan' => (string) ($pMapel->singkatan ?: '-'),
                    'mapel_nama' => (string) $pMapel->nama_mata_pelajaran,
                    'is_non_mapel' => false,
                    'total_pertemuan' => 0,
                    'total_jp' => 0,
                    'covered_tp_ids' => [],
                ];
            }
        }

        foreach ($jurnalList as $jurnal) {
            $jp = max(1, (int) ($jurnal->jumlah_jp ?? 1));
            $totalJpAll += $jp;

            $kelas = $jurnal->relationLoaded('kelas') ? $jurnal->kelas : null;
            $kelasNama = (string) ($kelas?->nama_kelas ?? '-');
            $tingkat = (string) ($kelas?->tingkatan_kelas ?? '');

            // A. Rekap per Pengajar & Keterlambatan Guru
            $pengajarNipy = trim((string) ($jurnal->pengajar_nipy ?? ''));
            $pengajarKey = $pengajarNipy !== '' ? $pengajarNipy : '__unknown__';
            $pengajarModel = $jurnal->relationLoaded('pengajar') ? $jurnal->pengajar : null;
            $pengajarNama = $pengajarModel?->nama_gelar ?: ($pengajarNipy !== '' ? $pengajarNipy : 'Guru Belum Tercatat');

            if (! isset($teacherMap[$pengajarKey])) {
                $teacherMap[$pengajarKey] = [
                    'nipy' => $pengajarNipy !== '' ? $pengajarNipy : '-',
                    'nama_guru' => $pengajarNama,
                    'total_sesi' => 0,
                    'mengajar_sesi' => 0,
                    'total_jp' => 0,
                    'mengajar_jp' => 0,
                    'terlaksana' => 0,
                    'inval' => 0,
                    'tugas_mandiri' => 0,
                    'dibatalkan' => 0,
                    'tepat_waktu' => 0,
                    'terlambat_count' => 0,
                    'total_telat_menit' => 0,
                    'kelas_set' => [],
                    'teaching_kelas_set' => [],
                    'tanggal_set' => [],
                    'keterangan_telat_list' => [],
                ];
            }

            $teacherMap[$pengajarKey]['total_sesi']++;
            $teacherMap[$pengajarKey]['total_jp'] += $jp;
            if ($kelasNama !== '-') {
                $teacherMap[$pengajarKey]['kelas_set'][$kelasNama] = true;
            }

            $statusKbm = (string) $jurnal->status_kbm;
            $isTeachingInClass = in_array($statusKbm, [JurnalMengajar::STATUS_TERLAKSANA, JurnalMengajar::STATUS_INVAL], true);
            if ($isTeachingInClass) {
                $teacherMap[$pengajarKey]['mengajar_sesi']++;
                $teacherMap[$pengajarKey]['mengajar_jp'] += $jp;
                if ($kelasNama !== '-') {
                    $teacherMap[$pengajarKey]['teaching_kelas_set'][$kelasNama] = true;
                }
                if ($jurnal->tanggal instanceof Carbon) {
                    $teacherMap[$pengajarKey]['tanggal_set'][$jurnal->tanggal->toDateString()] = true;
                }
            }

            match ($statusKbm) {
                JurnalMengajar::STATUS_TERLAKSANA => $teacherMap[$pengajarKey]['terlaksana']++,
                JurnalMengajar::STATUS_INVAL => $teacherMap[$pengajarKey]['inval']++,
                JurnalMengajar::STATUS_TUGAS_MANDIRI => $teacherMap[$pengajarKey]['tugas_mandiri']++,
                JurnalMengajar::STATUS_DIBATALKAN => $teacherMap[$pengajarKey]['dibatalkan']++,
                default => null,
            };

            if ($jurnal->is_guru_terlambat) {
                $menitTelat = max(0, (int) $jurnal->keterlambatan_guru_menit);
                $teacherMap[$pengajarKey]['terlambat_count']++;
                $teacherMap[$pengajarKey]['total_telat_menit'] += $menitTelat;
                $ketTelat = trim((string) ($jurnal->keterangan_keterlambatan_guru ?? ''));
                $tglShort = $jurnal->tanggal instanceof Carbon ? $jurnal->tanggal->copy()->locale('id')->translatedFormat('d M') : '-';
                $detailLine = "{$tglShort} ({$kelasNama}, {$menitTelat}m)".($ketTelat !== '' ? ": {$ketTelat}" : '');
                $teacherMap[$pengajarKey]['keterangan_telat_list'][] = $detailLine;
            } else {
                $teacherMap[$pengajarKey]['tepat_waktu']++;
            }

            // B. Rekap Progres Mapel & TP
            $mapelId = $jurnal->akademik_pelajaran_mata_pelajaran_id;
            $mapelModel = $jurnal->relationLoaded('mataPelajaran') ? $jurnal->mataPelajaran : null;
            $isNonMapel = $mapelId === null;
            $nonMapelSlug = mb_strtolower(trim((string) ($jurnal->kegiatan_label ?? 'Non-Mapel')));
            $mapKey = $isNonMapel
                ? (int) $jurnal->akademik_master_kelas_id.':nonmapel:'.$nonMapelSlug
                : (int) $jurnal->akademik_master_kelas_id.':mapel:'.(int) $mapelId;

            if (! isset($mapelGroupMap[$mapKey])) {
                $mapelGroupMap[$mapKey] = [
                    'kelas_id' => (int) $jurnal->akademik_master_kelas_id,
                    'kelas_nama' => $kelasNama,
                    'tingkatan_kelas' => $tingkat,
                    'mapel_id' => $mapelId ? (int) $mapelId : null,
                    'mapel_singkatan' => $isNonMapel ? 'Non-Mapel' : (string) ($mapelModel?->singkatan ?: '-'),
                    'mapel_nama' => $isNonMapel ? $jurnal->judul_tampil : (string) ($mapelModel?->nama_mata_pelajaran ?? $jurnal->judul_tampil),
                    'is_non_mapel' => $isNonMapel,
                    'total_pertemuan' => 0,
                    'total_jp' => 0,
                    'covered_tp_ids' => [],
                ];
            }

            $mapelGroupMap[$mapKey]['total_pertemuan']++;
            $mapelGroupMap[$mapKey]['total_jp'] += $jp;

            if (! $isNonMapel && $jurnal->relationLoaded('tujuanPembelajaran')) {
                foreach ($jurnal->tujuanPembelajaran as $tp) {
                    $mapelGroupMap[$mapKey]['covered_tp_ids'][(int) $tp->id] = (string) $tp->kode_tp;
                }
            }

            // C. Rekap Kejadian Siswa Saat KBM
            if ($jurnal->relationLoaded('presensiSesi')) {
                foreach ($jurnal->presensiSesi as $ps) {
                    $anggotaId = (int) $ps->anggota_kelas_id;
                    $anggota = $ps->relationLoaded('anggotaKelas') ? $ps->anggotaKelas : null;
                    $siswa = ($anggota && $anggota->relationLoaded('siswa')) ? $anggota->siswa : null;

                    if (! isset($studentMap[$anggotaId])) {
                        $studentMap[$anggotaId] = [
                            'anggota_kelas_id' => $anggotaId,
                            'nis' => (string) ($anggota?->siswa_nis ?? '-'),
                            'nama_lengkap' => (string) ($siswa?->nama_lengkap ?? 'Siswa #'.$anggotaId),
                            'kelas_nama' => $kelasNama,
                            'sakit_sesi' => 0,
                            'izin_pulang' => 0,
                            'izin_kegiatan' => 0,
                            'alpa_sesi' => 0,
                            'total_kejadian' => 0,
                            'latest_tanggal' => '',
                            'latest_sort_key' => '',
                            'latest_detail' => '',
                        ];
                    }

                    match ((string) $ps->status_sesi) {
                        JurnalMengajarPresensi::STATUS_SAKIT_SESI => $studentMap[$anggotaId]['sakit_sesi']++,
                        JurnalMengajarPresensi::STATUS_IZIN_PULANG => $studentMap[$anggotaId]['izin_pulang']++,
                        JurnalMengajarPresensi::STATUS_IZIN_KEGIATAN => $studentMap[$anggotaId]['izin_kegiatan']++,
                        JurnalMengajarPresensi::STATUS_ALPA_SESI => $studentMap[$anggotaId]['alpa_sesi']++,
                        default => null,
                    };

                    $studentMap[$anggotaId]['total_kejadian']++;

                    $tglIso = $jurnal->tanggal instanceof Carbon ? $jurnal->tanggal->toDateString() : '';
                    $sortKey = $tglIso.'-'.str_pad((string) $jurnal->jam_mulai_ke, 3, '0', STR_PAD_LEFT);
                    if ($sortKey >= $studentMap[$anggotaId]['latest_sort_key']) {
                        $studentMap[$anggotaId]['latest_sort_key'] = $sortKey;
                        $studentMap[$anggotaId]['latest_tanggal'] = $jurnal->tanggal_formatted;
                        $ket = trim((string) ($ps->keterangan ?? ''));
                        $studentMap[$anggotaId]['latest_detail'] = $ps->status_sesi_label.' ('.$jurnal->judul_tampil.')'.($ket !== '' ? ": {$ket}" : '');
                    }
                }
            }
        }

        // Finalisasi Teacher Rows
        $teacherRows = (new SupportCollection(array_values($teacherMap)))
            ->map(static function (array $row): array {
                $kelasList = array_keys($row['kelas_set']);
                sort($kelasList, SORT_NATURAL | SORT_FLAG_CASE);
                $teachingKelasCount = count($row['teaching_kelas_set']);
                $hariCount = count($row['tanggal_set']);
                unset($row['kelas_set'], $row['teaching_kelas_set'], $row['tanggal_set']);
                $row['kelas_list'] = $kelasList;
                $row['kelas_count'] = $teachingKelasCount;
                $row['hari_count'] = $hariCount;

                return $row;
            })
            ->sort(static function (array $a, array $b): int {
                $jpCmp = $b['mengajar_jp'] <=> $a['mengajar_jp'];

                return $jpCmp !== 0 ? $jpCmp : strnatcasecmp($a['nama_guru'], $b['nama_guru']);
            })
            ->values();

        // Finalisasi Mapel + TP Rows
        $sumMasterTp = 0;
        $sumCoveredTp = 0;

        $mapelTpRows = (new SupportCollection(array_values($mapelGroupMap)))
            ->map(static function (array $row) use ($masterTpByGroup, &$sumMasterTp, &$sumCoveredTp): array {
                if ($row['is_non_mapel'] || $row['mapel_id'] === null) {
                    $row['master_tp_count'] = 0;
                    $row['covered_tp_count'] = 0;
                    $row['progress_tp_pct'] = null;
                    $row['covered_tp_codes'] = [];
                    $row['uncovered_tp_codes'] = [];
                    unset($row['covered_tp_ids']);

                    return $row;
                }

                $tpGroupKey = $row['tingkatan_kelas'].':'.$row['mapel_id'];
                /** @var list<TujuanPembelajaran> $masterList */
                $masterList = $masterTpByGroup[$tpGroupKey] ?? [];
                $coveredIdsMap = $row['covered_tp_ids'];

                $coveredCodes = [];
                $uncoveredCodes = [];
                foreach ($masterList as $masterTp) {
                    if (isset($coveredIdsMap[(int) $masterTp->id])) {
                        $coveredCodes[] = (string) $masterTp->kode_tp;
                    } else {
                        $uncoveredCodes[] = (string) $masterTp->kode_tp;
                    }
                }

                $masterCount = count($masterList);
                $coveredCount = count($coveredCodes);
                $sumMasterTp += $masterCount;
                $sumCoveredTp += $coveredCount;

                $row['master_tp_count'] = $masterCount;
                $row['covered_tp_count'] = $coveredCount;
                $row['progress_tp_pct'] = $masterCount > 0 ? round(($coveredCount / $masterCount) * 100, 1) : null;
                $row['covered_tp_codes'] = $coveredCodes;
                $row['uncovered_tp_codes'] = $uncoveredCodes;
                unset($row['covered_tp_ids']);

                return $row;
            })
            ->sort(static function (array $a, array $b): int {
                $kelasCmp = strnatcasecmp($a['kelas_nama'], $b['kelas_nama']);
                if ($kelasCmp !== 0) {
                    return $kelasCmp;
                }

                if ($a['is_non_mapel'] !== $b['is_non_mapel']) {
                    return $a['is_non_mapel'] ? 1 : -1;
                }

                return strnatcasecmp($a['mapel_nama'], $b['mapel_nama']);
            })
            ->values();

        // Finalisasi Student Event Rows
        $studentEventRows = (new SupportCollection(array_values($studentMap)))
            ->sort(static function (array $a, array $b): int {
                $totCmp = $b['total_kejadian'] <=> $a['total_kejadian'];
                if ($totCmp !== 0) {
                    return $totCmp;
                }
                $pulangCmp = $b['izin_pulang'] <=> $a['izin_pulang'];

                return $pulangCmp !== 0 ? $pulangCmp : strnatcasecmp($a['nama_lengkap'], $b['nama_lengkap']);
            })
            ->values();

        return [
            'teacherRows' => $teacherRows,
            'mapelTpRows' => $mapelTpRows,
            'studentEventRows' => $studentEventRows,
            'totals' => [
                'sesi' => $jurnalList->count(),
                'jp' => $totalJpAll,
                'master_tp' => $sumMasterTp,
                'covered_tp' => $sumCoveredTp,
                'progress_pct' => $sumMasterTp > 0 ? round(($sumCoveredTp / $sumMasterTp) * 100, 1) : null,
            ],
        ];
    }

    /**
     * Memuat seluruh opsi form create/edit Jurnal Mengajar termasuk prefill presensi harian & kejadian KBM sebelumnya.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function getFormData(
        User $user,
        string $portalMode,
        array $input = [],
        ?JurnalMengajar $existing = null
    ): array {
        $context = $this->resolvePortalContext($user, $portalMode, $input);
        $userNipy = trim((string) ($user->no_induk ?? ''));

        $jadwalSlot = null;
        $rawJadwalId = $this->resolvePositiveInt($input['jadwal_pelajaran_id'] ?? null);
        if ($existing !== null && $existing->akademik_pelajaran_jadwal_pelajaran_id !== null) {
            $rawJadwalId ??= (int) $existing->akademik_pelajaran_jadwal_pelajaran_id;
        }

        if ($rawJadwalId !== null) {
            $jadwalSlot = JadwalPelajaran::query()
                ->with([
                    'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                    'kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,karyawan_nipy,pendamping_nipy,nama_kelas,jenjang_kelas,tingkatan_kelas',
                    'jamPelajaran:id,jam_ke,unit,jam_mulai,jam_selesai,keterangan',
                    'mataPelajaran:id,singkatan,nama_mata_pelajaran,unit,sifat',
                    'guru:nipy,nama_lengkap,gelar',
                ])
                ->find($rawJadwalId);
        }

        /** @var ?TahunAjaran $selectedTa */
        $selectedTa = $existing?->tahunAjaran
            ?? $jadwalSlot?->tahunAjaran
            ?? $context['selectedTahunAjaran'];

        // Untuk Inval di Guru Mapel SD, daftar kelas pilihan mencakup seluruh kelas SD aktif di tahun ajaran tersebut
        $kelasOptions = $context['allSdClasses'] ?? $context['kelasOptions'];

        $selectedKelas = null;
        if ($existing !== null) {
            $existing->loadMissing([
                'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,karyawan_nipy,pendamping_nipy,nama_kelas,jenjang_kelas,tingkatan_kelas',
                'mataPelajaran:id,singkatan,nama_mata_pelajaran,unit,sifat',
                'guruJadwal:nipy,nama_lengkap,gelar',
                'pengajar:nipy,nama_lengkap,gelar',
                'tujuanPembelajaran:id,kode_tp,elemen,lingkup_materi,tujuan_pembelajaran',
                'presensiSesi:id,jurnal_mengajar_id,anggota_kelas_id,status_harian_awal,status_sesi,keterangan',
            ]);
            $selectedKelas = $existing->kelas;
        } elseif ($jadwalSlot !== null && $jadwalSlot->kelas instanceof Kelas) {
            $selectedKelas = $jadwalSlot->kelas;
        } elseif ($context['selectedKelas'] instanceof Kelas) {
            $selectedKelas = $context['selectedKelas'];
        } else {
            $selectedKelas = $kelasOptions->first();
        }

        // Validasi tegas jenjang SD
        if ($selectedKelas instanceof Kelas && strtoupper(trim((string) $selectedKelas->jenjang_kelas)) !== JurnalMengajar::TARGET_UNIT) {
            abort(403, 'Modul Jurnal Mengajar KBM saat ini khusus jenjang SD.');
        }

        $selectedDate = $existing?->tanggal instanceof Carbon
            ? $existing->tanggal->copy()->startOfDay()
            : $this->resolveFilterDate($input['tanggal'] ?? null);
        $selectedDateString = $selectedDate->toDateString();

        // Tentukan rentang jam awal/akhir (otomatis mendeteksi blok jam gabungan bila berasal dari jadwal)
        $jamSlots = $selectedKelas instanceof Kelas
            ? $this->getSdJamSlots($selectedKelas->akademik_master_sekolah_id)
            : new EloquentCollection;

        $jamMulaiKe = $existing !== null
            ? (int) $existing->jam_mulai_ke
            : ($this->resolvePositiveInt($input['jam_mulai_ke'] ?? null) ?? ($jadwalSlot?->jamPelajaran?->jam_ke ?? ($jamSlots->first()?->jam_ke ?? 1)));
        $jamSelesaiKe = $existing !== null
            ? (int) $existing->jam_selesai_ke
            : ($this->resolvePositiveInt($input['jam_selesai_ke'] ?? null) ?? $jamMulaiKe);

        if (
            $existing === null
            && $jadwalSlot !== null
            && ! array_key_exists('jam_mulai_ke', $input)
            && ! array_key_exists('jam_selesai_ke', $input)
        ) {
            $resolvedSpan = $this->resolveMergedRangeForScheduleSlot($jadwalSlot);
            $jamMulaiKe = $resolvedSpan['jam_mulai_ke'];
            $jamSelesaiKe = $resolvedSpan['jam_selesai_ke'];
        }

        if ($jamSelesaiKe < $jamMulaiKe) {
            $jamSelesaiKe = $jamMulaiKe;
        }

        // Default pengajar, mapel, dan status KBM (termasuk deteksi otomatis mode Inval)
        $modeParam = strtolower(trim((string) ($input['mode'] ?? '')));
        $scheduledGuruNipy = $existing?->guru_jadwal_nipy ?? $jadwalSlot?->karyawan_nipy;
        $defaultStatusKbm = $existing?->status_kbm ?? JurnalMengajar::STATUS_TERLAKSANA;
        $defaultPengajarNipy = $existing?->pengajar_nipy;

        if ($existing === null) {
            if ($modeParam === JurnalMengajar::STATUS_INVAL) {
                $defaultStatusKbm = JurnalMengajar::STATUS_INVAL;
                $defaultPengajarNipy = $userNipy !== '' ? $userNipy : $scheduledGuruNipy;
            } elseif (
                $portalMode === self::PORTAL_WALI_KELAS
                && $jadwalSlot !== null
                && filled($scheduledGuruNipy)
                && $userNipy !== ''
                && trim((string) $scheduledGuruNipy) !== $userNipy
            ) {
                $defaultStatusKbm = JurnalMengajar::STATUS_INVAL;
                $defaultPengajarNipy = $userNipy;
            } else {
                $defaultPengajarNipy = $userNipy !== '' ? $userNipy : $scheduledGuruNipy;
            }
        }

        $selectedMapelId = $existing?->akademik_pelajaran_mata_pelajaran_id ?? $jadwalSlot?->akademik_pelajaran_mata_pelajaran_id;
        $defaultKegiatanLabel = $existing?->kegiatan_label
            ?? ($jadwalSlot && $jadwalSlot->akademik_pelajaran_mata_pelajaran_id === null ? $jadwalSlot->judul_tampil : null);

        $mapelOptions = MataPelajaran::query()
            ->select(['id', 'singkatan', 'nama_mata_pelajaran', 'unit', 'sifat'])
            ->whereRaw('UPPER(unit) = ?', [JurnalMengajar::TARGET_UNIT])
            ->where('status', true)
            ->orderBy('nama_mata_pelajaran')
            ->get();

        $guruOptions = $this->getSdTeacherOptions();

        // Tujuan Pembelajaran SD (preloaded per tingkatan kelas yang tersedia)
        $tingkatans = $kelasOptions
            ->pluck('tingkatan_kelas')
            ->when($selectedKelas instanceof Kelas, static fn (SupportCollection $col) => $col->push($selectedKelas->tingkatan_kelas))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $tpOptions = ($selectedTa instanceof TahunAjaran && $tingkatans !== [])
            ? TujuanPembelajaran::query()
                ->select(['id', 'akademik_pelajaran_mata_pelajaran_id', 'tingkatan_kelas', 'kode_tp', 'elemen', 'lingkup_materi', 'tujuan_pembelajaran', 'urutan'])
                ->where('akademik_master_tahun_ajaran_id', $selectedTa->id)
                ->whereIn('tingkatan_kelas', $tingkatans)
                ->where('status', true)
                ->orderBy('tingkatan_kelas')
                ->orderBy('urutan')
                ->orderBy('kode_tp')
                ->get()
            : new EloquentCollection;

        $studentAttendance = ($selectedTa instanceof TahunAjaran && $selectedKelas instanceof Kelas)
            ? $this->buildStudentAttendanceData($selectedTa->id, $selectedKelas->id, $selectedDateString, $jamMulaiKe, $existing)
            : [
                'rows' => collect(),
                'hasDailyPresensi' => false,
                'summary' => ['total' => 0, 'hadir_harian' => 0, 'tidak_hadir_harian' => 0, 'kejadian_sesi' => 0, 'efektif_kbm' => 0],
            ];

        return [
            ...$context,
            'portalMode' => $portalMode,
            'routePrefix' => $this->routePrefixForPortal($portalMode),
            'isEdit' => $existing !== null,
            'jurnal' => $existing,
            'jadwalSlot' => $jadwalSlot,
            'selectedTa' => $selectedTa,
            'kelasOptions' => $kelasOptions,
            'selectedKelas' => $selectedKelas,
            'selectedDate' => $selectedDate,
            'selectedDateString' => $selectedDateString,
            'jamSlots' => $jamSlots,
            'jamMulaiKe' => $jamMulaiKe,
            'jamSelesaiKe' => $jamSelesaiKe,
            'mapelOptions' => $mapelOptions,
            'guruOptions' => $guruOptions,
            'tpOptions' => $tpOptions,
            'statusOptions' => JurnalMengajar::STATUS_OPTIONS,
            'presensiSesiOptions' => JurnalMengajarPresensi::STATUS_SESI_OPTIONS,
            'selectedMapelId' => $selectedMapelId ? (string) $selectedMapelId : '',
            'defaultKegiatanLabel' => $defaultKegiatanLabel ?? '',
            'defaultStatusKbm' => $defaultStatusKbm,
            'defaultGuruJadwalNipy' => $scheduledGuruNipy ?? '',
            'defaultPengajarNipy' => $defaultPengajarNipy ?? '',
            'selectedTpIds' => $existing
                ? $existing->tujuanPembelajaran->pluck('id')->map(static fn ($id): int => (int) $id)->all()
                : [],
            'studentAttendance' => $studentAttendance,
        ];
    }

    /**
     * Memvalidasi aturan bisnis KBM (unit SD, bentrok rentang jam di kelas & tanggal yang sama, keterlambatan guru).
     *
     * @param  array<string, mixed>  $data
     */
    public function validateBusinessRules(
        Validator $validator,
        array $data,
        ?JurnalMengajar $existing = null,
        ?User $user = null
    ): void {
        $taId = $this->resolvePositiveInt($data['akademik_master_tahun_ajaran_id'] ?? null);
        $kelasId = $this->resolvePositiveInt($data['akademik_master_kelas_id'] ?? null);
        $tanggalRaw = trim((string) ($data['tanggal'] ?? ''));
        $jamMulaiKe = $this->resolvePositiveInt($data['jam_mulai_ke'] ?? null);
        $jamSelesaiKe = $this->resolvePositiveInt($data['jam_selesai_ke'] ?? null);

        if ($taId === null || $kelasId === null || $tanggalRaw === '' || $jamMulaiKe === null || $jamSelesaiKe === null) {
            return;
        }

        $kelas = Kelas::query()
            ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'jenjang_kelas', 'tingkatan_kelas', 'nama_kelas'])
            ->find($kelasId);

        if (! $kelas instanceof Kelas) {
            $validator->errors()->add('akademik_master_kelas_id', 'Kelas tidak ditemukan.');

            return;
        }

        if ((int) $kelas->akademik_master_tahun_ajaran_id !== $taId) {
            $validator->errors()->add('akademik_master_kelas_id', 'Kelas tidak berada pada Tahun Ajaran yang dipilih.');
        }

        if (strtoupper(trim((string) $kelas->jenjang_kelas)) !== JurnalMengajar::TARGET_UNIT) {
            $validator->errors()->add('akademik_master_kelas_id', 'Jurnal Mengajar KBM saat ini khusus untuk kelas jenjang SD.');

            return;
        }

        if ($jamSelesaiKe < $jamMulaiKe) {
            $validator->errors()->add('jam_selesai_ke', 'Jam selesai tidak boleh lebih kecil dari jam mulai.');

            return;
        }

        // Cek tumpang tindih jam pelajaran pada kelas & tanggal yang sama
        $overlap = JurnalMengajar::query()
            ->select(['id', 'jam_mulai_ke', 'jam_selesai_ke'])
            ->where('akademik_master_tahun_ajaran_id', $taId)
            ->where('akademik_master_kelas_id', $kelasId)
            ->whereDate('tanggal', $tanggalRaw)
            ->when($existing !== null, static fn (Builder $q) => $q->where('id', '!=', $existing->id))
            ->where('jam_mulai_ke', '<=', $jamSelesaiKe)
            ->where('jam_selesai_ke', '>=', $jamMulaiKe)
            ->first();

        if ($overlap instanceof JurnalMengajar) {
            $validator->errors()->add(
                'jam_mulai_ke',
                "Rentang jam ke-{$jamMulaiKe}–{$jamSelesaiKe} bertumpuk dengan jurnal yang sudah ada (Jam ke-{$overlap->jam_mulai_ke}–{$overlap->jam_selesai_ke}) pada kelas dan tanggal ini."
            );
        }

        // Validasi keterlambatan khusus guru bila ditandai terlambat
        $isTerlambat = filter_var($data['is_guru_terlambat'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($isTerlambat) {
            $jamMasukGuru = trim((string) ($data['jam_masuk_guru'] ?? ''));
            $menitTerlambat = (int) ($data['keterlambatan_guru_menit'] ?? 0);

            if ($jamMasukGuru === '' && $menitTerlambat <= 0) {
                $validator->errors()->add(
                    'keterlambatan_guru_menit',
                    'Isi jam masuk aktual atau jumlah menit keterlambatan bila guru terlambat.'
                );
            }
        }
    }

    /**
     * Menyimpan Jurnal Mengajar KBM baru atau memperbarui jurnal yang ada beserta pivot TP & presensi delta sesi.
     *
     * @param  array<string, mixed>  $validated
     */
    public function saveJurnal(
        User $user,
        string $portalMode,
        array $validated,
        ?JurnalMengajar $existing = null
    ): JurnalMengajar {
        $taId = (int) $validated['akademik_master_tahun_ajaran_id'];
        $kelasId = (int) $validated['akademik_master_kelas_id'];
        $tanggal = Carbon::createFromFormat('Y-m-d', (string) $validated['tanggal'])->startOfDay();
        $tanggalString = $tanggal->toDateString();
        $hari = (int) $tanggal->dayOfWeekIso;
        $jamMulaiKe = (int) $validated['jam_mulai_ke'];
        $jamSelesaiKe = (int) $validated['jam_selesai_ke'];

        $kelas = Kelas::query()
            ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'karyawan_nipy', 'jenjang_kelas', 'tingkatan_kelas'])
            ->findOrFail($kelasId);

        $jamSlots = $this->getSdJamSlots($kelas->akademik_master_sekolah_id);
        $jamMulaiSlot = $jamSlots->firstWhere('jam_ke', $jamMulaiKe);
        $jamSelesaiSlot = $jamSlots->firstWhere('jam_ke', $jamSelesaiKe);

        $jumlahJp = $jamSlots
            ->filter(static fn (JamPelajaran $jp): bool => (int) $jp->jam_ke >= $jamMulaiKe && (int) $jp->jam_ke <= $jamSelesaiKe)
            ->count();
        if ($jumlahJp <= 0) {
            $jumlahJp = max(1, ($jamSelesaiKe - $jamMulaiKe) + 1);
        }

        $jadwalId = $this->resolvePositiveInt($validated['akademik_pelajaran_jadwal_pelajaran_id'] ?? null);
        $jadwalSlot = $jadwalId !== null
            ? JadwalPelajaran::query()->select(['id', 'karyawan_nipy', 'akademik_pelajaran_mata_pelajaran_id', 'keterangan'])->find($jadwalId)
            : null;

        $mapelId = $this->resolvePositiveInt($validated['akademik_pelajaran_mata_pelajaran_id'] ?? null);
        $kegiatanLabel = $this->normalizeNullableString($validated['kegiatan_label'] ?? null);
        if ($mapelId === null && $kegiatanLabel === null && $jadwalSlot !== null) {
            $kegiatanLabel = $this->normalizeNullableString($jadwalSlot->keterangan);
        }

        $statusKbm = (string) ($validated['status_kbm'] ?? JurnalMengajar::STATUS_TERLAKSANA);
        $userNipy = trim((string) ($user->no_induk ?? ''));

        $guruJadwalNipy = $this->normalizeNullableString($validated['guru_jadwal_nipy'] ?? null)
            ?? $jadwalSlot?->karyawan_nipy
            ?? ($existing?->guru_jadwal_nipy);

        $pengajarNipy = $this->normalizeNullableString($validated['pengajar_nipy'] ?? null)
            ?? ($userNipy !== '' ? $userNipy : $guruJadwalNipy);

        if ($statusKbm !== JurnalMengajar::STATUS_INVAL && $guruJadwalNipy === null) {
            $guruJadwalNipy = $pengajarNipy;
        }

        // Hitung keterlambatan khusus guru
        $isGuruTerlambat = filter_var($validated['is_guru_terlambat'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $jamMasukGuru = $isGuruTerlambat ? $this->normalizeNullableString($validated['jam_masuk_guru'] ?? null) : null;
        $keterlambatanMenit = 0;
        $keteranganTerlambat = $isGuruTerlambat ? $this->normalizeNullableString($validated['keterangan_keterlambatan_guru'] ?? null) : null;

        if ($isGuruTerlambat) {
            $explicitMinutes = max(0, (int) ($validated['keterlambatan_guru_menit'] ?? 0));
            $calculatedMinutes = ($jamMasukGuru !== null && $jamMulaiSlot?->jam_mulai !== null)
                ? JurnalMengajar::calculateGuruDelayMinutes($jamMulaiSlot->jam_mulai, $jamMasukGuru)
                : 0;
            $keterlambatanMenit = $calculatedMinutes > 0 ? $calculatedMinutes : $explicitMinutes;
        }

        $payload = [
            'akademik_master_tahun_ajaran_id' => $taId,
            'akademik_master_kelas_id' => $kelasId,
            'akademik_pelajaran_jadwal_pelajaran_id' => $jadwalSlot?->id,
            'akademik_pelajaran_mata_pelajaran_id' => $mapelId,
            'kegiatan_label' => $kegiatanLabel,
            'guru_jadwal_nipy' => $guruJadwalNipy,
            'pengajar_nipy' => $pengajarNipy,
            'tanggal' => $tanggalString,
            'hari' => $hari,
            'jam_mulai_id' => $jamMulaiSlot?->id,
            'jam_selesai_id' => $jamSelesaiSlot?->id,
            'jam_mulai_ke' => $jamMulaiKe,
            'jam_selesai_ke' => $jamSelesaiKe,
            'jam_mulai_waktu' => $jamMulaiSlot?->jam_mulai,
            'jam_selesai_waktu' => $jamSelesaiSlot?->jam_selesai,
            'jumlah_jp' => $jumlahJp,
            'status_kbm' => $statusKbm,
            'is_guru_terlambat' => $isGuruTerlambat,
            'jam_masuk_guru' => $jamMasukGuru,
            'keterlambatan_guru_menit' => $keterlambatanMenit,
            'keterangan_keterlambatan_guru' => $keteranganTerlambat,
            'ringkasan_materi' => trim((string) $validated['ringkasan_materi']),
            'tugas_pr' => $this->normalizeNullableString($validated['tugas_pr'] ?? null),
            'catatan_kbm' => $this->normalizeNullableString($validated['catatan_kbm'] ?? null),
            'updated_by' => $user->id,
        ];

        return DB::transaction(function () use ($user, $existing, $payload, $validated, $taId, $kelasId, $tanggalString, $mapelId, $kelas): JurnalMengajar {
            if ($existing !== null) {
                $existing->update($payload);
                $jurnal = $existing;
            } else {
                $payload['created_by'] = $user->id;
                $jurnal = JurnalMengajar::query()->create($payload);
            }

            // Sinkronisasi TP yang sesuai dengan TA, tingkatan kelas, dan (jika ada) mapel
            $requestedTpIds = collect($validated['tujuan_pembelajaran_ids'] ?? [])
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            $validTpIds = $requestedTpIds !== []
                ? TujuanPembelajaran::query()
                    ->where('akademik_master_tahun_ajaran_id', $taId)
                    ->where('tingkatan_kelas', $kelas->tingkatan_kelas)
                    ->when($mapelId !== null, static fn (Builder $q) => $q->where('akademik_pelajaran_mata_pelajaran_id', $mapelId))
                    ->whereIn('id', $requestedTpIds)
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all()
                : [];

            $jurnal->tujuanPembelajaran()->sync($validTpIds);

            // Sinkronisasi presensi delta sesi KBM (hanya menyimpan siswa yang berubah status saat jam pelajaran)
            $this->syncSessionAttendance($jurnal, $kelasId, $tanggalString, (array) ($validated['presensi_sesi'] ?? []));

            return $jurnal;
        });
    }

    /**
     * Menghapus jurnal mengajar beserta relasi TP dan presensi sesinya secara transaksional.
     */
    public function deleteJurnal(JurnalMengajar $jurnal): void
    {
        DB::transaction(static function () use ($jurnal): void {
            $jurnal->delete();
        });
    }

    /**
     * Mengambil daftar jurnal hari ini untuk kelas-kelas tertentu dalam 1 query agar Dashboard anti-N+1.
     *
     * @param  list<int>  $kelasIds
     * @return SupportCollection<int, SupportCollection<int, JurnalMengajar>>
     */
    public function getTodayJournalsByKelasIds(int $tahunAjaranId, Carbon $date, array $kelasIds): SupportCollection
    {
        if ($tahunAjaranId <= 0 || $kelasIds === []) {
            return new SupportCollection;
        }

        return JurnalMengajar::query()
            ->select([
                'id',
                'akademik_master_tahun_ajaran_id',
                'akademik_master_kelas_id',
                'akademik_pelajaran_jadwal_pelajaran_id',
                'akademik_pelajaran_mata_pelajaran_id',
                'pengajar_nipy',
                'tanggal',
                'jam_mulai_ke',
                'jam_selesai_ke',
                'jumlah_jp',
                'status_kbm',
                'is_guru_terlambat',
                'keterlambatan_guru_menit',
            ])
            ->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
            ->whereIn('akademik_master_kelas_id', $kelasIds)
            ->whereDate('tanggal', $date->toDateString())
            ->orderBy('jam_mulai_ke')
            ->get()
            ->groupBy(static fn (JurnalMengajar $jurnal): int => (int) $jurnal->akademik_master_kelas_id);
    }

    /**
     * Menggabungkan blok jadwal hari ini pada Dashboard dan mencocokkannya dengan jurnal yang sudah diisi.
     *
     * @param  EloquentCollection<int, JadwalPelajaran>  $todaySlots
     * @param  SupportCollection<int, SupportCollection<int, JurnalMengajar>>  $todayJournalsByKelas
     * @return SupportCollection<int, array<string, mixed>>
     */
    public static function mergeAndAnnotateDashboardSlots(
        EloquentCollection $todaySlots,
        SupportCollection $todayJournalsByKelas,
        bool $includeClass = true
    ): SupportCollection {
        if ($todaySlots->isEmpty()) {
            return new SupportCollection;
        }

        $mergedBlocks = JadwalPelajaranService::mergeConsecutiveAgendaSlots($todaySlots, $includeClass);

        return $mergedBlocks->map(static function (array $block) use ($todayJournalsByKelas): array {
            /** @var JadwalPelajaran $primary */
            $primary = $block['primary'];
            /** @var list<JamPelajaran> $jamList */
            $jamList = $block['jamSlots'];
            $jamMulaiKe = $jamList !== [] ? (int) $jamList[0]->jam_ke : (int) ($primary->jamPelajaran?->jam_ke ?? 0);
            $jamSelesaiKe = $jamList !== [] ? (int) $jamList[count($jamList) - 1]->jam_ke : $jamMulaiKe;

            $kelasId = (int) $primary->akademik_master_kelas_id;
            /** @var SupportCollection<int, JurnalMengajar> $classJournals */
            $classJournals = $todayJournalsByKelas->get($kelasId, new SupportCollection);

            $matchedJurnal = $classJournals->first(static function (JurnalMengajar $j) use ($jamMulaiKe, $jamSelesaiKe): bool {
                return (int) $j->jam_mulai_ke <= $jamSelesaiKe && (int) $j->jam_selesai_ke >= $jamMulaiKe;
            });

            return [
                ...$block,
                'jamMulaiKe' => $jamMulaiKe,
                'jamSelesaiKe' => $jamSelesaiKe,
                'jurnal' => $matchedJurnal,
            ];
        });
    }

    /**
     * Menyinkronkan baris delta presensi KBM:
     * siswa dengan status harian sakit/izin/alpa di PresensiSiswa atau status_sesi kosong tidak disimpan sebagai delta.
     *
     * @param  array<int|string, mixed>  $presensiInput
     */
    private function syncSessionAttendance(JurnalMengajar $jurnal, int $kelasId, string $tanggalString, array $presensiInput): void
    {
        $anggotaIds = AnggotaKelas::query()
            ->where('akademik_master_kelas_id', $kelasId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($anggotaIds === []) {
            $jurnal->presensiSesi()->delete();

            return;
        }

        $dailyByAnggota = PresensiSiswa::query()
            ->select(['anggota_kelas_id', 'status'])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->whereDate('tanggal', $tanggalString)
            ->get()
            ->keyBy(static fn (PresensiSiswa $p): int => (int) $p->anggota_kelas_id);

        $validAnggotaSet = array_flip($anggotaIds);
        $validStatuses = array_keys(JurnalMengajarPresensi::STATUS_SESI_OPTIONS);
        $keptAnggotaIds = [];

        foreach ($presensiInput as $rawAnggotaId => $rowInput) {
            $anggotaId = (int) $rawAnggotaId;
            if (! isset($validAnggotaSet[$anggotaId]) || ! is_array($rowInput)) {
                continue;
            }

            $statusSesi = trim((string) ($rowInput['status_sesi'] ?? ''));
            if ($statusSesi === '' || ! in_array($statusSesi, $validStatuses, true)) {
                continue;
            }

            /** @var ?PresensiSiswa $dailyRow */
            $dailyRow = $dailyByAnggota->get($anggotaId);
            $dailyStatus = $dailyRow ? strtolower(trim((string) $dailyRow->status)) : null;

            // Jika pagi sudah sakit/izin/alpa, tidak perlu duplikasi delta di presensi sesi KBM
            if ($dailyStatus !== null && in_array($dailyStatus, self::DAILY_ABSENT_STATUSES, true)) {
                continue;
            }

            $keterangan = $this->normalizeNullableString($rowInput['keterangan'] ?? null);
            if ($keterangan !== null) {
                $keterangan = mb_substr($keterangan, 0, 255);
            }

            JurnalMengajarPresensi::query()->updateOrCreate(
                [
                    'jurnal_mengajar_id' => $jurnal->id,
                    'anggota_kelas_id' => $anggotaId,
                ],
                [
                    'status_harian_awal' => $dailyStatus,
                    'status_sesi' => $statusSesi,
                    'keterangan' => $keterangan,
                ]
            );

            $keptAnggotaIds[] = $anggotaId;
        }

        $deleteQuery = $jurnal->presensiSesi();
        if ($keptAnggotaIds !== []) {
            $deleteQuery->whereNotIn('anggota_kelas_id', $keptAnggotaIds);
        }
        $deleteQuery->delete();
    }

    /**
     * Membangun daftar siswa kelas lengkap dengan status Presensi Harian dan kejadian KBM sebelumnya di hari yang sama.
     *
     * @return array{
     *     rows: SupportCollection<int, array<string, mixed>>,
     *     hasDailyPresensi: bool,
     *     summary: array{total: int, hadir_harian: int, tidak_hadir_harian: int, kejadian_sesi: int, efektif_kbm: int}
     * }
     */
    private function buildStudentAttendanceData(
        int $tahunAjaranId,
        int $kelasId,
        string $tanggalString,
        int $jamMulaiKe,
        ?JurnalMengajar $existing
    ): array {
        $members = AnggotaKelas::query()
            ->select(['id', 'siswa_nis', 'akademik_master_kelas_id', 'pendaftaran'])
            ->with(['siswa:nis,nama_lengkap,nisn,jenis_kelamin'])
            ->where('akademik_master_kelas_id', $kelasId)
            ->get()
            ->sortBy(static fn (AnggotaKelas $a): string => mb_strtolower((string) ($a->siswa?->nama_lengkap ?? $a->siswa_nis)))
            ->values();

        if ($members->isEmpty()) {
            return [
                'rows' => new SupportCollection,
                'hasDailyPresensi' => false,
                'summary' => ['total' => 0, 'hadir_harian' => 0, 'tidak_hadir_harian' => 0, 'kejadian_sesi' => 0, 'efektif_kbm' => 0],
            ];
        }

        $anggotaIds = $members->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $dailyMap = PresensiSiswa::query()
            ->select(['id', 'anggota_kelas_id', 'status', 'jam_masuk', 'keterlambatan_menit'])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->whereDate('tanggal', $tanggalString)
            ->get()
            ->keyBy(static fn (PresensiSiswa $p): int => (int) $p->anggota_kelas_id);

        $existingSessionMap = $existing !== null
            ? $existing->presensiSesi->keyBy(static fn (JurnalMengajarPresensi $p): int => (int) $p->anggota_kelas_id)
            : new SupportCollection;

        // Kejadian KBM pada sesi lebih awal di hari & kelas yang sama (misal sudah Izin Pulang di Jam 3)
        $priorEventsByAnggota = JurnalMengajarPresensi::query()
            ->select(['id', 'jurnal_mengajar_id', 'anggota_kelas_id', 'status_sesi', 'keterangan'])
            ->with([
                'jurnalMengajar:id,akademik_master_tahun_ajaran_id,akademik_master_kelas_id,akademik_pelajaran_mata_pelajaran_id,kegiatan_label,tanggal,jam_mulai_ke,jam_selesai_ke',
                'jurnalMengajar.mataPelajaran:id,singkatan,nama_mata_pelajaran',
            ])
            ->whereIn('anggota_kelas_id', $anggotaIds)
            ->whereHas('jurnalMengajar', static function (Builder $jq) use ($tahunAjaranId, $kelasId, $tanggalString, $jamMulaiKe, $existing): void {
                $jq->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
                    ->where('akademik_master_kelas_id', $kelasId)
                    ->whereDate('tanggal', $tanggalString)
                    ->where('jam_mulai_ke', '<', $jamMulaiKe)
                    ->when($existing !== null, static fn (Builder $q) => $q->where('id', '!=', $existing->id));
            })
            ->get()
            ->groupBy(static fn (JurnalMengajarPresensi $p): int => (int) $p->anggota_kelas_id);

        $hadirHarian = 0;
        $tidakHadirHarian = 0;
        $kejadianSesi = 0;

        $rows = $members->map(static function (AnggotaKelas $member) use (
            $dailyMap,
            $existingSessionMap,
            $priorEventsByAnggota,
            &$hadirHarian,
            &$tidakHadirHarian,
            &$kejadianSesi
        ): array {
            $anggotaId = (int) $member->id;
            /** @var ?PresensiSiswa $daily */
            $daily = $dailyMap->get($anggotaId);
            $dailyStatus = $daily ? strtolower(trim((string) $daily->status)) : null;
            $isDailyAbsent = $dailyStatus !== null && in_array($dailyStatus, self::DAILY_ABSENT_STATUSES, true);

            if ($isDailyAbsent) {
                $tidakHadirHarian++;
            } else {
                $hadirHarian++;
            }

            /** @var ?JurnalMengajarPresensi $savedSession */
            $savedSession = $existingSessionMap->get($anggotaId);

            /** @var SupportCollection<int, JurnalMengajarPresensi> $priorCollection */
            $priorCollection = $priorEventsByAnggota->get($anggotaId, new SupportCollection);
            $priorEvents = $priorCollection->map(static function (JurnalMengajarPresensi $ev): array {
                $jm = $ev->jurnalMengajar;
                $jamTxt = $jm ? "Jam ke-{$jm->jam_mulai_ke}" : 'Sesi sebelumnya';
                $mapelTxt = $jm?->judul_tampil ?? '';

                return [
                    'status_sesi' => $ev->status_sesi,
                    'status_label' => $ev->status_sesi_label,
                    'jam_label' => $jamTxt,
                    'mapel_label' => $mapelTxt,
                    'keterangan' => (string) ($ev->keterangan ?? ''),
                ];
            })->values()->all();

            $selectedStatusSesi = $savedSession?->status_sesi ?? '';
            $selectedKeterangan = $savedSession?->keterangan ?? '';

            // Jika belum pernah simpan & pada jam sebelumnya hari ini sudah tercatat Izin Pulang, sarankan default Izin Pulang
            if ($existingSessionMap->isEmpty() && ! $isDailyAbsent && $selectedStatusSesi === '' && $priorEvents !== []) {
                $lastPrior = $priorEvents[count($priorEvents) - 1];
                if ($lastPrior['status_sesi'] === JurnalMengajarPresensi::STATUS_IZIN_PULANG) {
                    $selectedStatusSesi = JurnalMengajarPresensi::STATUS_IZIN_PULANG;
                    $selectedKeterangan = $lastPrior['keterangan'] !== ''
                        ? $lastPrior['keterangan']
                        : "Lanjutan {$lastPrior['status_label']} ({$lastPrior['jam_label']})";
                }
            }

            if (! $isDailyAbsent && $selectedStatusSesi !== '') {
                $kejadianSesi++;
            }

            return [
                'anggota_id' => $anggotaId,
                'nis' => $member->siswa_nis,
                'nama_lengkap' => $member->siswa?->nama_lengkap ?? $member->siswa_nis,
                'jenis_kelamin' => $member->siswa?->jenis_kelamin ?? '-',
                'daily_status' => $dailyStatus,
                'daily_status_label' => $dailyStatus !== null ? (PresensiSiswa::STATUS_OPTIONS[$dailyStatus] ?? ucfirst($dailyStatus)) : 'Belum Diabsen',
                'daily_locked' => $isDailyAbsent,
                'daily_terlambat_menit' => (int) ($daily?->keterlambatan_menit ?? 0),
                'prior_events' => $priorEvents,
                'selected_status_sesi' => $selectedStatusSesi,
                'selected_keterangan' => $selectedKeterangan,
            ];
        });

        return [
            'rows' => $rows,
            'hasDailyPresensi' => $dailyMap->isNotEmpty(),
            'summary' => [
                'total' => $members->count(),
                'hadir_harian' => $hadirHarian,
                'tidak_hadir_harian' => $tidakHadirHarian,
                'kejadian_sesi' => $kejadianSesi,
                'efektif_kbm' => max(0, $hadirHarian - $kejadianSesi),
            ],
        ];
    }

    /**
     * Membangun blok jadwal gabungan untuk tanggal terpilih dan menautkan status jurnal KBM-nya.
     *
     * @param  EloquentCollection<int, Kelas>  $scopedClasses
     * @return SupportCollection<int, array<string, mixed>>
     */
    private function buildScheduleBlocksForDate(
        User $user,
        string $portalMode,
        TahunAjaran $selectedTa,
        Carbon $selectedDate,
        EloquentCollection $scopedClasses,
        ?Kelas $selectedKelas
    ): SupportCollection {
        $hari = (int) $selectedDate->dayOfWeekIso;
        if ($hari < JadwalPelajaran::HARI_SENIN || $hari > JadwalPelajaran::HARI_JUMAT || $scopedClasses->isEmpty()) {
            return new SupportCollection;
        }

        $targetKelasIds = $selectedKelas !== null
            ? [$selectedKelas->id]
            : $scopedClasses->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $userNipy = trim((string) ($user->no_induk ?? ''));

        $slots = JadwalPelajaran::query()
            ->withMasterRelations()
            ->where('akademik_master_tahun_ajaran_id', $selectedTa->id)
            ->whereIn('akademik_master_kelas_id', $targetKelasIds)
            ->where('hari', $hari)
            ->where('status', true)
            ->when(
                $portalMode === self::PORTAL_GURU_MAPEL && $userNipy !== '',
                static fn (Builder $q) => $q->where('karyawan_nipy', $userNipy)
            )
            ->ordered()
            ->get();

        if ($slots->isEmpty()) {
            return new SupportCollection;
        }

        // Gabungkan jam berurutan identik per kelas secara DRY melalui JadwalPelajaranService
        $allMerged = new SupportCollection;
        foreach ($slots->groupBy('akademik_master_kelas_id') as $kelasSlots) {
            $mergedForClass = JadwalPelajaranService::mergeConsecutiveAgendaSlots($kelasSlots, false);
            foreach ($mergedForClass as $block) {
                $allMerged->push($block);
            }
        }

        $existingJournals = JurnalMengajar::query()
            ->with([
                'pengajar:nipy,nama_lengkap,gelar',
                'presensiSesi:id,jurnal_mengajar_id,anggota_kelas_id,status_sesi',
            ])
            ->where('akademik_master_tahun_ajaran_id', $selectedTa->id)
            ->whereIn('akademik_master_kelas_id', $targetKelasIds)
            ->whereDate('tanggal', $selectedDate->toDateString())
            ->get()
            ->groupBy(static fn (JurnalMengajar $j): int => (int) $j->akademik_master_kelas_id);

        return $allMerged->map(static function (array $block) use ($existingJournals, $portalMode, $userNipy): array {
            /** @var JadwalPelajaran $primary */
            $primary = $block['primary'];
            /** @var list<JamPelajaran> $jamList */
            $jamList = $block['jamSlots'];
            $jamMulaiKe = $jamList !== [] ? (int) $jamList[0]->jam_ke : (int) ($primary->jamPelajaran?->jam_ke ?? 0);
            $jamSelesaiKe = $jamList !== [] ? (int) $jamList[count($jamList) - 1]->jam_ke : $jamMulaiKe;
            $kelasId = (int) $primary->akademik_master_kelas_id;

            /** @var SupportCollection<int, JurnalMengajar> $classJournals */
            $classJournals = $existingJournals->get($kelasId, new SupportCollection);
            $matchedJurnal = $classJournals->first(static function (JurnalMengajar $j) use ($jamMulaiKe, $jamSelesaiKe): bool {
                return (int) $j->jam_mulai_ke <= $jamSelesaiKe && (int) $j->jam_selesai_ke >= $jamMulaiKe;
            });

            $scheduledNipy = trim((string) ($primary->karyawan_nipy ?? ''));
            $isOtherTeacherSlot = $portalMode === self::PORTAL_WALI_KELAS
                && $scheduledNipy !== ''
                && $userNipy !== ''
                && $scheduledNipy !== $userNipy;

            return [
                ...$block,
                'jamMulaiKe' => $jamMulaiKe,
                'jamSelesaiKe' => $jamSelesaiKe,
                'jurnal' => $matchedJurnal,
                'isOtherTeacherSlot' => $isOtherTeacherSlot,
            ];
        })->sortBy(static function (array $block): array {
            /** @var JadwalPelajaran $p */
            $p = $block['primary'];

            return [
                (string) ($p->kelas?->nama_kelas ?? ''),
                (int) ($block['jamMulaiKe'] ?? 0),
            ];
        })->values();
    }

    /**
     * Resolusi rentang jam gabungan otomatis saat membuka form dari salah satu slot JadwalPelajaran.
     *
     * @return array{jam_mulai_ke: int, jam_selesai_ke: int}
     */
    private function resolveMergedRangeForScheduleSlot(JadwalPelajaran $jadwalSlot): array
    {
        $jamKe = (int) ($jadwalSlot->jamPelajaran?->jam_ke ?? 1);

        $sameDaySlots = JadwalPelajaran::query()
            ->withMasterRelations()
            ->where('akademik_master_tahun_ajaran_id', $jadwalSlot->akademik_master_tahun_ajaran_id)
            ->where('akademik_master_kelas_id', $jadwalSlot->akademik_master_kelas_id)
            ->where('hari', $jadwalSlot->hari)
            ->where('status', true)
            ->get();

        $blocks = JadwalPelajaranService::mergeConsecutiveAgendaSlots($sameDaySlots, false);
        foreach ($blocks as $block) {
            foreach ($block['slots'] as $memberSlot) {
                if ((int) $memberSlot->id === (int) $jadwalSlot->id) {
                    /** @var list<JamPelajaran> $jams */
                    $jams = $block['jamSlots'];
                    if ($jams !== []) {
                        return [
                            'jam_mulai_ke' => (int) $jams[0]->jam_ke,
                            'jam_selesai_ke' => (int) $jams[count($jams) - 1]->jam_ke,
                        ];
                    }
                }
            }
        }

        return ['jam_mulai_ke' => $jamKe, 'jam_selesai_ke' => $jamKe];
    }

    /**
     * Resolusi cakupan kelas, tahun ajaran, dan kelayakan pengguna sesuai portal (Admin / Wali Kelas SD / Guru Mapel SD).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function resolvePortalContext(User $user, string $portalMode, array $filters = []): array
    {
        $requestedTaId = $this->resolvePositiveInt($filters['tahun_ajaran_id'] ?? null);
        $requestedKelasId = $this->resolvePositiveInt($filters['kelas_id'] ?? null);
        $activeTahunAjaran = TahunAjaran::query()->active()->first();
        $nipy = trim((string) ($user->no_induk ?? ''));

        if ($portalMode === self::PORTAL_WALI_KELAS) {
            $allAssigned = $this->waliScope()->getAssignedClassesForUser($user, $activeTahunAjaran);
            $sdClasses = new EloquentCollection(
                $allAssigned->filter(static fn (Kelas $k): bool => strtoupper(trim((string) $k->jenjang_kelas)) === JurnalMengajar::TARGET_UNIT)->values()->all()
            );

            $isEligible = $activeTahunAjaran !== null && $nipy !== '' && $sdClasses->isNotEmpty();
            $selectedKelas = null;

            if ($isEligible) {
                if ($requestedKelasId !== null) {
                    $selectedKelas = $sdClasses->first(static fn (Kelas $k): bool => (int) $k->id === $requestedKelasId);
                    if (! $selectedKelas instanceof Kelas) {
                        abort(403, 'Anda tidak memiliki akses ke kelas SD yang dipilih.');
                    }
                } else {
                    $selectedKelas = $sdClasses->first();
                }
            }

            $peranDiKelas = $selectedKelas instanceof Kelas
                ? $this->waliScope()->resolveRoleInKelas($selectedKelas, $nipy)
                : null;

            return [
                'isEligible' => $isEligible,
                'ineligibleReason' => $isEligible ? null : ($allAssigned->isNotEmpty() ? 'non_sd_class_only' : 'not_assigned_sd_active_year'),
                'nipy' => $nipy,
                'activeTahunAjaran' => $activeTahunAjaran,
                'tahunAjaranOptions' => $activeTahunAjaran ? new EloquentCollection([$activeTahunAjaran]) : new EloquentCollection,
                'selectedTahunAjaran' => $activeTahunAjaran,
                'kelasOptions' => $sdClasses,
                'allSdClasses' => $sdClasses,
                'selectedKelas' => $selectedKelas,
                'peranDiKelas' => $peranDiKelas,
            ];
        }

        if ($portalMode === self::PORTAL_GURU_MAPEL) {
            $taughtScope = $this->waliScope()->getTaughtSdScopeForUser($user, null, true);
            $taughtTa = $taughtScope['activeTahunAjaran'];
            /** @var EloquentCollection<int, Kelas> $taughtClasses */
            $taughtClasses = $taughtScope['taughtClasses'];

            $allSdClasses = $taughtTa instanceof TahunAjaran
                ? Kelas::query()
                    ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'nama_kelas', 'tingkatan_kelas', 'jenjang_kelas'])
                    ->where('akademik_master_tahun_ajaran_id', $taughtTa->id)
                    ->whereRaw('UPPER(jenjang_kelas) = ?', [JurnalMengajar::TARGET_UNIT])
                    ->orderBy('tingkatan_kelas')
                    ->orderBy('nama_kelas')
                    ->get()
                : new EloquentCollection;

            $isEligible = $taughtTa !== null && $nipy !== '' && ($taughtClasses->isNotEmpty() || $allSdClasses->isNotEmpty());
            $selectedKelas = null;

            if ($requestedKelasId !== null) {
                $selectedKelas = $allSdClasses->first(static fn (Kelas $k): bool => (int) $k->id === $requestedKelasId)
                    ?? $taughtClasses->first(static fn (Kelas $k): bool => (int) $k->id === $requestedKelasId);
                if (! $selectedKelas instanceof Kelas) {
                    abort(403, 'Kelas yang dipilih bukan merupakan kelas aktif jenjang SD.');
                }
            }

            return [
                'isEligible' => $isEligible,
                'ineligibleReason' => $isEligible ? null : ($nipy === '' ? 'missing_nipy' : 'no_active_tahun_ajaran'),
                'nipy' => $nipy,
                'activeTahunAjaran' => $taughtTa,
                'tahunAjaranOptions' => $taughtTa ? new EloquentCollection([$taughtTa]) : new EloquentCollection,
                'selectedTahunAjaran' => $taughtTa,
                'kelasOptions' => $taughtClasses->isNotEmpty() ? $taughtClasses : $allSdClasses,
                'allSdClasses' => $allSdClasses,
                'selectedKelas' => $selectedKelas,
                'peranDiKelas' => 'Guru Mapel SD',
            ];
        }

        // PORTAL_ADMIN
        $unitCtx = $this->unitScope()->resolveContext($user);
        $allowedJenjangs = array_map('strtoupper', $unitCtx['allowedJenjangs'] ?? []);
        $activeJenjang = $unitCtx['activeJenjang'] ? strtoupper((string) $unitCtx['activeJenjang']) : null;
        $sdAllowed = ($unitCtx['isSuperAdmin'] ?? false)
            ? ($activeJenjang === null || $activeJenjang === JurnalMengajar::TARGET_UNIT)
            : (in_array(JurnalMengajar::TARGET_UNIT, $allowedJenjangs, true) && ($activeJenjang === null || $activeJenjang === JurnalMengajar::TARGET_UNIT));

        $tahunAjaranOptions = TahunAjaran::query()
            ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
            ->orderByDesc('is_active')
            ->orderByDesc('nama_tahun_ajaran')
            ->orderBy('semester')
            ->get();

        $selectedTa = $requestedTaId !== null
            ? $tahunAjaranOptions->firstWhere('id', $requestedTaId)
            : ($activeTahunAjaran ?? $tahunAjaranOptions->first());

        $kelasOptions = new EloquentCollection;
        if ($sdAllowed && $selectedTa instanceof TahunAjaran) {
            $kelasOptions = $this->unitScope()
                ->scopeBySekolah(
                    Kelas::query()
                        ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'nama_kelas', 'tingkatan_kelas', 'jenjang_kelas'])
                        ->where('akademik_master_tahun_ajaran_id', $selectedTa->id)
                        ->whereRaw('UPPER(jenjang_kelas) = ?', [JurnalMengajar::TARGET_UNIT]),
                    $user
                )
                ->orderBy('tingkatan_kelas')
                ->orderBy('nama_kelas')
                ->get();
        }

        $selectedKelas = $requestedKelasId !== null
            ? $kelasOptions->firstWhere('id', $requestedKelasId)
            : null;

        return [
            'isEligible' => $sdAllowed && $selectedTa instanceof TahunAjaran,
            'ineligibleReason' => $sdAllowed ? ($selectedTa === null ? 'no_active_tahun_ajaran' : null) : 'unit_not_sd',
            'nipy' => $nipy,
            'activeTahunAjaran' => $activeTahunAjaran,
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'selectedTahunAjaran' => $selectedTa,
            'kelasOptions' => $kelasOptions,
            'allSdClasses' => $kelasOptions,
            'selectedKelas' => $selectedKelas,
            'peranDiKelas' => 'Admin SD',
        ];
    }

    /**
     * Menerapkan filter cakupan portal ke query utama JurnalMengajar.
     *
     * @param  Builder<JurnalMengajar>  $query
     * @param  EloquentCollection<int, Kelas>  $scopedClasses
     */
    private function applyPortalScopeToQuery(
        Builder $query,
        User $user,
        string $portalMode,
        EloquentCollection $scopedClasses,
        ?Kelas $selectedKelas
    ): void {
        if ($portalMode === self::PORTAL_ADMIN) {
            $this->unitScope()->scopeByKelasSekolah($query, $user, 'kelas');

            return;
        }

        if ($portalMode === self::PORTAL_WALI_KELAS) {
            if ($selectedKelas instanceof Kelas) {
                $query->where('akademik_master_kelas_id', $selectedKelas->id);
            } else {
                $ids = $scopedClasses->pluck('id')->all();
                $query->whereIn('akademik_master_kelas_id', $ids !== [] ? $ids : [-1]);
            }

            return;
        }

        // PORTAL_GURU_MAPEL: jurnal yang diajar atau dijadwalkan untuk guru ini, atau dibuat olehnya
        $nipy = trim((string) ($user->no_induk ?? ''));
        $query->where(static function (Builder $nested) use ($nipy, $user): void {
            if ($nipy !== '') {
                $nested->where('pengajar_nipy', $nipy)
                    ->orWhere('guru_jadwal_nipy', $nipy)
                    ->orWhere('created_by', $user->id);
            } else {
                $nested->where('created_by', $user->id);
            }
        });
    }

    /**
     * @return EloquentCollection<int, JamPelajaran>
     */
    private function getSdJamSlots(?int $sekolahId): EloquentCollection
    {
        return JamPelajaran::query()
            ->select(['id', 'akademik_master_sekolah_id', 'jam_ke', 'unit', 'jam_mulai', 'jam_selesai', 'keterangan'])
            ->whereRaw('UPPER(unit) = ?', [JurnalMengajar::TARGET_UNIT])
            ->when($sekolahId !== null && $sekolahId > 0, static function (Builder $q) use ($sekolahId): void {
                $q->where(static function (Builder $nested) use ($sekolahId): void {
                    $nested->where('akademik_master_sekolah_id', $sekolahId)
                        ->orWhereNull('akademik_master_sekolah_id');
                });
            })
            ->ordered()
            ->get();
    }

    /**
     * @return EloquentCollection<int, Karyawan>
     */
    private function getSdTeacherOptions(): EloquentCollection
    {
        return Karyawan::query()
            ->select(['nipy', 'nama_lengkap', 'gelar'])
            ->orderBy('nama_lengkap')
            ->get();
    }

    /**
     * @param  EloquentCollection<int, JurnalMengajar>  $jurnalList
     * @param  SupportCollection<int, array<string, mixed>>  $agendaBlocks
     * @return array<string, int>
     */
    private function buildSummary(
        EloquentCollection $jurnalList,
        SupportCollection $agendaBlocks,
        int $unfilledSdClassesCount
    ): array {
        $terlaksana = 0;
        $inval = 0;
        $tugasMandiri = 0;
        $guruTerlambat = 0;
        $totalTelatMenit = 0;
        $sakitSesi = 0;
        $izinPulang = 0;
        $izinKegiatan = 0;
        $alpaSesi = 0;

        foreach ($jurnalList as $jurnal) {
            match ((string) $jurnal->status_kbm) {
                JurnalMengajar::STATUS_TERLAKSANA => $terlaksana++,
                JurnalMengajar::STATUS_INVAL => $inval++,
                JurnalMengajar::STATUS_TUGAS_MANDIRI => $tugasMandiri++,
                default => null,
            };

            if ($jurnal->is_guru_terlambat) {
                $guruTerlambat++;
                $totalTelatMenit += max(0, (int) $jurnal->keterlambatan_guru_menit);
            }

            foreach ($jurnal->presensiSesi as $ps) {
                match ((string) $ps->status_sesi) {
                    JurnalMengajarPresensi::STATUS_SAKIT_SESI => $sakitSesi++,
                    JurnalMengajarPresensi::STATUS_IZIN_PULANG => $izinPulang++,
                    JurnalMengajarPresensi::STATUS_IZIN_KEGIATAN => $izinKegiatan++,
                    JurnalMengajarPresensi::STATUS_ALPA_SESI => $alpaSesi++,
                    default => null,
                };
            }
        }

        $agendaTerisi = $agendaBlocks->filter(static fn (array $b): bool => ($b['jurnal'] ?? null) !== null)->count();

        return [
            'total_jurnal' => $jurnalList->count(),
            'terlaksana' => $terlaksana,
            'inval' => $inval,
            'tugas_mandiri' => $tugasMandiri,
            'guru_terlambat' => $guruTerlambat,
            'total_telat_menit' => $totalTelatMenit,
            'kejadian_siswa' => $sakitSesi + $izinPulang + $izinKegiatan + $alpaSesi,
            'sakit_sesi' => $sakitSesi,
            'izin_pulang' => $izinPulang,
            'izin_kegiatan' => $izinKegiatan,
            'alpa_sesi' => $alpaSesi,
            'agenda_total' => $agendaBlocks->count(),
            'agenda_terisi' => $agendaTerisi,
            'agenda_belum' => max(0, $agendaBlocks->count() - $agendaTerisi),
            'kelas_belum_jurnal' => $unfilledSdClassesCount,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function emptySummary(): array
    {
        return [
            'total_jurnal' => 0,
            'terlaksana' => 0,
            'inval' => 0,
            'tugas_mandiri' => 0,
            'guru_terlambat' => 0,
            'total_telat_menit' => 0,
            'kejadian_siswa' => 0,
            'sakit_sesi' => 0,
            'izin_pulang' => 0,
            'izin_kegiatan' => 0,
            'alpa_sesi' => 0,
            'agenda_total' => 0,
            'agenda_terisi' => 0,
            'agenda_belum' => 0,
            'kelas_belum_jurnal' => 0,
        ];
    }

    /**
     * @return array{
     *     teacherRows: SupportCollection<int, array<string, mixed>>,
     *     mapelTpRows: SupportCollection<int, array<string, mixed>>,
     *     studentEventRows: SupportCollection<int, array<string, mixed>>,
     *     totals: array<string, int|float|null>
     * }
     */
    private function emptySemesterRekap(): array
    {
        return [
            'teacherRows' => new SupportCollection,
            'mapelTpRows' => new SupportCollection,
            'studentEventRows' => new SupportCollection,
            'totals' => [
                'sesi' => 0,
                'jp' => 0,
                'master_tp' => 0,
                'covered_tp' => 0,
                'progress_pct' => null,
            ],
        ];
    }

    /**
     * Memuat Master TP SD & pasangan kelas-mapel terjadwal dalam 2 batched query lalu mengagregasi rekap semester.
     *
     * @param  EloquentCollection<int, JurnalMengajar>  $jurnalList
     * @param  EloquentCollection<int, Kelas>  $scopedClasses
     * @param  array<string, mixed>  $activeFilters
     * @return array<string, mixed>
     */
    private function buildSemesterRekapData(
        EloquentCollection $jurnalList,
        TahunAjaran $selectedTa,
        EloquentCollection $scopedClasses,
        ?Kelas $selectedKelas,
        string $portalMode,
        User $user,
        array $activeFilters
    ): array {
        $targetClasses = $selectedKelas instanceof Kelas
            ? new EloquentCollection([$selectedKelas])
            : $scopedClasses;

        $kelasIds = $targetClasses->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $tingkatans = $targetClasses->pluck('tingkatan_kelas')
            ->merge($jurnalList->map(static fn (JurnalMengajar $j): string => (string) ($j->kelas?->tingkatan_kelas ?? '')))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $masterTps = $tingkatans !== []
            ? TujuanPembelajaran::query()
                ->select(['id', 'akademik_pelajaran_mata_pelajaran_id', 'tingkatan_kelas', 'kode_tp', 'urutan'])
                ->where('akademik_master_tahun_ajaran_id', $selectedTa->id)
                ->whereIn('tingkatan_kelas', $tingkatans)
                ->where('status', true)
                ->orderBy('tingkatan_kelas')
                ->orderBy('urutan')
                ->orderBy('kode_tp')
                ->get()
            : new EloquentCollection;

        // Bila tidak sedang difilter khusus status/keterlambatan/pencarian, muat pasangan kelas-mapel aktif dari JadwalPelajaran
        $scheduledPairs = [];
        $hasNarrowingFilter = ($activeFilters['status_kbm'] ?? '') !== ''
            || ($activeFilters['hanya_terlambat'] ?? '') === '1'
            || ($activeFilters['search'] ?? '') !== ''
            || ($activeFilters['pengajar_nipy'] ?? '') !== '';

        if (! $hasNarrowingFilter && $kelasIds !== []) {
            $userNipy = trim((string) ($user->no_induk ?? ''));
            $scheduledRows = JadwalPelajaran::query()
                ->select(['akademik_master_kelas_id', 'akademik_pelajaran_mata_pelajaran_id'])
                ->with([
                    'kelas:id,nama_kelas,tingkatan_kelas',
                    'mataPelajaran:id,singkatan,nama_mata_pelajaran',
                ])
                ->where('akademik_master_tahun_ajaran_id', $selectedTa->id)
                ->whereIn('akademik_master_kelas_id', $kelasIds)
                ->whereNotNull('akademik_pelajaran_mata_pelajaran_id')
                ->where('status', true)
                ->when(
                    $portalMode === self::PORTAL_GURU_MAPEL && $userNipy !== '',
                    static fn (Builder $q) => $q->where('karyawan_nipy', $userNipy)
                )
                ->groupBy('akademik_master_kelas_id', 'akademik_pelajaran_mata_pelajaran_id')
                ->get();

            foreach ($scheduledRows as $sr) {
                if ($sr->kelas instanceof Kelas && $sr->mataPelajaran instanceof MataPelajaran) {
                    $scheduledPairs[] = [
                        'kelas' => $sr->kelas,
                        'mapel' => $sr->mataPelajaran,
                    ];
                }
            }
        }

        return self::aggregateSemesterRekap($jurnalList, $masterTps, $scheduledPairs);
    }

    /**
     * Menyusun opsi bulan dalam semester aktif berdasarkan `TahunAjaran::academicMonthKeys()`.
     *
     * @return array<string, string>
     */
    private function buildAcademicMonthOptions(?TahunAjaran $ta): array
    {
        $monthKeys = $ta instanceof TahunAjaran ? $ta->academicMonthKeys() : [];
        if ($monthKeys === []) {
            $monthKeys = [Carbon::now()->format('Y-m')];
        }

        $options = [];
        foreach ($monthKeys as $ym) {
            try {
                $options[$ym] = Carbon::createFromFormat('Y-m', $ym)->locale('id')->translatedFormat('F Y');
            } catch (\Throwable) {
                $options[$ym] = $ym;
            }
        }

        return $options;
    }

    /**
     * @param  array<string, string>  $monthOptions
     */
    private function resolvePeriodLabel(
        string $periodeMode,
        Carbon $selectedDate,
        ?string $bulanFilter,
        array $monthOptions,
        ?TahunAjaran $ta
    ): string {
        if ($periodeMode === self::PERIODE_HARIAN) {
            return 'Harian — '.$selectedDate->copy()->locale('id')->translatedFormat('d F Y');
        }

        if ($periodeMode === self::PERIODE_BULANAN && $bulanFilter !== null) {
            return 'Bulan '.($monthOptions[$bulanFilter] ?? $bulanFilter);
        }

        return $ta instanceof TahunAjaran
            ? '1 Semester Penuh — '.$ta->full_label
            : '1 Semester Penuh';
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

    private function routePrefixForPortal(string $portalMode): string
    {
        return match ($portalMode) {
            self::PORTAL_WALI_KELAS => 'wali-kelas.jurnal-mengajar',
            self::PORTAL_GURU_MAPEL => 'guru-mapel.jurnal-mengajar',
            default => 'jurnal-mengajar',
        };
    }

    private function resolveFilterMonth(?string $rawMonth): ?string
    {
        $trimmed = trim((string) ($rawMonth ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $trimmed) === 1) {
            try {
                Carbon::createFromFormat('Y-m', $trimmed);

                return $trimmed;
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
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

    private function normalizeNullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
