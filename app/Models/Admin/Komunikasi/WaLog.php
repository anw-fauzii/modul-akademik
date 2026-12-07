<?php

namespace App\Models\Admin\Komunikasi;

use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\Siswa;
use App\Models\Concerns\HasSqidRouteKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'akademik_master_sekolah_id',
    'user_id',
    'batch_id',
    'kategori',
    'siswa_nis',
    'kelas_id',
    'recipient_name',
    'phone',
    'idempotency_key',
    'message_body',
    'attachment_url',
    'status',
    'provider_message_id',
    'provider_response',
    'error_message',
    'attempts',
    'queued_at',
    'sent_at',
])]
#[Table('akademik_wa_logs')]
class WaLog extends Model
{
    use HasSqidRouteKey;

    public const string STATUS_QUEUED = 'queued';

    public const string STATUS_SENT = 'sent';

    public const string STATUS_FAILED = 'failed';

    public const string STATUS_SKIPPED = 'skipped';

    public const string KATEGORI_PRESENSI = 'presensi';

    public const string KATEGORI_WALI_KELAS = 'wali_kelas';

    public const string KATEGORI_PENGUMUMAN = 'pengumuman';

    public const string KATEGORI_TES_KIRIM = 'tes_kirim';

    /**
     * @var array<string, string>
     */
    public const array STATUS_LABELS = [
        self::STATUS_QUEUED => 'Dalam Antrean',
        self::STATUS_SENT => 'Terkirim',
        self::STATUS_FAILED => 'Gagal',
        self::STATUS_SKIPPED => 'Dilewati',
    ];

    /**
     * @var array<string, string>
     */
    public const array KATEGORI_LABELS = [
        self::KATEGORI_PRESENSI => 'Notifikasi Presensi',
        self::KATEGORI_WALI_KELAS => 'Pesan Wali Kelas',
        self::KATEGORI_PENGUMUMAN => 'Broadcast Pengumuman',
        self::KATEGORI_TES_KIRIM => 'Tes Kirim',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_QUEUED,
        'attempts' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'akademik_master_sekolah_id' => 'integer',
            'user_id' => 'integer',
            'kelas_id' => 'integer',
            'provider_response' => 'array',
            'attempts' => 'integer',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Sekolah, $this>
     */
    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class, 'akademik_master_sekolah_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Kelas, $this>
     */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    /**
     * @return BelongsTo<Siswa, $this>
     */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_nis', 'nis');
    }
}
