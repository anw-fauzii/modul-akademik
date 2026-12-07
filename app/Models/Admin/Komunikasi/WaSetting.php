<?php

namespace App\Models\Admin\Komunikasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Concerns\HasSqidRouteKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'scope_key',
    'akademik_master_sekolah_id',
    'is_active',
    'base_url',
    'token',
    'secret_key',
    'delay_min_seconds',
    'delay_max_seconds',
    'auto_notify_presensi',
    'presensi_notify_statuses',
    'notify_on_fingerspot_sync',
    'notify_on_manual_save',
])]
#[Table('akademik_wa_settings')]
class WaSetting extends Model
{
    use HasSqidRouteKey;

    public const string SCOPE_GLOBAL = 'global';

    /**
     * Daftar status presensi default yang memicu notifikasi WhatsApp otomatis.
     *
     * @var list<string>
     */
    public const array DEFAULT_PRESENSI_STATUSES = ['terlambat', 'alpa', 'izin', 'sakit'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'scope_key' => self::SCOPE_GLOBAL,
        'is_active' => false,
        'delay_min_seconds' => 3,
        'delay_max_seconds' => 7,
        'auto_notify_presensi' => false,
        'notify_on_fingerspot_sync' => true,
        'notify_on_manual_save' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'akademik_master_sekolah_id' => 'integer',
            'is_active' => 'boolean',
            'token' => 'encrypted',
            'secret_key' => 'encrypted',
            'delay_min_seconds' => 'integer',
            'delay_max_seconds' => 'integer',
            'auto_notify_presensi' => 'boolean',
            'presensi_notify_statuses' => 'array',
            'notify_on_fingerspot_sync' => 'boolean',
            'notify_on_manual_save' => 'boolean',
        ];
    }

    /**
     * Menghasilkan scope_key deterministik unik untuk pengaturan global atau per unit sekolah.
     */
    public static function resolveScopeKey(?int $sekolahId = null): string
    {
        return $sekolahId !== null && $sekolahId > 0
            ? 'sekolah:'.$sekolahId
            : self::SCOPE_GLOBAL;
    }

    /**
     * @return BelongsTo<Sekolah, $this>
     */
    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class, 'akademik_master_sekolah_id');
    }

    /**
     * @return list<string>
     */
    public function normalizedPresensiStatuses(): array
    {
        $raw = $this->presensi_notify_statuses;
        if (! is_array($raw)) {
            return self::DEFAULT_PRESENSI_STATUSES;
        }

        $allowed = ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'];
        $clean = [];
        foreach ($raw as $item) {
            $status = strtolower(trim((string) $item));
            if (in_array($status, $allowed, true)) {
                $clean[$status] = $status;
            }
        }

        return array_values($clean);
    }
}

