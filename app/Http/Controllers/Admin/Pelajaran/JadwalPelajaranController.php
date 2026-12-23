<?php

namespace App\Http\Controllers\Admin\Pelajaran;

use App\Exports\Admin\Pelajaran\JadwalGuruWorkloadExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Pelajaran\JadwalPelajaranRequest;
use App\Models\Admin\Pelajaran\JadwalPelajaran;
use App\Services\Admin\Pelajaran\JadwalPelajaranService;
use App\Support\Sqid;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class JadwalPelajaranController extends Controller
{
    public function __construct(
        protected JadwalPelajaranService $service
    ) {
        $this->middleware('role:super admin|admin unit');
        $this->authorizeResource(JadwalPelajaran::class, 'jadwal_pelajaran');
        $this->middleware('can:viewAny,'.JadwalPelajaran::class)->only(['exportGuruExcel', 'exportGuruPdf']);
        $this->middleware('can:toggleStatus,jadwal_pelajaran')->only(['toggleStatus']);
    }

    /**
     * Menampilkan daftar jadwal pelajaran beserta filter dan pratinjau matriks mingguan per kelas.
     */
    public function index(Request $request): View
    {
        return view(
            'admin.pelajaran.jadwalPelajaran.index',
            $this->service->getIndexData($this->extractIndexFilters($request), null, null, $request->user())
        );
    }

    /**
     * Mengekspor rekap beban mengajar mingguan guru dari jadwal pelajaran ke Excel.
     */
    public function exportGuruExcel(Request $request): BinaryFileResponse
    {
        $payload = $this->service->getTeacherWorkloadExportData($this->extractIndexFilters($request), $request->user());

        return Excel::download(
            new JadwalGuruWorkloadExport($payload),
            $this->buildTeacherWorkloadFilename($payload, 'xlsx')
        );
    }

    /**
     * Mencetak rekap beban mengajar mingguan guru dari jadwal pelajaran ke PDF.
     */
    public function exportGuruPdf(Request $request): Response
    {
        $payload = $this->service->getTeacherWorkloadExportData($this->extractIndexFilters($request), $request->user());

        return Pdf::loadView('pdf.pelajaran.jadwal-guru-rekap', $payload)
            ->setPaper('a4', 'landscape')
            ->stream($this->buildTeacherWorkloadFilename($payload, 'pdf'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractIndexFilters(Request $request): array
    {
        return $request->only([
            'tahun_ajaran_id',
            'unit',
            'kelas_id',
            'hari',
            'status',
            'search',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function buildTeacherWorkloadFilename(array $payload, string $ext): string
    {
        $selectedKelas = $payload['selectedKelas'] ?? null;
        $selectedTa = $payload['selectedTahunAjaran'] ?? null;
        $unit = trim((string) ($payload['filters']['unit'] ?? ''));

        $scopeSlug = $selectedKelas
            ? Str::slug($selectedKelas->nama_kelas)
            : ($unit !== '' ? Str::slug($unit) : 'semua-unit');
        $taSlug = $selectedTa
            ? Str::slug($selectedTa->nama_tahun_ajaran.'-'.$selectedTa->semester)
            : 'semua-ta';

        return "rekap-beban-mengajar-guru-{$scopeSlug}-{$taSlug}.{$ext}";
    }

    /**
     * Menampilkan form tambah jadwal pelajaran baru.
     */
    public function create(Request $request): View
    {
        return view(
            'admin.pelajaran.jadwalPelajaran.create',
            $this->service->getFormOptions($request->only([
                'tahun_ajaran_id',
                'kelas_id',
                'jam_pelajaran_id',
                'hari',
            ]), $request->user())
        );
    }

    /**
     * Menyimpan jadwal pelajaran baru ke database.
     */
    public function store(JadwalPelajaranRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $this->service->store($validated, $request->user());

        return redirect()->route('jadwal-pelajaran.index', Sqid::encodeQueryParams(array_filter([
            'tahun_ajaran_id' => $validated['akademik_master_tahun_ajaran_id'] ?? null,
            'kelas_id' => $validated['akademik_master_kelas_id'] ?? null,
        ])))->with('success', 'Data Jadwal Pelajaran berhasil disimpan.');
    }

    /**
     * Menampilkan form edit jadwal pelajaran.
     */
    public function edit(Request $request, JadwalPelajaran $jadwalPelajaran): View
    {
        return view('admin.pelajaran.jadwalPelajaran.edit', [
            'jadwalPelajaran' => $jadwalPelajaran,
            ...$this->service->getFormOptions([], $request->user()),
        ]);
    }

    /**
     * Memperbarui data jadwal pelajaran di database.
     */
    public function update(JadwalPelajaranRequest $request, JadwalPelajaran $jadwalPelajaran): RedirectResponse
    {
        $validated = $request->validated();
        $this->service->update($jadwalPelajaran, $validated, $request->user());

        return redirect()->route('jadwal-pelajaran.index', Sqid::encodeQueryParams(array_filter([
            'tahun_ajaran_id' => $validated['akademik_master_tahun_ajaran_id'] ?? null,
            'kelas_id' => $validated['akademik_master_kelas_id'] ?? null,
        ])))->with('success', 'Data Jadwal Pelajaran berhasil diperbarui.');
    }

    /**
     * Menghapus data jadwal pelajaran dari database.
     */
    public function destroy(JadwalPelajaran $jadwalPelajaran): RedirectResponse
    {
        $this->service->delete($jadwalPelajaran);

        return redirect()->route('jadwal-pelajaran.index')
            ->with('success', 'Data Jadwal Pelajaran berhasil dihapus.');
    }

    /**
     * Mengubah status aktif/nonaktif jadwal pelajaran secara cepat.
     */
    public function toggleStatus(JadwalPelajaran $jadwalPelajaran): RedirectResponse
    {
        $this->service->toggleStatus($jadwalPelajaran);

        $statusText = $jadwalPelajaran->fresh()?->status ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('jadwal-pelajaran.index')
            ->with('success', "Status Jadwal Pelajaran berhasil {$statusText}.");
    }
}
