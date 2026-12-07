<?php

namespace App\Http\Controllers\Admin\Presensi;

use App\Http\Controllers\Concerns\ManagesPresensiSiswaActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Presensi\FingerspotSyncRequest;
use App\Http\Requests\Admin\Presensi\PresensiSiswaBulkDestroyRequest;
use App\Http\Requests\Admin\Presensi\PresensiSiswaBulkRequest;
use App\Http\Requests\Admin\Presensi\PresensiSiswaRequest;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Services\Admin\Komunikasi\WaPresensiNotificationService;
use App\Services\Admin\Presensi\FingerspotSyncService;
use App\Services\Admin\Presensi\PresensiSiswaService;
use App\Services\Admin\UnitScopeService;
use App\Support\Sqid;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PresensiSiswaController extends Controller
{
    use ManagesPresensiSiswaActions;

    public function __construct(
        private readonly PresensiSiswaService $presensiSiswaService,
        private readonly ?FingerspotSyncService $fingerspotSyncService = null,
    ) {
        $this->middleware('role:super admin|admin unit');
        $this->middleware('can:viewAny,'.PresensiSiswa::class)->only([
            'index',
            'rekap',
            'tahunan',
            'rekapExportExcel',
            'rekapExportPdf',
            'tahunanExportExcel',
            'tahunanExportPdf',
            'notifyWa',
        ]);
        $this->middleware('can:create,'.PresensiSiswa::class)->only(['bulk', 'bulkStore']);
        $this->middleware('can:bulkDestroy,'.PresensiSiswa::class)->only(['bulkDestroy']);
        $this->middleware('can:syncFingerspot,'.PresensiSiswa::class)->only(['syncFingerspot']);
        $this->middleware('can:update,presensi_siswa')->only(['edit', 'update']);
        $this->middleware('can:delete,presensi_siswa')->only(['destroy']);
    }

    /**
     * Menampilkan daftar & matriks presensi siswa.
     */
    public function index(Request $request): View
    {
        $scopedKelas = app(UnitScopeService::class)->getScopedKelasOptionsForUser($request->user());

        return view(
            'admin.presensi.presensiSiswa.index',
            array_merge(
                $this->presensiSiswaService->getIndexData($this->extractIndexFilters($request), $scopedKelas),
                ['fingerspotStatus' => $this->resolveFingerspotSyncService()->getConfigurationStatus()]
            )
        );
    }

    /**
     * Menampilkan form edit presensi siswa.
     */
    public function edit(Request $request, PresensiSiswa $presensi_siswa): View
    {
        $presensi_siswa->load(PresensiSiswa::MASTER_RELATIONS);
        $scopedKelas = app(UnitScopeService::class)->getScopedKelasOptionsForUser($request->user());

        return view('admin.presensi.presensiSiswa.edit', array_merge(
            ['presensiSiswa' => $presensi_siswa],
            $this->presensiSiswaService->getFormData($scopedKelas),
        ));
    }

    /**
     * Memperbarui data presensi siswa.
     */
    public function update(PresensiSiswaRequest $request, PresensiSiswa $presensi_siswa): RedirectResponse
    {
        $this->presensiSiswaService->update($presensi_siswa, $request->validated(), $request->user());

        return redirect()
            ->route('presensi-siswa.index')
            ->with('success', 'Data presensi siswa berhasil diperbarui.');
    }

    /**
     * Menghapus data presensi siswa.
     */
    public function destroy(Request $request, PresensiSiswa $presensi_siswa): RedirectResponse
    {
        $this->presensiSiswaService->delete($presensi_siswa);

        return redirect()
            ->route('presensi-siswa.index', Sqid::encodeQueryParams($this->extractIndexRedirectQuery($request)))
            ->with('success', 'Data presensi siswa berhasil dihapus.');
    }

    /**
     * Menghapus seluruh presensi siswa per tanggal berdasarkan kelas.
     */
    public function bulkDestroy(PresensiSiswaBulkDestroyRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $kelasId = (int) $validated['kelas_id'];
        $tanggal = Carbon::parse($validated['tanggal'])->format('Y-m-d');
        $deletedCount = $this->presensiSiswaService->deleteBulkByClassAndDate($kelasId, $tanggal, $request->user());

        return $this->buildBulkDestroyRedirect($request, $kelasId, $tanggal, $deletedCount, 'presensi-siswa');
    }

    /**
     * Menampilkan form input presensi massal (bulk) per kelas dan tanggal.
     */
    public function bulk(Request $request): View
    {
        $kelasId = $request->filled('kelas_id') ? (int) $request->query('kelas_id') : null;
        $tanggal = trim((string) $request->query('tanggal', now()->format('Y-m-d')));
        $scopedKelas = app(UnitScopeService::class)->getScopedKelasOptionsForUser($request->user());

        return view('admin.presensi.presensiSiswa.bulk', $this->presensiSiswaService->getBulkData($kelasId, $tanggal, $scopedKelas));
    }

    /**
     * Menyimpan input presensi massal (bulk) per kelas dan tanggal.
     */
    public function bulkStore(PresensiSiswaBulkRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $savedCount = $this->presensiSiswaService->storeBulk($validated, $request->user());
        $bulan = Carbon::parse($validated['tanggal'])->format('Y-m');

        return redirect()
            ->route('presensi-siswa.index', Sqid::encodeQueryParams([
                'kelas_id' => $validated['kelas_id'],
                'bulan' => $bulan,
            ]))
            ->with('success', "Berhasil menyimpan presensi untuk {$savedCount} siswa.");
    }

    /**
     * Menampilkan halaman rekap dan persentase kehadiran siswa.
     */
    public function rekap(Request $request): View
    {
        $scopedKelas = app(UnitScopeService::class)->getScopedKelasOptionsForUser($request->user());

        return view(
            'admin.presensi.presensiSiswa.rekap',
            $this->presensiSiswaService->getRekapData($this->extractRekapFilters($request), $scopedKelas)
        );
    }

    /**
     * Menampilkan halaman statistik presensi tahunan berdasarkan tahun ajaran.
     */
    public function tahunan(Request $request): View
    {
        $scopedKelas = app(UnitScopeService::class)->getScopedKelasOptionsForUser($request->user());

        return view(
            'admin.presensi.presensiSiswa.tahunan',
            $this->presensiSiswaService->getTahunanData($this->extractTahunanFilters($request), $scopedKelas)
        );
    }

    /**
     * Mengekspor rekap presensi bulanan sesuai filter aktif ke format Excel (.xlsx).
     */
    public function rekapExportExcel(Request $request): BinaryFileResponse
    {
        return $this->exportRekap($request, 'xlsx');
    }

    /**
     * Mengekspor rekap presensi bulanan sesuai filter aktif ke format PDF Landscape.
     */
    public function rekapExportPdf(Request $request): Response
    {
        return $this->exportRekap($request, 'pdf');
    }

    /**
     * Mengekspor statistik presensi tahunan sesuai filter aktif ke format Excel (.xlsx).
     */
    public function tahunanExportExcel(Request $request): BinaryFileResponse
    {
        return $this->exportTahunan($request, 'xlsx');
    }

    /**
     * Mengekspor statistik presensi tahunan sesuai filter aktif ke format PDF Landscape.
     */
    public function tahunanExportPdf(Request $request): Response
    {
        return $this->exportTahunan($request, 'pdf');
    }

    private function exportRekap(Request $request, string $format): BinaryFileResponse|Response
    {
        $scopedKelas = app(UnitScopeService::class)->getScopedKelasOptionsForUser($request->user());
        $payload = $this->presensiSiswaService->getRekapData($this->extractRekapFilters($request), $scopedKelas);
        $enriched = $this->presensiSiswaService->enrichExportPayload($payload, $request->user());
        $filename = $this->presensiSiswaService->buildExportFilename('rekap', $enriched, $format);

        return $this->respondPresensiExport('rekap', $format, $enriched, $filename);
    }

    private function exportTahunan(Request $request, string $format): BinaryFileResponse|Response
    {
        $scopedKelas = app(UnitScopeService::class)->getScopedKelasOptionsForUser($request->user());
        $payload = $this->presensiSiswaService->getTahunanData($this->extractTahunanFilters($request), $scopedKelas);
        $enriched = $this->presensiSiswaService->enrichExportPayload($payload, $request->user());
        $filename = $this->presensiSiswaService->buildExportFilename('tahunan', $enriched, $format);

        return $this->respondPresensiExport('tahunan', $format, $enriched, $filename);
    }

    /**
     * Menarik data presensi dari mesin/API Fingerspot sesuai rentang tanggal ke presensi siswa.
     */
    public function syncFingerspot(FingerspotSyncRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $redirectQuery = Sqid::encodeQueryParams($this->extractIndexRedirectQuery($request));

        try {
            $result = $this->resolveFingerspotSyncService()->syncDateRange(
                (string) $validated['start_date'],
                (string) $validated['end_date']
            );
        } catch (ValidationException $exception) {
            return redirect()
                ->route('presensi-siswa.index', $redirectQuery)
                ->withErrors($exception->errors());
        }

        $periodLabel = $result['start_date'] === $result['end_date']
            ? Carbon::parse($result['start_date'])->translatedFormat('d M Y')
            : Carbon::parse($result['start_date'])->translatedFormat('d M Y').' s/d '.Carbon::parse($result['end_date'])->translatedFormat('d M Y');

        if ($result['clouds_success'] === 0) {
            return redirect()
                ->route('presensi-siswa.index', $redirectQuery)
                ->with('error', "Gagal menarik log Fingerspot ({$periodLabel}) dari {$result['clouds_total']} mesin. Periksa token/konektivitas API Fingerspot.");
        }

        $notes = [];
        if ($result['skipped_existing'] > 0) {
            $notes[] = "{$result['skipped_existing']} sudah tercatat";
        }
        if ($result['skipped_locked'] > 0) {
            $notes[] = "{$result['skipped_locked']} dilewati (terkunci finalisasi)";
        }
        if ($result['unmatched_pins'] !== []) {
            $notes[] = count($result['unmatched_pins']).' PIN/NIS belum terdaftar di kelas aktif';
        }
        if ($result['failed_clouds'] !== []) {
            $notes[] = count($result['failed_clouds']).' mesin gagal dihubungi';
        }
        if (($result['wa_queued'] ?? 0) > 0) {
            $notes[] = "{$result['wa_queued']} notif WA masuk antrean";
        }

        $message = "Sinkronisasi Fingerspot ({$periodLabel}) selesai: {$result['inserted']} presensi baru disimpan ({$result['hadir']} hadir, {$result['terlambat']} terlambat)"
            .($notes !== [] ? ' — '.implode('; ', $notes).'.' : '.');

        $flashKey = $result['failed_clouds'] !== [] ? 'warning' : 'success';

        return redirect()
            ->route('presensi-siswa.index', $redirectQuery)
            ->with($flashKey, $message);
    }

    /**
     * Mengirim notifikasi WhatsApp presensi siswa untuk kelas & tanggal tertentu via Wablas.
     */
    public function notifyWa(Request $request): RedirectResponse
    {
        $user = $request->user();

        return $this->handlePresensiNotifyWa(
            $request,
            static fn (int $kelasId, string $tanggal, array $statuses): array => app(WaPresensiNotificationService::class)
                ->notifyForClassDate($kelasId, $tanggal, $statuses, $user, true),
            'presensi-siswa'
        );
    }

    private function resolveFingerspotSyncService(): FingerspotSyncService
    {
        return $this->fingerspotSyncService ?? app(FingerspotSyncService::class);
    }
}
