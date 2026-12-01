<?php

namespace App\Models\Admin\Penilaian;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Models\Concerns\HasSqidRouteKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'akademik_master_tahun_ajaran_id',
    'akademik_master_kelas_id',
    'anggota_kelas_id',
    'status_keputusan',
    'target_tingkat_kelas',
    'catatan_keputusan',
    'updated_by_user_id',
    'updated_by_name',
    'updated_by_role_label',
])]
#[Table('akademik_rapor_keputusan_kenaikan_kelas')]
class KeputusanKenaikanKelas extends Model
{
    use HasSqidRouteKey;

    public const string STATUS_NAIK = 'naik_kelas';

    public const string STATUS_TINGGAL = 'tinggal_kelas';

    public const string STATUS_LULUS = 'lulus';

    public const string STATUS_TIDAK_LULUS = 'tidak_lulus';

    /**
     * Daftar label status keputusan yang tersedia.
     *
     * @var array<string, string>
     */
    public const array STATUS_LABELS = [
        self::STATUS_NAIK => 'Naik Kelas',
        self::STATUS_TINGGAL => 'Tinggal Kelas',
        self::STATUS_LULUS => 'Lulus',
        self::STATUS_TIDAK_LULUS => 'Tidak Lulus',
    ];

    /**
     * Tingkatan kelas akhir per jenjang yang menggunakan keputusan kelulusan.
     *
     * @var array<string, list<string>>
     */
    public const array FINAL_GRADE_MAP = [
        'PG' => ['PG', 'B', 'PLAYGROUP'],
        'PAUD' => ['PAUD', 'B', 'TK B'],
        'TK' => ['B', 'TK B', 'TKB'],
        'SD' => ['6', 'VI'],
        'SMP' => ['9', 'IX'],
        'SMA' => ['12', 'XII'],
        'SMK' => ['12', 'XII'],
    ];

    protected function casts(): array
    {
        return [
            'akademik_master_tahun_ajaran_id' => 'integer',
            'akademik_master_kelas_id' => 'integer',
            'anggota_kelas_id' => 'integer',
            'updated_by_user_id' => 'integer',
        ];
    }

    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'akademik_master_tahun_ajaran_id');
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'akademik_master_kelas_id');
    }

    public function anggotaKelas(): BelongsTo
    {
        return $this->belongsTo(AnggotaKelas::class, 'anggota_kelas_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * Mengecek apakah Tahun Ajaran termasuk periode Semester 2.
     */
    public static function isSemesterDuaTahunAjaran(?TahunAjaran $tahunAjaran): bool
    {
        if (! $tahunAjaran instanceof TahunAjaran) {
            return false;
        }

        $semester = strtolower(trim((string) $tahunAjaran->semester));

        return in_array($semester, ['2', 'mid 2'], true);
    }

    /**
     * Menentukan apakah kelas berada pada tingkat akhir (kelulusan).
     */
    public static function isFinalGradeForKelas(?Kelas $kelas): bool
    {
        if (! $kelas instanceof Kelas) {
            return false;
        }

        $jenjang = strtoupper(trim((string) $kelas->jenjang_kelas));
        $tingkat = strtoupper(trim((string) $kelas->tingkatan_kelas));

        if ($tingkat === '' || ! isset(self::FINAL_GRADE_MAP[$jenjang])) {
            return false;
        }

        return in_array($tingkat, self::FINAL_GRADE_MAP[$jenjang], true);
    }

    /**
     * Mengembalikan opsi status keputusan yang relevan untuk kelas tersebut.
     *
     * @return array<string, string>
     */
    public static function allowedStatusesForKelas(?Kelas $kelas): array
    {
        if (self::isFinalGradeForKelas($kelas)) {
            return [
                self::STATUS_LULUS => self::STATUS_LABELS[self::STATUS_LULUS],
                self::STATUS_TIDAK_LULUS => self::STATUS_LABELS[self::STATUS_TIDAK_LULUS],
            ];
        }

        return [
            self::STATUS_NAIK => self::STATUS_LABELS[self::STATUS_NAIK],
            self::STATUS_TINGGAL => self::STATUS_LABELS[self::STATUS_TINGGAL],
        ];
    }

    /**
     * Memberikan saran label tingkatan kelas tujuan secara otomatis.
     */
    public static function suggestTargetTingkat(?Kelas $kelas, string $status): string
    {
        if (! $kelas instanceof Kelas) {
            return '';
        }

        if ($status === self::STATUS_LULUS) {
            return 'Lulus Satuan Pendidikan';
        }

        if ($status === self::STATUS_TIDAK_LULUS) {
            return 'Mengulang Tingkat Akhir';
        }

        $jenjang = strtoupper(trim((string) $kelas->jenjang_kelas));
        $tingkat = trim((string) $kelas->tingkatan_kelas);

        if ($status === self::STATUS_TINGGAL) {
            return $tingkat !== '' ? "Kelas {$tingkat}" : trim((string) $kelas->nama_kelas);
        }

        // Status Naik Kelas
        if (ctype_digit($tingkat)) {
            $nextNumber = (int) $tingkat + 1;

            return "Kelas {$nextNumber}";
        }

        if ($jenjang === 'TK' && in_array(strtoupper($tingkat), ['A', 'TK A', 'TKA'], true)) {
            return 'TK B';
        }

        if ($jenjang === 'PG' || $jenjang === 'PAUD') {
            return 'TK A';
        }

        return $tingkat !== '' ? "Tingkat setelah {$tingkat}" : 'Kelas Berikutnya';
    }

    /**
     * Memformat pernyataan resmi keputusan kenaikan kelas / kelulusan untuk ditampilkan di UI maupun PDF Rapor.
     */
    public function formatDecisionStatement(): string
    {
        $target = trim((string) ($this->target_tingkat_kelas ?? ''));

        return match ($this->status_keputusan) {
            self::STATUS_NAIK => $target !== '' ? "Naik ke {$target}" : 'Naik ke Kelas Berikutnya',
            self::STATUS_TINGGAL => $target !== '' ? "Tinggal di {$target}" : 'Tinggal di Kelas Saat Ini',
            self::STATUS_LULUS => 'Lulus dari Satuan Pendidikan',
            self::STATUS_TIDAK_LULUS => 'Belum Memenuhi Kriteria Kelulusan',
            default => self::STATUS_LABELS[$this->status_keputusan] ?? '-',
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status_keputusan) {
            self::STATUS_NAIK, self::STATUS_LULUS => 'badge-success',
            self::STATUS_TINGGAL, self::STATUS_TIDAK_LULUS => 'badge-danger',
            default => 'badge-secondary',
        };
    }
}

