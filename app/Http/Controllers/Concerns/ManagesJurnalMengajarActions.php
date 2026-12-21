<?php

namespace App\Http\Controllers\Concerns;

use App\Exports\Admin\Kbm\JurnalRekapExport;
use App\Http\Requests\Kbm\JurnalMengajarRequest;
use App\Models\Admin\Kbm\JurnalMengajar;
use App\Services\Kbm\JurnalMengajarService;
use App\Support\Sqid;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait ManagesJurnalMengajarActions
{
    abstract protected function jurnalService(): JurnalMengajarService;

    abstract protected function portalMode(): string;

    abstract protected function routePrefix(): string;

    protected function handleIndex(Request $request): View
    {
        $this->authorize('viewAny', JurnalMengajar::class);

        $data = $this->jurnalService()->getIndexData(
            $request->user(),
            $this->portalMode(),
            $this->extractJurnalFilters($request)
        );

        if (! ($data['isEligible'] ?? false) && $this->portalMode() !== JurnalMengajarService::PORTAL_ADMIN) {
            return view('kbm.jurnalMengajar.ineligible', $data);
        }

        return view('kbm.jurnalMengajar.index', $data);
    }

    protected function handleExport(Request $request, string $format): BinaryFileResponse|Response
    {
        $this->authorize('viewAny', JurnalMengajar::class);

        $payload = $this->jurnalService()->getRekapExportData(
            $request->user(),
            $this->portalMode(),
            $this->extractJurnalFilters($request)
        );

        if (! ($payload['isEligible'] ?? false)) {
            abort(403, 'Anda tidak memiliki akses mengekspor rekap Jurnal Mengajar KBM SD.');
        }

        $selectedKelas = $payload['selectedKelas'] ?? null;
        $selectedTa = $payload['selectedTahunAjaran'] ?? null;
        $scopeSlug = $selectedKelas ? Str::slug($selectedKelas->nama_kelas) : 'sd-'.$this->portalMode();
        $taSlug = $selectedTa ? Str::slug($selectedTa->nama_tahun_ajaran.'-'.$selectedTa->semester) : 'semester';
        $ext = $format === 'pdf' ? 'pdf' : 'xlsx';
        $filename = "rekap-jurnal-kbm-{$scopeSlug}-{$taSlug}.{$ext}";

        if ($format === 'pdf') {
            return Pdf::loadView('pdf.kbm.jurnal-rekap', $payload)
                ->setPaper('a4', 'landscape')
                ->stream($filename);
        }

        return Excel::download(new JurnalRekapExport($payload), $filename);
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractJurnalFilters(Request $request): array
    {
        return $request->only([
            'tab',
            'periode_mode',
            'tahun_ajaran_id',
            'kelas_id',
            'tanggal',
            'bulan',
            'status_kbm',
            'pengajar_nipy',
            'hanya_terlambat',
            'search',
        ]);
    }

    protected function handleCreate(Request $request): View
    {
        $rawKelasId = trim((string) $request->query('kelas_id', ''));
        $kelasId = $rawKelasId !== '' && ctype_digit($rawKelasId) ? (int) $rawKelasId : null;

        $this->authorize('create', [JurnalMengajar::class, $kelasId]);

        $data = $this->jurnalService()->getFormData(
            $request->user(),
            $this->portalMode(),
            $request->only([
                'tahun_ajaran_id',
                'kelas_id',
                'jadwal_pelajaran_id',
                'tanggal',
                'jam_mulai_ke',
                'jam_selesai_ke',
                'mode',
            ])
        );

        if (! ($data['isEligible'] ?? false) && $this->portalMode() !== JurnalMengajarService::PORTAL_ADMIN) {
            return view('kbm.jurnalMengajar.ineligible', $data);
        }

        return view('kbm.jurnalMengajar.form', $data);
    }

    protected function handleStore(JurnalMengajarRequest $request): RedirectResponse
    {
        $kelasId = (int) $request->input('akademik_master_kelas_id');
        $this->authorize('create', [JurnalMengajar::class, $kelasId]);

        $saved = $this->jurnalService()->saveJurnal(
            $request->user(),
            $this->portalMode(),
            $request->validated()
        );

        return redirect()
            ->route($this->routePrefix().'.index', Sqid::encodeQueryParams(array_filter([
                'kelas_id' => $this->portalMode() === JurnalMengajarService::PORTAL_WALI_KELAS ? $saved->akademik_master_kelas_id : null,
                'tanggal' => $saved->tanggal?->toDateString(),
            ])))
            ->with('success', 'Jurnal mengajar KBM berhasil disimpan.');
    }

    protected function handleShow(JurnalMengajar $jurnalMengajar): View
    {
        $this->authorize('view', $jurnalMengajar);

        $jurnalMengajar->loadMissing(JurnalMengajar::INDEX_RELATIONS);

        return view('kbm.jurnalMengajar.show', [
            'jurnal' => $jurnalMengajar,
            'portalMode' => $this->portalMode(),
            'routePrefix' => $this->routePrefix(),
        ]);
    }

    protected function handleEdit(Request $request, JurnalMengajar $jurnalMengajar): View
    {
        $this->authorize('update', $jurnalMengajar);

        $data = $this->jurnalService()->getFormData(
            $request->user(),
            $this->portalMode(),
            [],
            $jurnalMengajar
        );

        return view('kbm.jurnalMengajar.form', $data);
    }

    protected function handleUpdate(JurnalMengajarRequest $request, JurnalMengajar $jurnalMengajar): RedirectResponse
    {
        $this->authorize('update', $jurnalMengajar);

        $saved = $this->jurnalService()->saveJurnal(
            $request->user(),
            $this->portalMode(),
            $request->validated(),
            $jurnalMengajar
        );

        return redirect()
            ->route($this->routePrefix().'.index', Sqid::encodeQueryParams(array_filter([
                'kelas_id' => $this->portalMode() === JurnalMengajarService::PORTAL_WALI_KELAS ? $saved->akademik_master_kelas_id : null,
                'tanggal' => $saved->tanggal?->toDateString(),
            ])))
            ->with('success', 'Jurnal mengajar KBM berhasil diperbarui.');
    }

    protected function handleDestroy(JurnalMengajar $jurnalMengajar): RedirectResponse
    {
        $this->authorize('delete', $jurnalMengajar);

        $kelasId = $jurnalMengajar->akademik_master_kelas_id;
        $tanggal = $jurnalMengajar->tanggal?->toDateString();

        $this->jurnalService()->deleteJurnal($jurnalMengajar);

        return redirect()
            ->route($this->routePrefix().'.index', Sqid::encodeQueryParams(array_filter([
                'kelas_id' => $this->portalMode() === JurnalMengajarService::PORTAL_WALI_KELAS ? $kelasId : null,
                'tanggal' => $tanggal,
            ])))
            ->with('success', 'Jurnal mengajar KBM berhasil dihapus.');
    }
}
