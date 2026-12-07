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
    'kode',
    'nama',
    'body_template',
    'is_active',
])]
#[Table('akademik_wa_templates')]
class WaTemplate extends Model
{
    use HasSqidRouteKey;

    public const string KODE_PRESENSI_HADIR = 'presensi_hadir';

    public const string KODE_PRESENSI_TERLAMBAT = 'presensi_terlambat';

    public const string KODE_PRESENSI_TIDAK_HADIR = 'presensi_tidak_hadir';

    public const string KODE_BROADCAST_WALI_KELAS = 'broadcast_wali_kelas';

    public const string KODE_PENGUMUMAN_SEKOLAH = 'pengumuman_sekolah';

    /**
     * Daftar template standar bawaan sistem beserta variabel placeholder yang didukung.
     *
     * @var array<string, array{nama: string, body_template: string, variables: list<string>}>
     */
    public const array DEFAULT_TEMPLATES = [
        self::KODE_PRESENSI_HADIR => [
            'nama' => 'Notifikasi Presensi Hadir',
            'body_template' => "Assalamu'alaikum Ayah/Bunda {{nama_siswa}}.\n\nKami informasikan ananda {{nama_siswa}} ({{kelas}}) telah hadir di {{nama_sekolah}} pada {{tanggal}} pukul {{jam_masuk}}.\n\nTerima kasih.",
            'variables' => ['nama_siswa', 'nis', 'kelas', 'nama_sekolah', 'tanggal', 'jam_masuk', 'status_label'],
        ],
        self::KODE_PRESENSI_TERLAMBAT => [
            'nama' => 'Notifikasi Presensi Terlambat',
            'body_template' => "Assalamu'alaikum Ayah/Bunda {{nama_siswa}}.\n\nKami informasikan ananda {{nama_siswa}} ({{kelas}}) hadir di {{nama_sekolah}} pada {{tanggal}} pukul {{jam_masuk}} (terlambat {{telat_menit}} menit).\nMohon perhatian dan kerja samanya untuk kedisiplinan waktu ananda. Terima kasih.",
            'variables' => ['nama_siswa', 'nis', 'kelas', 'nama_sekolah', 'tanggal', 'jam_masuk', 'telat_menit', 'status_label'],
        ],
        self::KODE_PRESENSI_TIDAK_HADIR => [
            'nama' => 'Notifikasi Izin / Sakit / Alpa',
            'body_template' => "Assalamu'alaikum Ayah/Bunda {{nama_siswa}}.\n\nKami informasikan status kehadiran ananda {{nama_siswa}} ({{kelas}}) pada {{tanggal}} di {{nama_sekolah}} tercatat: *{{status_label}}*.\nApabila memerlukan konfirmasi, silakan menghubungi Wali Kelas. Terima kasih.",
            'variables' => ['nama_siswa', 'nis', 'kelas', 'nama_sekolah', 'tanggal', 'status_label', 'wali_kelas'],
        ],
        self::KODE_BROADCAST_WALI_KELAS => [
            'nama' => 'Pesan / Broadcast Wali Kelas',
            'body_template' => "Assalamu'alaikum Ayah/Bunda {{nama_siswa}} ({{kelas}}).\n\n{{pesan}}\n\nSalam hormat,\n{{wali_kelas}}\n{{nama_sekolah}}",
            'variables' => ['nama_siswa', 'nis', 'kelas', 'nama_sekolah', 'wali_kelas', 'pesan'],
        ],
        self::KODE_PENGUMUMAN_SEKOLAH => [
            'nama' => 'Broadcast Pengumuman Sekolah',
            'body_template' => "*PENGUMUMAN {{nama_sekolah}}*\n\nKepada Yth. Orang Tua/Wali dari *{{nama_siswa}}* ({{kelas}}),\n\n*{{judul}}*\n{{isi}}\n\nTerima kasih atas perhatiannya.",
            'variables' => ['nama_siswa', 'nis', 'kelas', 'nama_sekolah', 'judul', 'isi'],
        ],
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'akademik_master_sekolah_id' => 'integer',
            'is_active' => 'boolean',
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
     * Mengisi placeholder {{variabel}} pada template secara aman.
     *
     * @param  array<string, scalar|null>  $variables
     */
    public static function renderFromString(string $template, array $variables): string
    {
        $replacements = [];
        foreach ($variables as $key => $value) {
            $replacements['{{'.trim((string) $key).'}}'] = trim((string) ($value ?? ''));
        }

        $rendered = strtr($template, $replacements);
        $cleaned = preg_replace('/\{\{[a-z0-9_]+\}\}/i', '', $rendered);

        return trim(is_string($cleaned) ? $cleaned : $rendered);
    }

    /**
     * @param  array<string, scalar|null>  $variables
     */
    public function render(array $variables): string
    {
        return self::renderFromString((string) $this->body_template, $variables);
    }
}

