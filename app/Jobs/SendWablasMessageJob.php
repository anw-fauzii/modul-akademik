<?php

namespace App\Jobs;

use App\Models\Admin\Komunikasi\WaLog;
use App\Services\Admin\Komunikasi\WaDispatchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWablasMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Jeda percobaan ulang (detik) saat API timeout atau gangguan sementara.
     *
     * @var list<int>
     */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly int $waLogId
    ) {}

    public function handle(WaDispatchService $dispatchService): void
    {
        $waLog = WaLog::query()->find($this->waLogId);
        if (! $waLog instanceof WaLog || $waLog->status !== WaLog::STATUS_QUEUED) {
            return;
        }

        $delivered = $dispatchService->deliverLog($waLog);

        if (
            $delivered->status === WaLog::STATUS_FAILED
            && str_contains((string) $delivered->error_message, 'Koneksi ke server Wablas gagal')
            && $this->attempts() < $this->tries
        ) {
            $delivered->forceFill(['status' => WaLog::STATUS_QUEUED])->save();
            $this->release($this->backoff[$this->attempts() - 1] ?? 60);
        }
    }
}

