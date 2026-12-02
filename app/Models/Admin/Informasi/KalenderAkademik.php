<?php

namespace App\Models\Admin\Informasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Concerns\HasSqidRouteKey;
use App\Models\Concerns\HasUnitMetadata;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'akademik_master_tahun_ajaran_id',
    'akademik_master_sekolah_id',
    'unit',
    'judul',
    'kategori',
    'tanggal_mulai',
    'tanggal_selesai',
    'jam',
    'is_hari_libur',
    'keterangan',
    'created_by_user_id',
])]
#[Table('akademik_kalender_akademik')]
class KalenderAkademik extends Model
{
    use HasSqidRouteKey;
    use HasUnitMetadata;

    public const string KATEGORI_LIBUR_NASIONAL = 'libur_nasional';

    public const string KATEGORI_LIBUR_SEKOLAH = 'libur_sekolah';

    public const string KATEGORI_UJIAN = 'ujian';

    public const string KATEGORI_RAPOR = 'rapor';

    public const string KATEGORI_KEGIATAN = 'kegiatan';

    /**
     * Pilihan unit sekolah yang didukung modul Kalender Akademik.
     *
     * @var list<string>
     */
    public const array UNIT_OPTIONS = ['Semua Unit', 'PG', 'TK', 'SD', 'SMP'];

    /**
     * Metadata kategori acara kalender akademik untuk tampilan konsisten & DRY.
     *
     * @var array<string, array{
     *     label: string,
     *     short: string,
     *     badge_class: string,
     *     bg: string,
     *     border: string,
     *     text: string,
     *     dot: string,
     *     default_libur: bool
     * }>
     */
    public const array KATEGORI_META = [
        self::KATEGORI_LIBUR_NASIONAL => [
            'label' => 'Libur Nasional & Cuti Bersama',
            'short' => 'Libur Nas.',
            'badge_class' => 'badge-danger',
            'bg' => '#fef2f2',
            'border' => '#fecaca',
            'text' => '#b91c1c',
            'dot' => '#dc2626',
            'default_libur' => true,
        ],
        self::KATEGORI_LIBUR_SEKOLAH => [
            'label' => 'Libur Sekolah / Semester',
            'short' => 'Libur Sek.',
            'badge_class' => 'badge-warning text-dark',
            'bg' => '#fff1f2',
            'border' => '#fecdd3',
            'text' => '#be123c',
            'dot' => '#e11d48',
            'default_libur' => true,
        ],
        self::KATEGORI_UJIAN => [
            'label' => 'Asesmen / Ujian (STS / SAS / PSAJ)',
            'short' => 'Asesmen',
            'badge_class' => 'badge-warning text-dark',
            'bg' => '#fff7ed',
            'border' => '#fed7aa',
            'text' => '#c2410c',
            'dot' => '#ea580c',
            'default_libur' => false,
        ],
        self::KATEGORI_RAPOR => [
            'label' => 'Pembagian Rapor & Titimangsa',
            'short' => 'Rapor',
            'badge_class' => 'badge-primary',
            'bg' => '#f5f3ff',
            'border' => '#ddd6fe',
            'text' => '#6d28d9',
            'dot' => '#7c3aed',
            'default_libur' => false,
        ],
        self::KATEGORI_KEGIATAN => [
            'label' => 'Kegiatan Akademik / Kesiswaan',
            'short' => 'Kegiatan',
            'badge_class' => 'badge-info',
            'bg' => '#eff6ff',
            'border' => '#bfdbfe',
            'text' => '#1d4ed8',
            'dot' => '#2563eb',
            'default_libur' => false,
        ],
    ];

    /**
     * Daftar tanggal libur nasional tetap Indonesia untuk generator cepat tahunan.
     *
     * @var list<array{month: int, day: int, judul: string}>
     */
    public const array PRESET_LIBUR_TETAP = [
        ['month' => 1, 'day' => 1, 'judul' => 'Tahun Baru Masehi'],
        ['month' => 5, 'day' => 1, 'judul' => 'Hari Buruh Internasional'],
        ['month' => 6, 'day' => 1, 'judul' => 'Hari Lahir Pancasila'],
        ['month' => 8, 'day' => 17, 'judul' => 'Hari Kemerdekaan Republik Indonesia'],
        ['month' => 12, 'day' => 25, 'judul' => 'Hari Raya Natal'],
    ];

    protected function casts(): array
    {
        return [
            'akademik_master_tahun_ajaran_id' => 'integer',
            'akademik_master_sekolah_id' => 'integer',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'is_hari_libur' => 'boolean',
            'created_by_user_id' => 'integer',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function kategoriOptions(): array
    {
        $options = [];
        foreach (self::KATEGORI_META as $key => $meta) {
            $options[$key] = $meta['label'];
        }

        return $options;
    }

    /**
     * @return array{
     *     label: string,
     *     short: string,
     *     badge_class: string,
     *     bg: string,
     *     border: string,
     *     text: string,
     *     dot: string,
     *     default_libur: bool
     * }
     */
    public function kategoriMeta(): array
    {
        return self::KATEGORI_META[$this->kategori] ?? self::KATEGORI_META[self::KATEGORI_KEGIATAN];
    }

    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'akademik_master_tahun_ajaran_id');
    }

    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class, 'akademik_master_sekolah_id');
    }

    #[Scope]
    protected function withMasterRelations(Builder $query): Builder
    {
        return $query->with([
            'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
            'sekolah:id,kode_unit,jenjang_kelas,nama_sekolah',
        ]);
    }

    #[Scope]
    protected function orderedChronologically(Builder $query): Builder
    {
        return $query
            ->orderBy($query->qualifyColumn('tanggal_mulai'))
            ->orderBy($query->qualifyColumn('jam'))
            ->orderBy($query->qualifyColumn('tanggal_selesai'))
            ->orderBy($query->qualifyColumn('id'));
    }

    #[Scope]
    protected function overlappingRange(Builder $query, string $startDate, string $endDate): Builder
    {
        $startCol = $query->qualifyColumn('tanggal_mulai');
        $endCol = $query->qualifyColumn('tanggal_selesai');

        return $query->where($startCol, '<=', $endDate)
            ->where($endCol, '>=', $startDate);
    }

    protected function tanggalLabel(): Attribute
    {
        return Attribute::get(function (): string {
            $mulai = $this->tanggal_mulai;
            $selesai = $this->tanggal_selesai ?? $mulai;

            if ($mulai === null) {
                return '-';
            }

            if ($selesai === null || $mulai->equalTo($selesai)) {
                return $mulai->copy()->locale('id')->translatedFormat('d M Y');
            }

            if ($mulai->year === $selesai->year && $mulai->month === $selesai->month) {
                return $mulai->format('d').'–'.$selesai->copy()->locale('id')->translatedFormat('d M Y');
            }

            return $mulai->copy()->locale('id')->translatedFormat('d M')
                .' – '
                .$selesai->copy()->locale('id')->translatedFormat('d M Y');
        });
    }

    protected function tanggalFormatted(): Attribute
    {
        return Attribute::get(fn (): string => $this->tanggal_label);
    }

    protected function jamFormatted(): Attribute
    {
        return Attribute::get(function (): string {
            $rawJam = trim((string) ($this->jam ?? ''));
            if ($rawJam === '') {
                return '-';
            }

            if (preg_match('/^(\d{2}:\d{2})/', $rawJam, $matches) === 1) {
                return $matches[1];
            }

            return $rawJam;
        });
    }

    protected function durasiHari(): Attribute
    {
        return Attribute::get(function (): int {
            if ($this->tanggal_mulai === null) {
                return 0;
            }

            $selesai = $this->tanggal_selesai ?? $this->tanggal_mulai;

            return max(1, (int) $this->tanggal_mulai->diffInDays($selesai) + 1);
        });
    }

    public function containsDate(string $ymd): bool
    {
        if ($this->tanggal_mulai === null) {
            return false;
        }

        $start = $this->tanggal_mulai->format('Y-m-d');
        $end = ($this->tanggal_selesai ?? $this->tanggal_mulai)->format('Y-m-d');

        return $ymd >= $start && $ymd <= $end;
    }
}
