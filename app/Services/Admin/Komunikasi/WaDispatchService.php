<?php

namespace App\Services\Admin\Komunikasi;

use App\Jobs\SendWablasMessageJob;
use App\Models\Admin\Komunikasi\WaLog;
use App\Models\Admin\Komunikasi\WaSetting;
use App\Models\Admin\Komunikasi\WaTemplate;
use App\Models\User;
use App\Services\Admin\UnitScopeService;
use App\Services\Shared\WablasClientService;
use App\Support\WaPhoneNormalizer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Layanan terpusat pengiriman & resolusi konfigurasi WhatsApp Gateway (anti-N+1, idempoten, queued).
 */
class WaDispatchService
{
    private const int INSERT_CHUNK_SIZE = 200;

    public function __construct(
        protected ?WablasClientService $client = null
    ) {
        $this->client ??= new WablasClientService;
    }

    /**
     * Memuat seluruh pengaturan WA terindeks berdasarkan scope_key dalam 1 query.
     *
     * @return Collection<string, WaSetting>
     */
    public function loadSettingsIndexed(): Collection
    {
        try {
            if (! Schema::hasTable('akademik_wa_settings')) {
                return collect();
            }

            return WaSetting::query()->get()->keyBy('scope_key');
        } catch (Throwable) {
            return collect();
        }
    }

    /**
     * Memuat seluruh template aktif terindeks `scope_key|kode` dalam 1 query.
     *
     * @return Collection<string, WaTemplate>
     */
    public function loadTemplatesIndexed(): Collection
    {
        try {
            if (! Schema::hasTable('akademik_wa_templates')) {
                return collect();
            }

            return WaTemplate::query()
                ->where('is_active', true)
                ->get()
                ->keyBy(static fn (WaTemplate $tpl): string => $tpl->scope_key.'|'.$tpl->kode);
        } catch (Throwable) {
            return collect();
        }
    }

    /**
     * Menyelesaikan konfigurasi efektif untuk unit sekolah tertentu dengan fallback global & .env.
     *
     * @param  ?Collection<string, WaSetting>  $settingsByScope
     * @return array{
     *     sekolah_id: ?int,
     *     is_active: bool,
     *     is_configured: bool,
     *     base_url: string,
     *     token: string,
     *     secret_key: string,
     *     timeout: int,
     *     delay_min_seconds: int,
     *     delay_max_seconds: int,
     *     auto_notify_presensi: bool,
     *     presensi_notify_statuses: list<string>,
     *     notify_on_fingerspot_sync: bool,
     *     notify_on_manual_save: bool,
     *     has_custom_credentials: bool,
     *     source: string
     * }
     */
    public function resolveConfigForSekolah(?int $sekolahId = null, ?Collection $settingsByScope = null): array
    {
        $settingsByScope ??= $this->loadSettingsIndexed();

        $envCfg = config('services.wablas', []);
        $baseUrl = rtrim(trim((string) ($envCfg['base_url'] ?? 'https://pati.wablas.com')), '/');
        $token = trim((string) ($envCfg['token'] ?? ''));
        $secretKey = trim((string) ($envCfg['secret_key'] ?? ''));
        $isActive = (bool) ($envCfg['enabled'] ?? false);
        $delayMin = max(0, min(60, (int) ($envCfg['delay_min_seconds'] ?? 3)));
        $delayMax = max($delayMin, min(120, (int) ($envCfg['delay_max_seconds'] ?? 7)));
        $autoNotifyPresensi = false;
        $presensiStatuses = WaSetting::DEFAULT_PRESENSI_STATUSES;
        $notifyOnFingerspot = true;
        $notifyOnManualSave = false;
        $source = 'env';

        $globalRow = $settingsByScope->get(WaSetting::SCOPE_GLOBAL);
        if ($globalRow instanceof WaSetting) {
            $isActive = (bool) $globalRow->is_active;
            if (trim((string) ($globalRow->base_url ?? '')) !== '') {
                $baseUrl = rtrim(trim((string) $globalRow->base_url), '/');
            }
            if (trim((string) ($globalRow->token ?? '')) !== '') {
                $token = trim((string) $globalRow->token);
                $secretKey = trim((string) ($globalRow->secret_key ?? ''));
            }
            $delayMin = max(0, min(60, (int) $globalRow->delay_min_seconds));
            $delayMax = max($delayMin, min(120, (int) $globalRow->delay_max_seconds));
            $autoNotifyPresensi = (bool) $globalRow->auto_notify_presensi;
            $presensiStatuses = $globalRow->normalizedPresensiStatuses();
            $notifyOnFingerspot = (bool) $globalRow->notify_on_fingerspot_sync;
            $notifyOnManualSave = (bool) $globalRow->notify_on_manual_save;
            $source = 'db_global';
        }

        $hasCustomCredentials = false;
        if ($sekolahId !== null && $sekolahId > 0) {
            $unitRow = $settingsByScope->get(WaSetting::resolveScopeKey($sekolahId));
            if ($unitRow instanceof WaSetting) {
                $isActive = (bool) $unitRow->is_active;
                if (trim((string) ($unitRow->base_url ?? '')) !== '') {
                    $baseUrl = rtrim(trim((string) $unitRow->base_url), '/');
                }
                if (trim((string) ($unitRow->token ?? '')) !== '') {
                    $token = trim((string) $unitRow->token);
                    $secretKey = trim((string) ($unitRow->secret_key ?? ''));
                    $hasCustomCredentials = true;
                }
                $delayMin = max(0, min(60, (int) $unitRow->delay_min_seconds));
                $delayMax = max($delayMin, min(120, (int) $unitRow->delay_max_seconds));
                $autoNotifyPresensi = (bool) $unitRow->auto_notify_presensi;
                $presensiStatuses = $unitRow->normalizedPresensiStatuses();
                $notifyOnFingerspot = (bool) $unitRow->notify_on_fingerspot_sync;
                $notifyOnManualSave = (bool) $unitRow->notify_on_manual_save;
                $source = $hasCustomCredentials ? 'db_unit' : 'db_unit_policy';
            }
        }

        $validBaseUrl = $this->client->normalizeBaseUrl($baseUrl) ?? '';

        return [
            'sekolah_id' => $sekolahId !== null && $sekolahId > 0 ? $sekolahId : null,
            'is_active' => $isActive,
            'is_configured' => $validBaseUrl !== '' && $token !== '',
            'base_url' => $validBaseUrl,
            'token' => $token,
            'secret_key' => $secretKey,
            'timeout' => max(5, min(60, (int) ($envCfg['timeout'] ?? 20))),
            'delay_min_seconds' => $delayMin,
            'delay_max_seconds' => $delayMax,
            'auto_notify_presensi' => $autoNotifyPresensi,
            'presensi_notify_statuses' => $presensiStatuses,
            'notify_on_fingerspot_sync' => $notifyOnFingerspot,
            'notify_on_manual_save' => $notifyOnManualSave,
            'has_custom_credentials' => $hasCustomCredentials,
            'source' => $source,
        ];
    }

    /**
     * Mengambil teks template untuk kode & sekolah tertentu tanpa N+1 query.
     *
     * @param  ?Collection<string, WaTemplate>  $templatesIndexed
     */
    public function resolveTemplateBody(string $kode, ?int $sekolahId = null, ?Collection $templatesIndexed = null): string
    {
        $templatesIndexed ??= $this->loadTemplatesIndexed();

        if ($sekolahId !== null && $sekolahId > 0) {
            $unitTpl = $templatesIndexed->get(WaSetting::resolveScopeKey($sekolahId).'|'.$kode);
            if ($unitTpl instanceof WaTemplate && trim((string) $unitTpl->body_template) !== '') {
                return (string) $unitTpl->body_template;
            }
        }

        $globalTpl = $templatesIndexed->get(WaSetting::SCOPE_GLOBAL.'|'.$kode);
        if ($globalTpl instanceof WaTemplate && trim((string) $globalTpl->body_template) !== '') {
            return (string) $globalTpl->body_template;
        }

        return (string) (WaTemplate::DEFAULT_TEMPLATES[$kode]['body_template'] ?? '{{pesan}}');
    }

    /**
     * Mengantrekan atau langsung mengirim batch pesan WhatsApp secara atomik & idempoten.
     *
     * @param  list<array{
     *     sekolah_id?: int|null,
     *     kelas_id?: int|null,
     *     siswa_nis?: string|null,
     *     recipient_name?: string|null,
     *     raw_phone?: string|null,
     *     kategori?: string,
     *     message: string,
     *     attachment_url?: string|null,
     *     idempotency_key?: string|null
     * }>  $items
     * @param  array{user_id?: int|null, sync?: bool, allow_inactive?: bool}  $options
     * @return array{
     *     batch_id: string,
     *     total: int,
     *     queued: int,
     *     sent: int,
     *     failed: int,
     *     skipped_no_phone: int,
     *     skipped_duplicate: int,
     *     skipped_inactive: int,
     *     logs: EloquentCollection<int, WaLog>
     * }
     */
    public function dispatchBatch(array $items, array $options = []): array
    {
        $batchId = (string) Str::uuid();
        $userId = isset($options['user_id']) && (int) $options['user_id'] > 0 ? (int) $options['user_id'] : null;
        $syncNow = (bool) ($options['sync'] ?? false);
        $allowInactive = (bool) ($options['allow_inactive'] ?? false);

        if ($items === [] || ! Schema::hasTable('akademik_wa_logs')) {
            return [
                'batch_id' => $batchId,
                'total' => count($items),
                'queued' => 0,
                'sent' => 0,
                'failed' => 0,
                'skipped_no_phone' => 0,
                'skipped_duplicate' => 0,
                'skipped_inactive' => 0,
                'logs' => new EloquentCollection,
            ];
        }

        $settingsByScope = $this->loadSettingsIndexed();

        $candidateKeys = [];
        foreach ($items as $item) {
            $key = trim((string) ($item['idempotency_key'] ?? ''));
            if ($key !== '') {
                $candidateKeys[$key] = $key;
            }
        }

        $existingKeys = [];
        if ($candidateKeys !== []) {
            $existingKeys = WaLog::query()
                ->whereIn('idempotency_key', array_values($candidateKeys))
                ->pluck('idempotency_key')
                ->filter(static fn ($k): bool => is_string($k) && $k !== '')
                ->flip()
                ->all();
        }

        $seenBatchKeys = [];
        $configCache = [];
        $now = now();
        $rowsToInsert = [];

        $skippedNoPhone = 0;
        $skippedDuplicate = 0;
        $skippedInactive = 0;
        $queuedCount = 0;

        foreach ($items as $item) {
            $sekolahId = isset($item['sekolah_id']) && (int) $item['sekolah_id'] > 0 ? (int) $item['sekolah_id'] : null;
            $cacheKey = (string) ($sekolahId ?? 'global');
            $configCache[$cacheKey] ??= $this->resolveConfigForSekolah($sekolahId, $settingsByScope);
            $config = $configCache[$cacheKey];

            $idempotencyKey = trim((string) ($item['idempotency_key'] ?? ''));
            if ($idempotencyKey !== '') {
                if (isset($existingKeys[$idempotencyKey]) || isset($seenBatchKeys[$idempotencyKey])) {
                    $skippedDuplicate++;

                    continue;
                }
                $seenBatchKeys[$idempotencyKey] = true;
            }

            if (! $allowInactive && ! $config['is_active']) {
                $skippedInactive++;

                continue;
            }

            $normalizedPhone = WaPhoneNormalizer::normalize($item['raw_phone'] ?? null);
            $messageBody = trim((string) ($item['message'] ?? ''));
            if ($messageBody === '') {
                continue;
            }

            if ($normalizedPhone === null) {
                $skippedNoPhone++;
                $rowsToInsert[] = [
                    'akademik_master_sekolah_id' => $sekolahId,
                    'user_id' => $userId,
                    'batch_id' => $batchId,
                    'kategori' => trim((string) ($item['kategori'] ?? WaLog::KATEGORI_WALI_KELAS)),
                    'siswa_nis' => $item['siswa_nis'] ?? null,
                    'kelas_id' => isset($item['kelas_id']) && (int) $item['kelas_id'] > 0 ? (int) $item['kelas_id'] : null,
                    'recipient_name' => $item['recipient_name'] ?? null,
                    'phone' => null,
                    'idempotency_key' => null,
                    'message_body' => $messageBody,
                    'attachment_url' => $item['attachment_url'] ?? null,
                    'status' => WaLog::STATUS_SKIPPED,
                    'provider_message_id' => null,
                    'provider_response' => null,
                    'error_message' => 'Nomor WhatsApp/HP belum terisi atau format tidak valid.',
                    'attempts' => 0,
                    'queued_at' => $now,
                    'sent_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                continue;
            }

            $queuedCount++;
            $rowsToInsert[] = [
                'akademik_master_sekolah_id' => $sekolahId,
                'user_id' => $userId,
                'batch_id' => $batchId,
                'kategori' => trim((string) ($item['kategori'] ?? WaLog::KATEGORI_WALI_KELAS)),
                'siswa_nis' => $item['siswa_nis'] ?? null,
                'kelas_id' => isset($item['kelas_id']) && (int) $item['kelas_id'] > 0 ? (int) $item['kelas_id'] : null,
                'recipient_name' => $item['recipient_name'] ?? null,
                'phone' => $normalizedPhone,
                'idempotency_key' => $idempotencyKey !== '' ? mb_substr($idempotencyKey, 0, 140) : null,
                'message_body' => $messageBody,
                'attachment_url' => $item['attachment_url'] ?? null,
                'status' => WaLog::STATUS_QUEUED,
                'provider_message_id' => null,
                'provider_response' => null,
                'error_message' => null,
                'attempts' => 0,
                'queued_at' => $now,
                'sent_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rowsToInsert === []) {
            return [
                'batch_id' => $batchId,
                'total' => count($items),
                'queued' => 0,
                'sent' => 0,
                'failed' => 0,
                'skipped_no_phone' => $skippedNoPhone,
                'skipped_duplicate' => $skippedDuplicate,
                'skipped_inactive' => $skippedInactive,
                'logs' => new EloquentCollection,
            ];
        }

        DB::transaction(static function () use ($rowsToInsert): void {
            foreach (array_chunk($rowsToInsert, self::INSERT_CHUNK_SIZE) as $chunk) {
                WaLog::query()->insert($chunk);
            }
        });

        /** @var EloquentCollection<int, WaLog> $logs */
        $logs = WaLog::query()
            ->where('batch_id', $batchId)
            ->orderBy('id')
            ->get();

        $sentCount = 0;
        $failedCount = 0;
        $cumulativeDelay = 0;
        $isSyncDriver = config('queue.default') === 'sync';

        foreach ($logs as $log) {
            if ($log->status !== WaLog::STATUS_QUEUED) {
                continue;
            }

            $cacheKey = (string) ($log->akademik_master_sekolah_id ?? 'global');
            $config = $configCache[$cacheKey] ?? $this->resolveConfigForSekolah($log->akademik_master_sekolah_id, $settingsByScope);

            if ($syncNow) {
                $delivered = $this->deliverLog($log, $config);
                if ($delivered->status === WaLog::STATUS_SENT) {
                    $sentCount++;
                } elseif ($delivered->status === WaLog::STATUS_FAILED) {
                    $failedCount++;
                }

                continue;
            }

            $pendingDispatch = SendWablasMessageJob::dispatch((int) $log->id);
            if (! $isSyncDriver && $cumulativeDelay > 0) {
                $pendingDispatch->delay(now()->addSeconds($cumulativeDelay));
            }

            $minDelay = max(0, (int) ($config['delay_min_seconds'] ?? 3));
            $maxDelay = max($minDelay, (int) ($config['delay_max_seconds'] ?? 7));
            if ($maxDelay > 0) {
                $cumulativeDelay += random_int($minDelay, $maxDelay);
            }
        }

        return [
            'batch_id' => $batchId,
            'total' => count($items),
            'queued' => $syncNow ? 0 : $queuedCount,
            'sent' => $sentCount,
            'failed' => $failedCount,
            'skipped_no_phone' => $skippedNoPhone,
            'skipped_duplicate' => $skippedDuplicate,
            'skipped_inactive' => $skippedInactive,
            'logs' => $logs,
        ];
    }

    /**
     * Mengeksekusi pengiriman 1 baris WaLog melalui WablasClientService.
     *
     * @param  ?array<string, mixed>  $preResolvedConfig
     */
    public function deliverLog(WaLog $waLog, ?array $preResolvedConfig = null): WaLog
    {
        $config = $preResolvedConfig ?? $this->resolveConfigForSekolah($waLog->akademik_master_sekolah_id);

        if (! ($config['is_configured'] ?? false)) {
            $waLog->forceFill([
                'status' => WaLog::STATUS_FAILED,
                'attempts' => (int) $waLog->attempts + 1,
                'error_message' => 'Token atau Base URL Wablas belum lengkap untuk unit terkait.',
            ])->save();

            return $waLog;
        }

        $phone = WaPhoneNormalizer::normalize($waLog->phone);
        if ($phone === null) {
            $waLog->forceFill([
                'status' => WaLog::STATUS_SKIPPED,
                'attempts' => (int) $waLog->attempts + 1,
                'error_message' => 'Nomor telepon tidak valid untuk pengiriman Wablas.',
            ])->save();

            return $waLog;
        }

        $result = $waLog->attachment_url
            ? $this->client->sendDocument($config, $phone, (string) $waLog->attachment_url, (string) $waLog->message_body)
            : $this->client->sendMessage($config, $phone, (string) $waLog->message_body);

        $waLog->forceFill([
            'status' => $result['ok'] ? WaLog::STATUS_SENT : WaLog::STATUS_FAILED,
            'attempts' => (int) $waLog->attempts + 1,
            'provider_message_id' => $result['message_id'],
            'provider_response' => $result['response'],
            'error_message' => $result['ok'] ? null : $result['message'],
            'sent_at' => $result['ok'] ? now() : $waLog->sent_at,
        ])->save();

        return $waLog;
    }

    /**
     * Mengirim ulang log yang gagal / dilewati (batch-loaded tanpa N+1).
     *
     * @param  list<int>  $logIds
     */
    public function retryFailedLogs(array $logIds, ?User $user = null, bool $syncNow = false): int
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $logIds), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return 0;
        }

        $logs = WaLog::query()
            ->with(['siswa:nis,whatsapp,nomor_hp'])
            ->whereIn('id', $cleanIds)
            ->get();

        $unitScope = app(UnitScopeService::class);
        $dispatched = 0;

        foreach ($logs as $log) {
            if ($user !== null && $user->hasRole(UnitScopeService::ROLE_ADMIN_UNIT) && ! $user->hasRole(UnitScopeService::ROLE_SUPER_ADMIN)) {
                if (! $unitScope->authorizeModelForAdminUnit($user, $log)) {
                    abort(403, 'Anda tidak memiliki akses untuk mengirim ulang log unit sekolah lain.');
                }
            }

            if ($log->status === WaLog::STATUS_SENT) {
                continue;
            }

            $resolvedPhone = WaPhoneNormalizer::normalize($log->phone)
                ?? WaPhoneNormalizer::resolveSiswaPhone($log->siswa);

            if ($resolvedPhone === null) {
                $log->forceFill([
                    'status' => WaLog::STATUS_SKIPPED,
                    'error_message' => 'Nomor WhatsApp/HP siswa masih kosong atau tidak valid.',
                ])->save();

                continue;
            }

            $log->forceFill([
                'phone' => $resolvedPhone,
                'status' => WaLog::STATUS_QUEUED,
                'error_message' => null,
                'queued_at' => now(),
            ])->save();

            if ($syncNow) {
                $this->deliverLog($log);
            } else {
                SendWablasMessageJob::dispatch((int) $log->id)->delay(now()->addSeconds($dispatched * 3));
            }
            $dispatched++;
        }

        return $dispatched;
    }
}
