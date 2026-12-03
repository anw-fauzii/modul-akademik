<?php

namespace App\Models\Admin\Penilaian;

use App\Models\Admin\DataMaster\Ekstrakurikuler;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Admin\Pelajaran\MataPelajaran;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'penilaian_finalisasi_id',
    'akademik_master_tahun_ajaran_id',
    'jenis_komponen',
    'akademik_master_kelas_id',
    'akademik_pelajaran_mata_pelajaran_id',
    'akademik_master_ekstrakuler_id',
    'periode',
    'action',
    'actor_user_id',
    'actor_name',
    'actor_role_label',
    'reason',
    'created_at',
])]
#[Table('akademik_penilaian_finalisasi_logs')]
class PenilaianFinalisasiLog extends Model
{
    public const null UPDATED_AT = null;

    public const string ACTION_FINALIZE = 'finalize';

    public const string ACTION_UNLOCK = 'unlock';

    /**
     * @var array<string, string>
     */
    public const array ACTION_OPTIONS = [
        self::ACTION_FINALIZE => 'Finalisasi (Kunci)',
        self::ACTION_UNLOCK => 'Buka Kunci (Unlock)',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'penilaian_finalisasi_id' => 'integer',
            'akademik_master_tahun_ajaran_id' => 'integer',
            'akademik_master_kelas_id' => 'integer',
            'akademik_pelajaran_mata_pelajaran_id' => 'integer',
            'akademik_master_ekstrakuler_id' => 'integer',
            'actor_user_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function isUnlock(): bool
    {
        return $this->action === self::ACTION_UNLOCK;
    }

    public function finalisasi(): BelongsTo
    {
        return $this->belongsTo(PenilaianFinalisasi::class, 'penilaian_finalisasi_id');
    }

    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'akademik_master_tahun_ajaran_id');
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'akademik_master_kelas_id');
    }

    public function mataPelajaran(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class, 'akademik_pelajaran_mata_pelajaran_id');
    }

    public function ekstrakurikuler(): BelongsTo
    {
        return $this->belongsTo(Ekstrakurikuler::class, 'akademik_master_ekstrakuler_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    #[Scope]
    protected function withAuditRelations(Builder $query): Builder
    {
        return $query->with([
            'kelas:id,nama_kelas,jenjang_kelas,akademik_master_sekolah_id',
            'kelas.sekolah:id,kode_unit,jenjang_kelas,nama_sekolah',
            'mataPelajaran:id,singkatan,nama_mata_pelajaran',
            'ekstrakurikuler:id,nama_ekstrakurikuler,unit',
        ]);
    }

    #[Scope]
    protected function latestFirst(Builder $query): Builder
    {
        return $query->orderByDesc($query->qualifyColumn('created_at'))
            ->orderByDesc($query->qualifyColumn('id'));
    }

    protected function actionLabel(): Attribute
    {
        return Attribute::get(fn (): string => self::ACTION_OPTIONS[$this->action] ?? strtoupper((string) $this->action));
    }

    protected function jenisLabel(): Attribute
    {
        return Attribute::get(fn (): string => PenilaianFinalisasi::JENIS_OPTIONS[$this->jenis_komponen] ?? strtoupper((string) $this->jenis_komponen));
    }

    protected function komponenLabel(): Attribute
    {
        return Attribute::get(function (): string {
            return match ($this->jenis_komponen) {
                PenilaianFinalisasi::JENIS_MAPEL => $this->relationLoaded('mataPelajaran') && $this->mataPelajaran !== null
                    ? '['.($this->mataPelajaran->singkatan ?: 'MP').'] '.$this->mataPelajaran->nama_mata_pelajaran
                    : 'Mata Pelajaran',
                PenilaianFinalisasi::JENIS_EKSKUL_WAJIB => 'Pramuka (Ekskul Wajib)',
                PenilaianFinalisasi::JENIS_EKSKUL_PILIHAN => $this->relationLoaded('ekstrakurikuler') && $this->ekstrakurikuler !== null
                    ? $this->ekstrakurikuler->nama_ekstrakurikuler
                    : 'Ekskul Pilihan',
                PenilaianFinalisasi::JENIS_T2Q => 'Program T2Q',
                PenilaianFinalisasi::JENIS_PRESENSI => 'Ketidakhadiran & Presensi',
                default => $this->jenis_label,
            };
        });
    }

    protected function createdAtFormatted(): Attribute
    {
        return Attribute::get(fn (): string => $this->created_at?->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') ?? '-');
    }
}

