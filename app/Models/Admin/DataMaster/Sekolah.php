<?php

namespace App\Models\Admin\DataMaster;

use App\Models\Concerns\HasSqidRouteKey;
use Database\Factories\Admin\DataMaster\SekolahFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable([
    'kode_unit',
    'urutan',
    'jenjang_kelas',
    'nama_yayasan',
    'nama_sekolah',
    'npsn',
    'nss',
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
])]
#[Table('akademik_master_sekolah')]
#[UseFactory(SekolahFactory::class)]
class Sekolah extends Model
{
    /** @use HasFactory<SekolahFactory> */
    use HasFactory;

    use HasSqidRouteKey;

    /**
     * Daftar jenjang pendidikan yang tersedia untuk master profil sekolah.
     *
     * @var list<string>
     */
    public const array JENJANG_OPTIONS = ['PG', 'TK', 'SD', 'SMP'];

    /**
     * Nilai default atribut model.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => true,
        'urutan' => 100,
    ];

    /**
     * Atribut yang di-cast secara otomatis.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'status' => 'boolean',
        ];
    }

    public static function resolveDefaultOrder(string $jenjang): int
    {
        return match (strtoupper(trim($jenjang))) {
            'PG' => 1,
            'PAUD' => 2,
            'TK' => 3,
            'SD' => 4,
            'SMP' => 5,
            'SMA' => 6,
            'SMK' => 7,
            default => 50,
        };
    }

    /**
     * Mencocokkan profil sekolah aktif berdasarkan jenjang atau ID sekolah dari koleksi di memori (anti-N+1).
     *
     * @param  Collection<int, self>  $sekolahList
     */
    public static function resolveFromCollection(Collection $sekolahList, string $jenjangKelas, ?int $sekolahId = null): ?self
    {
        if ($sekolahId !== null && $sekolahId > 0) {
            $byId = $sekolahList->first(
                static fn (self $item): bool => (bool) $item->status && (int) $item->id === $sekolahId
            );
            if ($byId instanceof self) {
                return $byId;
            }
        }

        $normJenjang = strtoupper(trim($jenjangKelas));
        if ($normJenjang === '') {
            return null;
        }

        return $sekolahList->first(
            static fn (self $item): bool => (bool) $item->status
                && strtoupper(trim((string) $item->jenjang_kelas)) === $normJenjang
        );
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), true);
    }

    #[Scope]
    protected function orderedForDropdown(Builder $query): Builder
    {
        return $query
            ->orderBy($query->qualifyColumn('urutan'))
            ->orderBy($query->qualifyColumn('jenjang_kelas'))
            ->orderBy($query->qualifyColumn('nama_sekolah'))
            ->orderBy($query->qualifyColumn('id'));
    }

    protected function displayLabel(): Attribute
    {
        return Attribute::get(function (): string {
            $kode = strtoupper(trim((string) ($this->kode_unit ?? '')));
            $nama = trim((string) ($this->nama_sekolah ?? ''));

            if ($kode !== '' && $nama !== '') {
                return "{$nama} ({$kode})";
            }

            return $nama !== '' ? $nama : ($kode !== '' ? $kode : strtoupper((string) $this->jenjang_kelas));
        });
    }

    public function classes(): HasMany
    {
        return $this->hasMany(Kelas::class, 'akademik_master_sekolah_id');
    }

    public function titimangsa(): HasMany
    {
        return $this->hasMany(Titimangsa::class, 'akademik_master_sekolah_id');
    }

    public function userUnitScopes(): HasMany
    {
        return $this->hasMany(UserUnitScope::class, 'akademik_master_sekolah_id');
    }

    /**
     * Kelas badge Bootstrap untuk jenjang sekolah.
     */
    protected function jenjangBadgeClass(): Attribute
    {
        return Attribute::get(fn (): string => match (strtoupper(trim((string) $this->jenjang_kelas))) {
            'PG' => 'badge-info',
            'SD' => 'badge-success',
            'SMP' => 'badge-primary',
            'TK', 'PAUD' => 'badge-warning text-dark',
            default => 'badge-secondary',
        });
    }

    /**
     * Alamat lengkap terformat satu baris untuk kop dan halaman identitas PDF rapor.
     */
    protected function alamatLengkap(): Attribute
    {
        return Attribute::get(function (): string {
            $parts = [];
            $jalan = trim((string) ($this->alamat ?? ''));
            if ($jalan !== '') {
                $parts[] = $jalan;
            }

            $rt = trim((string) ($this->rt ?? ''));
            $rw = trim((string) ($this->rw ?? ''));
            if ($rt !== '' || $rw !== '') {
                $parts[] = 'RT '.($rt !== '' ? $rt : '-').' / RW '.($rw !== '' ? $rw : '-');
            }

            foreach ([
                'kelurahan' => 'Kel. ',
                'kecamatan' => 'Kec. ',
                'kabupaten' => '',
                'provinsi' => 'Prov. ',
            ] as $field => $prefix) {
                $val = trim((string) ($this->$field ?? ''));
                if ($val !== '') {
                    $parts[] = $prefix.$val;
                }
            }

            $kodePos = trim((string) ($this->kode_pos ?? ''));
            if ($kodePos !== '') {
                $parts[] = $kodePos;
            }

            return $parts !== [] ? implode(', ', $parts) : '-';
        });
    }
}
