<?php

namespace App\Http\Controllers\WaliKelas;

use App\Http\Controllers\Concerns\ManagesPresensiSiswaActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Presensi\PresensiSiswaBulkDestroyRequest;
use App\Http\Requests\Admin\Presensi\PresensiSiswaBulkRequest;
use App\Http\Requests\Admin\Presensi\PresensiSiswaRequest;
use App\Models\Admin\Presensi\PresensiSiswa;
use App\Services\WaliKelas\WaliKelasPresensiService;
use App\Support\Sqid;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PresensiSiswaController extends Controller
{
    use ManagesPresensiSiswaActions;

    public function __construct(
        private readonly WaliKelasPresensiService $service,
    ) {
        $this->middleware('role:super admin|wali kelas');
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
        $this->middleware('can:update,presensi_siswa')->only(['edit', 'update']);
        $this->middleware('can:delete,presensi_siswa')->only(['destroy']);
    }

    /**
     * Menampilkan matriks & log presensi khusus kelas binaan Wali Kelas / Pendamping aktif.
     */
    public function index(Request $request): View
    {
        return $this->renderScopedView(
            'admin.presensi.presensiSiswa.index',
            $this->service->getIndexPageData($request->user(), $this->extractIndexFilters($request)),
            'Presensi Siswa Wali Kelas',
            'Presensi Siswa Kelas Binaan'
        );
    }

    /**
     * Menampilkan form input presensi massal (bulk) khusus kelas binaan aktif.
     */
    public function bulk(Request $request): View
    {
        $kelasId = $request->filled('kelas_id') ? (int) $request->query('kelas_id') : null;
        $tanggal = trim((string) $request->query('tanggal', now()->format('Y-m-d')));

        return $this->renderScopedView(
            'admin.presensi.presensiSiswa.bulk',
            $this->service->getBulkPageData($request->user(), $kelasId, $tanggal),
            'Input Presensi Massal Wali Kelas',
            'Input Presensi Massal Kelas Binaan'
        );
    }

    /**
     * Menyimpan presensi massal setelah verifikasi kepemilikan kelas di tahun ajaran aktif.
     */
    public function bulkStore(PresensiSiswaBulkRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $savedCount = $this->service->storeBulkForUser($request->user(), $validated);
        $bulan = Carbon::parse($validated['tanggal'])->format('Y-m');

        return redirect()
            ->route('wali-kelas.presensi-siswa.index', Sqid::encodeQueryParams([
                'kelas_id' => $validated['kelas_id'],
                'bulan' => $bulan,
            ]))
            ->with('success', "Berhasil menyimpan presensi untuk {$savedCount} siswa.");
    }

    /**
     * Menghapus seluruh presensi per tanggal setelah verifikasi kepemilikan kelas aktif.
     */
    public function bulkDestroy(PresensiSiswaBulkDestroyRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $kelasId = (int) $validated['kelas_id'];
        $tanggal = Carbon::parse($validated['tanggal'])->format('Y-m-d');
        $deletedCount = $this->service->deleteBulkForUser($request->user(), $kelasId, $tanggal);

        return $this->buildBulkDestroyRedirect(
            $request,
            $kelasId,
            $tanggal,
            $deletedCount,
            'wali-kelas.presensi-siswa'
        );
    }

    /**
     * Menampilkan form edit presensi satu siswa dalam kelas binaan aktif.
     */
    public function edit(Request $request, PresensiSiswa $presensi_siswa): View
    {
        return view(
            'admin.presensi.presensiSiswa.edit',
            $this->service->getEditPageData($request->user(), $presensi_siswa)
        );
    }

    /**
     * Memperbarui catatan presensi siswa kelas binaan aktif.
     */
    public function update(PresensiSiswaRequest $request, PresensiSiswa $presensi_siswa): RedirectResponse
    {
        $this->service->updateForUser($request->user(), $presensi_siswa, $request->validated());

        return redirect()
            ->route('wali-kelas.presensi-siswa.index')
            ->with('success', 'Data presensi siswa berhasil diperbarui.');
    }

    /**
     * Menghapus satu catatan presensi siswa kelas binaan aktif.
     */
    public function destroy(Request $request, PresensiSiswa $presensi_siswa): RedirectResponse
    {
        $this->service->deleteForUser($request->user(), $presensi_siswa);

        return redirect()
            ->route('wali-kelas.presensi-siswa.index', Sqid::encodeQueryParams($this->extractIndexRedirectQuery($request)))
            ->with('success', 'Data presensi siswa berhasil dihapus.');
    }

    /**
     * Menampilkan rekap & persentase kehadiran kelas binaan aktif.
     */
    public function rekap(Request $request): View
    {
        return $this->renderScopedView(
            'admin.presensi.presensiSiswa.rekap',
            $this->service->getRekapPageData(
                $request->user(),
                $this->extractRekapFilters($request),
                $request->exists('kelas_id')
            ),
            'Rekap Presensi Wali Kelas',
            'Rekap & Persentase Presensi Kelas Binaan'
        );
    }

    /**
     * Menampilkan statistik presensi tahunan kelas binaan aktif.
     */
    public function tahunan(Request $request): View
    {
        return $this->renderScopedView(
            'admin.presensi.presensiSiswa.tahunan',
            $this->service->getTahunanPageData(
                $request->user(),
                $this->extractTahunanFilters($request),
                $request->exists('kelas_id')
            ),
            'Statistik Presensi Tahunan Wali Kelas',
            'Statistik Presensi Tahunan Kelas Binaan'
        );
    }

    /**
     * Mengekspor rekap presensi bulanan kelas binaan Wali Kelas ke format Excel (.xlsx).
     */
    public function rekapExportExcel(Request $request): BinaryFileResponse
    {
        return $this->exportRekap($request, 'xlsx');
    }

    /**
     * Mengekspor rekap presensi bulanan kelas binaan Wali Kelas ke format PDF Landscape.
     */
    public function rekapExportPdf(Request $request): Response
    {
        return $this->exportRekap($request, 'pdf');
    }

    /**
     * Mengekspor statistik presensi tahunan kelas binaan Wali Kelas ke format Excel (.xlsx).
     */
    public function tahunanExportExcel(Request $request): BinaryFileResponse
    {
        return $this->exportTahunan($request, 'xlsx');
    }

    /**
     * Mengekspor statistik presensi tahunan kelas binaan Wali Kelas ke format PDF Landscape.
     */
    public function tahunanExportPdf(Request $request): Response
    {
        return $this->exportTahunan($request, 'pdf');
    }

    private function exportRekap(Request $request, string $format): BinaryFileResponse|Response
    {
        $payload = $this->service->getRekapPageData(
            $request->user(),
            $this->extractRekapFilters($request),
            $request->exists('kelas_id')
        );
        if (! ($payload['isEligible'] ?? false)) {
            abort(403, $payload['ineligibleReason'] ?? 'Anda belum terdaftar sebagai wali kelas aktif pada tahun ajaran berjalan.');
        }

        $enriched = $this->service->enrichExportPayload($payload, $request->user());
        $filename = $this->service->buildExportFilename('rekap', $enriched, $format);

        return $this->respondPresensiExport('rekap', $format, $enriched, $filename);
    }

    private function exportTahunan(Request $request, string $format): BinaryFileResponse|Response
    {
        $payload = $this->service->getTahunanPageData(
            $request->user(),
            $this->extractTahunanFilters($request),
            $request->exists('kelas_id')
        );
        if (! ($payload['isEligible'] ?? false)) {
            abort(403, $payload['ineligibleReason'] ?? 'Anda belum terdaftar sebagai wali kelas aktif pada tahun ajaran berjalan.');
        }

        $enriched = $this->service->enrichExportPayload($payload, $request->user());
        $filename = $this->service->buildExportFilename('tahunan', $enriched, $format);

        return $this->respondPresensiExport('tahunan', $format, $enriched, $filename);
    }

    /**
     * Mengirim notifikasi WhatsApp presensi siswa kelas binaan via Wablas.
     */
    public function notifyWa(Request $request): RedirectResponse
    {
        return $this->handlePresensiNotifyWa(
            $request,
            fn (int $kelasId, string $tanggal, array $statuses): array => $this->service
                ->notifyWaForUser($request->user(), $kelasId, $tanggal, $statuses),
            'wali-kelas.presensi-siswa'
        );
    }

    /**
     * Menampilkan view presensi yang sama dengan Admin atau halaman guard jika belum memiliki kelas aktif.
     *
     * @param  array<string, mixed>  $data
     */
    private function renderScopedView(string $viewName, array $data, string $pageTitle, string $heroTitle): View
    {
        if (! ($data['isEligible'] ?? false)) {
            return view('waliKelas.presensi.ineligible', [
                ...$data,
                'pageTitle' => $pageTitle,
                'heroTitle' => $heroTitle,
            ]);
        }

        return view($viewName, $data);
    }
}
