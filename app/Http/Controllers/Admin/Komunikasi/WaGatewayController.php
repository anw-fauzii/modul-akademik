<?php

namespace App\Http\Controllers\Admin\Komunikasi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Komunikasi\WaSettingUpdateRequest;
use App\Http\Requests\Admin\Komunikasi\WaTemplateUpdateRequest;
use App\Http\Requests\Admin\Komunikasi\WaTestSendRequest;
use App\Models\Admin\Komunikasi\WaLog;
use App\Models\Admin\Komunikasi\WaSetting;
use App\Services\Admin\Komunikasi\WaDispatchService;
use App\Services\Admin\Komunikasi\WaGatewayAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WaGatewayController extends Controller
{
    public function __construct(
        private readonly WaGatewayAdminService $adminService,
        private readonly WaDispatchService $dispatchService
    ) {
        $this->middleware('role:super admin|admin unit');
        $this->middleware('can:viewAny,'.WaSetting::class)->only([
            'index',
            'checkDevice',
            'updateSetting',
            'updateTemplate',
            'sendTest',
            'retryFailed',
            'processPending',
        ]);
        $this->middleware('can:update,wa_log')->only(['retryLog']);
    }

    /**
     * Menampilkan dashboard pengaturan, template, tes kirim, dan log WhatsApp Gateway (Wablas).
     */
    public function index(Request $request): View
    {
        return view(
            'admin.komunikasi.whatsapp.index',
            $this->adminService->getDashboardData(
                $request->user(),
                $request->only(['scope', 'status', 'kategori', 'search', 'tab'])
            )
        );
    }

    /**
     * Memperbarui pengaturan Wablas (global Yayasan atau per unit sekolah).
     */
    public function updateSetting(WaSettingUpdateRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $this->adminService->saveSetting($request->user(), $validated);

        return redirect()
            ->route('wa-gateway.index', [
                'scope' => $request->input('scope', 'global'),
                'tab' => 'settings',
            ])
            ->with('success', 'Pengaturan WhatsApp Gateway berhasil disimpan.');
    }

    /**
     * Memperbarui atau mereset template pesan WhatsApp.
     */
    public function updateTemplate(WaTemplateUpdateRequest $request): RedirectResponse
    {
        $this->adminService->saveTemplate($request->user(), $request->validated());

        return redirect()
            ->route('wa-gateway.index', [
                'scope' => $request->input('scope', 'global'),
                'tab' => 'templates',
            ])
            ->with('success', 'Template pesan WhatsApp berhasil diperbarui.');
    }

    /**
     * Memeriksa status koneksi device dan kuota akun Wablas.
     */
    public function checkDevice(Request $request): RedirectResponse|JsonResponse
    {
        $result = $this->adminService->checkDeviceConnection($request->user(), $request->input('scope'));

        if ($request->expectsJson()) {
            return response()->json($result, $result['ok'] ? 200 : 422);
        }

        $flashType = $result['ok'] ? 'success' : 'error';

        return redirect()
            ->route('wa-gateway.index', [
                'scope' => $request->input('scope', 'global'),
                'tab' => 'settings',
            ])
            ->with($flashType, $result['message'])
            ->with('wablas_device_info', $result['data']);
    }

    /**
     * Mengirim pesan uji coba secara langsung (sinkron) ke satu nomor tujuan.
     */
    public function sendTest(WaTestSendRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $log = $this->adminService->sendTestMessage(
            $request->user(),
            $request->input('scope'),
            (string) $validated['phone'],
            (string) $validated['message']
        );

        $redirect = redirect()->route('wa-gateway.index', [
            'scope' => $request->input('scope', 'global'),
            'tab' => 'test',
        ]);

        if ($log->status === WaLog::STATUS_SENT) {
            return $redirect->with('success', "Pesan tes berhasil dikirim ke {$log->phone}.");
        }

        return $redirect->with('error', 'Pesan tes gagal dikirim: '.($log->error_message ?: 'Periksa token & status device Wablas.'));
    }

    /**
     * Mengirim ulang 1 entri log WhatsApp yang gagal atau dilewati.
     */
    public function retryLog(Request $request, WaLog $wa_log): RedirectResponse
    {
        $count = $this->dispatchService->retryFailedLogs([(int) $wa_log->id], $request->user(), true);

        return redirect()
            ->route('wa-gateway.index', [
                'scope' => $request->input('scope', 'global'),
                'tab' => 'logs',
            ])
            ->with($count > 0 ? 'success' : 'warning', $count > 0
                ? 'Pengiriman ulang log WhatsApp selesai diproses.'
                : 'Log tidak dapat dikirim ulang (nomor masih invalid atau sudah terkirim).');
    }

    /**
     * Mengantrekan ulang beberapa log gagal pada scope aktif.
     */
    public function retryFailed(Request $request): RedirectResponse
    {
        $scope = $this->adminService->resolveAuthorizedScope($request->user(), $request->input('scope'));
        $ids = WaLog::query()
            ->where('status', WaLog::STATUS_FAILED)
            ->when($scope['sekolahId'] !== null, fn ($q) => $q->where('akademik_master_sekolah_id', $scope['sekolahId']))
            ->orderByDesc('id')
            ->limit(25)
            ->pluck('id')
            ->all();

        $count = $this->dispatchService->retryFailedLogs($ids, $request->user(), false);

        return redirect()
            ->route('wa-gateway.index', [
                'scope' => $request->input('scope', 'global'),
                'tab' => 'logs',
            ])
            ->with('success', "{$count} pesan gagal telah dimasukkan kembali ke antrean kirim.");
    }

    /**
     * Memproses antrean pesan queued secara langsung dari panel Admin (fallback tanpa queue worker daemon).
     */
    public function processPending(Request $request): RedirectResponse
    {
        $result = $this->adminService->processQueuedBatchForUser($request->user(), $request->input('scope'));

        return redirect()
            ->route('wa-gateway.index', [
                'scope' => $request->input('scope', 'global'),
                'tab' => 'logs',
            ])
            ->with('success', "Diproses {$result['processed']} antrean: {$result['sent']} terkirim, {$result['failed']} gagal/dilewati.");
    }
}

