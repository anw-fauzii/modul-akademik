<?php

namespace App\Services\Admin\Komunikasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\Komunikasi\WaLog;
use App\Models\Admin\Komunikasi\WaSetting;
use App\Models\Admin\Komunikasi\WaTemplate;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use App\Services\Shared\WablasClientService;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Service manajemen konfigurasi, template, monitoring log, dan test pengiriman Wablas untuk Admin.
 */
class WaGatewayAdminService
{
    public function __construct(
        protected ?WaDispatchService $dispatchService = null,
        protected ?WablasClientService $clientService = null,
        protected ?UnitScopeService $unitScopeService = null
    ) {
        $this->dispatchService ??= new WaDispatchService;
        $this->clientService ??= new WablasClientService;
        $this->unitScopeService ??= app(UnitScopeService::class);
    }

    /**
     * Memecah scope pilihan (`global` atau ID unit sekolah) dan memverifikasi hak akses Admin Unit.
     *
     * @return array{isGlobal: bool, sekolahId: ?int, sekolah: ?Sekolah, unitCtx: array<string, mixed>}
     */
    public function resolveAuthorizedScope(User $user, mixed $rawScope = null): array
    {
        $unitCtx = $this->unitScopeService->resolveContext($user);
        $isSuperAdmin = (bool) ($unitCtx['isSuperAdmin'] ?? false);
        /** @var Collection<int, Sekolah> $allowedSchools */
        $allowedSchools = $unitCtx['allowedSchools'] ?? collect();

        $requestedString = trim((string) ($rawScope ?? ''));
        if ($requestedString === 'global' && ! $isSuperAdmin) {
            abort(403, 'Hanya Super Admin yang dapat mengelola pengaturan WhatsApp Global Yayasan.');
        }

        $requestedSekolahId = null;
        if ($requestedString !== '' && $requestedString !== 'global') {
            $requestedSekolahId = ctype_digit($requestedString) && (int) $requestedString > 0
                ? (int) $requestedString
                : Sqid::decodeFor(Sekolah::class, $requestedString);
            if ($requestedSekolahId === null) {
                abort(403, 'Scope unit sekolah tidak valid.');
            }
        }

        if ($requestedSekolahId !== null) {
            $sekolah = $allowedSchools->firstWhere('id', $requestedSekolahId);
            if (! $sekolah instanceof Sekolah) {
                abort(403, 'Anda tidak memiliki akses ke pengaturan WhatsApp unit sekolah tersebut.');
            }

            return [
                'isGlobal' => false,
                'sekolahId' => (int) $sekolah->id,
                'sekolah' => $sekolah,
                'unitCtx' => $unitCtx,
            ];
        }

        if (! $isSuperAdmin) {
            $activeSekolah = $unitCtx['activeSekolah'] ?? $allowedSchools->first();
            if (! $activeSekolah instanceof Sekolah) {
                abort(403, 'Akun Admin Unit belum ditugaskan ke unit sekolah mana pun.');
            }

            return [
                'isGlobal' => false,
                'sekolahId' => (int) $activeSekolah->id,
                'sekolah' => $activeSekolah,
                'unitCtx' => $unitCtx,
            ];
        }

        $activeSekolah = $unitCtx['activeSekolah'] ?? null;
        if ($requestedString !== 'global' && $activeSekolah instanceof Sekolah) {
            return [
                'isGlobal' => false,
                'sekolahId' => (int) $activeSekolah->id,
                'sekolah' => $activeSekolah,
                'unitCtx' => $unitCtx,
            ];
        }

        return [
            'isGlobal' => true,
            'sekolahId' => null,
            'sekolah' => null,
            'unitCtx' => $unitCtx,
        ];
    }

    /**
     * Mengumpulkan payload lengkap halaman dashboard WhatsApp Gateway Admin (anti-N+1).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getDashboardData(User $user, array $filters = []): array
    {
        $scope = $this->resolveAuthorizedScope($user, $filters['scope'] ?? null);
        $unitCtx = $scope['unitCtx'];
        $targetSekolahId = $scope['sekolahId'];
        $targetScopeKey = WaSetting::resolveScopeKey($targetSekolahId);

        $settingsByScope = $this->dispatchService->loadSettingsIndexed();
        $templatesIndexed = $this->dispatchService->loadTemplatesIndexed();

        $effectiveConfig = $this->dispatchService->resolveConfigForSekolah($targetSekolahId, $settingsByScope);
        $storedSetting = $settingsByScope->get($targetScopeKey);

        $templateItems = [];
        foreach (WaTemplate::DEFAULT_TEMPLATES as $kode => $meta) {
            $unitRow = $templatesIndexed->get($targetScopeKey.'|'.$kode);
            $globalRow = $templatesIndexed->get(WaSetting::SCOPE_GLOBAL.'|'.$kode);

            $activeBody = $unitRow?->body_template
                ?? ($targetSekolahId !== null ? $globalRow?->body_template : null)
                ?? $meta['body_template'];

            $templateItems[$kode] = [
                'kode' => $kode,
                'nama' => $meta['nama'],
                'variables' => $meta['variables'],
                'body_template' => (string) $activeBody,
                'is_overridden' => $unitRow instanceof WaTemplate,
                'is_active' => $unitRow?->is_active ?? $globalRow?->is_active ?? true,
            ];
        }

        $statusFilter = trim((string) ($filters['status'] ?? ''));
        $kategoriFilter = trim((string) ($filters['kategori'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));

        $baseLogQuery = $this->buildScopedLogQuery($unitCtx, $targetSekolahId);

        $countsRow = (clone $baseLogQuery)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as sent_count', [WaLog::STATUS_SENT])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as queued_count', [WaLog::STATUS_QUEUED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed_count', [WaLog::STATUS_FAILED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as skipped_count', [WaLog::STATUS_SKIPPED])
            ->first();

        $logs = (clone $baseLogQuery)
            ->when($statusFilter !== '', fn (Builder $q) => $q->where('status', $statusFilter))
            ->when($kategoriFilter !== '', fn (Builder $q) => $q->where('kategori', $kategoriFilter))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(static function (Builder $sub) use ($search): void {
                    $sub->where('recipient_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('siswa_nis', 'like', "%{$search}%")
                        ->orWhere('message_body', 'like', "%{$search}%");
                });
            })
            ->with([
                'sekolah:id,kode_unit,jenjang_kelas,nama_sekolah',
                'kelas:id,nama_kelas,jenjang_kelas',
                'user:id,name',
            ])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return [
            'isSuperAdmin' => (bool) ($unitCtx['isSuperAdmin'] ?? false),
            'allowedSchools' => $unitCtx['allowedSchools'] ?? collect(),
            'scopeIsGlobal' => $scope['isGlobal'],
            'targetSekolahId' => $targetSekolahId,
            'targetSekolah' => $scope['sekolah'],
            'targetScopeValue' => $scope['isGlobal'] ? 'global' : ($scope['sekolah']?->sqid ?? (string) $targetSekolahId),
            'effectiveConfig' => $effectiveConfig,
            'storedSetting' => $storedSetting,
            'templateItems' => $templateItems,
            'presensiStatusOptions' => PresensiSiswa::STATUS_OPTIONS,
            'logStatusOptions' => WaLog::STATUS_LABELS,
            'logKategoriOptions' => WaLog::KATEGORI_LABELS,
            'logStats' => [
                'total' => (int) ($countsRow?->total ?? 0),
                'sent' => (int) ($countsRow?->sent_count ?? 0),
                'queued' => (int) ($countsRow?->queued_count ?? 0),
                'failed' => (int) ($countsRow?->failed_count ?? 0),
                'skipped' => (int) ($countsRow?->skipped_count ?? 0),
            ],
            'logs' => $logs,
            'filters' => [
                'scope' => $scope['isGlobal'] ? 'global' : ($scope['sekolah']?->sqid ?? (string) $targetSekolahId),
                'status' => $statusFilter,
                'kategori' => $kategoriFilter,
                'search' => $search,
            ],
            'activeTab' => trim((string) ($filters['tab'] ?? 'logs')),
        ];
    }

    /**
     * Menyimpan pengaturan Wablas (global atau per unit sekolah) dengan tetap menjaga keamanan token terenkripsi.
     *
     * @param  array<string, mixed>  $validated
     */
    public function saveSetting(User $user, array $validated): WaSetting
    {
        $rawScope = ($validated['scope_mode'] ?? 'global') === 'global'
            ? 'global'
            : (string) ($validated['sekolah_id'] ?? '');
        $scope = $this->resolveAuthorizedScope($user, $rawScope);
        $sekolahId = $scope['sekolahId'];
        $scopeKey = WaSetting::resolveScopeKey($sekolahId);

        $setting = WaSetting::query()->firstOrNew(['scope_key' => $scopeKey]);
        $setting->scope_key = $scopeKey;
        $setting->akademik_master_sekolah_id = $sekolahId;
        $setting->is_active = (bool) ($validated['is_active'] ?? false);
        $setting->base_url = $validated['base_url'] ?: null;
        $setting->delay_min_seconds = (int) ($validated['delay_min_seconds'] ?? 3);
        $setting->delay_max_seconds = (int) ($validated['delay_max_seconds'] ?? 7);
        $setting->auto_notify_presensi = (bool) ($validated['auto_notify_presensi'] ?? false);
        $setting->presensi_notify_statuses = array_values($validated['presensi_notify_statuses'] ?? []);
        $setting->notify_on_fingerspot_sync = (bool) ($validated['notify_on_fingerspot_sync'] ?? true);
        $setting->notify_on_manual_save = (bool) ($validated['notify_on_manual_save'] ?? false);

        if ((bool) ($validated['clear_credentials'] ?? false)) {
            $setting->token = null;
            $setting->secret_key = null;
        } else {
            $newToken = trim((string) ($validated['token'] ?? ''));
            $newSecret = trim((string) ($validated['secret_key'] ?? ''));

            if ($newToken !== '') {
                $setting->token = $newToken;
            }
            if ($newSecret !== '') {
                $setting->secret_key = $newSecret;
            }
        }

        $setting->save();

        return $setting;
    }

    /**
     * Memperbarui atau mereset template pesan WhatsApp untuk global / unit tertentu.
     *
     * @param  array<string, mixed>  $validated
     */
    public function saveTemplate(User $user, array $validated): ?WaTemplate
    {
        $rawScope = ($validated['scope_mode'] ?? 'global') === 'global'
            ? 'global'
            : (string) ($validated['sekolah_id'] ?? '');
        $scope = $this->resolveAuthorizedScope($user, $rawScope);
        $sekolahId = $scope['sekolahId'];
        $scopeKey = WaSetting::resolveScopeKey($sekolahId);
        $kode = (string) $validated['kode'];

        if ((bool) ($validated['reset_default'] ?? false)) {
            if ($sekolahId !== null) {
                WaTemplate::query()
                    ->where('scope_key', $scopeKey)
                    ->where('kode', $kode)
                    ->delete();

                return null;
            }

            $meta = WaTemplate::DEFAULT_TEMPLATES[$kode];

            return WaTemplate::query()->updateOrCreate(
                ['scope_key' => $scopeKey, 'kode' => $kode],
                [
                    'akademik_master_sekolah_id' => null,
                    'nama' => $meta['nama'],
                    'body_template' => $meta['body_template'],
                    'is_active' => true,
                ]
            );
        }

        $meta = WaTemplate::DEFAULT_TEMPLATES[$kode];

        return WaTemplate::query()->updateOrCreate(
            ['scope_key' => $scopeKey, 'kode' => $kode],
            [
                'akademik_master_sekolah_id' => $sekolahId,
                'nama' => $meta['nama'],
                'body_template' => (string) $validated['body_template'],
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]
        );
    }

    /**
     * Mengecek status device & kuota Wablas untuk scope yang diotorisasi.
     *
     * @return array{ok: bool, http_status: int|null, message: string, data: array<string, mixed>|null}
     */
    public function checkDeviceConnection(User $user, mixed $rawScope = null): array
    {
        $scope = $this->resolveAuthorizedScope($user, $rawScope);
        $config = $this->dispatchService->resolveConfigForSekolah($scope['sekolahId']);

        return $this->clientService->getDeviceInfo($config);
    }

    /**
     * Mengirim pesan tes sinkron agar Admin mendapat respon instan dari Wablas.
     */
    public function sendTestMessage(User $user, mixed $rawScope, string $phone, string $message): WaLog
    {
        $scope = $this->resolveAuthorizedScope($user, $rawScope);

        $batch = $this->dispatchService->dispatchBatch([
            [
                'sekolah_id' => $scope['sekolahId'],
                'recipient_name' => 'Tes Kirim Admin ('.$user->name.')',
                'raw_phone' => $phone,
                'kategori' => WaLog::KATEGORI_TES_KIRIM,
                'message' => $message,
            ],
        ], [
            'user_id' => $user->id,
            'sync' => true,
            'allow_inactive' => true,
        ]);

        /** @var WaLog $log */
        $log = $batch['logs']->first();

        return $log;
    }

    /**
     * Memproses sejumlah antrean queued secara langsung dari panel Admin (fallback saat cron/worker belum berjalan).
     *
     * @return array{processed: int, sent: int, failed: int}
     */
    public function processQueuedBatchForUser(User $user, mixed $rawScope = null, int $limit = 15): array
    {
        $scope = $this->resolveAuthorizedScope($user, $rawScope);
        $unitCtx = $scope['unitCtx'];

        $pending = $this->buildScopedLogQuery($unitCtx, $scope['sekolahId'])
            ->where('status', WaLog::STATUS_QUEUED)
            ->orderBy('id')
            ->limit(max(1, min(30, $limit)))
            ->get();

        $settingsByScope = $this->dispatchService->loadSettingsIndexed();
        $sent = 0;
        $failed = 0;

        foreach ($pending as $log) {
            $config = $this->dispatchService->resolveConfigForSekolah($log->akademik_master_sekolah_id, $settingsByScope);
            $delivered = $this->dispatchService->deliverLog($log, $config);
            if ($delivered->status === WaLog::STATUS_SENT) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return [
            'processed' => $pending->count(),
            'sent' => $sent,
            'failed' => $failed,
        ];
    }

    /**
     * Memfilter query log agar Admin Unit tidak pernah melihat log lintas unit atau global di luar kewenangannya.
     *
     * @param  array<string, mixed>  $unitCtx
     * @return Builder<WaLog>
     */
    private function buildScopedLogQuery(array $unitCtx, ?int $targetSekolahId): Builder
    {
        $query = WaLog::query();
        $isSuperAdmin = (bool) ($unitCtx['isSuperAdmin'] ?? false);

        if (! $isSuperAdmin) {
            $allowedIds = $unitCtx['allowedSekolahIds'] ?? [];
            $query->whereIn('akademik_master_sekolah_id', $allowedIds !== [] ? $allowedIds : [-1]);
        }

        if ($targetSekolahId !== null && $targetSekolahId > 0) {
            $query->where('akademik_master_sekolah_id', $targetSekolahId);
        }

        return $query;
    }
}
