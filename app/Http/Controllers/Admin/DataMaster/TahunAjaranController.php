<?php

namespace App\Http\Controllers\Admin\DataMaster;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DataMaster\SemesterTransitionRequest;
use App\Http\Requests\Admin\DataMaster\TahunAjaranRequest;
use App\Models\Admin\DataMaster\Sekolah;
use App\Models\Admin\DataMaster\TahunAjaran;
use App\Services\Admin\DataMaster\SemesterTransitionService;
use App\Services\Admin\DataMaster\TahunAjaranService;
use App\Support\Sqid;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TahunAjaranController extends Controller
{
    protected SemesterTransitionService $transitionService;

    public function __construct(
        protected TahunAjaranService $service,
        ?SemesterTransitionService $transitionService = null
    ) {
        $this->transitionService = $transitionService ?? new SemesterTransitionService($this->service);
        $this->middleware('role:super admin');
        $this->authorizeResource(TahunAjaran::class, 'tahun_ajaran');
        $this->middleware('can:toggleStatus,tahun_ajaran')->only(['toggleActive']);
        $this->middleware('can:viewAny,'.TahunAjaran::class)->only(['transitionForm']);
        $this->middleware('can:create,'.TahunAjaran::class)->only(['transitionExecute']);
    }

    public function index(): View
    {
        return view('admin.dataMaster.tahunAjaran.index', [
            'tahunAjaran' => $this->service->getAll(),
        ]);
    }

    public function create(): View
    {
        return view('admin.dataMaster.tahunAjaran.create');
    }

    public function store(TahunAjaranRequest $request): RedirectResponse
    {
        $this->service->store($request->validated());

        return redirect()->route('tahun-ajaran.index')
            ->with('success', 'Tahun Ajaran berhasil disimpan');
    }

    public function edit(TahunAjaran $tahunAjaran): View
    {
        return view('admin.dataMaster.tahunAjaran.edit', compact('tahunAjaran'));
    }

    public function update(TahunAjaranRequest $request, TahunAjaran $tahunAjaran): RedirectResponse
    {
        $this->service->update($tahunAjaran, $request->validated());

        return redirect()->route('tahun-ajaran.index')
            ->with('success', 'Tahun Ajaran berhasil diupdate');
    }

    public function destroy(TahunAjaran $tahunAjaran): RedirectResponse
    {
        $this->service->delete($tahunAjaran);

        return redirect()->route('tahun-ajaran.index')
            ->with('success', 'Tahun Ajaran berhasil dihapus');
    }

    public function toggleActive(TahunAjaran $tahunAjaran): RedirectResponse
    {
        $this->service->toggleActive($tahunAjaran);

        $status = $tahunAjaran->fresh()->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('tahun-ajaran.index')
            ->with('success', "Tahun Ajaran berhasil {$status}");
    }

    /**
     * Menampilkan halaman wizard Salin Setup Antar Semester lengkap dengan pratinjau dry-run.
     */
    public function transitionForm(Request $request): View
    {
        $workspace = $this->transitionService->getWorkspaceData($request->all());
        $sourceId = $request->integer('source_tahun_ajaran_id') ?: ($workspace['suggestedSourceId'] ?? null);
        $targetId = $request->integer('target_tahun_ajaran_id') ?: ($workspace['suggestedTargetId'] ?? null);

        $rawSekolah = $request->input('sekolah_id');
        $sekolahId = ($rawSekolah !== null && ! in_array(strtolower(trim((string) $rawSekolah)), ['', 'all'], true) && ctype_digit(trim((string) $rawSekolah)))
            ? (int) $rawSekolah
            : null;

        $requestedModules = $request->has('modules') && is_array($request->input('modules'))
            ? array_values(array_filter(array_map(static fn (mixed $v): string => trim((string) $v), $request->input('modules'))))
            : $workspace['defaultModules'];

        $previewResult = null;
        $previewError = null;

        if ($sourceId !== null && $targetId !== null && $requestedModules !== []) {
            try {
                $previewResult = $this->transitionService->preview($sourceId, $targetId, $requestedModules, $sekolahId);
            } catch (ValidationException $e) {
                $previewError = collect($e->errors())->flatten()->first();
            }
        }

        return view('admin.dataMaster.tahunAjaran.transition', [
            ...$workspace,
            'selectedSourceId' => $sourceId,
            'selectedTargetId' => $targetId,
            'selectedSekolahId' => $sekolahId,
            'selectedModules' => $requestedModules,
            'previewResult' => $previewResult,
            'previewError' => $previewError,
        ]);
    }

    /**
     * Mengeksekusi penyalinan setup dari semester sumber ke semester tujuan dalam 1 transaksi atomik.
     */
    public function transitionExecute(SemesterTransitionRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $sourceId = (int) $validated['source_tahun_ajaran_id'];
        $targetId = (int) $validated['target_tahun_ajaran_id'];
        $sekolahId = isset($validated['sekolah_id']) ? (int) $validated['sekolah_id'] : null;
        $modules = $validated['modules'];

        $result = $this->transitionService->execute($sourceId, $targetId, $modules, $sekolahId);

        $redirectQuery = Sqid::encodeQueryParams(array_filter([
            'source_tahun_ajaran_id' => $sourceId,
            'target_tahun_ajaran_id' => $targetId,
            'sekolah_id' => $sekolahId,
        ], static fn (mixed $v): bool => $v !== null));
        $redirectQuery['modules'] = $modules;

        $flashResult = $this->buildSessionFlashResult($result);
        $targetLabel = (string) ($flashResult['target_label'] ?? '');
        $copiedTotal = (int) ($flashResult['totals']['copied'] ?? 0);

        return redirect()
            ->route('tahun-ajaran.transisi.index', $redirectQuery)
            ->with('transition_result', $flashResult)
            ->with('success', "Salin setup ke {$targetLabel} selesai ({$copiedTotal} data baru disalin).");
    }

    /**
     * Menyusun payload hasil transisi berbasis scalar/array aman untuk serialisasi JSON session.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function buildSessionFlashResult(array $result): array
    {
        $sourceLabel = TahunAjaran::resolveLabelFromPayload($result['sourceTahunAjaran'] ?? null);
        $targetLabel = TahunAjaran::resolveLabelFromPayload($result['targetTahunAjaran'] ?? null);

        return [
            'mode' => (string) ($result['mode'] ?? 'execute'),
            'source_label' => $sourceLabel,
            'target_label' => $targetLabel,
            'sourceTahunAjaran' => $this->serializeTahunAjaranForFlash($result['sourceTahunAjaran'] ?? null, $sourceLabel),
            'targetTahunAjaran' => $this->serializeTahunAjaranForFlash($result['targetTahunAjaran'] ?? null, $targetLabel),
            'selectedSekolah' => $this->serializeSekolahForFlash($result['selectedSekolah'] ?? null),
            'modules' => $result['modules'] ?? [],
            'warnings' => $result['warnings'] ?? [],
            'siswaSyncStats' => $result['siswaSyncStats'] ?? null,
            'totals' => $result['totals'] ?? ['copied' => 0, 'skipped' => 0],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeTahunAjaranForFlash(mixed $tahunAjaran, string $resolvedLabel): ?array
    {
        if ($tahunAjaran instanceof TahunAjaran) {
            return [
                'id' => (int) $tahunAjaran->id,
                'nama_tahun_ajaran' => (string) $tahunAjaran->nama_tahun_ajaran,
                'semester' => (string) $tahunAjaran->semester,
                'is_active' => (bool) $tahunAjaran->is_active,
                'full_label' => $resolvedLabel,
            ];
        }

        if (is_array($tahunAjaran)) {
            return [
                ...$tahunAjaran,
                'full_label' => $resolvedLabel,
            ];
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeSekolahForFlash(mixed $sekolah): ?array
    {
        if ($sekolah instanceof Sekolah) {
            return [
                'id' => (int) $sekolah->id,
                'kode_unit' => (string) ($sekolah->kode_unit ?? ''),
                'jenjang_kelas' => (string) ($sekolah->jenjang_kelas ?? ''),
                'nama_sekolah' => (string) $sekolah->nama_sekolah,
            ];
        }

        return is_array($sekolah) ? $sekolah : null;
    }
}
