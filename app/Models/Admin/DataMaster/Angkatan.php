<?php

namespace App\Models\Admin\DataMaster;

use App\Models\Concerns\HasSqidRouteKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'akademik_master_sekolah_id',
    'tahun_masuk',
    'kode_angkatan',
    'nama_angkatan',
    'status',
    'keterangan',
])]
#[Table('akademik_master_angkatan')]
class Angkatan extends Model
{
    use HasFactory;
    use HasSqidRouteKey;

    /**
     * Atribut yang di-cast secara otomatis.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'akademik_master_sekolah_id' => 'integer',
            'tahun_masuk' => 'integer',
            'status' => 'boolean',
        ];
    }

    /**
     * Mengekstrak 4 digit tahun awal dari string tahun ajaran (misal '2025/2026' -> 2025).
     */
    public static function extractStartYear(?string $namaTahunAjaran): ?int
    {
        if ($namaTahunAjaran === null || trim($namaTahunAjaran) === '') {
            return null;
        }

        if (preg_match('/\b(19\d{2}|20\d{2})\b/', $namaTahunAjaran, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * Memfilter hanya angkatan berstatus aktif.
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    /**
     * Memuat relasi unit sekolah dengan kolom minimal guna mencegah N+1.
     */
    #[Scope]
    protected function withMasterRelations(Builder $query): Builder
    {
        return $query->with([
            'sekolah:id,kode_unit,jenjang_kelas,nama_sekolah',
        ]);
    }

    /**
     * Relasi ke unit sekolah pemilik angkatan.
     */
    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class, 'akademik_master_sekolah_id');
    }

    /**
     * Relasi ke daftar siswa yang terdaftar pada angkatan masuk ini.
     */
    public function siswa(): HasMany
    {
        return $this->hasMany(Siswa::class, 'akademik_master_angkatan_id', 'id');
    }

    /**
     * Label ringkas angkatan beserta identitas unit apabila relasi sekolah telah dimuat.
     */
    protected function displayLabel(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $base = trim((string) $this->nama_angkatan) ?: 'Angkatan '.$this->tahun_masuk;

                if ($this->relationLoaded('sekolah') && $this->sekolah instanceof Sekolah) {
                    $unitTag = strtoupper(trim((string) ($this->sekolah->kode_unit ?: $this->sekolah->jenjang_kelas)));
                    if ($unitTag !== '') {
                        return "{$base} ({$unitTag})";
                    }
                }

                return $base;
            }
        );
    }

    /**
     * Badge label status aktif/arsip angkatan.
     */
    protected function statusLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->status ? 'Aktif' : 'Arsip'
        );
    }
}
