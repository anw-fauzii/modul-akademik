<?php

namespace App\Http\Controllers\Admin\DataMaster;

use App\Http\Controllers\Concerns\ManagesKartuPelajarActions;
use App\Http\Controllers\Concerns\ManagesSiswaStatistikActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DataMaster\SiswaRequest;
use App\Models\Admin\DataMaster\Siswa;
use App\Services\Admin\DataMaster\KartuPelajarService;
use App\Services\Admin\DataMaster\SiswaService;
use App\Services\Admin\DataMaster\SiswaStatistikService;
use App\Services\Admin\Penilaian\RaporPdfService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SiswaController extends Controller
{
    use ManagesKartuPelajarActions;
    use ManagesSiswaStatistikActions;

    public function __construct(
        protected SiswaService $service,
        protected ?SiswaStatistikService $statistikService = null,
        protected ?KartuPelajarService $kartuPelajarService = null,
        protected ?RaporPdfService $raporPdfService = null
    ) {
        $this->middleware('role:super admin|admin unit');
        $this->authorizeResource(Siswa::class, 'siswa');
        $this->middleware('can:viewAny,'.Siswa::class)->only(['kartuPelajarIndex', 'kartuPelajarBatchPdf']);
        $this->middleware('can:view,siswa')->only(['statistik', 'statistikPdf', 'statistikRaporPdf', 'kartuPelajarSinglePdf']);
    }

    /**
     * Menampilkan statistik, filter, dan daftar data siswa (dimuat saat difilter agar ringan).
     */
    public function index(Request $request): View
    {
        $filters = $this->service->normalizeIndexFilters($request->all());
        $hasActiveFilter = $this->service->hasActiveFilters($filters);

        return view('admin.dataMaster.siswa.index', [
            'siswa' => $hasActiveFilter ? $this->service->getFiltered($filters, $request->user()) : new Collection,
            'statistics' => $this->service->getStatistics($request->user()),
            'filters' => $filters,
            'hasActiveFilter' => $hasActiveFilter,
            ...$this->service->getIndexFilterOptions($request->user()),
        ]);
    }

    /**
     * Menampilkan form tambah siswa baru.
     */
    public function create(Request $request): View
    {
        return view('admin.dataMaster.siswa.create', $this->service->getFormOptions($request->user()));
    }

    /**
     * Menyimpan data siswa baru ke database.
     */
    public function store(SiswaRequest $request): RedirectResponse
    {
        $this->service->store($request->validated(), $request->file('avatar'), $request->user());

        return redirect()->route('siswa.index')
            ->with('success', 'Data Siswa berhasil disimpan.');
    }

    /**
     * Menampilkan detail lengkap profil siswa beserta opsi Statistik Terpadu.
     */
    public function show(Siswa $siswa, ?Request $request = null): View
    {
        return view('admin.dataMaster.siswa.show', [
            'siswa' => $this->service->loadDetail($siswa),
            ...$this->buildDetailStatistikViewProps(
                $siswa,
                $request,
                true,
                route('siswa.statistik', $siswa),
                route('siswa.statistik.pdf', $siswa),
                null,
                route('siswa.statistik.rapor-pdf', $siswa)
            ),
        ]);
    }

    /**
     * Merender HTML partial tab Statistik Terpadu untuk siswa tertentu (lazy-load / filter semester).
     */
    public function statistik(Siswa $siswa, Request $request): View
    {
        return $this->renderStatistikPartialResponse(
            $siswa,
            $request,
            true,
            route('siswa.statistik', $siswa),
            route('siswa.statistik.pdf', $siswa),
            null,
            route('siswa.statistik.rapor-pdf', $siswa)
        );
    }

    /**
     * Mencetak PDF Profil Statistik Terpadu siswa beserta histori lintas semester.
     */
    public function statistikPdf(Siswa $siswa, Request $request): Response
    {
        return $this->respondStatistikPdf($siswa, $request);
    }

    /**
     * Mencetak PDF Rapor (Nilai atau Identitas) pada semester terpilih dari Statistik Terpadu siswa.
     */
    public function statistikRaporPdf(Siswa $siswa, Request $request): Response|RedirectResponse
    {
        return $this->respondStatistikRaporPdf(
            $siswa,
            $request,
            null,
            'siswa.show',
            ['siswa' => $siswa]
        );
    }

    /**
     * Menampilkan form edit data siswa.
     */
    public function edit(Request $request, Siswa $siswa): View
    {
        return view('admin.dataMaster.siswa.edit', [
            'siswa' => $siswa,
            ...$this->service->getFormOptions($request->user()),
        ]);
    }

    /**
     * Memperbarui data siswa di database.
     */
    public function update(SiswaRequest $request, Siswa $siswa): RedirectResponse
    {
        $this->service->update(
            $siswa,
            $request->validated(),
            $request->file('avatar'),
            $request->boolean('remove_avatar'),
            $request->user()
        );

        return redirect()->route('siswa.index')
            ->with('success', 'Data Siswa berhasil diperbarui.');
    }

    /**
     * Menghapus data siswa dari database.
     */
    public function destroy(Siswa $siswa): RedirectResponse
    {
        $this->service->delete($siswa);

        return redirect()->route('siswa.index')
            ->with('success', 'Data Siswa berhasil dihapus.');
    }
}
