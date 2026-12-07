<?php

namespace App\Console\Commands;

use App\Models\Admin\Komunikasi\WaLog;
use App\Services\Admin\Komunikasi\WaDispatchService;
use Illuminate\Console\Command;

class ProcessPendingWaLogsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'wa:process-pending
        {--limit=25 : Jumlah maksimal pesan dalam antrean yang diproses per eksekusi}
        {--sekolah= : Filter ID unit sekolah tertentu}
        {--sleep=3 : Jeda antar pengiriman (detik) sebagai pengaman rate-limit WhatsApp}';

    /**
     * @var string
     */
    protected $description = 'Memproses antrean log pesan WhatsApp Wablas yang berstatus queued (alternatif aman cron bila worker tidak aktif).';

    public function handle(WaDispatchService $dispatchService): int
    {
        $limit = max(1, min(200, (int) $this->option('limit')));
        $sleepSeconds = max(0, min(30, (int) $this->option('sleep')));
        $sekolahId = $this->option('sekolah') !== null && $this->option('sekolah') !== ''
            ? (int) $this->option('sekolah')
            : null;

        $pending = WaLog::query()
            ->where('status', WaLog::STATUS_QUEUED)
            ->when($sekolahId !== null && $sekolahId > 0, fn ($q) => $q->where('akademik_master_sekolah_id', $sekolahId))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($pending->isEmpty()) {
            $this->info('Tidak ada pesan WhatsApp dalam antrean.');

            return self::SUCCESS;
        }

        $settingsByScope = $dispatchService->loadSettingsIndexed();
        $sent = 0;
        $failed = 0;

        foreach ($pending as $index => $waLog) {
            $config = $dispatchService->resolveConfigForSekolah($waLog->akademik_master_sekolah_id, $settingsByScope);
            $result = $dispatchService->deliverLog($waLog, $config);

            if ($result->status === WaLog::STATUS_SENT) {
                $sent++;
            } else {
                $failed++;
            }

            if ($sleepSeconds > 0 && $index < $pending->count() - 1) {
                sleep($sleepSeconds);
            }
        }

        $this->info("Antrean WhatsApp diproses: {$pending->count()} item ({$sent} terkirim, {$failed} gagal/dilewati).");

        return self::SUCCESS;
    }
}

