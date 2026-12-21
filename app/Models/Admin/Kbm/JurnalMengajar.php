<?php

namespace App\Models\Admin\Kbm;

use App\Models\Admin\DataMaster\Karyawan;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Models\Admin\Pelajaran\JamPelajaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\Admin\TujuanPembelajaran\TujuanPembelajaran;
use App\Models\Concerns\HasSqidRouteKey;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'akademik_master_tahun_ajaran_id',
    'akademik_master_kelas_id',
    'akademik_pelajaran_jadwal_pelajaran_id',
    'akademik_pelajaran_mata_pelajaran_id',
    'kegiatan_label',
    'guru_jadwal_nipy',
    'pengajar_nipy',
    'tanggal',
    'hari',
    'jam_mulai_id',
    'jam_selesai_id',
    'jam_mulai_ke',
    'jam_selesai_ke',
    'jam_mulai_waktu',
    'jam_selesai_waktu',
    'jumlah_jp',
    'status_kbm',
    'is_guru_terlambat',
    'jam_masuk_guru',
    'keterlambatan_guru_menit',
    'keterangan_keterlambatan_guru',
    'ringkasan_materi',
    'tugas_pr',
    'catatan_kbm',
    'created_by',
    'updated_by',
])]
#[Table('akademik_kbm_jurnal_mengajar')]
class JurnalMengajar extends Model
{
    use HasFactory;
    use HasSqidRouteKey;

    public const string TARGET_UNIT = 'SD';

    public const string STATUS_TERLAKSANA = 'terlaksana';

    public const string STATUS_INVAL = 'inval';

    public const string STATUS_TUGAS_MANDIRI = 'tugas_mandiri';

    public const string STATUS_DIBATALKAN = 'dibatalkan';

    /**
     * Pilihan status pelaksanaan KBM.
     *
     * @var array<string, string>
     */
    public const array STATUS_OPTIONS = [
        self::STATUS_TERLAKSANA => 'Terlaksana',
        self::STATUS_INVAL => 'Diganti Guru Lain (Inval)',
        self::STATUS_TUGAS_MANDIRI => 'Penugasan Mandiri',
        self::STATUS_DIBATALKAN => 'Dibatalkan / Agenda Sekolah',
    ];

    /**
     * Kelas badge ringkas untuk status pelaksanaan KBM.
     *
     * @var array<string, string>
     */
    public const array STATUS_BADGE_CLASSES = [
        self::STATUS_TERLAKSANA => 'badge-success',
        self::STATUS_INVAL => 'badge-warning text-dark',
        self::STATUS_TUGAS_MANDIRI => 'badge-info',
        self::STATUS_DIBATALKAN => 'badge-secondary',
    ];

    /**
     * Relasi utama yang selalu di-eager load dengan kolom minimal untuk mencegah N+1.
     *
     * @var list<string>
     */
    public const array INDEX_RELATIONS = [
        'tahunAjaran:id,nama_tahun_ajaran,semester,is_active',
        'kelas:id,akademik_master_tahun_ajaran_id,akademik_master_sekolah_id,karyawan_nipy,pendamping_nipy,nama_kelas,jenjang_kelas,tingkatan_kelas',
        'mataPelajaran:id,singkatan,nama_mata_pelajaran,unit,sifat',
        'guruJadwal:nipy,nama_lengkap,gelar',
        'pengajar:nipy,nama_lengkap,gelar',
        'tujuanPembelajaran:id,kode_tp,elemen,lingkup_materi,tujuan_pembelajaran',
        'presensiSesi:id,jurnal_mengajar_id,anggota_kelas_id,status_harian_awal,status_sesi,keterangan',
        'presensiSesi.anggotaKelas:id,siswa_nis,akademik_master_kelas_id',
        'presensiSesi.anggotaKelas.siswa:nis,nama_lengkap,jenis_kelamin',
    ];

    /**
     * Nilai default atribut model.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'jumlah_jp' => 1,
        'status_kbm' => self::STATUS_TERLAKSANA,
        'is_guru_terlambat' => false,
        'keterlambatan_guru_menit' => 0,
    ];

    /**
     * Atribut yang di-cast secara otomatis.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'akademik_master_tahun_ajaran_id' => 'integer',
            'akademik_master_kelas_id' => 'integer',
            'akademik_pelajaran_jadwal_pelajaran_id' => 'integer',
            'akademik_pelajaran_mata_pelajaran_id' => 'integer',
            'tanggal' => 'date',
            'hari' => 'integer',
            'jam_mulai_id' => 'integer',
            'jam_selesai_id' => 'integer',
            'jam_mulai_ke' => 'integer',
            'jam_selesai_ke' => 'integer',
            'jumlah_jp' => 'integer',
            'is_guru_terlambat' => 'boolean',
            'keterlambatan_guru_menit' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * Eager load relasi utama jurnal mengajar tanpa memicu N+1.
     */
    #[Scope]
    protected function withMasterRelations(Builder $query): Builder
    {
        return $query->with(self::INDEX_RELATIONS);
    }

    /**
     * Membatasi query hanya pada kelas jenjang SD (fase awal modul KBM).
     */
    #[Scope]
    protected function forUnitSd(Builder $query): Builder
    {
        return $query->whereHas('kelas', static function (Builder $kelasQuery): void {
            $kelasQuery->whereRaw('UPPER(jenjang_kelas) = ?', [self::TARGET_UNIT]);
        });
    }

    /**
     * Mengurutkan jurnal dari tanggal terbaru, kelas, dan jam mulai.
     */
    #[Scope]
    protected function ordered(Builder $query): Builder
    {
        return $query
            ->orderByDesc($query->qualifyColumn('tanggal'))
            ->orderBy($query->qualifyColumn('akademik_master_kelas_id'))
            ->orderBy($query->qualifyColumn('jam_mulai_ke'))
            ->orderByDesc($query->qualifyColumn('id'));
    }

    protected function judulTampil(): Attribute
    {
        return Attribute::get(function (): string {
            if ($this->akademik_pelajaran_mata_pelajaran_id !== null && $this->relationLoaded('mataPelajaran')) {
                $namaMapel = trim((string) ($this->mataPelajaran?->nama_mata_pelajaran ?? ''));
                if ($namaMapel !== '') {
                    return $namaMapel;
                }
            }

            $kegiatan = trim((string) ($this->kegiatan_label ?? ''));

            return $kegiatan !== '' ? $kegiatan : 'Sesi Pembelajaran';
        });
    }

    protected function statusKbmLabel(): Attribute
    {
        return Attribute::get(fn (): string => self::STATUS_OPTIONS[(string) $this->status_kbm] ?? 'Terlaksana');
    }

    protected function statusKbmBadgeClass(): Attribute
    {
        return Attribute::get(fn (): string => self::STATUS_BADGE_CLASSES[(string) $this->status_kbm] ?? 'badge-secondary');
    }

    protected function rentangJamLabel(): Attribute
    {
        return Attribute::get(function (): string {
            $mulaiKe = (int) ($this->jam_mulai_ke ?? 0);
            $selesaiKe = (int) ($this->jam_selesai_ke ?? $mulaiKe);
            $jamPart = $selesaiKe > $mulaiKe ? "Jam ke-{$mulaiKe}–{$selesaiKe}" : "Jam ke-{$mulaiKe}";

            $waktuMulai = JamPelajaran::formatTimeShort($this->jam_mulai_waktu);
            $waktuSelesai = JamPelajaran::formatTimeShort($this->jam_selesai_waktu);
            $waktuPart = ($waktuMulai !== '-' && $waktuSelesai !== '-') ? " ({$waktuMulai} - {$waktuSelesai})" : '';

            return $jamPart.$waktuPart;
        });
    }

    protected function tanggalFormatted(): Attribute
    {
        return Attribute::get(function (): string {
            $tanggal = $this->tanggal;
            if (! $tanggal instanceof Carbon) {
                return '-';
            }

            return $tanggal->copy()->locale('id')->translatedFormat('d M Y');
        });
    }

    protected function hariLabel(): Attribute
    {
        return Attribute::get(fn (): string => JadwalPelajaran::HARI_OPTIONS[(int) $this->hari] ?? '-');
    }

    protected function keterlambatanLabel(): Attribute
    {
        return Attribute::get(function (): string {
            if (! $this->is_guru_terlambat) {
                return 'Tepat Waktu';
            }

            $menit = max(0, (int) $this->keterlambatan_guru_menit);
            $jamMasuk = JamPelajaran::formatTimeShort($this->jam_masuk_guru);

            if ($menit > 0 && $jamMasuk !== '-') {
                return "Terlambat {$menit} menit (Masuk {$jamMasuk})";
            }

            if ($menit > 0) {
                return "Terlambat {$menit} menit";
            }

            if ($jamMasuk !== '-') {
                return "Terlambat (Masuk {$jamMasuk})";
            }

            return 'Terlambat';
        });
    }

    /**
     * Menghitung selisih keterlambatan guru dalam menit berdasarkan jam masuk aktual vs jadwal mulai.
     */
    public static function calculateGuruDelayMinutes(?string $scheduledStart, ?string $actualStart): int
    {
        $scheduledShort = JamPelajaran::formatTimeShort($scheduledStart);
        $actualShort = JamPelajaran::formatTimeShort($actualStart);

        if (! preg_match('/^(\d{2}):(\d{2})$/', $scheduledShort, $m1) || ! preg_match('/^(\d{2}):(\d{2})$/', $actualShort, $m2)) {
            return 0;
        }

        $scheduledMinutes = ((int) $m1[1] * 60) + (int) $m1[2];
        $actualMinutes = ((int) $m2[1] * 60) + (int) $m2[2];

        return max(0, $actualMinutes - $scheduledMinutes);
    }

    /**
     * @return BelongsTo<TahunAjaran, $this>
     */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'akademik_master_tahun_ajaran_id');
    }

    /**
     * @return BelongsTo<Kelas, $this>
     */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'akademik_master_kelas_id');
    }

    /**
     * @return BelongsTo<JadwalPelajaran, $this>
     */
    public function jadwalPelajaran(): BelongsTo
    {
        return $this->belongsTo(JadwalPelajaran::class, 'akademik_pelajaran_jadwal_pelajaran_id');
    }

    /**
     * @return BelongsTo<MataPelajaran, $this>
     */
    public function mataPelajaran(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class, 'akademik_pelajaran_mata_pelajaran_id');
    }

    /**
     * @return BelongsTo<Karyawan, $this>
     */
    public function guruJadwal(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'guru_jadwal_nipy', 'nipy');
    }

    /**
     * @return BelongsTo<Karyawan, $this>
     */
    public function pengajar(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pengajar_nipy', 'nipy');
    }

    /**
     * @return BelongsTo<JamPelajaran, $this>
     */
    public function jamMulai(): BelongsTo
    {
        return $this->belongsTo(JamPelajaran::class, 'jam_mulai_id');
    }

    /**
     * @return BelongsTo<JamPelajaran, $this>
     */
    public function jamSelesai(): BelongsTo
    {
        return $this->belongsTo(JamPelajaran::class, 'jam_selesai_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return BelongsToMany<TujuanPembelajaran, $this>
     */
    public function tujuanPembelajaran(): BelongsToMany
    {
        return $this->belongsToMany(
            TujuanPembelajaran::class,
            'akademik_kbm_jurnal_mengajar_tp',
            'jurnal_mengajar_id',
            'tujuan_pembelajaran_id'
        )->withTimestamps();
    }

    /**
     * @return HasMany<JurnalMengajarPresensi, $this>
     */
    public function presensiSesi(): HasMany
    {
        return $this->hasMany(JurnalMengajarPresensi::class, 'jurnal_mengajar_id');
    }
}

