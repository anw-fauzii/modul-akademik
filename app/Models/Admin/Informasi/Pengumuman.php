<?php

namespace App\Models\Admin\Informasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Informasi\Concerns\HasInformasiTahunAjaranAndJenis;
use App\Models\Concerns\HasSqidRouteKey;
use App\Models\Concerns\HasUnitMetadata;
use App\Support\HtmlSanitizer;
use Database\Factories\Admin\Informasi\PengumumanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'akademik_master_tahun_ajaran_id',
    'unit',
    'akademik_master_sekolah_id',
    'judul',
    'isi',
    'jenis',
])]
#[Table('akademik_informasi_pengumuman')]
#[UseFactory(PengumumanFactory::class)]
class Pengumuman extends Model
{
    /** @use HasFactory<PengumumanFactory> */
    use HasFactory;

    use HasInformasiTahunAjaranAndJenis;
    use HasSqidRouteKey;
    use HasUnitMetadata;

    /**
     * Daftar pilihan unit sasaran pengumuman sekolah.
     *
     * @var list<string>
     */
    public const array UNIT_OPTIONS = ['Semua Unit', 'PG', 'TK', 'SD', 'SMP'];

    /**
     * Nilai default unit pengumuman saat tidak diisi secara eksplisit.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'unit' => 'Semua Unit',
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
            'akademik_master_sekolah_id' => 'integer',
        ];
    }

    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class, 'akademik_master_sekolah_id');
    }

    /**
     * Menyaring pengumuman yang relevan untuk sekolah atau jenjang tertentu beserta pengumuman Global (`Semua Unit`).
     *
     * @param  list<int>  $sekolahIds
     * @param  list<string>  $jenjangs
     */
    #[Scope]
    protected function visibleForSekolahOrUnits(Builder $query, array $sekolahIds = [], array $jenjangs = []): Builder
    {
        $cleanSekolahIds = array_values(array_unique(array_filter(array_map('intval', $sekolahIds), static fn (int $id): bool => $id > 0)));
        $unitVariants = [];
        foreach ($jenjangs as $j) {
            $trimmed = trim((string) $j);
            if ($trimmed === '') {
                continue;
            }
            $unitVariants[] = $trimmed;
            $unitVariants[] = strtoupper($trimmed);
            $unitVariants[] = strtolower($trimmed);
        }
        $unitVariants = array_values(array_unique($unitVariants));

        return $query->where(static function (Builder $outer) use ($cleanSekolahIds, $unitVariants): void {
            $sekolahCol = $outer->qualifyColumn('akademik_master_sekolah_id');
            $unitCol = $outer->qualifyColumn('unit');

            if ($cleanSekolahIds !== []) {
                $outer->whereIn($sekolahCol, $cleanSekolahIds)
                    ->orWhere(static function (Builder $globalOrLegacy) use ($sekolahCol, $unitCol, $unitVariants): void {
                        $globalOrLegacy->whereNull($sekolahCol)
                            ->where(static function (Builder $unitMatch) use ($unitCol, $unitVariants): void {
                                $unitMatch->whereIn($unitCol, ['Semua Unit', 'SEMUA UNIT', 'Umum', 'UMUM'])
                                    ->orWhereNull($unitCol)
                                    ->orWhere($unitCol, '');
                                if ($unitVariants !== []) {
                                    $unitMatch->orWhereIn($unitCol, $unitVariants);
                                }
                            });
                    });

                return;
            }

            $outer->whereNull($sekolahCol)
                ->where(static function (Builder $unitMatch) use ($unitCol, $unitVariants): void {
                    $unitMatch->whereIn($unitCol, ['Semua Unit', 'SEMUA UNIT', 'Umum', 'UMUM'])
                        ->orWhereNull($unitCol)
                        ->orWhere($unitCol, '');
                    if ($unitVariants !== []) {
                        $unitMatch->orWhereIn($unitCol, $unitVariants);
                    }
                });
        });
    }

    /**
     * Mengurutkan pengumuman dari yang terbaru dibuat.
     */
    #[Scope]
    protected function orderedLatest(Builder $query): Builder
    {
        return $query
            ->orderByDesc($query->qualifyColumn('created_at'))
            ->orderByDesc($query->qualifyColumn('id'));
    }

    /**
     * Ringkasan isi pengumuman satu baris untuk tampilan tabel.
     */
    protected function ringkasanIsi(): Attribute
    {
        return Attribute::get(function (): string {
            $plain = HtmlSanitizer::extractPlainText($this->isi);

            if ($plain === '') {
                return '-';
            }

            return Str::limit($plain, 140);
        });
    }

    /**
     * Konten HTML aman siap tampil (dari rich text editor maupun teks polos).
     */
    protected function isiAman(): Attribute
    {
        return Attribute::get(fn (): string => HtmlSanitizer::toSafeDisplayHtml($this->isi));
    }

    /**
     * Format waktu publikasi pengumuman dalam Bahasa Indonesia.
     */
    protected function tanggalDibuatFormatted(): Attribute
    {
        return Attribute::get(fn (): string => $this->created_at?->locale('id')->translatedFormat('d F Y H:i') ?? '-');
    }
}
