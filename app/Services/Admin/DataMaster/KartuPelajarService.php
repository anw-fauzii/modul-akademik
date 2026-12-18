<?php

namespace App\Services\Admin\DataMaster;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\DataMaster\Titimangsa;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use App\Support\QrCodeGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class KartuPelajarService
{
    public const string FORMAT_A4_GRID = 'a4_grid';

    public const string FORMAT_CR80 = 'cr80';

    public const string SIDE_FOLD = 'fold';

    public const string SIDE_DUPLEX = 'duplex';

    public const string SIDE_FRONT = 'front';

    /**
     * Pilihan ukuran kertas cetak kartu pelajar.
     *
     * @var array<string, string>
     */
    public const array FORMAT_OPTIONS = [
        self::FORMAT_A4_GRID => 'Lembar A4 Siap Potong (Ukuran PVC 85.6×54mm)',
        self::FORMAT_CR80 => 'Printer Kartu PVC Langsung (CR-80 / 85.6×54mm)',
    ];

    /**
     * Pilihan sisi cetak untuk tata letak lembar A4.
     *
     * @var array<string, string>
     */
    public const array SIDE_OPTIONS = [
        self::SIDE_FOLD => 'Depan & Belakang Berdampingan (4 Siswa/A4 — Siap Lipat)',
        self::SIDE_DUPLEX => 'Depan & Belakang Bolak-Balik (8 Kartu/A4 — Duplex)',
        self::SIDE_FRONT => 'Depan Saja (8 Kartu/A4)',
    ];

    private const array SISWA_CARD_COLUMNS = [
        'nis',
        'nisn',
        'nama_lengkap',
        'jenis_kelamin',
        'tempat_lahir',
        'tanggal_lahir',
        'alamat',
        'rt',
        'rw',
        'desa',
        'kecamatan',
        'kabupaten',
        'status',
        'avatar',
        'akademik_master_kelas_id',
        'akademik_master_sekolah_id',
    ];

    public function __construct(
        protected ?UnitScopeService $unitScopeService = null,
        protected ?SekolahService $sekolahService = null,
        protected ?TitimangsaService $titimangsaService = null
    ) {
        $this->unitScopeService ??= app(UnitScopeService::class);
        $this->sekolahService ??= new SekolahService;
        $this->titimangsaService ??= new TitimangsaService;
    }

    /**
     * Normalisasi opsi format & sisi cetak kartu pelajar.
     *
     * @param  array<string, mixed>  $options
     * @return array{format: string, side: string}
     */
    public function normalizePrintOptions(array $options = []): array
    {
        $rawFormat = strtolower(trim((string) ($options['format'] ?? self::FORMAT_A4_GRID)));
        $format = array_key_exists($rawFormat, self::FORMAT_OPTIONS) ? $rawFormat : self::FORMAT_A4_GRID;

        $rawSide = strtolower(trim((string) ($options['side'] ?? self::SIDE_FOLD)));
        $side = array_key_exists($rawSide, self::SIDE_OPTIONS) ? $rawSide : self::SIDE_FOLD;

        return [
            'format' => $format,
            'side' => $side,
        ];
    }

    /**
     * Menyusun data halaman workspace cetak massal Kartu Pelajar (unit-scoped & anti-N+1).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getWorkspaceData(User $user, array $filters = []): array
    {
        $tahunAjaranOptions = TahunAjaran::query()
            ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
            ->orderByDesc('is_active')
            ->orderByDesc('nama_tahun_ajaran')
            ->orderBy('semester')
            ->orderByDesc('id')
            ->get();

        $activeTa = $tahunAjaranOptions->firstWhere('is_active', true) ?? $tahunAjaranOptions->first();
        $requestedTaId = is_numeric($filters['tahun_ajaran_id'] ?? null) && (int) $filters['tahun_ajaran_id'] > 0
            ? (int) $filters['tahun_ajaran_id']
            : ($activeTa?->id);

        $kelasOptions = $this->unitScopeService->scopeBySekolah(
            Kelas::query()
                ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'nama_kelas', 'jenjang_kelas', 'tingkatan_kelas'])
                ->with(['tahunAjaran:id,nama_tahun_ajaran,semester,is_active'])
                ->when($requestedTaId !== null, static fn (Builder $q) => $q->where('akademik_master_tahun_ajaran_id', $requestedTaId)),
            $user
        )
            ->orderBy('jenjang_kelas')
            ->orderBy('tingkatan_kelas')
            ->orderBy('nama_kelas')
            ->get();

        $requestedKelasId = is_numeric($filters['kelas_id'] ?? null) && (int) $filters['kelas_id'] > 0
            ? (int) $filters['kelas_id']
            : null;
        $selectedKelas = $requestedKelasId !== null ? $kelasOptions->firstWhere('id', $requestedKelasId) : null;

        $angkatanOptions = app(AngkatanService::class)->getScopedOptions($user);
        $requestedAngkatanId = is_numeric($filters['angkatan_id'] ?? null) && (int) $filters['angkatan_id'] > 0
            ? (int) $filters['angkatan_id']
            : null;
        $selectedAngkatan = $requestedAngkatanId !== null ? $angkatanOptions->firstWhere('id', $requestedAngkatanId) : null;

        $jenjangFilter = strtoupper(trim((string) ($filters['jenjang'] ?? '')));
        $statusFilter = trim((string) ($filters['status'] ?? Siswa::STATUS_AKTIF));
        $search = trim((string) ($filters['search'] ?? ''));
        $showAll = filter_var($filters['show_all'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $hasExplicitFilter = $selectedKelas !== null || $selectedAngkatan !== null || $jenjangFilter !== '' || $search !== '' || $showAll;
        $students = new EloquentCollection;

        if ($hasExplicitFilter) {
            $students = $this->queryWorkspaceStudents($user, [
                'tahun_ajaran_id' => $requestedTaId,
                'kelas_id' => $selectedKelas?->id,
                'angkatan_id' => $selectedAngkatan?->id,
                'jenjang' => $jenjangFilter,
                'status' => $statusFilter,
                'search' => $search,
            ]);
        }

        $jenjangOptions = $this->unitScopeService
            ->getSelectableSchools($user)
            ->pluck('jenjang_kelas')
            ->filter(static fn (mixed $v): bool => is_string($v) && trim($v) !== '')
            ->map(static fn (string $v): string => strtoupper(trim($v)))
            ->unique()
            ->values()
            ->all();

        $printOptions = $this->normalizePrintOptions($filters);

        $previewCard = null;
        if ($students->isNotEmpty()) {
            $previewPayload = $this->buildCardsPayloadFromModels(
                new EloquentCollection([$students->first()]),
                $printOptions,
                $selectedKelas
            );
            $previewCard = $previewPayload['cards'][0] ?? null;
        }

        return [
            'tahunAjaranOptions' => $tahunAjaranOptions,
            'activeTahunAjaran' => $activeTa,
            'kelasOptions' => $kelasOptions,
            'selectedKelas' => $selectedKelas,
            'angkatanOptions' => $angkatanOptions,
            'jenjangOptions' => $jenjangOptions,
            'students' => $students,
            'hasExplicitFilter' => $hasExplicitFilter,
            'previewCard' => $previewCard,
            'formatOptions' => self::FORMAT_OPTIONS,
            'sideOptions' => self::SIDE_OPTIONS,
            'filters' => [
                'tahun_ajaran_id' => $requestedTaId ? (string) $requestedTaId : '',
                'kelas_id' => $selectedKelas ? (string) $selectedKelas->id : '',
                'angkatan_id' => $selectedAngkatan ? (string) $selectedAngkatan->id : '',
                'jenjang' => $jenjangFilter,
                'status' => $statusFilter,
                'search' => $search,
                'show_all' => $showAll,
                'format' => $printOptions['format'],
                'side' => $printOptions['side'],
            ],
        ];
    }

    /**
     * Menyusun payload lengkap Kartu Pelajar untuk daftar NIS terpilih (batch anti-N+1 & unit-scoped).
     *
     * @param  list<string>  $siswaNisList
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildBatchCardsPayload(array $siswaNisList, ?User $user = null, array $options = [], ?int $contextKelasId = null): array
    {
        $cleanNis = array_values(array_unique(array_filter(
            array_map(static fn ($nis): string => trim((string) $nis), $siswaNisList),
            static fn (string $nis): bool => $nis !== ''
        )));

        if ($cleanNis === []) {
            abort(422, 'Pilih minimal satu siswa untuk mencetak Kartu Pelajar.');
        }

        $query = Siswa::query()
            ->select(self::SISWA_CARD_COLUMNS)
            ->with([
                'kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,nama_kelas,jenjang_kelas,tingkatan_kelas',
                'kelas.tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'sekolah:id,kode_unit,jenjang_kelas,nama_yayasan,nama_sekolah,alamat,rt,rw,kelurahan,kecamatan,kabupaten,provinsi,kode_pos,telepon,email,website',
            ])
            ->whereIn('nis', $cleanNis)
            ->orderBy('nama_lengkap')
            ->orderBy('nis');

        if ($user !== null) {
            $query = $this->unitScopeService->scopeSiswaQuery($query, $user);
        }

        $students = $query->get();
        if ($students->isEmpty()) {
            abort(404, 'Data siswa untuk cetak Kartu Pelajar tidak ditemukan dalam cakupan unit Anda.');
        }

        $contextKelas = null;
        if ($contextKelasId !== null && $contextKelasId > 0) {
            $contextKelas = Kelas::query()
                ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'nama_kelas', 'jenjang_kelas', 'tingkatan_kelas'])
                ->with(['tahunAjaran:id,nama_tahun_ajaran,semester,is_active'])
                ->find($contextKelasId);
        }

        return $this->buildCardsPayloadFromModels($students, $this->normalizePrintOptions($options), $contextKelas);
    }

    /**
     * Merender PDF Kartu Pelajar untuk 1 siswa.
     *
     * @param  array<string, mixed>  $options
     */
    public function streamSinglePdf(Siswa $siswa, ?User $user = null, array $options = []): Response
    {
        $payload = $this->buildBatchCardsPayload([(string) $siswa->nis], $user, $options);
        $filename = $this->buildFilename($siswa, null, $payload['format'], $payload['side']);

        return $this->renderPdfResponse($payload, $filename);
    }

    /**
     * Merender PDF Kartu Pelajar secara batch (1 kelas atau siswa terpilih).
     *
     * @param  list<string>  $siswaNisList
     * @param  array<string, mixed>  $options
     */
    public function streamBatchPdf(array $siswaNisList, ?User $user = null, array $options = [], ?int $contextKelasId = null): Response
    {
        $payload = $this->buildBatchCardsPayload($siswaNisList, $user, $options, $contextKelasId);
        $firstSiswa = $payload['cards']->count() === 1 ? $payload['cards']->first()['siswa'] : null;
        $filename = $this->buildFilename($firstSiswa, $payload['contextKelas'] ?? null, $payload['format'], $payload['side']);

        return $this->renderPdfResponse($payload, $filename);
    }

    public function buildFilename(?Siswa $singleSiswa, ?Kelas $contextKelas, string $format, string $side): string
    {
        $scope = 'batch';
        if ($singleSiswa instanceof Siswa) {
            $scope = (Str::slug((string) $singleSiswa->nis).'-'.Str::slug((string) $singleSiswa->nama_lengkap)) ?: 'siswa';
        } elseif ($contextKelas instanceof Kelas) {
            $scope = Str::slug(str_replace('/', '-', (string) $contextKelas->nama_kelas)) ?: 'kelas';
        }

        $layoutTag = $format === self::FORMAT_CR80 ? 'cr80' : 'a4-'.$side;

        return trim("kartu-pelajar-{$scope}-{$layoutTag}", '-').'.pdf';
    }

    /**
     * Menyusun payload kartu siap cetak dari koleksi Siswa yang sudah eager-loaded (tanpa query N+1).
     *
     * @param  EloquentCollection<int, Siswa>  $students
     * @param  array{format: string, side: string}  $printOptions
     * @return array<string, mixed>
     */
    public function buildCardsPayloadFromModels(
        EloquentCollection $students,
        array $printOptions,
        ?Kelas $contextKelas = null
    ): array {
        $schools = $this->loadActiveSchoolsSafe();
        $activeTa = $this->loadActiveTahunAjaranSafe();
        $titimangsaByKey = $this->loadTitimangsaMapSafe($activeTa?->id);
        $logoDataUri = $this->resolveImageDataUri(public_path('storage/logo/samping.png'));
        $issuedLabel = now()->locale('id')->translatedFormat('d F Y');

        $cards = $students->map(function (Siswa $siswa) use (
            $contextKelas,
            $schools,
            $activeTa,
            $titimangsaByKey,
            $logoDataUri,
            $issuedLabel
        ): array {
            $kelas = $contextKelas ?? ($siswa->relationLoaded('kelas') ? $siswa->kelas : null);
            $jenjang = strtoupper(trim((string) ($kelas?->jenjang_kelas ?? '')));
            $sekolahId = $kelas?->akademik_master_sekolah_id ?? $siswa->akademik_master_sekolah_id;

            $sekolah = ($siswa->relationLoaded('sekolah') && $siswa->sekolah instanceof Sekolah && ($sekolahId === null || (int) $siswa->sekolah->id === (int) $sekolahId))
                ? $siswa->sekolah
                : Sekolah::resolveFromCollection($schools, $jenjang, $sekolahId !== null ? (int) $sekolahId : null);

            if ($jenjang === '' && $sekolah instanceof Sekolah) {
                $jenjang = strtoupper(trim((string) $sekolah->jenjang_kelas));
            }

            $theme = $this->resolveThemeByJenjang($jenjang);
            $ta = ($kelas !== null && $kelas->relationLoaded('tahunAjaran') && $kelas->tahunAjaran)
                ? $kelas->tahunAjaran
                : $activeTa;

            $tingkat = trim((string) ($kelas?->tingkatan_kelas ?? ''));
            $titimangsa = $titimangsaByKey["{$jenjang}:{$tingkat}"]
                ?? $titimangsaByKey["{$jenjang}:"]
                ?? $titimangsaByKey[':']
                ?? null;

            return [
                'siswa' => $siswa,
                'kelas' => $kelas,
                'sekolah' => $sekolah,
                'tahun_ajaran' => $ta,
                'jenjang' => $jenjang !== '' ? $jenjang : 'YAYASAN',
                'theme' => $theme,
                'avatar_data_uri' => $this->resolveStudentAvatarDataUri($siswa),
                'logo_data_uri' => $logoDataUri,
                'qr_data_uri' => QrCodeGenerator::toPngDataUri((string) $siswa->nis, 5, 2),
                'qr_svg' => QrCodeGenerator::toSvg((string) $siswa->nis, 2),
                'ttl_label' => $this->formatTempatTanggalLahir($siswa),
                'alamat_singkat' => $this->formatShortAddress($siswa),
                'kepsek_nama' => $titimangsa?->kepala_sekolah_nama_tampil ?? 'Kepala Sekolah',
                'kepsek_nipy' => $titimangsa?->kepala_sekolah_nipy ?? '-',
                'kepsek_jabatan' => $titimangsa?->jabatan_kepala_sekolah ?? 'Kepala Sekolah',
                'issued_line' => ($titimangsa?->tempat ?: ($sekolah?->kabupaten ?: 'Garut')).', '.$issuedLabel,
            ];
        })->values();

        return [
            'cards' => $cards,
            'format' => $printOptions['format'],
            'side' => $printOptions['side'],
            'contextKelas' => $contextKelas,
            'printedAt' => now()->locale('id')->translatedFormat('d F Y H:i'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return EloquentCollection<int, Siswa>
     */
    private function queryWorkspaceStudents(User $user, array $filters): EloquentCollection
    {
        $kelasId = $filters['kelas_id'] ?? null;
        $angkatanId = $filters['angkatan_id'] ?? null;
        $jenjang = (string) ($filters['jenjang'] ?? '');
        $status = (string) ($filters['status'] ?? '');
        $search = (string) ($filters['search'] ?? '');

        $query = Siswa::query()
            ->select(self::SISWA_CARD_COLUMNS)
            ->with([
                'kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,nama_kelas,jenjang_kelas,tingkatan_kelas',
                'kelas.tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
                'sekolah:id,kode_unit,jenjang_kelas,nama_yayasan,nama_sekolah,alamat,rt,rw,kelurahan,kecamatan,kabupaten,provinsi,kode_pos,telepon,email,website',
            ]);

        if ($kelasId !== null) {
            $nisInClass = AnggotaKelas::query()
                ->where('akademik_master_kelas_id', $kelasId)
                ->pluck('siswa_nis')
                ->all();
            $query->whereIn('nis', $nisInClass !== [] ? $nisInClass : ['__none__']);
        } elseif ($jenjang !== '') {
            $variants = array_values(array_unique([$jenjang, strtolower($jenjang), ucfirst(strtolower($jenjang))]));
            $query->whereHas('kelas', static fn (Builder $kq) => $kq->whereIn('jenjang_kelas', $variants));
        }

        if ($angkatanId !== null) {
            $query->where('akademik_master_angkatan_id', (int) $angkatanId);
        }

        if ($status !== '' && strcasecmp($status, 'all') !== 0) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $pattern = "%{$escaped}%";
            $query->where(static function (Builder $q) use ($pattern): void {
                $q->where('nama_lengkap', 'like', $pattern)
                    ->orWhere('nis', 'like', $pattern)
                    ->orWhere('nisn', 'like', $pattern);
            });
        }

        return $this->unitScopeService
            ->scopeSiswaQuery($query, $user)
            ->orderBy('nama_lengkap')
            ->orderBy('nis')
            ->get();
    }

    /**
     * @return EloquentCollection<int, Sekolah>
     */
    private function loadActiveSchoolsSafe(): EloquentCollection
    {
        try {
            return Sekolah::query()
                ->select([
                    'id',
                    'kode_unit',
                    'jenjang_kelas',
                    'nama_yayasan',
                    'nama_sekolah',
                    'alamat',
                    'rt',
                    'rw',
                    'kelurahan',
                    'kecamatan',
                    'kabupaten',
                    'provinsi',
                    'kode_pos',
                    'telepon',
                    'email',
                    'website',
                    'status',
                ])
                ->active()
                ->orderedForDropdown()
                ->get();
        } catch (\Throwable) {
            return new EloquentCollection;
        }
    }

    private function loadActiveTahunAjaranSafe(): ?TahunAjaran
    {
        try {
            return TahunAjaran::query()
                ->select(['id', 'nama_tahun_ajaran', 'semester', 'is_active'])
                ->where('is_active', true)
                ->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, Titimangsa>
     */
    private function loadTitimangsaMapSafe(?int $tahunAjaranId): array
    {
        if ($tahunAjaranId === null) {
            return [];
        }

        try {
            $rows = Titimangsa::query()
                ->select([
                    'id',
                    'akademik_master_tahun_ajaran_id',
                    'akademik_master_sekolah_id',
                    'jenjang_kelas',
                    'tingkatan_kelas',
                    'periode',
                    'tempat',
                    'tanggal_titimangsa',
                    'kepala_sekolah_nipy',
                    'nama_kepala_sekolah_snapshot',
                    'status',
                ])
                ->with(['kepalaSekolah:nipy,nama_lengkap,gelar'])
                ->where('akademik_master_tahun_ajaran_id', $tahunAjaranId)
                ->where('status', true)
                ->orderByRaw("CASE WHEN periode = '".PeriodeTp::PERIODE_SEMESTER."' THEN 0 ELSE 1 END")
                ->get();

            $map = [];
            foreach ($rows as $row) {
                $jenjang = strtoupper(trim((string) ($row->jenjang_kelas ?? '')));
                $tingkat = trim((string) ($row->tingkatan_kelas ?? ''));
                $key = "{$jenjang}:{$tingkat}";
                if (! isset($map[$key])) {
                    $map[$key] = $row;
                }
                $fallbackKey = "{$jenjang}:";
                if (! isset($map[$fallbackKey])) {
                    $map[$fallbackKey] = $row;
                }
            }

            return $map;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderPdfResponse(array $payload, string $filename): Response
    {
        $pdf = Pdf::loadView('pdf.siswa.kartu_pelajar', $payload);

        if ($payload['format'] === self::FORMAT_CR80) {
            // Standar PVC CR-80 landscape: 85.6mm x 54mm = 242.65pt x 153.07pt
            $pdf->setPaper([0, 0, 242.65, 153.07]);
        } else {
            $pdf->setPaper('a4', 'portrait');
        }

        return $pdf->stream($filename);
    }

    /**
     * @return array{primary: string, secondary: string, accent: string, light: string, badge: string}
     */
    private function resolveThemeByJenjang(string $jenjang): array
    {
        return match (strtoupper(trim($jenjang))) {
            'PG', 'PAUD' => [
                'primary' => '#0e7490',
                'secondary' => '#0284c7',
                'accent' => '#06b6d4',
                'light' => '#ecfeff',
                'badge' => '#cffafe',
            ],
            'TK' => [
                'primary' => '#b45309',
                'secondary' => '#d97706',
                'accent' => '#f59e0b',
                'light' => '#fffbeb',
                'badge' => '#fef3c7',
            ],
            'SMP' => [
                'primary' => '#1e40af',
                'secondary' => '#2563eb',
                'accent' => '#3b82f6',
                'light' => '#eff6ff',
                'badge' => '#dbeafe',
            ],
            default => [
                'primary' => '#c2410c',
                'secondary' => '#ea580c',
                'accent' => '#f97316',
                'light' => '#fff7ed',
                'badge' => '#ffedd5',
            ],
        };
    }

    private function formatTempatTanggalLahir(Siswa $siswa): string
    {
        $tempat = trim((string) ($siswa->tempat_lahir ?? ''));
        $tgl = $siswa->tanggal_lahir?->locale('id')->translatedFormat('d M Y') ?? '';

        if ($tempat !== '' && $tgl !== '') {
            return "{$tempat}, {$tgl}";
        }

        return $tempat !== '' ? $tempat : ($tgl !== '' ? $tgl : '-');
    }

    private function formatShortAddress(Siswa $siswa): string
    {
        $parts = array_filter([
            trim((string) ($siswa->alamat ?? '')),
            trim((string) ($siswa->desa ?? '')),
            trim((string) ($siswa->kecamatan ?? '')),
            trim((string) ($siswa->kabupaten ?? '')),
        ], static fn (string $val): bool => $val !== '');

        return $parts !== [] ? Str::limit(implode(', ', $parts), 44) : '-';
    }

    private function resolveStudentAvatarDataUri(Siswa $siswa): ?string
    {
        $avatar = ltrim(trim((string) ($siswa->avatar ?? '')), '/');
        if ($avatar === '') {
            return null;
        }

        return $this->resolveImageDataUri(storage_path('app/public/'.$avatar));
    }

    private function resolveImageDataUri(string $path): ?string
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $binary = @file_get_contents($path);
        if ($binary === false || $binary === '') {
            return null;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return "data:{$mime};base64,".base64_encode($binary);
    }
}
