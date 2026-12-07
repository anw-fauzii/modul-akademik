<?php

namespace App\Services\Admin\Komunikasi;

use App\Models\Admin\DataMaster\AnggotaKelas;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Informasi\Pengumuman;
use App\Models\Admin\Komunikasi\WaLog;
use App\Models\Admin\Komunikasi\WaTemplate;
use App\Models\User;
use App\Services\WaliKelas\WaliKelasScopeService;
use App\Support\HtmlSanitizer;
use App\Support\WaPhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Layanan pengiriman broadcast WhatsApp untuk Wali Kelas dan Pengumuman Sekolah (anti-N+1).
 */
class WaBroadcastService
{
    public function __construct(
        protected ?WaDispatchService $dispatchService = null,
        protected ?WaliKelasScopeService $waliScopeService = null
    ) {
        $this->dispatchService ??= new WaDispatchService;
        $this->waliScopeService ??= new WaliKelasScopeService;
    }

    /**
     * Mengirim pesan/pengumuman dari Wali Kelas kepada orang tua siswa kelas binaannya.
     *
     * @param  list<int>  $anggotaIds
     * @return array<string, mixed>
     */
    public function sendWaliKelasBroadcast(User $user, int $kelasId, string $pesan, array $anggotaIds = []): array
    {
        $scope = $this->waliScopeService->authorizeKelasIdForUser(
            $user,
            $kelasId,
            'Anda tidak memiliki akses untuk mengirim pesan WhatsApp ke siswa kelas ini.'
        );

        /** @var Kelas $kelas */
        $kelas = $scope['selectedKelas'];
        $sekolahId = $kelas->akademik_master_sekolah_id;
        if ($sekolahId === null && $kelas->jenjang_kelas) {
            $sekolah = Sekolah::query()->active()->where('jenjang_kelas', strtoupper((string) $kelas->jenjang_kelas))->first();
            $sekolahId = $sekolah?->id;
        }

        $settingsByScope = $this->dispatchService->loadSettingsIndexed();
        $config = $this->dispatchService->resolveConfigForSekolah($sekolahId, $settingsByScope);

        if (! $config['is_active'] || ! $config['is_configured']) {
            throw ValidationException::withMessages([
                'wablas' => 'WhatsApp Gateway untuk unit sekolah kelas ini belum aktif atau belum dikonfigurasi oleh Admin.',
            ]);
        }

        $cleanAnggotaIds = array_values(array_unique(array_filter(array_map('intval', $anggotaIds), static fn (int $id): bool => $id > 0)));

        $members = AnggotaKelas::query()
            ->select(['id', 'akademik_master_kelas_id', 'siswa_nis'])
            ->with(['siswa:nis,nama_lengkap,whatsapp,nomor_hp'])
            ->where('akademik_master_kelas_id', $kelas->id)
            ->when($cleanAnggotaIds !== [], fn (Builder $q) => $q->whereIn('id', $cleanAnggotaIds))
            ->get();

        if ($members->isEmpty()) {
            throw ValidationException::withMessages([
                'anggota_ids' => 'Tidak ada siswa terpilih di kelas ini untuk dikirimi pesan.',
            ]);
        }

        $kelas->loadMissing(['sekolah:id,nama_sekolah,jenjang_kelas', 'waliKelas:nipy,nama_lengkap,gelar']);
        $namaSekolah = $kelas->sekolah?->nama_sekolah
            ?: ($kelas->jenjang_kelas ? strtoupper((string) $kelas->jenjang_kelas).' Prima Insani' : 'Sekolah Prima Insani');
        $waliNama = $kelas->waliKelas?->nama_gelar ?: $user->name;

        $templateBody = $this->dispatchService->resolveTemplateBody(WaTemplate::KODE_BROADCAST_WALI_KELAS, $sekolahId);
        $dispatchItems = [];

        foreach ($members as $member) {
            $message = WaTemplate::renderFromString($templateBody, [
                'nama_siswa' => $member->siswa?->nama_lengkap ?? $member->siswa_nis,
                'nis' => $member->siswa_nis,
                'kelas' => $kelas->nama_kelas,
                'nama_sekolah' => $namaSekolah,
                'wali_kelas' => $waliNama,
                'pesan' => trim($pesan),
            ]);

            $dispatchItems[] = [
                'sekolah_id' => $sekolahId,
                'kelas_id' => (int) $kelas->id,
                'siswa_nis' => $member->siswa_nis,
                'recipient_name' => $member->siswa?->nama_lengkap ?? $member->siswa_nis,
                'raw_phone' => WaPhoneNormalizer::extractRawSiswaPhone($member->siswa),
                'kategori' => WaLog::KATEGORI_WALI_KELAS,
                'message' => $message,
            ];
        }

        return $this->dispatchService->dispatchBatch($dispatchItems, [
            'user_id' => $user->id,
        ]);
    }

    /**
     * Mengirim broadcast pengumuman sekolah via WhatsApp sesuai unit/tahun ajaran sasaran (anti-N+1).
     *
     * @return array<string, mixed>
     */
    public function broadcastPengumuman(Pengumuman $pengumuman, ?User $user = null): array
    {
        $tahunAjaranId = (int) $pengumuman->akademik_master_tahun_ajaran_id;
        $targetSekolahId = $pengumuman->akademik_master_sekolah_id ? (int) $pengumuman->akademik_master_sekolah_id : null;
        $targetUnit = strtoupper(trim((string) ($pengumuman->unit ?? 'SEMUA UNIT')));
        $isGlobalUnit = $targetSekolahId === null && in_array($targetUnit, ['', 'SEMUA UNIT', 'UMUM'], true);

        $kelasQuery = Kelas::query()
            ->select(['id', 'akademik_master_tahun_ajaran_id', 'akademik_master_sekolah_id', 'jenjang_kelas', 'nama_kelas'])
            ->where('akademik_master_tahun_ajaran_id', $tahunAjaranId);

        if (! $isGlobalUnit) {
            $kelasQuery->where(function (Builder $q) use ($targetSekolahId, $targetUnit): void {
                if ($targetSekolahId !== null && $targetSekolahId > 0) {
                    $q->where('akademik_master_sekolah_id', $targetSekolahId);
                    if ($targetUnit !== '' && $targetUnit !== 'SEMUA UNIT') {
                        $q->orWhere(function (Builder $fallback) use ($targetUnit): void {
                            $fallback->whereNull('akademik_master_sekolah_id')
                                ->whereRaw('UPPER(jenjang_kelas) = ?', [$targetUnit]);
                        });
                    }
                } else {
                    $q->whereRaw('UPPER(jenjang_kelas) = ?', [$targetUnit]);
                }
            });
        }

        $targetKelasList = $kelasQuery->get()->keyBy('id');
        if ($targetKelasList->isEmpty()) {
            return ['total' => 0, 'queued' => 0, 'skipped_no_phone' => 0, 'skipped_inactive' => 0];
        }

        $members = AnggotaKelas::query()
            ->select(['id', 'akademik_master_kelas_id', 'siswa_nis'])
            ->with(['siswa:nis,nama_lengkap,whatsapp,nomor_hp'])
            ->whereIn('akademik_master_kelas_id', $targetKelasList->keys()->all())
            ->get()
            ->unique('siswa_nis');

        if ($members->isEmpty()) {
            return ['total' => 0, 'queued' => 0, 'skipped_no_phone' => 0, 'skipped_inactive' => 0];
        }

        $allSchools = Sekolah::query()->active()->get(['id', 'nama_sekolah', 'jenjang_kelas', 'status']);
        $settingsByScope = $this->dispatchService->loadSettingsIndexed();
        $templatesIndexed = $this->dispatchService->loadTemplatesIndexed();

        $plainIsi = HtmlSanitizer::extractPlainText((string) $pengumuman->isi);
        $plainIsi = Str::limit($plainIsi, 1000);
        $dispatchItems = [];

        foreach ($members as $member) {
            /** @var ?Kelas $kelas */
            $kelas = $targetKelasList->get($member->akademik_master_kelas_id);
            if (! $kelas instanceof Kelas) {
                continue;
            }

            $sekolah = Sekolah::resolveFromCollection($allSchools, (string) $kelas->jenjang_kelas, $kelas->akademik_master_sekolah_id);
            $sekolahId = $sekolah?->id ?? $kelas->akademik_master_sekolah_id;
            $namaSekolah = $sekolah?->nama_sekolah ?: ($kelas->jenjang_kelas ? strtoupper((string) $kelas->jenjang_kelas).' Prima Insani' : 'Yayasan Prima Insani');
            $templateBody = $this->dispatchService->resolveTemplateBody(WaTemplate::KODE_PENGUMUMAN_SEKOLAH, $sekolahId, $templatesIndexed);

            $message = WaTemplate::renderFromString($templateBody, [
                'nama_siswa' => $member->siswa?->nama_lengkap ?? $member->siswa_nis,
                'nis' => $member->siswa_nis,
                'kelas' => $kelas->nama_kelas,
                'nama_sekolah' => $namaSekolah,
                'judul' => (string) $pengumuman->judul,
                'isi' => $plainIsi,
            ]);

            $dispatchItems[] = [
                'sekolah_id' => $sekolahId,
                'kelas_id' => (int) $kelas->id,
                'siswa_nis' => $member->siswa_nis,
                'recipient_name' => $member->siswa?->nama_lengkap ?? $member->siswa_nis,
                'raw_phone' => WaPhoneNormalizer::extractRawSiswaPhone($member->siswa),
                'kategori' => WaLog::KATEGORI_PENGUMUMAN,
                'message' => $message,
            ];
        }

        return $this->dispatchService->dispatchBatch($dispatchItems, [
            'user_id' => $user?->id,
        ]);
    }
}

