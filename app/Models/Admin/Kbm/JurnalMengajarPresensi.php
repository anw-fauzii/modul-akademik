<?php

namespace App\Models\Admin\Kbm;

use App\Models\Admin\DataMaster\AnggotaKelas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'jurnal_mengajar_id',
    'anggota_kelas_id',
    'status_harian_awal',
    'status_sesi',
    'keterangan',
])]
#[Table('akademik_kbm_jurnal_presensi')]
class JurnalMengajarPresensi extends Model
{
    use HasFactory;

    public const string STATUS_SAKIT_SESI = 'sakit_sesi';

    public const string STATUS_IZIN_PULANG = 'izin_pulang';

    public const string STATUS_IZIN_KEGIATAN = 'izin_kegiatan';

    public const string STATUS_ALPA_SESI = 'alpa_sesi';

    /**
     * Pilihan perubahan status siswa selama jam pelajaran berlangsung
     * (menimpa tampilan sesi KBM saja, tanpa mengubah presensi harian utama).
     *
     * @var array<string, string>
     */
    public const array STATUS_SESI_OPTIONS = [
        self::STATUS_SAKIT_SESI => 'Sakit (Saat KBM / UKS)',
        self::STATUS_IZIN_PULANG => 'Izin Pulang',
        self::STATUS_IZIN_KEGIATAN => 'Dispensasi / Izin Kegiatan',
        self::STATUS_ALPA_SESI => 'Alpa Sesi',
    ];

    /**
     * Kelas badge Bootstrap untuk status kejadian KBM siswa.
     *
     * @var array<string, string>
     */
    public const array STATUS_SESI_BADGE_CLASSES = [
        self::STATUS_SAKIT_SESI => 'badge-warning text-dark',
        self::STATUS_IZIN_PULANG => 'badge-info',
        self::STATUS_IZIN_KEGIATAN => 'badge-primary',
        self::STATUS_ALPA_SESI => 'badge-danger',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jurnal_mengajar_id' => 'integer',
            'anggota_kelas_id' => 'integer',
        ];
    }

    protected function statusSesiLabel(): Attribute
    {
        return Attribute::get(fn (): string => self::STATUS_SESI_OPTIONS[(string) $this->status_sesi] ?? '-');
    }

    protected function statusSesiBadgeClass(): Attribute
    {
        return Attribute::get(fn (): string => self::STATUS_SESI_BADGE_CLASSES[(string) $this->status_sesi] ?? 'badge-secondary');
    }

    /**
     * @return BelongsTo<JurnalMengajar, $this>
     */
    public function jurnalMengajar(): BelongsTo
    {
        return $this->belongsTo(JurnalMengajar::class, 'jurnal_mengajar_id');
    }

    /**
     * @return BelongsTo<AnggotaKelas, $this>
     */
    public function anggotaKelas(): BelongsTo
    {
        return $this->belongsTo(AnggotaKelas::class, 'anggota_kelas_id');
    }
}

