<?php

namespace App\Http\Controllers\Admin\Informasi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Informasi\PengumumanRequest;
use App\Models\Admin\Informasi\Pengumuman;
use App\Services\Admin\Informasi\PengumumanService;
use App\Services\Admin\Komunikasi\WaBroadcastService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class PengumumanController extends Controller
{
    public function __construct(
        protected PengumumanService $service
    ) {
        $this->middleware('role:super admin|admin unit');
        $this->authorizeResource(Pengumuman::class, 'pengumuman');
    }

    /**
     * Menampilkan daftar pengumuman siswa beserta filter tahun ajaran, unit, dan pencarian.
     */
    public function index(Request $request): View
    {
        return view(
            'admin.informasi.pengumuman.index',
            $this->service->getIndexData($request->only(['tahun_ajaran_id', 'unit', 'search']), $request->user())
        );
    }

    /**
     * Menampilkan form tambah pengumuman baru.
     */
    public function create(Request $request): View
    {
        return view('admin.informasi.pengumuman.create', $this->service->getFormOptions($request->user()));
    }

    /**
     * Menyimpan pengumuman baru ke database.
     */
    public function store(PengumumanRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $pengumuman = $this->service->store($validated, $request->user());
        $message = $this->appendWaBroadcastSummary('Data Pengumuman berhasil disimpan.', $pengumuman, $request);

        return redirect()->route('pengumuman.index')
            ->with('success', $message);
    }

    /**
     * Menampilkan form edit pengumuman.
     */
    public function edit(Request $request, Pengumuman $pengumuman): View
    {
        return view('admin.informasi.pengumuman.edit', [
            'pengumuman' => $pengumuman,
            ...$this->service->getFormOptions($request->user()),
        ]);
    }

    /**
     * Memperbarui data pengumuman di database.
     */
    public function update(PengumumanRequest $request, Pengumuman $pengumuman): RedirectResponse
    {
        $validated = $request->validated();
        $this->service->update($pengumuman, $validated, $request->user());
        $pengumuman->refresh();
        $message = $this->appendWaBroadcastSummary('Data Pengumuman berhasil diperbarui.', $pengumuman, $request);

        return redirect()->route('pengumuman.index')
            ->with('success', $message);
    }

    private function appendWaBroadcastSummary(string $baseMessage, Pengumuman $pengumuman, Request $request): string
    {
        if (! $request->boolean('send_wa_broadcast')) {
            return $baseMessage;
        }

        try {
            $result = app(WaBroadcastService::class)->broadcastPengumuman($pengumuman, $request->user());
            $queued = (int) ($result['queued'] ?? 0);
            $skippedInactive = (int) ($result['skipped_inactive'] ?? 0);
            $skippedNoPhone = (int) ($result['skipped_no_phone'] ?? 0);

            if ($queued > 0) {
                $note = "{$queued} notifikasi WhatsApp masuk antrean";
                if ($skippedNoPhone > 0) {
                    $note .= " ({$skippedNoPhone} siswa belum punya nomor WA valid)";
                }

                return $baseMessage.' '.$note.'.';
            }

            if ($skippedInactive > 0) {
                return $baseMessage.' (Broadcast WA dilewati: WhatsApp Gateway unit terkait masih nonaktif).';
            }

            return $baseMessage.' (Tidak ada siswa dengan nomor WA valid untuk dikirimi broadcast).';
        } catch (Throwable $exception) {
            Log::warning('Broadcast WhatsApp pengumuman gagal diantrekan.', [
                'pengumuman_id' => $pengumuman->id,
                'error' => $exception->getMessage(),
            ]);

            return $baseMessage.' (Catatan: broadcast WhatsApp gagal diproses).';
        }
    }

    /**
     * Menghapus data pengumuman dari database.
     */
    public function destroy(Pengumuman $pengumuman): RedirectResponse
    {
        $this->service->delete($pengumuman);

        return redirect()->route('pengumuman.index')
            ->with('success', 'Data Pengumuman berhasil dihapus.');
    }
}
