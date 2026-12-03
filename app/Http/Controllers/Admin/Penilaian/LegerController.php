<?php

namespace App\Http\Controllers\Admin\Penilaian;

use App\Exports\Admin\Penilaian\LegerNilaiExport;
use App\Http\Controllers\Controller;
use App\Models\Admin\DataMaster\Kelas;
use App\Models\Admin\Penilaian\PeriodeTp;
use App\Services\Admin\Penilaian\LegerNilaiService;
use App\Support\Sqid;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LegerController extends Controller
{
    public function __construct(
        private readonly LegerNilaiService $service
    ) {
        $this->middleware('role:super admin|admin unit|wali kelas');
    }

    /**
     * Menampilkan halaman preview Leger Nilai & Rekap Rapor untuk Admin (dan mengarahkan Wali Kelas ke Perkembangan Siswa).
     */
    public function index(Request $request): View|RedirectResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', Kelas::class);

        $isWaliRoute = $request->routeIs('wali-kelas.*');
        $requestedTaId = $request->integer('tahun_ajaran_id') ?: null;
        $requestedKelasId = $request->integer('kelas_id') ?: null;
        $periode = $request->string('periode', PeriodeTp::PERIODE_MID)->toString();

        if ($isWaliRoute) {
            $redirectParams = Sqid::encodeQueryParams(array_filter([
                'kelas_id' => $requestedKelasId,
                'periode' => $request->filled('periode') ? $this->service->normalizePeriode($periode) : null,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''));

            return redirect()->route('wali-kelas.perkembangan-siswa.index', $redirectParams);
        }

        $payload = $this->service->getWorkspaceData(
            $request->user(),
            $requestedTaId,
            $requestedKelasId,
            $periode,
            false
        );

        return view('admin.penilaian.leger.index', [
            ...$payload,
            'routePrefix' => 'penilaian-leger',
        ]);
    }

    /**
     * Mengekspor Leger Nilai & Rekap Rapor 1 kelas dalam format Excel (.xlsx).
     */
    public function exportExcel(Request $request, Kelas $kelas): BinaryFileResponse
    {
        $this->service->authorizeExportForKelas($request->user(), $kelas);

        $periode = $request->string('periode', PeriodeTp::PERIODE_MID)->toString();
        $payload = $this->service->buildLegerPayloadForKelas($kelas, $periode);
        $filename = $this->service->buildExportFilename($kelas, $payload['periode'], 'xlsx');

        return Excel::download(new LegerNilaiExport($payload), $filename);
    }

    /**
     * Mengekspor Leger Nilai & Rekap Rapor 1 kelas dalam format PDF Landscape (DomPDF).
     */
    public function exportPdf(Request $request, Kelas $kelas): Response
    {
        $this->service->authorizeExportForKelas($request->user(), $kelas);

        $periode = $request->string('periode', PeriodeTp::PERIODE_MID)->toString();
        $payload = $this->service->buildLegerPayloadForKelas($kelas, $periode);
        $filename = $this->service->buildExportFilename($kelas, $payload['periode'], 'pdf');

        return Pdf::loadView('pdf.penilaian.leger', $payload)
            ->setPaper('a4', 'landscape')
            ->stream($filename);
    }
}
